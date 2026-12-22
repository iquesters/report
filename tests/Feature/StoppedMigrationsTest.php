<?php

namespace Iquesters\Report\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Testing\StopsMigrations;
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
    }

    private function migration(string $name): object
    {
        return require __DIR__."/../../database/migrations/{$name}.php";
    }
}
