<?php

namespace Iquesters\Report\Support;

use Iquesters\Foundation\Support\ModuleAssets;

/** This module's public/ files (report.css, report.js). */
final class Assets extends ModuleAssets
{
    protected static function slug(): string
    {
        return 'report';
    }
}
