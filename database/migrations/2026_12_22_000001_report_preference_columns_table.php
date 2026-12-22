<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Iquesters\Foundation\Database\SchemaHardening;

/**
 * No JSON in report_preferences (team rule: a list gets its own table): the columns a person
 * chose for a report, in their order → report_preference_columns, one row a column. Every
 * choice is converted; down() puts the JSON back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_preference_columns')) {
            Schema::create('report_preference_columns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('preference_id');
                $table->unsignedSmallInteger('position')->default(0);
                $table->string('column_key', 64);
                $table->timestamps();

                $table->unique(['preference_id', 'position']);
                $table->foreign('preference_id')->references('id')->on('report_preferences')->cascadeOnDelete();
            });
        }
        if (! Schema::hasColumn('report_preferences', 'columns')) {
            return;
        }
        $now = now();
        foreach (DB::table('report_preferences')->orderBy('id')->get(['id', 'columns']) as $preference) {
            // Again after a stop halfway: its columns once.
            DB::table('report_preference_columns')->where('preference_id', $preference->id)->delete();
            $keys = json_decode((string) $preference->columns, true);
            foreach (array_values(array_filter(is_array($keys) ? $keys : [], 'is_string')) as $position => $key) {
                DB::table('report_preference_columns')->insert(['preference_id' => $preference->id, 'position' => $position, 'column_key' => mb_substr($key, 0, 64), 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        Schema::table('report_preferences', fn (Blueprint $table) => $table->dropColumn('columns'));
    }

    /** Can run again after it stopped halfway: the new columns and tables go only when the JSON is complete. */
    public function down(): void
    {
        if (! Schema::hasTable('report_preference_columns')) {
            return;
        }
        SchemaHardening::addColumns('report_preferences', fn (Blueprint $table) => $table->json('columns')->nullable()->after('report'));
        foreach (DB::table('report_preference_columns')->orderBy('preference_id')->orderBy('position')->get()->groupBy('preference_id') as $id => $rows) {
            DB::table('report_preferences')->where('id', $id)->update(['columns' => json_encode($rows->pluck('column_key')->values()->all())]);
        }
        DB::table('report_preferences')->whereNull('columns')->update(['columns' => '[]']);
        Schema::dropIfExists('report_preference_columns');
    }
};
