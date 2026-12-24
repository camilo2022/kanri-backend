<?php

namespace App\Console\Commands;

use App\Models\Collection;
use App\Models\Operation;
use App\Models\Process;
use App\Models\ProductivityDetail;
use App\Models\Rule;
use App\Models\Subprocess;
use App\Models\Trademark;
use App\Traits\ModelTypes;
use Illuminate\Console\Command;
use OwenIt\Auditing\Events\AuditCustom;

class CleanRuleCatalog extends Command
{
    use ModelTypes;

    protected $signature = 'rules:clean-catalog
        {--apply : Aplica los cambios; sin esta opción solo muestra lo que haría}';

    protected $description = 'Ordena el catálogo de reglas: desactiva las de colección con registros, quita colección y CL de las demás de CONFECCION, separa California por marca, mueve ARRUGAS a LAVANDERIA y elimina las reglas de lavandería que sobran. Por defecto solo muestra; con --apply guarda un JSON de respaldo y aplica.';

    private const COLLECTION_RULES = [27746, 27764, 27765, 27775, 27844, 27847, 27870, 27871, 27874, 27875, 27883, 27961, 27962, 27964, 27966];

    private const CALIFORNIA_ALONE = [27556, 27666];

    private const CALIFORNIA_SPLIT = [27650, 27665, 27679, 27682];

    private const CALIFORNIA_BRANDS = ['CALIFORNIA DAMA', 'CALIFORNIA CABALLERO', 'CALIFORNIA KIDS', 'CALIFORNIA TEENS'];

    private const WRINKLES_RULES = [27580, 27581];

    private const LAUNDRY_RULES = [27576, 27577, 27578, 27579, 27584, 27585, 27588, 27589, 27590, 27591, 27592, 27593, 27594, 27595, 27598, 27599, 27602, 27603, 27604, 27605, 27608, 27609, 27610, 27611, 27612, 27613, 27614, 27615, 27616, 27617, 27618, 27619, 27622, 27623, 27624, 27625, 27628, 27629];

    /** @var array<int, array{string, callable}> */
    private array $actions = [];

    private array $warnings = [];

    private array $affected = [];

    public function handle(): int
    {
        config(['audit.console' => true]);
        $this->actions = $this->warnings = $this->affected = [];

        $apply = (bool) $this->option('apply');
        $this->line('Base: '.config('database.connections.'.config('database.default').'.database').($apply ? ' (SE APLICA)' : ' (solo muestra lo que haría)'));

        $this->collectionRules();
        $this->californiaAlone();
        $this->californiaSplit();
        $this->wrinkles();
        $this->laundry();

        foreach ($this->actions as [$text]) {
            $this->line(' - '.$text);
        }

        $this->newLine();
        $this->info(count($this->actions).' acciones.');
        $this->missingOperationRules();

        foreach ($this->warnings as $warning) {
            $this->warn($warning);
        }

        if (! $apply) {
            $this->comment('Nada se cambió. Corre con --apply para aplicar.');

            return self::SUCCESS;
        }

        $path = $this->backup();
        $this->info("Respaldo guardado en storage/app/{$path}");

        foreach ($this->actions as [, $run]) {
            $run();
        }

        $this->info('Listo.');

        return self::SUCCESS;
    }

    private function rule(int $id): ?Rule
    {
        return Rule::withTrashed()->find($id);
    }

    /**
     * Las condiciones de una regla tal como están guardadas: [['model_type' => ..., 'model_id' => ...], ...].
     */
    private function pairs(Rule $rule): array
    {
        return $rule->related(Process::class)->newPivotStatement()->where('subitem_id', $rule->id)->get(['model_type', 'model_id'])
            ->map(fn ($row) => ['model_type' => $row->model_type, 'model_id' => (int) $row->model_id])
            ->all();
    }

    private function remember(Rule $rule): void
    {
        $this->affected[$rule->id] = [
            'rule' => $rule->getAttributes(),
            'relations' => $this->pairs($rule),
        ];
    }

    private function used(Rule $rule): bool
    {
        return ProductivityDetail::where('rule_id', $rule->id)->exists();
    }

    private function add(string $text, callable $run): void
    {
        $this->actions[] = [$text, $run];
    }

    /**
     * Elimina la regla; si algún registro de trabajo la usa, solo la desactiva.
     */
    private function remove(Rule $rule): void
    {
        if ($this->used($rule)) {
            if (! $rule->trashed()) {
                $rule->delete();
            }
            $this->warn("La regla {$rule->id} tiene registros de trabajo: quedó desactivada, no eliminada.");

            return;
        }

        $rule->forceDelete();
    }

    private function removeText(Rule $rule): string
    {
        return $this->used($rule) ? 'DESACTIVAR (tiene registros)' : 'ELIMINAR';
    }

