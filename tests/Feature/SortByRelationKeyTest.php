<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Ordenar por un dato que cuelga de una llave de la lista (el grupo de la marca del producto) se calcula una vez por marca y
 * se une a la lista: mismo orden que antes (sin dato al final, desempate por id) y sin un subquery por cada fila.
 */
class SortByRelationKeyTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_products_sort_by_the_group_of_their_trademark_with_a_join(): void
    {
        $groups = [
            'B' => $this->make('Group', ['name' => 'ZTEST GRUPO B', 'description' => 'ZTEST B']),
            'A' => $this->make('Group', ['name' => 'ZTEST GRUPO A', 'description' => 'ZTEST A']),
        ];
        $subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA', 'description' => 'ZTEST']);

        $products = [];
        foreach (['B', 'A', null, 'A'] as $n => $group) {
            $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA '.$n, 'description' => 'ZTEST '.$n]);

            if ($group) {
                $trademark->group()->sync([$groups[$group]->id]);
            }

            $products[$n] = $this->make('Product', ['code' => 'ZTSORT'.$n, 'trademark_id' => $trademark->id, 'subcategory_id' => $subcategory->id]);
        }

        $ids = fn (string $dir) => Product::query()->whereKey(collect($products)->pluck('id'))->sort('group', $dir)->pluck('products.id')->all();

        $this->assertSame([$products[1]->id, $products[3]->id, $products[0]->id, $products[2]->id], $ids('asc'));
        $this->assertSame([$products[0]->id, $products[3]->id, $products[1]->id, $products[2]->id], $ids('desc'));

        $sql = Product::query()->sort('group', 'asc')->toSql();
        $this->assertStringContainsString('left join', $sql);
        $this->assertStringNotContainsString('`products`.`trademark_id` and', $sql, 'sin subquery por fila');

        $this->assertStringNotContainsString('left join', Product::query()->sort('trademark', 'asc')->toSql(), 'un solo salto sigue igual');
        $this->assertSame(4, Product::query()->whereKey(collect($products)->pluck('id'))->sort('group', 'asc')->paginate(10)->total());
    }

    public function test_every_sortable_column_of_every_list_still_runs(): void
    {
        $checked = 0;
        $joined = [];

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (! in_array(\App\Traits\SortableByRelation::class, class_uses_recursive($class), true)) {
                continue;
            }

            foreach (array_keys($class::sortable_columns()) as $column) {
                foreach (['asc', 'desc'] as $dir) {
                    $query = $class::query()->sort($column, $dir);
                    $query->limit(1)->get();
                    $checked++;

                    if (str_contains($query->toSql(), 'sort_join_')) {
                        $joined[class_basename($class).'.'.$column] = true;
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $checked);
        $this->assertArrayHasKey('Product.group', $joined);
        fwrite(STDERR, 'Con join: '.implode(', ', array_keys($joined)).PHP_EOL);
    }
}
