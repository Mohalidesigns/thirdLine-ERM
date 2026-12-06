<?php

namespace Tests\Feature\Process;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\Entity;
use App\Models\Rcsa\RcsaRegisterRisk;
use App\Models\Risk;
use App\Models\RiskLibraryItem;
use App\Models\User;
use App\Services\RiskLibraryService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

/** Adding risks to a process, and controls to those risks, from the process page. */
class ProcessRisksAndControlsTest extends ProcessTestCase
{
    private BusinessProcess $process;

    private RiskLibraryItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['risk_library.view', 'risk.edit', 'control.view', 'control.create', 'entity.edit'] as $permission) {
            Permission::findOrCreate($permission);
            $this->actor->givePermissionTo($permission);
        }

        $this->process = $this->processService->create([
            'code' => 'PRC-ADD',
            'name' => 'Cash Handling',
            'business_unit_id' => $this->unit->id,
            'owner_id' => $this->actor->id,
        ], $this->actor);

        $this->item = app(RiskLibraryService::class)->create([
            'title' => 'Vault cash shortage',
            'description' => 'Cash counted is less than cash recorded.',
            'category_id' => $this->category->id,
        ], $this->actor);
    }

    private function attach(array $payload = [], ?User $as = null, ?BusinessProcess $process = null)
    {
        return $this->actingAs($as ?? $this->actor)->postJson(
            route('risk.processes.attach-library-risks', $process ?? $this->process),
            $payload + ['library_item_ids' => [$this->item->id]],
        );
    }

    private function makeProcessRisk(array $overrides = []): Risk
    {
        return Risk::create($overrides + [
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-PR-1',
            'title' => 'Till discrepancy',
            'description' => 'Till does not balance.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->unit->id,
            'process_id' => $this->process->id,
            'risk_owner_id' => $this->actor->id,
            'status' => 'active',
        ]);
    }

    private function makeProcessControl(string $code = 'CTL-PR-1'): Control
    {
        return Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => $code,
            'name' => 'Dual custody',
            'description' => 'Two officers.',
            'control_type' => 'preventive',
            'owner_id' => $this->actor->id,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);
    }

    public function test_a_library_item_becomes_a_register_risk_on_the_process_once(): void
    {
        $this->attach(['risk_owner_id' => $this->actor->id])
            ->assertRedirect(route('risk.processes.show', ['process' => $this->process, 'tab' => 'risks']));

        $risk = Risk::query()->where('process_id', $this->process->id)->sole();
        $this->assertSame($this->item->id, $risk->library_item_id);
        $this->assertSame($this->unit->id, $risk->business_unit_id);
        $this->assertSame($this->actor->id, $risk->risk_owner_id);

        $this->attach()->assertRedirect();
        $this->assertSame(1, Risk::query()->where('process_id', $this->process->id)->count());
    }

    public function test_the_same_library_item_can_sit_on_the_process_at_a_named_entity(): void
    {
        $this->attach(['entity_id' => $this->entityA->id])->assertRedirect();

        $this->assertDatabaseHas('risks', [
            'process_id' => $this->process->id,
            'entity_id' => $this->entityA->id,
            'library_item_id' => $this->item->id,
        ]);
    }

    public function test_an_entity_is_required_when_the_process_has_no_business_unit(): void
    {
        $shared = $this->processService->create(['name' => 'Shared Service'], $this->actor);

        $this->attach([], null, $shared)->assertStatus(422)->assertJsonValidationErrors('entity_id');
        $this->assertSame(0, Risk::query()->where('process_id', $shared->id)->count());
    }

    public function test_a_branch_pinned_user_must_name_an_entity_within_reach(): void
    {
        $outside = Entity::create([
            'organization_id' => $this->organization->id,
            'entity_type_id' => $this->entityType->id,
            'entity_code' => 'ENT-OUT',
            'name' => 'Elsewhere',
            'status' => 'active',
            'level' => 1,
            'created_by' => $this->actor->id,
        ]);
        $pinned = $this->userWithPermissions(['process.view', 'risk.create', 'risk.view', 'risk_library.view'], 'pinned-lib@example.test');
        $pinned->forceFill(['scope_entity_id' => $this->entityA->id])->save();

        $this->attach([], $pinned)->assertStatus(422)->assertJsonValidationErrors('entity_id');
        $this->attach(['entity_id' => $outside->id], $pinned)->assertStatus(422)->assertJsonValidationErrors('entity_id');
        $this->attach(['entity_id' => $this->entityA->id], $pinned)->assertRedirect();
        $this->assertSame(1, Risk::query()->where('process_id', $this->process->id)->count());
    }

    public function test_attaching_needs_the_library_the_register_and_the_process(): void
    {
        foreach ([['process.view', 'risk.create'], ['process.view', 'risk_library.view'], ['risk.create', 'risk_library.view']] as $n => $permissions) {
            $this->attach([], $this->userWithPermissions($permissions, "lib-{$n}@example.test"))->assertForbidden();
        }

        $this->assertSame(0, Risk::query()->where('process_id', $this->process->id)->count());
    }

    public function test_foreign_processes_items_and_entities_are_refused(): void
    {
        $this->attach([], null, $this->foreignProcess)->assertNotFound();
        $this->attach(['entity_id' => $this->foreignEntity->id])->assertStatus(422)->assertJsonValidationErrors('entity_id');
        $this->attach(['risk_owner_id' => $this->otherActor->id])->assertStatus(422)->assertJsonValidationErrors('risk_owner_id');
    }

    public function test_retired_items_and_inactive_processes_are_refused(): void
    {
        app(RiskLibraryService::class)->retire($this->item, 'Superseded.', $this->actor);
        $this->attach()->assertStatus(422)->assertJsonValidationErrors('library_item_ids.0');

        app(RiskLibraryService::class)->reactivate($this->item->fresh(), $this->actor);
        $this->process->update(['is_active' => false]);
        $this->attach()->assertStatus(422)->assertJsonValidationErrors('library_item_ids');
    }

    public function test_the_new_risk_form_opens_on_the_process_and_saving_returns_to_it(): void
    {
        $this->actingAs($this->actor)
            ->get(route('risk.register.create', ['return_to_process' => $this->process->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('fromProcess.id', $this->process->id)
                ->where('fromProcess.business_unit_id', $this->unit->id)
                ->where('fromProcess.owner_id', $this->actor->id));

        $this->actingAs($this->actor)->post(route('risk.register.store'), [
            'title' => 'New process risk',
            'description' => 'Something goes wrong.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->unit->id,
            'process_id' => $this->process->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_likelihood' => 3,
            'impact_financial' => 3,
            'impact_operational' => 3,
            'impact_reputational' => 2,
            'impact_regulatory' => 2,
            'return_to_process' => $this->process->id,
        ])->assertRedirect(route('risk.processes.show', ['process' => $this->process, 'tab' => 'risks']));

        $this->assertDatabaseHas('risks', ['title' => 'New process risk', 'process_id' => $this->process->id]);
    }

    public function test_a_foreign_or_unviewable_return_process_is_ignored(): void
    {
        $this->actingAs($this->actor)
            ->get(route('risk.register.create', ['return_to_process' => $this->foreignProcess->id]))
            ->assertInertia(fn (Assert $page) => $page->where('fromProcess', null));

        $noProcess = $this->userWithPermissions(['risk.create'], 'no-process@example.test');
        $this->actingAs($noProcess)
            ->get(route('risk.register.create', ['return_to_process' => $this->process->id]))
            ->assertInertia(fn (Assert $page) => $page->where('fromProcess', null));
    }

    public function test_an_existing_control_is_attached_to_a_risk_from_the_process(): void
    {
        $risk = $this->makeProcessRisk();
        $control = $this->makeProcessControl();

        $this->actingAs($this->actor)->post(route('risk.register.map-control', $risk), [
            'control_id' => $control->id,
            'return_to_process' => $this->process->id,
        ])->assertRedirect(route('risk.processes.show', ['process' => $this->process, 'tab' => 'risks']));

        $this->actingAs($this->actor)->get(route('risk.processes.show', $this->process))
            ->assertInertia(fn (Assert $page) => $page
                ->where('risks.0.controls.0.control_code', 'CTL-PR-1')
                ->where('can.addRisk', true)
                ->where('can.addFromLibrary', true)
                ->where('can.mapControl', true)
                ->where('can.createControl', true)
                ->missing('attachableControls')
                ->missing('attachableEntities')
                ->reloadOnly('attachableControls', fn (Assert $reload) => $reload->has('attachableControls', 1)));
    }

    public function test_a_new_control_is_created_against_the_risk_and_returns_to_the_process(): void
    {
        $risk = $this->makeProcessRisk();

        $this->actingAs($this->actor)
            ->get(route('risk.controls.create', ['risk_id' => $risk->id, 'return_to_process' => $this->process->id]))
            ->assertInertia(fn (Assert $page) => $page->where('riskId', $risk->id)->where('fromProcess.id', $this->process->id));

        $this->actingAs($this->actor)->post(route('risk.controls.store'), [
            'name' => 'Surprise cash count',
            'description' => 'Unannounced count.',
            'control_type' => 'detective',
            'owner_id' => $this->actor->id,
            'risk_ids' => [$risk->id],
            'return_to_process' => $this->process->id,
        ])->assertRedirect(route('risk.processes.show', ['process' => $this->process, 'tab' => 'risks']));

        $this->assertSame(['Surprise cash count'], $risk->controls()->pluck('name')->all());
    }

    public function test_a_reader_without_control_view_gets_null_controls_and_no_actions(): void
    {
        $this->makeProcessRisk()->controls()->attach($this->makeProcessControl()->id, ['mapping_rationale' => '']);
        $reader = $this->userWithPermissions(['process.view', 'risk.view'], 'reader@example.test');

        $this->actingAs($reader)->get(route('risk.processes.show', $this->process))
            ->assertInertia(fn (Assert $page) => $page
                ->where('risks.0.controls', null)
                ->where('rcsaRisks', null)
                ->where('can.addRisk', false)
                ->where('can.addFromLibrary', false)
                ->where('can.mapControl', false)
                ->where('can.createControl', false)
                ->where('can.attachEntity', false)
                ->reloadOnly('attachableControls', fn (Assert $reload) => $reload->where('attachableControls', [])));
    }

    public function test_an_entity_is_attached_from_the_process_page(): void
    {
        $this->actingAs($this->actor)->get(route('risk.processes.show', $this->process))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.attachEntity', true)
                ->reloadOnly('attachableEntities', fn (Assert $reload) => $reload->where('attachableEntities.0.id', $this->entityA->id)));

        $this->actingAs($this->actor)->post(route('risk.scoping.attach-process', $this->entityA), [
            'business_process_id' => $this->process->id,
            'return_to_process' => $this->process->id,
        ])->assertRedirect(route('risk.processes.show', ['process' => $this->process, 'tab' => 'entities']));

        $this->assertSame([$this->entityA->id], $this->process->entities()->pluck('entities.id')->all());
    }

    public function test_rcsa_risks_on_a_process_are_listed_to_those_who_may_see_them(): void
    {
        config()->set('features.rcsa_v2', true);
        $sub = $this->processService->create(['level' => 'sub_process', 'parent_id' => $this->process->id, 'name' => 'Vault Opening'], $this->actor);

        foreach ([[$this->unit, 'OPS-R1'], [$this->secondUnit, 'RETAIL-R1']] as [$unit, $no]) {
            RcsaRegisterRisk::create([
                'organization_id' => $this->organization->id,
                'business_unit_id' => $unit->id,
                'process_id' => $this->process->id,
                'sub_process_id' => $sub->id,
                'risk_no' => $no,
                'potential_risk' => 'The vault is opened by a single officer.',
                'risk_category' => 'Fraud',
                'status' => RcsaRegisterRisk::DRAFT,
            ]);
        }

        $viewer = $this->userWithPermissions(['process.view', 'rcsa_universe.view'], 'rcsa-viewer@example.test');
        DB::table('business_unit_user')->insert([
            'user_id' => $viewer->id,
            'business_unit_id' => $this->unit->id,
            'organization_id' => $this->organization->id,
            'includes_descendants' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$this->process, $sub] as $process) {
            $this->actingAs($viewer)->get(route('risk.processes.show', $process))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('rcsaRisks.total', 1)
                    ->where('rcsaRisks.rows.0.risk_no', 'OPS-R1')
                    ->where('rcsaRisks.rows.0.sub_process', 'Vault Opening'));
        }

        config()->set('features.rcsa_v2', false);
        $this->actingAs($viewer)->get(route('risk.processes.show', $this->process))
            ->assertInertia(fn (Assert $page) => $page->where('rcsaRisks', null));
    }
}
