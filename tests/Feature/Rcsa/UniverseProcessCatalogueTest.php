<?php

namespace Tests\Feature\Rcsa;

use App\Models\BusinessProcess;
use App\Models\RiskAuditTrail;
use App\Services\Rcsa\RcsaImportNormaliser;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

/** The RCSA panel and the Processes module share one process catalogue. */
class UniverseProcessCatalogueTest extends UniverseTestCase
{
    private function create(array $payload)
    {
        return $this->actingAs($this->actor)->post(route('rcsa.universe.processes.store'), $payload + [
            'business_unit_id' => $this->retail->id,
        ]);
    }

    private function process(array $attributes): BusinessProcess
    {
        return BusinessProcess::create($attributes + [
            'organization_id' => $this->organization->id,
            'code' => 'T-'.uniqid(),
            'is_active' => true,
        ]);
    }

    #[Test]
    public function the_panel_offers_shared_catalogue_processes_with_their_codes(): void
    {
        $shared = $this->process(['name' => 'Enterprise Payments', 'code' => 'PRC-0900', 'business_unit_id' => null]);

        $this->actingAs($this->actor)->get(route('rcsa.universe.index'))
            ->assertInertia(fn (Assert $page) => $page->where('options.processes', fn ($rows) => collect($rows)
                ->contains(fn ($row) => $row['id'] === $shared->id && $row['code'] === 'PRC-0900' && $row['business_unit_id'] === null)));
    }

    #[Test]
    public function a_new_process_is_coded_and_audited_like_a_catalogue_one(): void
    {
        $this->create(['name' => 'Cheque Clearing'])->assertSessionHasNoErrors();

        $process = BusinessProcess::query()->where('name', 'Cheque Clearing')->sole();
        $this->assertMatchesRegularExpression('/^PRC-\d{4}$/', $process->code);
        $this->assertSame($this->retail->id, $process->business_unit_id);
        $this->assertTrue(RiskAuditTrail::query()
            ->where('entity_id', $process->id)
            ->where('action_type', 'process_created')
            ->exists());
    }

    #[Test]
    public function an_existing_name_is_reused_not_duplicated(): void
    {
        $this->create(['name' => 'customer onboarding'])->assertSessionHasNoErrors();
        $this->create(['name' => $this->kyc->name, 'parent_id' => $this->onboarding->id])->assertSessionHasNoErrors();

        $this->assertSame(1, BusinessProcess::query()->where('name', $this->onboarding->name)->count());
        $this->assertSame(1, BusinessProcess::query()->where('name', $this->kyc->name)->count());
    }

    #[Test]
    public function a_shared_process_is_reused_but_another_units_is_not(): void
    {
        $this->process(['name' => 'Enterprise Payments', 'business_unit_id' => null]);
        $this->process(['name' => 'Reconciliation', 'business_unit_id' => $this->treasury->id]);

        $this->create(['name' => 'Enterprise Payments']);
        $this->create(['name' => 'Reconciliation']);

        $this->assertSame(1, BusinessProcess::query()->where('name', 'Enterprise Payments')->count());
        $this->assertSame(2, BusinessProcess::query()->where('name', 'Reconciliation')->count());
    }

    #[Test]
    public function a_sub_process_takes_its_parents_unit_and_cannot_be_nested_deeper(): void
    {
        $shared = $this->process(['name' => 'Enterprise Payments', 'business_unit_id' => null]);

        $this->create(['name' => 'Cut-off', 'parent_id' => $shared->id])->assertSessionHasNoErrors();
        $this->assertNull(BusinessProcess::query()->where('name', 'Cut-off')->sole()->business_unit_id);

        $this->create(['name' => 'Too deep', 'parent_id' => $this->kyc->id])->assertSessionHasErrors('parent_id');
        $this->assertFalse(BusinessProcess::query()->where('name', 'Too deep')->exists());
    }

    #[Test]
    public function a_sub_process_cannot_be_created_under_an_inactive_process(): void
    {
        $this->onboarding->update(['is_active' => false]);

        $this->create(['name' => 'Orphaned', 'parent_id' => $this->onboarding->id])->assertSessionHasErrors('parent_id');
    }

    #[Test]
    public function an_import_resolves_a_shared_process_and_prefers_the_units_own(): void
    {
        $shared = $this->process(['name' => 'Enterprise Payments', 'business_unit_id' => null]);
        $resolve = fn (string $name, int $unitId) => (new \ReflectionMethod(RcsaImportNormaliser::class, 'resolveProcess'))
            ->invoke(app(RcsaImportNormaliser::class), $name, $unitId, null);

        $this->assertSame([$shared->id, null], $resolve('Enterprise Payments', $this->retail->id));

        $own = $this->process(['name' => 'Enterprise Payments', 'business_unit_id' => $this->retail->id]);
        $this->assertSame([$own->id, null], $resolve('Enterprise Payments', $this->retail->id));
        $this->assertSame([$shared->id, null], $resolve('Enterprise Payments', $this->treasury->id));
    }
}
