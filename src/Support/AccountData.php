<?php

namespace Iquesters\Report\Support;

use Iquesters\Foundation\Support\AccountLifecycle;
use Iquesters\Report\Models\ReportPreference;

/**
 * This module's part when someone deletes their account or merges two (foundation
 * AccountLifecycle): their chosen columns go; when merged, the kept account's own stay and
 * only those it doesn't have move.
 */
final class AccountData
{
    public static function register(): void
    {
        AccountLifecycle::eraser('report', function (int $userId) {
            ReportPreference::query()->where('user_id', $userId)->delete();
        });
        AccountLifecycle::mover('report', function (int $from, int $to) {
            $kept = ReportPreference::query()->where('user_id', $to)->pluck('report');
            ReportPreference::query()->where('user_id', $from)->whereNotIn('report', $kept)->update(['user_id' => $to]);
            ReportPreference::query()->where('user_id', $from)->delete();

            return [];
        });
    }
}
