<?php

namespace Iquesters\Report\Tests\Fixtures;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\Reporting\ReportScope;

/** A report as a module describes it. */
class SalesReport extends Report
{
    public const KINDS = ['book' => 'Book', 'ticket' => 'Ticket', 'gift' => 'Gift', 'food' => 'Food', 'talk' => 'Talk', 'film' => 'Film', 'song' => 'Song'];

    public function key(): string
    {
        return 'test-sales';
    }

    public function title(): string
    {
        return 'Test sales';
    }

    public function group(): string
    {
        return 'Money';
    }

    public function query(ReportScope $scope): Builder
    {
        return DB::table('test_sales')->whereIn('test_sales.organisation_id', $scope->organisationIds);
    }

    public function dateColumn(): string
    {
        return 'test_sales.created_at';
    }

    public function columns(ReportScope $scope): array
    {
        return [
            'date' => ['label' => 'Date', 'type' => 'datetime', 'sql' => 'test_sales.created_at'],
            'buyer' => ['label' => 'Buyer', 'type' => 'text', 'sql' => 'test_sales.buyer', 'search' => true],
            'kind' => ['label' => 'Kind', 'type' => 'text', 'sql' => 'test_sales.kind', 'default' => false],
            'status' => ['label' => 'Status', 'type' => 'status', 'sql' => 'test_sales.status', 'options' => ['paid' => ['Paid', 'good'], 'waiting' => ['Waiting', 'wait']]],
            'amount' => ['label' => 'Amount', 'type' => 'money', 'sql' => 'test_sales.amount'],
        ];
    }

    public function filters(ReportScope $scope): array
    {
        return ['status' => ['label' => 'Status', 'all' => 'All statuses', 'sql' => 'test_sales.status', 'options' => ['paid' => 'Paid', 'waiting' => 'Waiting']]];
    }

    public function quickFilters(): array
    {
        return [['label' => 'Only paid', 'set' => ['status' => 'paid']]];
    }

    public function totals(): array
    {
        return [
            'amount' => ['label' => 'Sold', 'type' => 'money', 'sql' => 'COALESCE(SUM(test_sales.amount), 0)'],
            'sales' => ['label' => 'Sales', 'type' => 'number', 'sql' => 'COUNT(*)'],
        ];
    }

    public function cards(ReportScope $scope): array
    {
        return [['label' => 'Everything', 'value' => (float) $this->query($scope)->sum('amount'), 'type' => 'money', 'main' => true]];
    }

    public function charts(): array
    {
        return [
            ['key' => 'time', 'title' => 'Over time', 'type' => 'line', 'total' => 'amount'],
            ['key' => 'kind', 'title' => 'By kind', 'type' => 'donut', 'total' => 'amount', 'by' => 'test_sales.kind', 'options' => self::KINDS],
            ['key' => 'buyer', 'title' => 'Best buyers', 'type' => 'bar', 'total' => 'amount', 'by' => 'test_sales.buyer'],
        ];
    }
}