    private function nameOf(string $class, int $id): string
    {
        return (string) $class::withTrashed()->find($id)?->name;
    }

    /**
     * A. Las reglas de colección con registros se desactivan; en las demás de CONFECCION se quita la colección y el CL del nombre.
     */
    private function collectionRules(): void
    {
        foreach (self::COLLECTION_RULES as $id) {
            $rule = $this->rule($id);

            if (! $rule || $rule->trashed()) {
                continue;
            }

            $this->remember($rule);
            $this->add("A. Desactivar {$id} ({$rule->name})", fn () => $rule->delete());
        }

        $collection_type = (new Collection)->getMorphClass();
        $confection = Process::where('name', 'CONFECCION')->first();

        $with_collection = Rule::query()->whereNotIn('id', self::COLLECTION_RULES)->get()
            ->filter(fn (Rule $rule) => collect($this->pairs($rule))->contains(fn ($pair) => $pair['model_type'] === $collection_type)
                || preg_match($this->clPattern(), $rule->name));

        foreach ($with_collection as $rule) {
            $is_confection = $confection && collect($this->pairs($rule))->contains(fn ($pair) => $pair['model_type'] === (new Process)->getMorphClass() && $pair['model_id'] === $confection->id);

            if (! $is_confection) {
                continue;
            }

            $name = trim(preg_replace($this->clPattern(), '', $rule->name));
            $has_collection = collect($this->pairs($rule))->contains(fn ($pair) => $pair['model_type'] === $collection_type);

            if (Rule::where('name', $name)->where('id', '<>', $rule->id)->exists()) {
                $this->warnings[] = "A. La regla {$rule->id} quedaría con un nombre que ya existe ({$name}): no se cambia.";

                continue;
            }

            $this->remember($rule);
            $this->add("A. Regla {$rule->id}: quitar colección y CL ({$rule->name} -> {$name})", function () use ($rule, $name, $has_collection) {
                if ($has_collection) {
                    $rule->auditSync('collection', []);
                }

                if ($rule->name !== $name) {
                    $rule->name = $name;
                    $rule->save();
                }
            });
        }
    }

    private function clPattern(): string
    {
        return '/\s*·\s*CL\s*C\d+/u';
    }

    /**
     * B1. COLA y BOLSA quedan activas y solo pierden « · MA CALIFORNIA» del nombre.
     */
    private function californiaAlone(): void
    {
        foreach (self::CALIFORNIA_ALONE as $id) {
            $rule = $this->rule($id);
            $name = $rule ? trim(preg_replace('/\s*·\s*MA CALIFORNIA\b/u', '', $rule->name)) : null;

            if (! $rule || $name === $rule->name) {
                continue;
            }

            $this->remember($rule);
            $this->add("B. Regla {$id}: quitar la marca del nombre ({$rule->name} -> {$name})", function () use ($rule, $name) {
                $rule->name = $name;
                $rule->save();
            });
        }
    }

    /**
     * B2. Por cada regla de California sin marca se crea una igual para cada marca California y se elimina la original.
     */
    private function californiaSplit(): void
    {
        $brands = collect(self::CALIFORNIA_BRANDS)->mapWithKeys(fn ($name) => [$name => Trademark::where('name', $name)->first()]);

        if ($brands->contains(null)) {
            $this->warnings[] = 'B. Faltan marcas California ('.$brands->filter(fn ($brand) => ! $brand)->keys()->implode(', ').'): no se separan las reglas.';

            return;
        }

        foreach (self::CALIFORNIA_SPLIT as $id) {
            $original = $this->rule($id);

            if (! $original) {
                continue;
            }

            $this->remember($original);

            foreach ($brands as $brand_name => $brand) {
                $name = str_replace('MA CALIFORNIA', "MA {$brand_name}", $original->name);

                if (Rule::where('name', $name)->exists()) {
                    continue;
                }

                $this->add("B. Crear regla {$name}", function () use ($original, $name, $brand) {
                    $copy = new Rule;
                    $copy->name = $name;
                    $copy->description = $original->description;
                    $copy->settings = $original->settings;
                    $copy->save();

                    $this->copyRelations($original, $copy, $brand);
                });
            }

            $this->add("B. {$this->removeText($original)} la regla {$id} ({$original->name})", fn () => $this->remove($original));
        }
    }

    private function copyRelations(Rule $from, Rule $to, Trademark $brand): void
    {
        $class_to_key = collect($this->getModelTypesFromRules())->mapWithKeys(fn ($config, $key) => [(new $config['model'])->getMorphClass() => $key]);

        $by_key = collect($this->pairs($from))
            ->filter(fn ($pair) => isset($class_to_key[$pair['model_type']]))
            ->groupBy(fn ($pair) => $class_to_key[$pair['model_type']])
            ->map(fn ($group) => $group->pluck('model_id')->all());

        $by_key->put('trademark', [$brand->id]);

        foreach ($by_key as $key => $ids) {
            $to->auditSync($key, $ids);
        }
    }

