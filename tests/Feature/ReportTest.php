<?php

namespace Iquesters\Report\Tests\Feature;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\Reporting\ReportScope;
use Iquesters\Foundation\Support\AccountLifecycle;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Report\Models\ReportPreference;
use Iquesters\Report\Support\Cells;
use Iquesters\Report\Support\ReportInput;
use Iquesters\Report\Support\ReportRun;
use Iquesters\Report\Tests\Fixtures\SalesReport;
use Iquesters\Report\Tests\TestCase;

class ReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 06:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sale(Organisation $organisation, float $amount, string $at = '2026-12-10 10:00:00', string $buyer = 'Asha Rao', string $status = 'paid', string $kind = 'book'): void
    {
        DB::table('test_sales')->insert(['organisation_id' => $organisation->id, 'buyer' => $buyer, 'kind' => $kind, 'status' => $status, 'amount' => $amount, 'created_at' => $at, 'updated_at' => $at]);
    }

    /** @param array<string, mixed> $query */
    private function reportRun(Organisation $organisation, array $query = [], string $zone = 'Asia/Kolkata'): ReportRun
    {
        $report = new SalesReport;
        $scope = new ReportScope([$organisation->id], null, $zone);
        $request = request()->duplicate($query);

        return new ReportRun($report, $scope, ReportInput::read($request, $report->columns($scope), $report->filters($scope), $zone), $report->columns($scope), $report->filters($scope));
    }

    public function test_only_hosts_open_reports(): void
    {
        $this->getJson('/reports')->assertUnauthorized();
        $club = $this->makeOrganisation();
        $this->actingAs($this->makeUser())->get('/reports')->assertForbidden();
        $this->actingAs($this->memberOf($club))->get('/reports/test-sales')->assertForbidden();
        $this->actingAs($this->memberOf($club, 'admin'))->get('/reports')->assertOk()->assertSee('Test sales');
        $this->actingAs($this->memberOf($club, 'admin'))->get('/reports/nothing')->assertNotFound();
    }

    public function test_an_admin_sees_only_their_organisation(): void
    {
        $mine = $this->makeOrganisation('Mine');
        $other = $this->makeOrganisation('Other');
        $this->sale($mine, 100, buyer: 'Asha Rao');
        $this->sale($other, 7654, buyer: 'Someone Else');

        $this->actingAs($this->memberOf($mine, 'admin'))->get('/reports/test-sales')->assertOk()
            ->assertSee('Asha Rao')->assertSee('₹100')->assertDontSee('Someone Else')->assertDontSee('7,654');
    }

    public function test_choosing_an_organisation_they_only_belong_to_shows_none_of_it(): void
    {
        $mine = $this->makeOrganisation('Mine');
        $other = $this->makeOrganisation('Other');
        $this->sale($mine, 100, buyer: 'Asha Rao');
        $this->sale($other, 999, buyer: 'Someone Else');
        $admin = $this->memberOf($mine, 'admin');
        OrganisationRoles::join($admin, $other, 'member');

        $this->actingAs($admin)->withSession([OrganisationContext::SESSION_KEY => $other->uid])->get('/reports/test-sales')
            ->assertOk()->assertSee('Choose an organisation first')->assertDontSee('Someone Else')->assertDontSee('Asha Rao');
        $this->withSession([OrganisationContext::SESSION_KEY => $other->uid])->get('/reports/test-sales/download')->assertNotFound();
        $this->withSession([OrganisationContext::SESSION_KEY => $mine->uid])->get('/reports/test-sales')->assertSee('Asha Rao');
    }

    public function test_a_super_admin_chooses_an_organisation_first(): void
    {
        $club = $this->makeOrganisation();
        $this->sale($club, 100);
        $this->actingAs($this->makeUser('super-admin'))->get('/reports/test-sales')->assertOk()->assertSee('Choose an organisation first');
        $this->withSession([OrganisationContext::SESSION_KEY => $club->uid])->get('/reports/test-sales')->assertOk()->assertSee('Asha Rao');
    }

    public function test_filters_search_order_and_totals(): void
    {
        $club = $this->makeOrganisation();
        $this->sale($club, 100, buyer: 'Asha Rao');
        $this->sale($club, 250.5, buyer: 'Bimal Das', status: 'waiting');
        $this->sale($club, 50, buyer: '100% Sure');

        $this->assertSame(400.5, $this->reportRun($club)->totals()['amount']['value']);
        $this->assertSame(150.0, $this->reportRun($club, ['f' => ['status' => 'paid']])->totals()['amount']['value']);
        // What the report doesn't offer is ignored, not searched for.
        $this->assertSame(3, $this->reportRun($club, ['f' => ['status' => "x' OR 1=1 --", 'organisation_id' => '9'], 'sort' => 'amount desc; drop table users', 'q' => ['a']])->count());
        $this->assertSame(['Bimal Das'], $this->reportRun($club, ['q' => 'bimal'])->rows()->pluck('col_buyer')->all());
        $this->assertSame(['100% Sure'], $this->reportRun($club, ['q' => '0%'])->rows()->pluck('col_buyer')->all());
        $this->assertSame(['50.00', '100.00', '250.50'], $this->reportRun($club, ['sort' => 'amount', 'dir' => 'asc'])->rows()->pluck('col_amount')->all());
        $this->assertSame(['250.50', '100.00', '50.00'], $this->reportRun($club, ['sort' => 'amount'])->rows()->pluck('col_amount')->all());
    }

    public function test_a_columns_filter_is_there_with_the_column_or_while_it_filters(): void
    {
        $report = new class extends SalesReport
        {
            public function key(): string
            {
                return 'kinds';
            }

            public function filters(ReportScope $scope): array
            {
                return parent::filters($scope) + ['kind' => ['label' => 'Its kind', 'all' => 'All', 'sql' => 'test_sales.kind', 'options' => ['book' => 'Book', 'pen' => 'Pen'], 'column' => 'kind']];
            }
        };
        $this->app->instance('kinds-report', $report);
        $this->app->tag(['kinds-report'], Report::TAG);
        $club = $this->makeOrganisation();
        $this->sale($club, 100);
        $this->sale($club, 7, buyer: 'Bimal Das', kind: 'pen');
        $this->actingAs($this->memberOf($club, 'admin'));
        $field = fn (string $url) => preg_match('/<div class="rp-field"([^>]*)>\s*<label[^>]*for="report-filter-kind"/', $this->get($url)->assertOk()->getContent(), $m) ? trim($m[1]) : 'none';

        $this->assertSame('hidden', $field('/reports/kinds'), 'the column is not shown at first');
        $this->assertSame('', $field('/reports/kinds?f[kind]=pen'), 'a shared address filters: it is seen');
        $this->get('/reports/kinds?f[kind]=pen')->assertSee('Bimal Das')->assertDontSee('Asha Rao');
        $this->putJson('/reports/kinds/columns', ['columns' => ['buyer', 'kind']])->assertOk();
        $this->assertSame('', $field('/reports/kinds'));
    }

    public function test_dates_are_days_where_the_viewer_is(): void
    {
        $club = $this->makeOrganisation();
        $this->sale($club, 1, '2026-11-30 18:29:59'); // 30 Nov, 23:59 in Kolkata
        $this->sale($club, 2, '2026-11-30 18:30:00'); // 1 Dec, 00:00
        $this->sale($club, 4, '2026-12-19 18:29:59'); // 19 Dec, 23:59
        $this->sale($club, 8, '2024-01-01 00:00:00');

        $sold = fn (array $query, string $zone = 'Asia/Kolkata') => $this->reportRun($club, $query, $zone)->totals()['amount']['value'];
        $this->assertSame(6.0, $sold(['range' => 'this_month']));
        $this->assertSame(4.0, $sold(['range' => 'this_month'], 'UTC'));
        $this->assertSame(1.0, $sold(['range' => 'last_month']));
        $this->assertSame(7.0, $sold([]));
        $this->assertSame(15.0, $sold(['range' => 'all']));
        $this->assertSame(2.0, $sold(['from' => '2026-12-01', 'to' => '2026-12-01']));
        $this->assertSame(2.0, $sold(['from' => '2026-12-18', 'to' => '2026-12-01']), 'turned round: from is the earlier');
        $this->assertSame(7.0, $sold(['from' => '2026-02-31', 'to' => 'soon']), 'not a date: the default dates');
    }

    public function test_charts_over_time_by_kind_and_by_buyer(): void
    {
        $club = $this->makeOrganisation();
        $this->sale($club, 10, '2026-11-30 18:30:00', 'Asha Rao', kind: 'ticket'); // 1 Dec in Kolkata
        $this->sale($club, 30, '2026-12-03 10:00:00', 'Bimal Das', kind: 'book');

        [$time, $kind, $buyer] = $this->reportRun($club, ['range' => 'this_month'])->charts();
        $this->assertCount(19, $time['points']);
        $this->assertSame(['label' => '1 Dec', 'value' => 10.0], $time['points'][0]);
        $this->assertSame(0.0, $time['points'][1]['value']);
        $this->assertSame(30.0, $time['points'][2]['value']);
        // Each kind keeps its place (its colour), whatever is filtered.
        $this->assertSame([['label' => 'Book', 'value' => 30.0, 'slot' => 0], ['label' => 'Ticket', 'value' => 10.0, 'slot' => 1]], $kind['points']);
        $this->assertSame(['Bimal Das', 'Asha Rao'], array_column($buyer['points'], 'label'));

        // A year: by month, and the sums stay the same.
        $year = $this->reportRun($club)->charts()[0]['points'];
        $this->assertSame('Dec 2026', end($year)['label']);
        $this->assertSame(40.0, array_sum(array_column($year, 'value')));
    }

    public function test_many_kinds_fold_into_other(): void
    {
        $club = $this->makeOrganisation();
        foreach (array_keys(SalesReport::KINDS) as $i => $kind) {
            $this->sale($club, ($i + 1) * 10, kind: $kind);
        }
        $points = $this->reportRun($club)->charts()[1]['points'];
        $this->assertCount(6, $points);
        $this->assertSame('Other', $points[5]['label']);
        $this->assertSame(280.0, array_sum(array_column($points, 'value')));
    }

    public function test_nothing_to_show(): void
    {
        $club = $this->makeOrganisation();
        $this->actingAs($this->memberOf($club, 'admin'))->get('/reports/test-sales')->assertOk()->assertSee('Nothing to show')->assertDontSee('Over time');
    }

    public function test_pages_and_the_partial(): void
    {
        $club = $this->makeOrganisation();
        foreach (range(1, 30) as $i) {
            $this->sale($club, $i, buyer: "Buyer {$i}.");
        }
        $this->actingAs($this->memberOf($club, 'admin'));
        $this->get('/reports/test-sales?sort=amount&page=2')->assertOk()->assertSee('Buyer 5.')->assertDontSee('Buyer 6.')->assertSee('26–30 of 30');
        $this->get('/reports/test-sales?page=99')->assertOk()->assertSee('26–30 of 30');
        $this->get('/reports/test-sales?partial=1')->assertOk()->assertSee('1–25 of 30')->assertDontSee('<html', false)->assertDontSee('report-filters', false);
    }

    public function test_the_person_chooses_their_columns(): void
    {
        $club = $this->makeOrganisation();
        $this->sale($club, 100);
        $admin = $this->memberOf($club, 'admin');
        $this->actingAs($admin)->putJson('/reports/test-sales/columns', ['columns' => ['amount', 'kind', 'password', 'amount']])->assertOk()->assertJsonPath('columns', ['amount', 'kind']);
        $this->assertSame(['amount', 'kind'], ReportPreference::firstOrFail()->columns);
        $this->assertSame("Amount,Kind\n100.00,book\n", $this->csv('/reports/test-sales/download'));
        $this->assertSame("Date,Buyer,Kind,Status,Amount\n", strtok($this->csv('/reports/test-sales/download?columns=all'), "\n")."\n");

        // Someone else's stay as they were; none chosen: the report's own again.
        $this->actingAs($this->memberOf($club, 'admin'));
        $this->assertStringStartsWith("Date,Buyer,Status,Amount\n", $this->csv('/reports/test-sales/download'));
        $this->actingAs($admin)->putJson('/reports/test-sales/columns', ['columns' => []])->assertOk()->assertJsonPath('columns.0', 'date');
        $this->assertSame(0, ReportPreference::count());
        $this->putJson('/reports/test-sales/columns', [])->assertUnprocessable();
    }

    public function test_the_download_has_the_filtered_rows_and_no_formulas(): void
    {
        $club = $this->makeOrganisation();
        $this->sale($club, 100, buyer: '=HYPERLINK("x")');
        $this->sale($club, 70, buyer: 'Waiting One', status: 'waiting');
        $this->actingAs($this->memberOf($club, 'admin'));

        $csv = $this->csv('/reports/test-sales/download?f[status]=paid');
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Waiting One', $csv);
        $this->assertSame('+91 98000 00001', Cells::safe('+91 98000 00001'));
        $this->assertSame("'+cmd|x", Cells::safe('+cmd|x'));
        $this->assertSame("' =1+1", Cells::safe(' =1+1'));
    }

    public function test_deleting_and_merging_accounts(): void
    {
        $from = $this->makeUser();
        $to = $this->makeUser();
        $keep = fn ($user, string $report, array $columns) => ReportPreference::create(['user_id' => $user->id, 'report' => $report, 'columns' => $columns]);
        $keep($from, 'a', ['old']);
        $keep($from, 'b', ['moved']);
        $keep($to, 'a', ['kept']);

        AccountLifecycle::move($from->id, $to->id);
        $this->assertSame(['a' => ['kept'], 'b' => ['moved']], ReportPreference::where('user_id', $to->id)->orderBy('report')->get()->mapWithKeys(fn ($p) => [$p->report => $p->columns])->all());
        $this->assertSame(0, ReportPreference::where('user_id', $from->id)->count());
        AccountLifecycle::erase($to->id);
        $this->assertSame(0, ReportPreference::count());
    }

    public function test_a_report_can_be_hidden_from_someone(): void
    {
        $hidden = new class extends SalesReport
        {
            public function key(): string
            {
                return 'hidden';
            }

            public function visibleTo(?Authenticatable $user): bool
            {
                return false;
            }
        };
        $this->app->instance('hidden-report', $hidden);
        $this->app->tag(['hidden-report'], Report::TAG);
        $this->actingAs($this->memberOf($this->makeOrganisation(), 'admin'))->get('/reports/hidden')->assertNotFound();
    }

    private function csv(string $url): string
    {
        $response = $this->get($url)->assertOk()->assertDownload();

        return str_replace("\xEF\xBB\xBF", '', $response->streamedContent());
    }
}
