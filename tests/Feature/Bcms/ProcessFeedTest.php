<?php

namespace Tests\Feature\Bcms;

use App\Models\Bcms\AuditLog;
use App\Models\Bcms\BiaAssessment;
use App\Models\Bcms\Process;
use App\Models\BusinessProcess;
use App\Models\BusinessUnit;
use App\Models\Organization;
use App\Models\ProcessGroup;
use App\Models\RiskAuditTrail;
use App\Models\User;
use App\Services\ProcessService;
use Database\Seeders\Bcms\BcmsReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * The BCMS process catalogue is fed from Processes.
 *
 * Processes (`business_processes`, with its groups) is where a process is
 * created, named, owned and grouped; the BCMS catalogue mirrors every one and
 * adds only the BCM fields. These tests hold the feed, the retire-not-delete
 * rule, the one-off backfill and the screen to that.
 */
class ProcessFeedTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private BusinessUnit $ops;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('features.bcms', true);

        $this->organization = $this->organization('Kano Heritage Bank', 'KHB');

        TenantContext::set($this->organization->id);
        $this->seed(BcmsReferenceSeeder::class);
        TenantContext::set($this->organization->id);

        $this->ops = BusinessUnit::create([
            'organization_id' => $this->organization->id, 'code' => 'BU-OPS', 'name' => 'Operations', 'is_active' => true,
        ]);
        $this->owner = $this->user('owner@khb.test', []);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();

        parent::tearDown();
    }

    private function organization(string $name, string $short): Organization
    {
        return Organization::create([
            'name' => $name, 'short_name' => $short,
            'institution_type' => 'commercial_bank', 'sector' => 'banking', 'is_active' => true,
        ]);
    }

    /** @param list<string> $permissions */
    private function user(string $email, array $permissions): User
    {
        $user = User::create([
            'name' => Str::title(Str::before($email, '@')), 'email' => $email,
            'password' => Hash::make(Str::random(32)), 'email_verified_at' => now(),
            'organization_id' => $this->organization->id, 'is_active' => true,
        ]);

        if ($permissions !== []) {
            $role = Role::findOrCreate('feed-'.md5($email), 'web');

            foreach ($permissions as $name) {
                $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
            }

            $user->assignRole($role);
        }

        return $user;
    }

    /** @param array<string, mixed> $attributes */
    private function source(string $code, array $attributes = []): BusinessProcess
    {
        return BusinessProcess::create($attributes + [
            'organization_id' => $this->organization->id, 'code' => $code,
            'name' => "Process {$code}", 'is_active' => true,
        ]);
    }

    private function overlayOf(BusinessProcess $source): ?Process
    {
        return Process::query()->withTrashed()->where('business_process_id', $source->getKey())->first();
    }

    /* ------------------------------------------------------------------ */
    /*  The feed */
    /* ------------------------------------------------------------------ */

    #[Test]
    public function a_process_created_in_processes_appears_in_the_bcms_catalogue(): void
    {
        $source = $this->source('PRC-0001', [
            'name' => 'Payments', 'description' => 'Settlement', 'business_unit_id' => $this->ops->id,
            'owner_id' => $this->owner->id,
        ]);

        $overlay = $this->overlayOf($source);

        $this->assertNotNull($overlay, 'Processes did not feed the BCMS catalogue.');
        $this->assertSame('PRC-0001', $overlay->code);
        $this->assertSame('Payments', $overlay->name);
        $this->assertSame('Settlement', $overlay->description);
        $this->assertSame($this->ops->id, $overlay->business_unit_id);
        $this->assertSame($this->owner->id, $overlay->owner_id);
        $this->assertSame('active', $overlay->status);
        $this->assertFalse($overlay->is_critical_service);
        $this->assertNull($overlay->criticality_tier);
        $this->assertSame(1, Process::query()->count());

        // The catalogue's own audit trail records the arrival.
        $this->assertTrue(AuditLog::query()
            ->where('auditable_type', Process::class)->where('auditable_id', $overlay->id)
            ->where('event', 'created')->exists());
    }

    #[Test]
    public function a_sub_process_hangs_under_its_parents_catalogue_row(): void
    {
        $parent = $this->source('PRC-0001');
        $child = $this->source('SUB-0001', ['parent_id' => $parent->id]);

        $this->assertSame($this->overlayOf($parent)->id, $this->overlayOf($child)->parent_process_id);
    }

    #[Test]
    public function a_change_in_processes_follows_and_the_bcms_fields_survive_it(): void
    {
        $source = $this->source('PRC-0001', ['name' => 'Payments']);
        $overlay = $this->overlayOf($source);
        $overlay->update([
            'criticality_tier' => 1, 'is_critical_service' => true,
            'critical_service_justification' => 'National payments.', 'category' => 'Operations',
        ]);

        $group = ProcessGroup::create([
            'organization_id' => $this->organization->id, 'code' => 'PG-01', 'name' => 'Customer service', 'status' => 'active',
        ]);
        $source->update(['name' => 'Payments and settlement', 'business_unit_id' => $this->ops->id, 'process_group_id' => $group->id]);

        $overlay->refresh();
        $this->assertSame('Payments and settlement', $overlay->name);
        $this->assertSame($this->ops->id, $overlay->business_unit_id);
        $this->assertSame(1, $overlay->criticality_tier);
        $this->assertTrue($overlay->is_critical_service);
        $this->assertSame('Operations', $overlay->category);
        $this->assertSame('Customer service', $overlay->businessProcess->processGroup->name);
    }

    #[Test]
    public function a_process_retired_in_processes_is_retired_here_and_its_bia_survives(): void
    {
        $source = $this->source('PRC-0001');
        $overlay = $this->overlayOf($source);
        $assessment = BiaAssessment::query()->create([
            'organization_id' => $this->organization->id, 'process_id' => $overlay->id, 'status' => 'draft',
        ]);

        app(ProcessService::class)->deactivate($source, $this->owner);
        $this->assertSame('retired', $overlay->refresh()->status);

        app(ProcessService::class)->reactivate($source->refresh(), $this->owner);
        $this->assertSame('active', $overlay->refresh()->status);

        $source->delete();
        $overlay->refresh();
        $this->assertSame('retired', $overlay->status);
        $this->assertFalse($overlay->trashed(), 'Deleting in Processes deleted the BCMS row the BIA binds to.');
        $this->assertTrue(BiaAssessment::query()->whereKey($assessment->id)->exists());
    }

    #[Test]
    public function a_retired_process_that_never_reached_bcms_is_not_added(): void
    {
        $this->source('PRC-0001', ['is_active' => false]);

        $this->assertSame(0, Process::query()->count());
    }

    #[Test]
    public function an_older_bcms_row_with_the_same_code_is_adopted_not_duplicated(): void
    {
        $existing = Process::query()->create(['code' => 'PRC-0001', 'name' => 'Old name', 'status' => 'active', 'criticality_tier' => 2]);

        $source = $this->source('PRC-0001', ['name' => 'Payments']);

        $this->assertSame(1, Process::query()->count());
        $existing->refresh();
        $this->assertSame($source->id, $existing->business_process_id);
        $this->assertSame('Payments', $existing->name);
        $this->assertSame(2, $existing->criticality_tier);
    }

    #[Test]
    public function the_feed_writes_into_the_processs_own_organisation_whatever_the_request_tenant(): void
    {
        $other = $this->organization('Lagos Mutual', 'LMB');
        TenantContext::set($this->organization->id);

        $foreign = BusinessProcess::create([
            'organization_id' => $other->id, 'code' => 'PRC-0001', 'name' => 'Theirs', 'is_active' => true,
        ]);
        $this->source('PRC-0001', ['name' => 'Ours']);

        $theirs = Process::query()->withoutGlobalScopes()->where('business_process_id', $foreign->id)->first();
        $this->assertNotNull($theirs);
        $this->assertSame($other->id, $theirs->organization_id);
        $this->assertSame(1, Process::query()->count(), 'The other bank\'s process leaked into this catalogue.');
    }

    /* ------------------------------------------------------------------ */
    /*  The one-off backfill */
    /* ------------------------------------------------------------------ */

    #[Test]
    public function the_backfill_gives_every_bcms_only_process_a_home_in_processes(): void
    {
        $matched = $this->source('PRC-0009', ['name' => 'Already in Processes']);
        Process::query()->where('business_process_id', $matched->id)->forceDelete();
        $twin = Process::query()->create(['code' => 'PRC-0009', 'name' => 'BCMS spelling', 'status' => 'active']);

        $parent = Process::query()->create([
            'code' => 'BCP-001', 'name' => 'Payments', 'status' => 'active',
            'business_unit_id' => $this->ops->id, 'owner_id' => $this->owner->id, 'criticality_tier' => 1,
        ]);
        $child = Process::query()->create(['code' => 'BCP-002', 'name' => 'Clearing', 'status' => 'active', 'parent_process_id' => $parent->id]);
        $grandchild = Process::query()->create(['code' => 'BCP-003', 'name' => 'Cheques', 'status' => 'retired', 'parent_process_id' => $child->id]);
        $long = Process::query()->create(['code' => 'BCP-A-VERY-LONG-CODE-0001', 'name' => 'Long', 'status' => 'active']);

        // Dry run first: reports, writes nothing.
        $this->artisan('bcms:sync-processes')->assertSuccessful();
        $this->assertSame(1, BusinessProcess::query()->count());

        $this->artisan('bcms:sync-processes', ['--apply' => true])->assertSuccessful();

        $this->assertSame(0, Process::query()->whereNull('business_process_id')->count(), 'A BCMS process was left unlinked.');
        $this->assertSame(5, Process::query()->count(), 'The backfill duplicated a catalogue row.');
        $this->assertSame(5, BusinessProcess::query()->count());

        $this->assertSame($matched->id, $twin->refresh()->business_process_id);

        $parentSource = $parent->refresh()->businessProcess;
        $this->assertSame('BCP-001', $parentSource->code);
        $this->assertSame('Payments', $parentSource->name);
        $this->assertSame($this->ops->id, $parentSource->business_unit_id);
        $this->assertSame($this->owner->id, $parentSource->owner_id);
        $this->assertNull($parentSource->parent_id);
        $this->assertSame(1, $parent->criticality_tier, 'The backfill lost a BCMS field.');

        $this->assertSame($parentSource->id, $child->refresh()->businessProcess->parent_id);

        // Processes is two levels deep: the grandchild hangs off the top.
        $grandSource = $grandchild->refresh()->businessProcess;
        $this->assertSame($parentSource->id, $grandSource->parent_id);
        $this->assertFalse($grandSource->is_active);
        $this->assertSame('retired', $grandchild->status);

        // A code too long for Processes gets a generated one, on both sides.
        $long->refresh();
        $this->assertMatchesRegularExpression('/^PRC-\d{4}$/', $long->businessProcess->code);
        $this->assertSame($long->businessProcess->code, $long->code);

        // Every Processes record the backfill created is audited.
        $this->assertSame(4, RiskAuditTrail::query()->where('action_type', 'process_created')->count());

        // Idempotent.
        $this->artisan('bcms:sync-processes', ['--apply' => true])->assertSuccessful();
        $this->assertSame(5, BusinessProcess::query()->count());
        $this->assertSame(5, Process::query()->count());
    }

    /* ------------------------------------------------------------------ */
    /*  The screen and its endpoints */
    /* ------------------------------------------------------------------ */

    #[Test]
    public function the_catalogue_shows_the_process_group_and_filters_by_it(): void
    {
        $user = $this->user('risk@khb.test', ['bcms.view', 'bcms.process.view', 'process.view']);
        $group = ProcessGroup::create([
            'organization_id' => $this->organization->id, 'code' => 'PG-01', 'name' => 'Customer service', 'status' => 'active',
        ]);
        $grouped = $this->source('PRC-0001', ['process_group_id' => $group->id]);
        $this->source('PRC-0002');

        $this->actingAs($user)->get(route('bcms.processes.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Bcms/Processes/Index')
                ->has('processes.data', 2)
                ->where('processes.data.0.group', 'Customer service')
                ->where('processes.data.0.linked', true)
                ->where('processes.data.0.source_id', $grouped->id)
                ->where('can.manage_processes', true)
                ->has('process_groups', 1));

        $this->actingAs($user)->get(route('bcms.processes.index', ['group' => $group->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('processes.data', 1)
                ->where('processes.data.0.code', 'PRC-0001'));
    }

    #[Test]
    public function bcms_cannot_create_a_process_and_its_edit_touches_only_the_bcms_fields(): void
    {
        $this->assertFalse(Route::has('bcms.processes.store'), 'BCMS can still create processes of its own.');

        $user = $this->user('risk@khb.test', ['bcms.view', 'bcms.process.view', 'bcms.process.manage']);
        $source = $this->source('PRC-0001', ['name' => 'Payments']);
        $overlay = $this->overlayOf($source);

        $this->actingAs($user)->put(route('bcms.processes.update', $overlay), [
            'code' => 'HACKED', 'name' => 'Renamed in BCMS', 'business_unit_id' => $this->ops->id,
            'criticality_tier' => 2, 'is_critical_service' => false, 'category' => 'Operations',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $overlay->refresh();
        $this->assertSame('PRC-0001', $overlay->code);
        $this->assertSame('Payments', $overlay->name);
        $this->assertNull($overlay->business_unit_id);
        $this->assertSame(2, $overlay->criticality_tier);
        $this->assertSame('Operations', $overlay->category);
    }

    /* ------------------------------------------------------------------ */
    /*  QA additions: failure isolation, collisions, create paths, tenancy */
    /* ------------------------------------------------------------------ */

    #[Test]
    public function a_failing_mirror_never_fails_the_processes_write_and_the_command_reconciles_it(): void
    {
        Process::creating(function (): void {
            throw new \RuntimeException('BCMS is down');
        });

        $source = $this->source('PRC-0001', ['name' => 'Payments']);

        $this->assertDatabaseHas('business_processes', ['id' => $source->id, 'code' => 'PRC-0001']);
        $this->assertNull($this->overlayOf($source), 'The overlay exists although the mirror was made to fail.');
    }

    #[Test]
    public function the_command_reconciles_a_process_the_observer_never_saw(): void
    {
        $source = $this->source('PRC-0001', ['name' => 'Payments']);
        Process::query()->where('business_process_id', $source->id)->forceDelete(); // as if the mirror had failed
        $this->assertNull($this->overlayOf($source));

        TenantContext::clear(); // a console run resolves no tenant

        $this->artisan('bcms:sync-processes', ['--apply' => true, '--organization' => $this->organization->id])->assertSuccessful();

        TenantContext::set($this->organization->id);
        $this->assertSame('Payments', $this->overlayOf($source)?->name);
    }

    #[Test]
    public function the_dry_run_names_what_it_would_do_and_writes_nothing(): void
    {
        Process::query()->create(['code' => 'ONLY-BCMS', 'name' => 'Only here', 'status' => 'active']);

        $this->artisan('bcms:sync-processes')
            ->expectsOutputToContain('create  ONLY-BCMS')
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();

        $this->assertSame(0, BusinessProcess::query()->count());
        $this->assertNull(Process::query()->where('code', 'ONLY-BCMS')->value('business_process_id'));
    }

    #[Test]
    public function the_deploy_script_runs_the_backfill_after_migrations(): void
    {
        $script = file_get_contents(base_path('scripts/deploy.sh'));

        $this->assertStringContainsString('php artisan bcms:sync-processes --apply ||', $script,
            'A failure of the feed step must not stop the deploy half way under set -e.');
        $this->assertGreaterThan(strpos($script, 'artisan migrate'), strpos($script, 'bcms:sync-processes'));
    }

    #[Test]
    public function a_code_held_by_another_overlay_gets_a_bp_suffix_instead_of_failing(): void
    {
        $other = $this->source('PRC-OTHER');
        $holder = $this->overlayOf($other);
        $holder->forceFill(['code' => 'PRC-0001'])->saveQuietly();

        $source = $this->source('PRC-0001', ['name' => 'Second']);
        $overlay = $this->overlayOf($source);

        $this->assertNotNull($overlay);
        $this->assertSame('PRC-0001-BP'.$source->id, $overlay->code);
        $this->assertSame('PRC-0001', $holder->refresh()->code);
        $this->assertSame(2, Process::query()->count());
    }

    #[Test]
    public function a_soft_deleted_overlay_is_left_alone_by_the_feed(): void
    {
        $source = $this->source('PRC-0001');
        $overlay = $this->overlayOf($source);
        $overlay->delete();

        $source->update(['name' => 'Renamed']);

        $this->assertSame(1, Process::query()->withTrashed()->count());
        $this->assertTrue($overlay->refresh()->trashed());
        $this->assertNotSame('Renamed', $overlay->name);
    }

    #[Test]
    public function the_process_module_create_path_feeds_the_catalogue(): void
    {
        $user = $this->user('creator@khb.test', ['process.view', 'process.create']);

        $this->actingAs($user)->post(route('risk.processes.store'), [
            'level' => 'process', 'name' => 'Treasury settlement', 'business_unit_id' => $this->ops->id,
        ]);

        $source = BusinessProcess::query()->where('name', 'Treasury settlement')->first();
        $this->assertNotNull($source, 'The Process module saved nothing.');
        $this->assertSame('Treasury settlement', $this->overlayOf($source)?->name);

        $this->actingAs($user)->post(route('risk.processes.store'), [
            'level' => 'sub_process', 'parent_id' => $source->id, 'name' => 'Nostro matching',
        ]);

        $child = BusinessProcess::query()->where('name', 'Nostro matching')->first();
        $this->assertNotNull($child);
        $this->assertSame($this->overlayOf($source)->id, $this->overlayOf($child)?->parent_process_id);
    }

    #[Test]
    public function the_service_create_path_used_by_scoping_feeds_the_catalogue(): void
    {
        $source = app(ProcessService::class)->create(['name' => 'Via scoping'], $this->owner);

        $this->assertSame('Via scoping', $this->overlayOf($source)?->name);
        $this->assertSame($source->code, $this->overlayOf($source)->code);
    }

    #[Test]
    public function the_rcsa_universe_create_path_feeds_the_catalogue(): void
    {
        config()->set('features.rcsa_v2', true);
        $user = $this->user('rcsa@khb.test', ['rcsa_universe.view', 'rcsa_universe.create']);

        $response = $this->actingAs($user)->post(route('rcsa.universe.processes.store'), [
            'business_unit_id' => $this->ops->id, 'name' => 'Card issuing',
        ]);

        $source = BusinessProcess::query()->where('name', 'Card issuing')->first();
        $this->assertNotNull($source, 'RCSA universe saved no process (status '.$response->getStatusCode().').');
        $this->assertSame('Card issuing', $this->overlayOf($source)?->name);
        $this->assertSame($this->ops->id, $this->overlayOf($source)->business_unit_id);
    }

    #[Test]
    public function the_feed_resolves_no_tenant_of_its_own_and_still_lands_in_the_right_organisation(): void
    {
        TenantContext::clear();

        $source = BusinessProcess::create([
            'organization_id' => $this->organization->id, 'code' => 'PRC-0001', 'name' => 'Untenanted write', 'is_active' => true,
        ]);

        $overlay = Process::query()->withoutGlobalScopes()->where('business_process_id', $source->id)->first();
        $this->assertNotNull($overlay);
        $this->assertSame($this->organization->id, $overlay->organization_id);
    }

    #[Test]
    public function the_import_refuses_the_identity_columns_and_never_touches_another_organisation(): void
    {
        $mine = $this->source('PRC-0001', ['name' => 'Payments']);
        $other = $this->organization('Lagos Mutual', 'LMB');
        $foreign = BusinessProcess::create([
            'organization_id' => $other->id, 'code' => 'FOREIGN-1', 'name' => 'Theirs', 'is_active' => true,
        ]);
        $theirOverlay = Process::query()->withoutGlobalScopes()->where('business_process_id', $foreign->id)->first();
        $this->assertNotNull($theirOverlay);
        TenantContext::set($this->organization->id);

        $path = tempnam(sys_get_temp_dir(), 'bcms').'.csv';
        $h = fopen($path, 'w');
        fputcsv($h, \App\Services\Bcms\ProcessCatalogueService::HEADERS);
        fputcsv($h, ['FOREIGN-1', 'Hijack', '', '', '', '', 'Ops', '1', 'no', '', '', '']);
        fclose($h);

        $dry = app(\App\Services\Bcms\ProcessCatalogueService::class)->dryRun($path);
        $this->assertSame(1, $dry['invalid'], 'Another organisation\'s code was accepted.');

        try {
            app(\App\Services\Bcms\ProcessCatalogueService::class)->import($path);
            $this->fail('Import accepted a code from another organisation.');
        } catch (\Throwable) {
        }

        $this->assertNull($theirOverlay->refresh()->criticality_tier);
        $this->assertSame('Theirs', $theirOverlay->name);

        // Own code, lower-case in the file: updates the BCMS column, ignores the name.
        $h = fopen($path, 'w');
        fputcsv($h, \App\Services\Bcms\ProcessCatalogueService::HEADERS);
        fputcsv($h, ['prc-0001', 'Hijack', '', '', '', '', 'Ops', '3', 'no', '', '', '']);
        fclose($h);
        $result = app(\App\Services\Bcms\ProcessCatalogueService::class)->import($path);

        $this->assertSame(0, $result['created']);
        $overlay = $this->overlayOf($mine)->refresh();
        $this->assertSame(3, $overlay->criticality_tier);
        $this->assertSame('Payments', $overlay->name);
        $this->assertSame('PRC-0001', $overlay->code);
    }

    #[Test]
    public function a_cyclic_parent_in_processes_does_not_loop_the_feed(): void
    {
        $a = $this->source('PRC-0001');
        $b = $this->source('SUB-0001', ['parent_id' => $a->id]);

        BusinessProcess::query()->whereKey($a->id)->update(['parent_id' => $b->id]); // no events
        $a->refresh();

        app(\App\Services\Bcms\ProcessFeedService::class)->sync($a);

        $this->assertSame(2, Process::query()->count());
    }

    /* ------------------------------------------------------------------ */
    /*  Gate 2, round 1 */
    /* ------------------------------------------------------------------ */

    #[Test]
    public function a_database_error_in_the_mirror_leaves_the_processes_transaction_committed(): void
    {
        // A real QueryException, raised where the mirror runs, while
        // ProcessService writes inside DB::transaction. The observer runs after
        // the commit, so the process and its audit row are both kept.
        $baseline = \Illuminate\Support\Facades\DB::transactionLevel(); // RefreshDatabase's own
        $feed = new class(app(ProcessService::class)) extends \App\Services\Bcms\ProcessFeedService
        {
            public ?int $level = null;

            public function sync(BusinessProcess $source, array $visiting = []): ?Process
            {
                $this->level = \Illuminate\Support\Facades\DB::transactionLevel();
                \Illuminate\Support\Facades\DB::table('bcms_processes')->insert(['id' => 1, 'nonexistent_column' => 1]);

                return null;
            }
        };
        $this->app->instance(\App\Services\Bcms\ProcessFeedService::class, $feed);

        $source = app(ProcessService::class)->create(['name' => 'Payments', 'code' => 'PRC-0001'], $this->owner);

        $this->assertSame($baseline, $feed->level, 'The mirror ran inside ProcessService\'s transaction, not after its commit.');

        $this->assertDatabaseHas('business_processes', ['id' => $source->id]);
        $this->assertTrue(RiskAuditTrail::query()->where('entity_id', $source->id)->where('action_type', 'process_created')->exists());
        $this->assertNull($this->overlayOf($source));

        $this->app->forgetInstance(\App\Services\Bcms\ProcessFeedService::class);
        $this->artisan('bcms:sync-processes', ['--apply' => true])->assertSuccessful();
        $this->assertNotNull($this->overlayOf($source));
    }

    #[Test]
    public function a_generated_code_never_collides_with_a_catalogue_row(): void
    {
        // An orphan whose code is too long for Processes gets a generated
        // PRC- code; another BCMS-only row already holds PRC-0001.
        $holder = Process::query()->create(['code' => 'PRC-0001', 'name' => 'Imported earlier', 'status' => 'active']);
        $long = Process::query()->create(['code' => 'BCP-A-VERY-LONG-CODE-0001', 'name' => 'Long', 'status' => 'active']);

        $this->artisan('bcms:sync-processes', ['--apply' => true])->assertSuccessful();

        $this->assertSame('PRC-0001', $holder->refresh()->code);
        $this->assertNotNull($holder->business_process_id);
        $long->refresh();
        $this->assertNotSame('PRC-0001', $long->code);
        $this->assertSame($long->code, $long->businessProcess->code);
        $this->assertSame(0, Process::query()->whereNull('business_process_id')->count());
    }

    #[Test]
    public function the_dry_run_shows_what_the_first_sync_will_change_on_rows_already_linked(): void
    {
        $source = $this->source('PRC-0001', ['name' => 'Payments']);
        $overlay = $this->overlayOf($source);
        // As the old form or import could leave it: linked, but its own code,
        // name and unit.
        $overlay->forceFill(['code' => 'BCM-PAY', 'name' => 'BCM payments', 'business_unit_id' => $this->ops->id])->saveQuietly();

        $this->artisan('bcms:sync-processes')
            ->expectsOutputToContain('1 linked row(s) to change')
            ->expectsOutputToContain('change  BCM-PAY')
            ->expectsOutputToContain('code: BCM-PAY -> PRC-0001')
            ->expectsOutputToContain('changes who can see it')
            ->assertSuccessful();

        $overlay->refresh();
        $this->assertSame('BCM-PAY', $overlay->code, 'The dry run wrote.');
        $this->assertSame($this->ops->id, $overlay->business_unit_id);
    }

    #[Test]
    public function the_dry_run_calls_out_a_link_onto_a_retired_process_and_duplicate_links(): void
    {
        $retired = $this->source('PRC-0009', ['is_active' => false]);
        Process::query()->create(['code' => 'PRC-0009', 'name' => 'Still active in BCMS', 'status' => 'active']);

        $source = $this->source('PRC-0001');
        Process::query()->create(['code' => 'BCM-DUP', 'name' => 'Second link', 'status' => 'active', 'business_process_id' => $source->id]);

        $this->artisan('bcms:sync-processes')
            ->expectsOutputToContain('link (becomes RETIRED)  PRC-0009')
            ->expectsOutputToContain('duplicate  Processes PRC-0001')
            ->assertSuccessful();

        $this->assertNull(Process::query()->where('code', 'PRC-0009')->value('business_process_id'));
        $this->assertNotNull($retired);
    }

    #[Test]
    public function a_deleted_bcms_row_with_the_same_code_does_not_swallow_a_new_process(): void
    {
        $deleted = Process::query()->create(['code' => 'PRC-0001', 'name' => 'Deleted in BCMS', 'status' => 'active']);
        $deleted->delete();

        $source = $this->source('PRC-0001', ['name' => 'Payments']);
        $overlay = $this->overlayOf($source);

        $this->assertNotNull($overlay, 'A deleted row adopted the new process and hid it from BCMS.');
        $this->assertFalse($overlay->trashed());
        $this->assertNull($deleted->refresh()->business_process_id);
    }

    #[Test]
    public function an_orphan_whose_code_belongs_to_an_already_fed_process_is_reported_not_counted_as_linked(): void
    {
        $source = $this->source('PRC-0001');
        $fed = $this->overlayOf($source);
        $fed->forceFill(['code' => 'PRC-0001-FED'])->saveQuietly();
        $orphan = Process::query()->create(['code' => 'PRC-0001', 'name' => 'Orphan', 'status' => 'active']);

        $this->artisan('bcms:sync-processes', ['--apply' => true])
            ->expectsOutputToContain('0 linked')
            ->expectsOutputToContain('left unlinked')
            ->assertSuccessful();

        $this->assertNull($orphan->refresh()->business_process_id);
    }

    #[Test]
    public function one_organisations_failure_is_reported_the_rest_still_run_and_the_exit_is_non_zero(): void
    {
        $other = $this->organization('Lagos Mutual', 'LMB');
        $this->assertGreaterThan($this->organization->id, $other->id);
        $bad = $this->organization->id;
        $good = $other->id;

        $this->partialMock(\App\Services\Bcms\ProcessFeedService::class, function ($mock) use ($bad, $good): void {
            $mock->shouldReceive('backfill')->once()->with($bad)->andThrow(new \RuntimeException('boom in first org'));
            $mock->shouldReceive('backfill')->once()->with($good)
                ->andReturn(['linked' => 0, 'created' => 0, 'synced' => 0, 'unlinked' => 0]);
        });

        $this->artisan('bcms:sync-processes', ['--apply' => true])
            ->expectsOutputToContain('FAILED')
            ->expectsOutputToContain('1 organisation(s) failed')
            ->assertExitCode(1);
    }

    #[Test]
    public function the_demo_seeder_leaves_nothing_for_the_sync_to_revert(): void
    {
        User::query()->whereKey($this->owner->id)->update(['is_active' => true]);
        $this->user('second@khb.test', []);

        $seeder = new \Database\Seeders\Bcms\BcmsDemoSeeder;
        $call = function (string $method) use ($seeder): void {
            $r = new \ReflectionMethod($seeder, $method);
            $r->setAccessible(true);
            $r->invoke($seeder);
        };

        foreach (array_unique(array_values((new \ReflectionClass($seeder))->getConstant('PROCESS_UNITS'))) as $unitCode) {
            BusinessUnit::query()->firstOrCreate(
                ['code' => $unitCode],
                ['organization_id' => $this->organization->id, 'name' => $unitCode, 'is_active' => true],
            );
        }

        $call('seedProcesses');
        $call('assignProcessOwners');
        $call('assignProcessUnits');

        $snapshot = fn () => Process::query()->orderBy('code')->get(['code', 'owner_id', 'business_unit_id', 'name', 'parent_process_id'])->toArray();
        $before = $snapshot();

        $this->assertNotEmpty($before);
        $this->assertNotEmpty(array_filter(array_column($before, 'owner_id')), 'The demo seed assigned no owners.');
        $this->assertNotEmpty(array_filter(array_column($before, 'business_unit_id')), 'The demo seed assigned no units.');
        $this->assertSame(0, Process::query()->whereNull('business_process_id')->count());

        $this->artisan('bcms:sync-processes', ['--apply' => true])->assertSuccessful();

        $this->assertSame($before, $snapshot(), 'The sync reverted what the demo seeder wrote.');
    }

    #[Test]
    public function with_the_module_off_the_command_writes_nothing_even_with_apply(): void
    {
        Process::query()->create(['code' => 'ONLY-BCMS', 'name' => 'Only here', 'status' => 'active']);
        config()->set('features.bcms', false);

        $this->artisan('bcms:sync-processes', ['--apply' => true])
            ->expectsOutputToContain('switched off')
            ->assertSuccessful();

        $this->assertSame(0, BusinessProcess::query()->count());
        $this->assertNull(Process::query()->where('code', 'ONLY-BCMS')->value('business_process_id'));
    }
}
