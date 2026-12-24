# Adding a report to a module

A module describes a report; `iquesters/report` draws it. The contracts are in **foundation** (`Iquesters\Foundation\Reporting`), so a module needs no dependency on the report module and nothing happens when it isn't installed.

## 1. Describe the report

```php
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\Reporting\ReportScope;

class SalesReport extends Report
{
    public function key(): string { return 'sales'; }          // in the address; never change it
    public function title(): string { return 'Sales'; }
    public function group(): string { return 'Money'; }        // the heading it is listed under

    // Only the viewer's organisations. One result row = one report row (don't join what repeats rows).
    public function query(ReportScope $scope): Builder
    {
        return DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->whereIn('orders.organisation_id', $scope->organisationIds);
    }

    public function dateColumn(): string { return 'orders.created_at'; }   // UTC

    public function columns(ReportScope $scope): array
    {
        return [
            'date' => ['label' => 'Date', 'type' => 'datetime', 'sql' => 'orders.created_at'],
            'buyer' => ['label' => 'Buyer', 'type' => 'text', 'sql' => 'orders.buyer_name', 'search' => true],
            'email' => ['label' => 'Email', 'type' => 'text', 'sql' => 'orders.buyer_email', 'default' => false],
            'status' => ['label' => 'Status', 'type' => 'status', 'sql' => 'orders.status',
                'options' => ['paid' => ['Paid', 'good'], 'awaiting_payment' => ['Awaiting payment', 'wait']]],
            'amount' => ['label' => 'Amount', 'type' => 'money', 'sql' => 'order_lines.line_total'],
        ];
    }
}
```

| Method | What it gives |
|---|---|
| `columns()` | key => `label`, `type` (text, number, money, date, datetime, status), `sql`, `default` (shown at first; true), `sortable` (true), `sort` (SQL to sort by, when it isn't `sql`), `search` (found by the search box), `options` for a status: value => [label, tone]; tones `good`, `wait`, `bad`, `off`, `plain` |
| `filters()` | key => `label`, `all` (the "everything" choice), `sql`, `options` value => label. Build options from `$scope` only: a value that isn't one of them is ignored. `column` (a key of `columns()`): the filter is there only while that column is shown, for reports with many of them |
| `quickFilters()` | `[['label' => 'Paid', 'set' => ['status' => 'paid']]]` (keys of `filters()`) |
| `totals()` | key => `label`, `type` (money, number), `sql` (an aggregate, e.g. `COALESCE(SUM(...), 0)`); `hidden` => true to use it only in a chart |
| `cards()` | up to 3: `label`, `value`, `type`, `note`, `icon`, `main` (highlighted), `url` + `action` (a button) |
| `charts()` | `key`, `title`, `type` (line, bar, donut), `total` (a key of `totals()`); bar and donut: `by` (SQL to group by) and for a donut `options` (each value keeps its colour) |
| `rowId()` + `detailUrl($id)` | a row opens beside the table: an address answering with a piece of HTML (e.g. an existing summary partial) |
| `visibleTo($user)` | hide the report from someone |
| `dateLabel()`, `description()`, `icon()` | wording and a Font Awesome icon |

All SQL is the module's own; what people choose or type is always bound. Dates come in UTC and are shown in each viewer's time zone.

## 2. Offer it, and the dashboard numbers

```php
// The module's service provider, register():
$this->app->tag([SalesReport::class], \Iquesters\Foundation\Reporting\Report::TAG);
$this->app->tag([CommerceNumbers::class], \Iquesters\Foundation\Reporting\DashboardNumbers::TAG);
```

`DashboardNumbers` (`module()`, `numbers($scope)`, `reportKey()`) are the few numbers at the top of `/dashboard/{module}`; they show without the report module, and `reportKey()` names the report that *See the full report* opens when it is installed. A report's `cards()` can reuse them.

## 3. Test it

Check the query returns only the scope's organisations, the totals, and that every filter's SQL runs (see `event/tests/Feature/ReportsTest.php`). The engine itself is tested in `report/tests`.

## Later

Reports over all organisations for super-admins; scheduled emails of a report.
