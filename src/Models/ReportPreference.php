<?php

namespace Iquesters\Report\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The columns a person chose for one report, in their order: read and written as columns (a
 * list of keys), kept in report_preference_columns (no JSON column).
 */
class ReportPreference extends Model
{
    protected $table = 'report_preferences';

    protected $fillable = ['user_id', 'report', 'columns'];

    /** @var list<string>|null set with columns, saved with the choice */
    private ?array $pendingColumns = null;

    protected static function booted(): void
    {
        static::saved(fn (self $preference) => $preference->saveColumns());
    }

    public function chosenColumns(): HasMany
    {
        return $this->hasMany(ReportPreferenceColumn::class, 'preference_id')->orderBy('position');
    }

    /** @return list<string> */
    public function getColumnsAttribute(): array
    {
        if ($this->pendingColumns !== null) {
            return $this->pendingColumns;
        }

        return $this->exists ? $this->chosenColumns->pluck('column_key')->all() : [];
    }

    /** @param  array<int, mixed>|null  $columns */
    public function setColumnsAttribute(?array $columns): void
    {
        $this->pendingColumns = array_values(array_filter((array) $columns, 'is_string'));
        // Saved even when nothing else changed.
        $this->updated_at = $this->freshTimestamp();
    }

    private function saveColumns(): void
    {
        if ($this->pendingColumns === null) {
            return;
        }
        $columns = $this->pendingColumns;
        $this->pendingColumns = null;
        // Whole or not at all, and one at a time (two tabs saving at once).
        $this->getConnection()->transaction(function () use ($columns) {
            static::query()->whereKey($this->getKey())->lockForUpdate()->first();
            $this->chosenColumns()->delete();
            $this->chosenColumns()->createMany(array_map(fn (int $position, string $key) => ['position' => $position, 'column_key' => $key], array_keys($columns), $columns));
        }, 3);
        $this->unsetRelation('chosenColumns');
    }
}
