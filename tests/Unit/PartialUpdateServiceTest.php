<?php

namespace Tests\Unit;

use App\Services\PartialUpdateService;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

class PartialUpdateServiceTest extends TestCase
{
    private function record(array $attributes): Model
    {
        $model = new class extends Model
        {
            protected $guarded = [];

            protected $casts = ['settings' => 'object', 'active' => 'boolean'];
        };

        return $model->newFromBuilder(array_map(fn ($value) => is_array($value) ? json_encode($value) : $value, $attributes));
    }

    private function same(Model $record, array $input, array $stored = []): bool
    {
        return app(PartialUpdateService::class)->unchanged($record, $input, $stored);
    }

    public function test_text_is_compared_without_spaces_and_empty_equals_null(): void
    {
        $record = $this->record(['name' => 'NO APLICA', 'description' => null]);

        $this->assertTrue($this->same($record, ['name' => 'NO APLICA ']));
        $this->assertTrue($this->same($record, ['name' => ' NO APLICA']));
        $this->assertFalse($this->same($record, ['name' => 'NO APLICA 2']));
        $this->assertTrue($this->same($record, ['description' => '']));
        $this->assertTrue($this->same($record, ['description' => null]));
        $this->assertFalse($this->same($record, ['description' => 'X']));
    }

    public function test_every_sent_field_must_match_for_the_request_to_be_unchanged(): void
    {
        $record = $this->record(['name' => 'A', 'description' => 'B']);

        $this->assertTrue($this->same($record, ['name' => 'A', 'description' => 'B']));
        $this->assertFalse($this->same($record, ['name' => 'A', 'description' => 'C']));
        $this->assertFalse($this->same($record, []));
    }

    public function test_numbers_booleans_and_strings_that_look_the_same_are_equal(): void
    {
        $record = $this->record(['code' => '97531', 'active' => 1, 'quantity' => 5]);

        $this->assertTrue($this->same($record, ['code' => 97531, 'active' => true, 'quantity' => '5']));
        $this->assertFalse($this->same($record, ['active' => false]));
    }

    public function test_settings_are_compared_as_a_block_ignoring_keys_the_system_writes(): void
    {
        $record = $this->record(['settings' => ['code' => '97531', 'finished_product' => false, 'form' => [['field' => 'x']], 'waiting_units' => true, 'note' => null]]);

        $this->assertTrue($this->same($record, ['settings' => ['code' => '97531', 'finished_product' => false]]));
        $this->assertFalse($this->same($record, ['settings' => ['code' => '97532', 'finished_product' => false]]));
        $this->assertFalse($this->same($record, ['settings' => ['code' => '97531']]));
        $this->assertFalse($this->same($record, ['settings' => ['code' => '97531', 'finished_product' => false, 'extra' => 'x']]));
    }

    public function test_lists_are_compared_as_sets_and_can_come_from_a_relation(): void
    {
        $record = $this->record(['name' => 'A']);

        $this->assertTrue($this->same($record, ['processes' => [3, 1, 2]], ['processes' => [1, 2, 3]]));
        $this->assertFalse($this->same($record, ['processes' => [1, 2]], ['processes' => [1, 2, 3]]));
        $this->assertTrue($this->same($record, ['area_id' => '7'], ['area_id' => 7]));
    }

    public function test_without_a_record_only_what_comes_in_stored_can_be_compared(): void
    {
        $service = app(PartialUpdateService::class);

        $this->assertTrue($service->unchanged(null, ['trademark_id' => [2, 1]], ['trademark_id' => [1, 2]]));
        $this->assertFalse($service->unchanged(null, ['trademark_id' => [1]], ['trademark_id' => [1, 2]]));
        $this->assertFalse($service->unchanged(null, ['otro' => 1], ['trademark_id' => [1]]));
    }

    public function test_a_missing_record_is_never_reported_as_unchanged(): void
    {
        $this->assertFalse(app(PartialUpdateService::class)->unchanged(null, ['name' => 'A']));
    }
}