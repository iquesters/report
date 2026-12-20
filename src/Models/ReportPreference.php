<?php

namespace Iquesters\Report\Models;

use Illuminate\Database\Eloquent\Model;

/** The columns a person chose for one report, in their order. */
class ReportPreference extends Model
{
    protected $table = 'report_preferences';

    protected $fillable = ['user_id', 'report', 'columns'];

    protected $casts = ['columns' => 'array'];
}
