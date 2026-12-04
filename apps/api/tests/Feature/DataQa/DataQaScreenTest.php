<?php

namespace Tests\Feature\DataQa;

use App\Models\DataQaDecision;
use App\Models\DataQaFinding;
use App\Models\PropertyValue;
use App\Models\User;
use App\Services\DataQa\DataQaScanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsDataQaFixtures;
use Tests\TestCase;

/** P-06: the review screen: list with filters, scan, accept and reject with a required reason. */
class DataQaScreenTest extends TestCase
{
    use BuildsDataQaFixtures, RefreshDatabase;

    public function test_the_list_shows_findings_most_serious_first_with_words_status_and_the_proposal(): void
    {
        $material = $this->qaMaterial('Coconut oil');
        $this->qaSapOutsideRange($material);
        $other = $this->qaMaterial('Olive oil');
        $this->qaProperty($other, 'sap', ['value' => '190', 'unit' => 'mgKOH/g']);
        app(DataQaScanService::class)->scan();

        $this->get(route('data-qa.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('DataQa/Index')
            ->has('list.rows', 2)
            ->where('list.rows.0.check', 'sap_outside_range')
            ->where('list.rows.0.severity', 'error')
            ->where('list.rows.0.status', 'open')
            ->where('list.rows.0.material_name', 'Coconut oil')
            ->where('list.rows.0.fix.kind', 'remove_property_value')
            ->where('list.rows.1.check', 'sap_range_unknown')
            ->where('list.rows.1.fix', null)
            ->where('slipCheckActive', false)
            ->has('list.schema.filters'));
    }

    public function test_the_filters_narrow_the_list_and_travel_in_the_url(): void
    {
        $material = $this->qaMaterial('Coconut oil');
        $this->qaSapOutsideRange($material);
        $other = $this->qaMaterial('Olive oil');
        $this->qaProperty($other, 'sap', ['value' => '190', 'unit' => 'mgKOH/g']);
        app(DataQaScanService::class)->scan();

        $this->get(route('data-qa.index', ['severity' => 'info']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.material_name', 'Olive oil'));
        $this->get(route('data-qa.index', ['trade_material_id' => $material->id]))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.check', 'sap_outside_range'));
        $this->get(route('data-qa.index', ['search' => 'olive']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $this->get(route('data-qa.index', ['status' => 'resolved']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 0));
    }

    public function test_the_scan_button_writes_the_findings_and_reports_the_counts(): void
    {
        $this->qaSapOutsideRange($this->qaMaterial());

        $this->post(route('data-qa.scan'))->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, DataQaFinding::query()->count());
    }

    public function test_accepting_needs_a_reason_then_applies_the_fix_and_shows_the_decision_with_who(): void
    {
        $user = User::factory()->create(['name' => 'Chemist One', 'role' => 'chemist']);
        $material = $this->qaMaterial('Coconut oil');
        $sap = $this->qaSapOutsideRange($material);
        app(DataQaScanService::class)->scan();
        $finding = DataQaFinding::query()->firstOrFail();

        $this->actingAs($user)->post(route('data-qa.accept', $finding), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertNotNull(PropertyValue::query()->find($sap->getKey()));

        $this->actingAs($user)->post(route('data-qa.accept', $finding), ['reason' => 'COA says 190'])->assertRedirect()->assertSessionHas('success');

        $this->assertNull(PropertyValue::query()->find($sap->getKey()));
        $decision = DataQaDecision::query()->firstOrFail();
        $this->assertSame($user->id, $decision->user_id);
        $this->actingAs($user)->get(route('data-qa.index', ['status' => 'accepted']))->assertInertia(fn (Assert $page) => $page
            ->where('list.rows.0.decision.kind', 'accept')
            ->where('list.rows.0.decision.by', 'Chemist One')
            ->where('list.rows.0.decision.reason', 'COA says 190')
            ->where('list.rows.0.decision.applied', true));
    }

    public function test_rejecting_keeps_the_data_and_a_second_decision_is_refused_with_a_message(): void
    {
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);
        app(DataQaScanService::class)->scan();
        $finding = DataQaFinding::query()->firstOrFail();

        $this->post(route('data-qa.reject', $finding), ['reason' => 'kept on purpose'])->assertSessionHas('success');
        $this->post(route('data-qa.accept', $finding), ['reason' => 'changed my mind'])->assertSessionHas('error');

        $this->assertNotNull(PropertyValue::query()->find($sap->getKey()));
        $this->assertSame(1, DataQaDecision::query()->count());
    }

    public function test_a_stale_finding_answers_with_the_translated_message(): void
    {
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);
        app(DataQaScanService::class)->scan();
        $finding = DataQaFinding::query()->firstOrFail();
        PropertyValue::query()->whereKey($sap->getKey())->update(['value' => '190']);

        $this->post(route('data-qa.accept', $finding), ['reason' => 'x'])->assertSessionHas('error', __('data_qa.exceptions.stale'));
    }

    public function test_the_production_role_does_not_get_the_screen(): void
    {
        $user = User::factory()->create(['role' => 'production']);

        $this->actingAs($user)->get(route('data-qa.index'))->assertForbidden();
    }
}
