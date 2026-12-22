<?php

namespace Iquesters\Report\Tests\Feature;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Iquesters\Foundation\Models\Activity;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\Support\AccountLifecycle;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationContext;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Report\Models\ReportPreference;
use Iquesters\Report\Tests\Fixtures\SalesReport;
use Iquesters\Report\Tests\TestCase;

/** Whose rows a page and a download hold, who gets neither, and what a wrong address does. */
class AccessTest extends TestCase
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

    private function sale(Organisation $organisation, string $buyer, float $amount = 100): void
    {
        DB::table('test_sales')->insert(['organisation_id' => $organisation->id, 'buyer' => $buyer, 'kind' => 'book', 'status' => 'paid', 'amount' => $amount, 'created_at' => '2026-12-10 10:00:00', 'updated_at' => '2026-12-10 10:00:00']);
    }

    private function csv(string $query = ''): string
    {
        return $this->get('/reports/test-sales/download'.$query)->assertOk()->streamedContent();
    }

    public function test_a_member_and_a_visitor_can_neither_download_nor_choose_columns(): void
    {
        $this->getJson('/reports/test-sales/download')->assertUnauthorized();
        $this->putJson('/reports/test-sales/columns', ['columns' => ['amount']])->assertUnauthorized();

        $this->actingAs($this->memberOf($this->makeOrganisation()));
        $this->get('/reports/test-sales/download')->assertForbidden();
        $this->putJson('/reports/test-sales/columns', ['columns' => ['amount']])->assertForbidden();
        $this->assertSame([0, 0], [Activity::query()->count(), ReportPreference::query()->count()]);
    }

    public function test_a_download_holds_only_the_organisations_they_administer(): void
    {
        $one = $this->makeOrganisation('One');
        $two = $this->makeOrganisation('Two');
        $third = $this->makeOrganisation('Third');
        $this->sale($one, 'Asha Rao');
        $this->sale($two, 'Bimal Das');
        $this->sale($third, 'Someone Else');
        $admin = $this->memberOf($one, 'admin');
        OrganisationRoles::join($admin, $two, 'org-admin');
        OrganisationRoles::join($admin, $third, 'member');
        $this->actingAs($admin);

        // None chosen: both of theirs, never the one they only belong to, whatever the address asks.
        $csv = $this->csv('?columns=all&f[organisation_id]='.$third->id.'&organisation_id='.$third->id);
        $this->assertStringContainsString('Asha Rao', $csv);
        $this->assertStringContainsString('Bimal Das', $csv);
        $this->assertStringNotContainsString('Someone Else', $csv);

        $this->withSession([OrganisationContext::SESSION_KEY => $two->uid]);
        $csv = $this->csv();
        $this->assertStringContainsString('Bimal Das', $csv);
        $this->assertStringNotContainsString('Asha Rao', $csv);
    }

    public function test_a_super_admin_without_an_organisation_downloads_nothing(): void
    {
        $this->sale($this->makeOrganisation(), 'Asha Rao');
        $this->actingAs($this->makeUser('super-admin'))->get('/reports/test-sales/download')->assertNotFound();
        $this->assertSame(0, Activity::query()->count());
    }

    public function test_a_hidden_report_is_not_listed_downloaded_or_set_up(): void
    {
        $hidden = new class extends SalesReport
        {
            public function key(): string
            {
                return 'hidden';
            }

            public function title(): string
            {
                return 'Secret numbers';
            }

            public function visibleTo(?Authenticatable $user): bool
            {
                return false;
            }
        };
        $this->app->instance('hidden-report', $hidden);
        $this->app->tag(['hidden-report'], Report::TAG);

        $this->actingAs($this->memberOf($this->makeOrganisation(), 'admin'));
        $this->get('/reports')->assertOk()->assertSee('Test sales')->assertDontSee('Secret numbers');
        $this->get('/reports/hidden/download')->assertNotFound();
        $this->putJson('/reports/hidden/columns', ['columns' => ['amount']])->assertNotFound();
    }

    public function test_a_download_has_every_row_in_the_order_asked_not_one_page(): void
    {
        $club = $this->makeOrganisation();
        foreach (range(1, 30) as $i) {
            $this->sale($club, "Buyer {$i}.", $i);
        }
        $this->actingAs($this->memberOf($club, 'admin'));

        $rows = explode("\n", trim($this->csv('?sort=amount&dir=asc&page=2')));
        $this->assertCount(31, $rows, 'the names of the columns and 30 rows');
        $this->assertStringContainsString('Buyer 1.', $rows[1]);
        $this->assertStringContainsString('Buyer 30.', $rows[30]);
    }

    public function test_a_wrong_address_still_shows_the_report(): void
    {
        $club = $this->makeOrganisation();
        $this->sale($club, 'Asha Rao');
        $this->actingAs($this->memberOf($club, 'admin'));

        foreach (['?page=-3', '?page[]=2&q[]=x&sort[]=amount&range[]=all&from[]=1', '?f=paid', '?f[status][]=paid', '?range=never&dir=sideways', '?from=0000-00-00&to=2026-13-45'] as $query) {
            $this->get('/reports/test-sales'.$query)->assertOk()->assertSee('Asha Rao');
        }
        $this->assertStringContainsString('Asha Rao', $this->csv('?columns[]=all&f=paid'));
    }

    public function test_wrong_columns_are_refused_or_left_out(): void
    {
        $this->actingAs($this->memberOf($this->makeOrganisation(), 'admin'));
        foreach ([['columns' => 'amount'], ['columns' => [['amount']]], ['columns' => array_fill(0, 101, 'amount')]] as $wrong) {
            $this->putJson('/reports/test-sales/columns', $wrong)->assertUnprocessable();
        }
        // Only columns the report doesn't have: its own again.
        $this->putJson('/reports/test-sales/columns', ['columns' => ['password', 'test_sales.buyer']])->assertOk();
        $this->assertSame(0, ReportPreference::query()->count());
    }

    public function test_deleting_an_account_leaves_the_choices_of_others(): void
    {
        $gone = $this->makeUser();
        $stays = $this->makeUser();
        foreach ([$gone, $stays] as $user) {
            ReportPreference::create(['user_id' => $user->id, 'report' => 'test-sales', 'columns' => ['amount', 'kind']]);
        }

        AccountLifecycle::erase($gone->id);

        $this->assertSame([$stays->id], ReportPreference::query()->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(2, DB::table('report_preference_columns')->count(), 'the rows of the chosen columns went too');
    }
}
