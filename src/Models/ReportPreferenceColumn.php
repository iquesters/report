<?php

namespace Iquesters\Report\Models;

use Illuminate\Database\Eloquent\Model;

/** One column a person chose for a report, at its place. */
class ReportPreferenceColumn extends Model
{
    protected $table = 'report_preference_columns';

    protected $fillable = ['preference_id', 'position', 'column_key'];

    protected $casts = ['position' => 'integer'];
}