    /**
     * C. ARRUGAS queda en LAVANDERIA, subproceso ARRUGAS y sin operación.
     */
    private function wrinkles(): void
    {
        $process = Process::where('name', 'LAVANDERIA')->first();
        $subprocesses = Subprocess::where('name', 'ARRUGAS')->get();
        $subprocess = $subprocesses->count() === 1 ? $subprocesses->first() : null;

        if (! $process || ! $subprocess) {
            $this->warnings[] = 'C. No se encontró el proceso LAVANDERIA o hay más de un subproceso ARRUGAS: no se mueven las reglas.';

            return;
        }

        foreach (self::WRINKLES_RULES as $id) {
            $rule = $this->rule($id);

            if (! $rule) {
                continue;
            }

            $name = trim(preg_replace('/\s*·\s*MANUALIDADES SIN QUÍMICOS\s*·\s*ARRUGAS/u', ' · ARRUGAS', $rule->name));
            $pairs = collect($this->pairs($rule));
            $operation_type = (new Operation)->getMorphClass();
            $subprocess_type = (new Subprocess)->getMorphClass();
            $is_done = $name === $rule->name
                && $pairs->where('model_type', $operation_type)->isEmpty()
                && $pairs->where('model_type', $subprocess_type)->pluck('model_id')->all() === [$subprocess->id];

            if ($is_done) {
                continue;
            }

            $this->remember($rule);
            $this->add("C. Regla {$id}: LAVANDERIA · ARRUGAS sin operación ({$rule->name} -> {$name})", function () use ($rule, $name, $subprocess, $pairs, $operation_type) {
                $old_operations = $pairs->where('model_type', $operation_type)->map(fn ($pair) => ['id' => $pair['model_id'], 'name' => $this->nameOf(Operation::class, $pair['model_id']) ?: $this->nameOf(Subprocess::class, $pair['model_id'])])->values()->all();

                // La operación guardada puede ser un subproceso mal tipado: el relation del modelo no la ve, se quita directo de la tabla
                $rule->operation()->sync([]);

                if ($old_operations) {
                    $rule->auditCustomOld = ['operation' => $old_operations];
                    $rule->auditCustomNew = ['operation' => []];
                    event(new AuditCustom($rule));
                }

                $rule->auditSync('subprocess', [$subprocess->id]);

                $rule->name = $name;
                $rule->save();
            });
        }
    }

    /**
     * D. Las reglas de lavandería que sobran se eliminan (si alguna tiene registros, solo se desactiva).
     */
    private function laundry(): void
    {
        foreach (self::LAUNDRY_RULES as $id) {
            $rule = $this->rule($id);

            if (! $rule) {
                continue;
            }

            $this->remember($rule);
            $this->add("D. {$this->removeText($rule)} la regla {$id} ({$rule->name})", fn () => $this->remove($rule));
        }
    }

    /**
     * Las operaciones activas de MANUALIDADES SIN QUÍMICOS y CON QUÍMICOS que no tienen ninguna regla activa propia.
     */
    private function missingOperationRules(): void
    {
        $rows = [];
        $operation_type = (new Operation)->getMorphClass();
        $pivot = fn () => (new Rule)->related(Process::class)->newPivotStatement();
        $with_rule = $pivot()->where('model_type', $operation_type)->whereIn('subitem_id', Rule::query()->pluck('id'))->pluck('model_id')->all();

        foreach (['MANUALIDADES SIN QUÍMICOS', 'MANUALIDADES CON QUÍMICOS'] as $name) {
            $subprocess = Subprocess::where('name', $name)->first();
            $operation_ids = $subprocess ? $pivot()->where('subitem_id', $subprocess->id)->where('model_type', $operation_type)->pluck('model_id')->all() : [];

            foreach (Operation::whereKey($operation_ids)->get() as $operation) {
                if (! in_array($operation->id, $with_rule)) {
                    $rows[] = [$name, $operation->id, $operation->name];
                }
            }
        }

        $this->newLine();
        $this->line('Operaciones sin regla propia (hay que crearles una):');
        $rows ? $this->table(['Subproceso', 'Id', 'Operación'], $rows) : $this->line('  ninguna');
    }

    private function backup(): string
    {
        $path = 'rules-clean-catalog-'.now()->format('Ymd-His').'.json';

        file_put_contents(storage_path('app/'.$path), json_encode(array_values($this->affected), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $path;
    }
}
