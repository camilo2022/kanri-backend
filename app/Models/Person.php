<?php

namespace App\Models;

use App\Services\LegalPersonService;
use App\Support\Like;
use App\Traits\FilterableByRelation;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Person extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use FilterableByRelation;
    use SortableByRelation;

    protected $table = 'people';

    protected $fillable = [
        'document_type_id',
        'document',
        'names',
        'last_names',
        'email',
        'location_type',
        'location_id',
        'gender_id',
        'birth_date',
        'blood_type_id',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
    ];

    protected $auditInclude = [
        'document_type_id',
        'document',
        'names',
        'last_names',
        'email',
        'location_type',
        'location_id',
        'gender_id',
        'birth_date',
        'blood_type_id',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
    ];

    protected $casts = [
        'birth_date' => 'date:Y-m-d',
    ];

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class)->withTrashed();
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(Gender::class)->withTrashed();
    }

    public function blood_type(): BelongsTo
    {
        return $this->belongsTo(BloodType::class)->withTrashed();
    }

    public function photo(): MorphOne
    {
        return $this->morphOne(File::class, 'model');
    }

    /** La foto se guarda aparte (archivos): al subir una, la auditoría de la persona lo anota como «Foto: Asignada» (creación) o «Foto: Cambiada». */
    public bool $photo_changed = false;

    /** La persona ya tenía foto antes de subir la nueva: el «Antes» del historial dice «Asignada» en vez de quedar vacío. */
    public bool $photo_replaced = false;

    public function transformAudit(array $data): array
    {
        if ($this->photo_changed && in_array($data['event'] ?? null, ['created', 'updated'], true)) {
            $data['new_values']['photo'] = $data['event'] === 'created' ? 'Asignada' : 'Cambiada';

            if ($data['event'] === 'updated' && $this->photo_replaced) {
                $data['old_values']['photo'] = 'Asignada';
            }
        }

        return $data;
    }

    public function phone_country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'phone_country_id');
    }

    public function location(): MorphTo
    {
        return $this->morphTo();
    }

    public function document_type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class)->withTrashed();
    }

    public function supplier(): MorphToMany
    {
        return $this->morphToMany(Supplier::class, 'model', 'model_has_subitems', 'model_id', 'subitem_id');
    }

    /** Quién puede ser empleado: persona NATURAL que no está asociada a un proveedor (cuenten o no los proveedores desactivados). */
    public function scopeEmployeeCandidate(Builder $query): Builder
    {
        return $query
            ->whereHas('document_type', fn (Builder $document_type) => $document_type->whereHas('person_type', fn (Builder $person_type) => $person_type->where('name', LegalPersonService::NATURAL)))
            ->whereDoesntHave('supplier', fn (Builder $supplier) => $supplier->withTrashed());
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $terms = [Like::escape(preg_replace('/\s+/', ' ', $search))];

        return $query->where(function (Builder $q) use ($terms) {
            foreach ($terms as $term) {
                $q->orWhere(function (Builder $sq) use ($term) {
                    $sq->orWhere('document', 'LIKE', '%'.$term.'%')
                        ->orWhere('names', 'LIKE', '%'.$term.'%')
                        ->orWhere('last_names', 'LIKE', '%'.$term.'%')
                        ->orWhereRaw("CONCAT_WS(' ', names, last_names) LIKE ?", ['%'.$term.'%'])
                        ->orWhere('birth_date', 'LIKE', '%'.$term.'%')
                        ->orWhere('phone', 'LIKE', '%'.$term.'%')
                        ->orWhere('email', 'LIKE', '%'.$term.'%')
                        ->orWhereHas('gender', function (Builder $genderQuery) use ($term) {
                            $genderQuery->where('description', 'LIKE', "%{$term}%");
                        })->orWhereHas('blood_type', function (Builder $bloodQuery) use ($term) {
                            $bloodQuery->where('name', 'LIKE', "%{$term}%");
                        });
                });
            }
        });
    }

    public static function filterable_columns(): array
    {
        return [
            'gender' => 'gender_id',
            'blood_type' => 'blood_type_id',
        ];
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'document' => 'document:numeric',
            'names' => 'names',
            'last_names' => 'last_names',
            'birth_date' => 'birth_date',
            'address' => 'address',
            'phone' => 'phone',
            'gender' => 'gender.name',
            'blood_type' => 'blood_type.name',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
