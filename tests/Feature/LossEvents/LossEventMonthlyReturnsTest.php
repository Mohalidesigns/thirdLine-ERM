<?php

namespace Tests\Feature\LossEvents;

use App\Models\BusinessUnit;
use App\Models\KriDepartmentContact;
use App\Models\LossEventReturn;
use App\Models\User;
use App\Presenters\NavPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

class LossEventMonthlyReturnsTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    private BusinessUnit $unit;

    private User $champion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDomainFixtures();

        foreach ([
            'loss_event.view', 'loss_event.create', 'loss_event.edit',
            'loss_event.approve', 'loss_event.submit_return', 'loss_event.send_reminder',
            'kri.view', 'kri.submit_return', 'rcsa.view', 'rcsa.submit', 'rcsa_cycle.view',
            'rcsa_assessment.view', 'rcsa_assessment.complete', 'rcsa_assessment.submit',
        ] as $permission) {
            Permission::findOrCreate($permission);
            $this->actor->givePermissionTo($permission);
        }

        Role::findOrCreate('risk-champion');

        $this->unit = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'code' => 'OPS',
            'name' => 'Operations Department',
            'is_active' => true,
        ]);

        $this->champion = User::factory()->create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'is_active' => true,
        ]);
        $this->champion->assignRole('risk-champion');

        KriDepartmentContact::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'user_id' => $this->champion->id,
            'role' => 'risk_champion',
            'assigned_by' => $this->actor->id,
        ]);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    #[Test]
    public function risk_champion_nav_includes_rcsa_and_loss_events(): void
    {
        $presenter = new NavPresenter;
        $nav = $presenter->for($this->champion);

        $keys = array_column($nav['sections'], 'key');
        $this->assertContains('rcsa', $keys);
        $this->assertContains('loss_events', $keys);
        $this->assertContains('kri_monitoring', $keys);
        $this->assertContains('workflows', $keys);

        // Does NOT see admin or Command Center tabs
        $this->assertEmpty($nav['primary']);
        $this->assertNull($nav['admin']);
    }

    #[Test]
    public function monthly_returns_page_renders_with_departments(): void
    {
        $response = $this->actingAs($this->champion)->get(route('risk.loss-events.returns.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('LossEvents/Returns')
                ->has('returns')
                ->has('periods')
                ->has('stats')
                ->where('stats.total_departments', 1)
                ->where('stats.pending', 1)
            );
    }

    #[Test]
    public function champion_can_submit_nil_loss_return_with_comment(): void
    {
        $periodCode = now()->format('Y-m');

        // Initial check creates pending return
        $this->actingAs($this->champion)->get(route('risk.loss-events.returns.index'));

        $return = LossEventReturn::where('business_unit_id', $this->unit->id)
            ->where('period_code', $periodCode)
            ->firstOrFail();

        $this->assertSame('pending', $return->status);

        // Submit nil return
        $response = $this->actingAs($this->champion)->post(route('risk.loss-events.returns.submit', $return), [
            'has_loss' => false,
            'comment' => 'no loss was recorded',
        ]);

        $response->assertRedirect();
        $return->refresh();

        $this->assertSame('submitted', $return->status);
        $this->assertFalse($return->has_loss);
        $this->assertSame('no loss was recorded', $return->comment);
        $this->assertSame($this->champion->id, $return->submitted_by);
        $this->assertNotNull($return->submitted_at);
    }

    #[Test]
    public function logging_a_loss_event_automatically_updates_monthly_return(): void
    {
        $periodCode = now()->format('Y-m');

        $return = LossEventReturn::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'period_code' => $periodCode,
            'status' => 'pending',
            'has_loss' => false,
            'loss_events_count' => 0,
        ]);

        TenantContext::set($this->organization->id);

        $response = $this->actingAs($this->actor)->post(route('risk.loss-events.store'), [
            'event_title' => 'ATM Hardware Dispense Discrepancy',
            'event_description' => 'Discrepancy observed at branch ATM.',
            'date_of_loss' => now()->toDateString(),
            'date_discovered' => now()->toDateString(),
            'business_unit_id' => $this->unit->id,
            'basel_event_type' => 'clients_products',
            'event_type' => 'actual_loss',
            'severity' => 'minor',
            'gross_loss_amount' => 50000,
            'currency' => 'NGN',
            'reported_by' => $this->actor->id,
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $return->refresh();

        $this->assertSame('submitted', $return->status);
        $this->assertTrue($return->has_loss);
        $this->assertSame(1, $return->loss_events_count);
    }

    #[Test]
    public function orm_can_send_reminders_to_pending_departments(): void
    {
        $periodCode = now()->format('Y-m');

        // Ensure pending return
        $this->actingAs($this->champion)->get(route('risk.loss-events.returns.index'));

        // Admin sends reminders
        $response = $this->actingAs($this->actor)->post(route('risk.loss-events.returns.remind'), [
            'period_code' => $periodCode,
        ]);

        $response->assertRedirect();

        $return = LossEventReturn::where('business_unit_id', $this->unit->id)
            ->where('period_code', $periodCode)
            ->firstOrFail();

        $this->assertNotNull($return->reminded_at);
    }

    #[Test]
    public function an_auto_submitted_return_is_attributed_to_the_loss_reporter_not_the_signed_in_user(): void
    {
        $return = LossEventReturn::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'period_code' => now()->format('Y-m'),
            'status' => 'pending',
            'has_loss' => false,
            'loss_events_count' => 0,
        ]);

        TenantContext::set($this->organization->id);

        // The ORM officer records it; the champion is named as the reporter.
        $this->actingAs($this->actor)->post(route('risk.loss-events.store'), [
            'event_title' => 'Teller cash shortage',
            'event_description' => 'Shortage found at end-of-day balancing.',
            'date_of_loss' => now()->toDateString(),
            'date_discovered' => now()->toDateString(),
            'business_unit_id' => $this->unit->id,
            'basel_event_type' => 'clients_products',
            'event_type' => 'actual_loss',
            'severity' => 'minor',
            'gross_loss_amount' => 20000,
            'currency' => 'NGN',
            'reported_by' => $this->champion->id,
        ])->assertSessionHasNoErrors();

        // It read a non-existent `reporter_id` and fell back to the signed-in user.
        $this->assertSame($this->champion->id, (int) $return->fresh()->submitted_by);
    }

    #[Test]
    public function a_reminder_for_a_unit_with_no_contact_goes_to_the_unit_head_not_every_champion(): void
    {
        $head = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true]);
        $otherChampion = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true]);
        $otherChampion->assignRole('risk-champion');

        $headless = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'code' => 'TRS',
            'name' => 'Treasury',
            'is_active' => true,
            'head_id' => $head->id,
        ]);

        $periodCode = now()->format('Y-m');
        LossEventReturn::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $headless->id,
            'period_code' => $periodCode,
            'status' => 'pending',
            'has_loss' => false,
            'loss_events_count' => 0,
        ]);

        $result = app(\App\Services\LossEvents\LossEventReturnService::class)
            ->sendReminders($this->organization->id, $periodCode, $headless->id);

        // It read a non-existent `manager_id`, skipped the head, and reminded both
        // champions in the tenant instead.
        $this->assertSame(1, $result['recipients_count']);
        $this->assertSame(
            [$head->id],
            DB::table('notifications_log')
                ->where('type', 'loss_event_return_reminder')
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all()
        );
    }

    #[Test]
    public function a_reminder_falls_through_to_champions_when_the_unit_head_is_inactive(): void
    {
        $head = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => false]);
        $unit = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'code' => 'TRX',
            'name' => 'Trade',
            'is_active' => true,
            'head_id' => $head->id,
        ]);
        $periodCode = now()->format('Y-m');
        LossEventReturn::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $unit->id,
            'period_code' => $periodCode,
            'status' => 'pending',
            'has_loss' => false,
            'loss_events_count' => 0,
        ]);

        app(\App\Services\LossEvents\LossEventReturnService::class)
            ->sendReminders($this->organization->id, $periodCode, $unit->id);

        $this->assertSame(
            [$this->champion->id],
            DB::table('notifications_log')
                ->where('type', 'loss_event_return_reminder')
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all()
        );
    }

    #[Test]
    public function a_return_opened_after_a_loss_was_logged_names_the_reporter(): void
    {
        $this->makeLossEvent([
            'business_unit_id' => $this->unit->id,
            'date_of_loss' => now()->startOfMonth()->toDateString(),
            'reported_by' => $this->champion->id,
        ]);

        $returns = app(\App\Services\LossEvents\LossEventReturnService::class)
            ->ensureReturnsForPeriod($this->organization->id, now()->format('Y-m'));

        $this->assertSame(
            $this->champion->id,
            (int) $returns->firstWhere('business_unit_id', $this->unit->id)->submitted_by
        );
    }
}
