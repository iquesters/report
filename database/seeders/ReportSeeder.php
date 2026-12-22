<?php

namespace Iquesters\Report\Database\Seeders;

use Iquesters\Foundation\Database\Seeders\BaseSeeder;
use Iquesters\Foundation\Models\Module;
use Spatie\Permission\Models\Role;

class ReportSeeder extends BaseSeeder
{
    /** Sees Reports in the menu (the rows are limited to the organisations they administer). */
    public const VIEW_PERMISSION = 'view-reports';

    /** Super-admins and organisation admins ("admin"). */
    public const MODULE_ROLES = ['super-admin', 'admin'];

    protected string $moduleName = 'report';

    protected string $description = 'report module: one page for the reports every module offers (filters, totals, charts, table, downloads)';

    protected array $metas = [
        'module_icon' => 'fas fa-chart-column',
        // Its dashboard lists the reports themselves.
        'module_dashboard_view' => 'report::index',
        'module_sidebar_menu' => [
            [
                'key' => 'reports',
                'icon' => 'fas fa-chart-column',
                'label' => 'Reports',
                'route' => 'report.index',
                'permission' => self::VIEW_PERMISSION,
            ],
        ],
    ];

    /**
     * Its tables as entities (foundation's EntityDefinitions): whose record it is, which fields are
     * personal (masked in logs, in the person's export), what it belongs to. Changed only by this
     * module's own code: the generic entity API may only read them (platform admins).
     */
    protected array $entities = [
        'report_preferences' => ['table_name' => 'report_preferences', 'fields' => [], 'person' => 'user_id', 'api_writes' => false],
        'report_preference_columns' => ['table_name' => 'report_preference_columns', 'fields' => [], 'parent' => ['report_preferences', 'preference_id'], 'api_writes' => false],
    ];

    protected array $permissions = [
        self::VIEW_PERMISSION,
    ];

    protected function seedCustom(): void
    {
        $roles = collect(self::MODULE_ROLES)->mapWithKeys(fn (string $name) => [$name => Role::findOrCreate($name, 'web')]);
        $roles['admin']->givePermissionTo(self::VIEW_PERMISSION);
        Module::where('name', $this->moduleName)->first()?->assignRoles($roles->pluck('id')->all());
    }
}
