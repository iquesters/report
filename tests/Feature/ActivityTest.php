<?php

namespace Iquesters\Report\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Models\Activity;
use Iquesters\Organisation\Models\Organisation;
use Iquesters\Organisation\Support\OrganisationRoles;
use Iquesters\Report\Tests\TestCase;

/** Who downloaded which report (foundation's activity log), never what they searched for. */
class ActivityTest extends TestCase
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

    private function sale(Organisation $organisation, string $buyer, string $status = 'paid'): void
    {
        DB::table('test_sales')->insert(['organisation_id' => $organisation->id, 'buyer' => $buyer, 'kind' => 'book', 'status' => $status, 'amount' => 100, 'created_at' => '2026-12-10 10:00:00', 'updated_at' => '2026-12-10 10:00:00']);
    }

    private function details(Activity $entry): array
    {
        return array_diff_key($entry->metaValues(), array_flip(ActivityLog::DEVICE_KEYS));
    }

    public function test_a_download_is_one_entry_of_the_organisation(): void
    {
        Log::spy();
        $club = $this->makeOrganisation();
        $this->sale($club, 'Asha Rao');
        $this->sale($club, 'Asha Das', 'waiting');
        $this->sale($club, 'Bimal Das');
        $admin = $this->memberOf($club, 'admin');
        $this->actingAs($admin);

        $this->get('/reports/test-sales?q=Asha')->assertOk(); // looking is not downloading
        $this->assertSame(0, Activity::query()->count());
        $csv = $this->get('/reports/test-sales/download?q=Asha&f[status]=paid&from=2026-12-01&to=2026-12-19')->assertOk()->streamedContent();
        $this->assertSame(2, substr_count($csv, "\n"), 'the header and the row counted');

        $entry = Activity::query()->sole();
        $this->assertSame(['report.downloaded', $admin->id, $club->id], [$entry->action, (int) $entry->user_id, (int) $entry->organisation_id]);
        $this->assertEquals(['report' => 'test-sales', 'rows' => '1', 'range' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-19', 'filters' => 'status', 'searched' => 'Yes', 'organisations' => '1'], $this->details($entry));
        $this->assertStringNotContainsStringIgnoringCase('asha', json_encode([DB::table('activities')->get(), DB::table('activity_metas')->get()]));
        Log::shouldHaveReceived('info')->withArgs(fn ($line, $context = []) => str_contains($line, 'Report downloaded') && ! str_contains(json_encode($context), 'Asha'))->once();
    }

    public function test_over_several_organisations_the_entry_is_of_none_of_them(): void
    {
        $club = $this->makeOrganisation();
        $other = $this->makeOrganisation('Other');
        $admin = $this->memberOf($club, 'admin');
        OrganisationRoles::join($admin, $other, 'org-admin');
        $this->actingAs($admin)->get('/reports/test-sales/download?range=all')->assertOk();

        $entry = Activity::query()->sole();
        $this->assertNull($entry->organisation_id);
        $this->assertEquals(['report' => 'test-sales', 'rows' => '0', 'range' => 'all', 'organisations' => '2'], $this->details($entry));
    }
}
