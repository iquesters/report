<?php

namespace Iquesters\Report\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\Reporting\ReportScope;
use Iquesters\Foundation\Support\LocalTime;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\Report\Support\Cells;
use Iquesters\Report\Support\ColumnChoice;
use Iquesters\Report\Support\ReportInput;
use Iquesters\Report\Support\ReportRun;
use Iquesters\Report\Support\Reports;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One page for every report a module offers (foundation Reporting\Report). */
class ReportController extends Controller
{
    use Loggable;

    public function __construct(private readonly Reports $reports) {}

    public function index(): View
    {
        return view('report::index');
    }

    /** The page; with ?partial=1 only its results, which the page's script puts in place. */
    public function show(Request $request, string $key): View
    {
        $report = $this->report($request, $key);
        $scope = ReportScope::for($request->user());
        $reports = $this->reports->for($request->user());
        if ($scope->isEmpty()) {
            return view('report::choose-organisation', compact('report', 'reports'));
        }

        $columns = $report->columns($scope);
        $filters = $report->filters($scope);
        $input = ReportInput::read($request, $columns, $filters, $scope->timezone);
        $run = new ReportRun($report, $scope, $input, $columns, $filters);
        $data = [
            'report' => $report,
            'scope' => $scope,
            'input' => $input,
            'run' => $run,
            'columns' => $columns,
            'filters' => $filters,
            'shown' => ColumnChoice::for($report, $columns, (int) $request->user()->getAuthIdentifier()),
            'rangeLabel' => $this->rangeLabel($input),
        ];

        return $request->boolean('partial')
            ? view('report::partials.results', $data)
            : view('report::show', $data + ['reports' => $reports, 'cards' => array_slice($report->cards($scope), 0, 3)]);
    }

    /** The filtered rows as a CSV file: the columns shown, or with ?columns=all every one. */
    public function download(Request $request, string $key): StreamedResponse
    {
        $report = $this->report($request, $key);
        $scope = ReportScope::for($request->user());
        abort_if($scope->isEmpty(), 404);
        $columns = $report->columns($scope);
        $filters = $report->filters($scope);
        $input = ReportInput::read($request, $columns, $filters, $scope->timezone);
        $keys = $request->query('columns') === 'all'
            ? array_keys($columns)
            : ColumnChoice::for($report, $columns, (int) $request->user()->getAuthIdentifier());
        $run = new ReportRun($report, $scope, $input, $columns, $filters);
        $this->recordDownload($report, $scope, $input, $run->count());

        return response()->streamDownload(function () use ($run, $keys, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel opens it as UTF-8
            fputcsv($out, array_map(fn (string $k) => $columns[$k]['label'], $keys), ',', '"', '');
            foreach ($run->everyRow($keys) as $row) {
                fputcsv($out, array_map(fn (string $k) => Cells::csv($row->{'col_'.$k}, $columns[$k]), $keys), ',', '"', '');
            }
            fclose($out);
        }, Str::slug($report->title()).'-'.LocalTime::format(now(), 'Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The columns the person wants to see, in their order; none: the report's own again. */
    public function columns(Request $request, string $key): JsonResponse
    {
        $report = $this->report($request, $key);
        $data = $request->validate(['columns' => ['present', 'array', 'max:100'], 'columns.*' => ['string', 'max:64']]);
        $shown = ColumnChoice::save($report, $report->columns(ReportScope::for($request->user())), (int) $request->user()->getAuthIdentifier(), $data['columns']);

        return response()->json(['success' => true, 'columns' => $shown]);
    }

    /**
     * Who downloaded what, in the activity log: before the file starts, so that a download
     * stopped halfway is known too. Never the search text (it can be someone's name) nor what
     * a filter was set to, only which filters.
     */
    private function recordDownload(Report $report, ReportScope $scope, ReportInput $input, int $rows): void
    {
        $details = [
            'report' => $report->key(),
            'rows' => $rows,
            'range' => $input->range,
            'from' => $input->from?->format('Y-m-d'),
            'to' => $input->to?->format('Y-m-d'),
            'filters' => array_keys($input->filters) ?: null,
            'searched' => $input->search !== '' ? true : null,
            'organisations' => count($scope->organisationIds),
        ];
        // Several organisations at once: the entry is of none of them.
        $organisationId = count($scope->organisationIds) === 1 ? $scope->organisationIds[0] : null;
        ActivityLog::record('report.downloaded', null, $details, $organisationId);
        static::logInfo('Report downloaded', array_filter($details, fn ($value) => $value !== null) + ['organisation_id' => $organisationId, 'by' => auth()->id()]);
    }

    private function report(Request $request, string $key): Report
    {
        return $this->reports->find($key, $request->user()) ?? abort(404);
    }

    private function rangeLabel(ReportInput $input): string
    {
        $day = fn ($date) => $date->format(LocalTime::style('date'));

        return match (true) {
            $input->from && $input->to => $day($input->from).' – '.$day($input->to),
            (bool) $input->from => 'From '.$day($input->from),
            (bool) $input->to => 'Until '.$day($input->to),
            default => 'All time',
        };
    }
}
