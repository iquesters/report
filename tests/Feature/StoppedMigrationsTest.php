<?php

namespace Iquesters\Report\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Testing\StopsMigrations;
use Iquesters\Report\Models\ReportPreference;
use Iquesters\Report\Tests\TestCase;

/** The data conversions of 22 Dec run again after they stopped halfway: nothing lost, nothing twice. */
class StoppedMigrationsTest extends TestCase
{
    use StopsMigrations;

    public function test_chosen_columns(): void
    {
        $migration = $this->migration('2026_12_22_000001_report_preference_columns_table');
        $migration->down();
        $id = $this->oldRow('report_preferences', ['columns' => json_encode(['who', 'date'])]);

        $this->stopAndRunAgain($migration, '/drop.*`columns`/');
        $this->assertSame(['who', 'date'], DB::table('report_preference_columns')->where('preference_id', $id)->orderBy('position')->pluck('column_key')->all());

        $this->stopAndRunAgain($migration, '/^update `report_preferences`/', 'down');
        $this->assertSame(['who', 'date'], json_decode(DB::table('report_preferences')->where('id', $id)->value('columns'), true));
        $migration->up();
    }

    public function test_a_choice_is_saved_whole_or_not_at_all(): void
    {
        $preference = ReportPreference::query()->create(['user_id' => $this->makeUser()->id, 'report' => 'demo', 'columns' => ['who', 'date']]);
        $preference->update(['columns' => ['date', 'who', 'what']]);
        $this->assertSame(['date', 'who', 'what'], $preference->fresh()->columns);

        try {
            // Too long for its column: the second one fails.
            $preference->update(['columns' => ['who', str_repeat('x', 100)]]);
            $this->fail('Saved a key that is too long.');
        } catch (QueryException) {
            $this->assertSame(['date', 'who', 'what'], $preference->fresh()->columns);
        }
    }

    private function migration(string $name): object
    {
        return require __DIR__."/../../database/migrations/{$name}.php";
    }
}
