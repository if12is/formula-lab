<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\PubchemLookupStatus;
use App\Models\PubchemCompound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** E-04: the PubChem tab of the reference-data screen and its ListFilters (search, lookup result, filled-in, status, sorting). SYNTHETIC rows. */
class PubchemListTest extends TestCase
{
    use RefreshDatabase;

    private function show(array $query = []): TestResponse
    {
        return $this->get(route('reference-data.show', ['view' => 'pubchem'] + $query));
    }

    private function seed4(): void
    {
        PubchemCompound::factory()->create(['cas' => '900001-00-1', 'title' => 'Synthetic alpha', 'molecular_formula' => 'C1ALPHA', 'molecular_weight' => '50.50', 'applied_fields' => ['mw', 'formula']]);
        PubchemCompound::factory()->create(['cas' => '900002-00-2', 'title' => 'Synthetic beta', 'molecular_formula' => 'C2BETA', 'molecular_weight' => '150.25']);
        PubchemCompound::factory()->create(['cas' => '900003-00-3', 'lookup_status' => PubchemLookupStatus::NotFound, 'cid' => null, 'title' => null, 'molecular_formula' => null, 'molecular_weight' => null, 'iupac_name' => null]);
        PubchemCompound::factory()->create(['cas' => '900004-00-4', 'title' => 'Synthetic gone', 'removed_at' => '2026-12-01 00:00:00']);
    }

    public function test_the_tab_renders_empty_but_complete_before_any_import(): void
    {
        $this->show()->assertOk()->assertInertia(fn (Assert $page) => $page->component('ReferenceData/Index')->where('view', 'pubchem')->has('list.schema')->has('list.rows', 0)
            ->where('sources', [])->where('importCommand', 'php artisan etl:pubchem')->where('tabs.7.value', 'pubchem')->where('tabs.7.count', 0)
            ->where('licence.verified', false)->where('licence.confidence', 'L4_regulatory_db'));
    }

    public function test_rows_carry_the_compound_the_lookup_result_the_source_and_the_count_of_current_rows(): void
    {
        $this->seed4();

        $this->show(['search' => 'alpha'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)
            ->where('list.rows.0.cas', '900001-00-1')->where('list.rows.0.formula', 'C1ALPHA')->where('list.rows.0.weight', '50.50')
            ->where('list.rows.0.status', 'found')->where('list.rows.0.status_label', PubchemLookupStatus::Found->label())->where('list.rows.0.applied_fields', ['mw', 'formula'])
            ->where('list.rows.0.confidence', 'L4_regulatory_db')->where('tabs.7.count', 3));
    }

    public function test_filters_by_result_and_by_whether_our_substance_was_filled(): void
    {
        $this->seed4();

        $this->show(['status' => 'not_found'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.cas', '900003-00-3'));
        $this->show(['applied' => 'yes'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.cas', '900001-00-1'));
        $this->show(['applied' => 'no'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 3));
        $this->show(['state' => 'removed'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.removed', true));
        $this->show(['search' => 'C2BETA'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.cas', '900002-00-2'));
    }

    public function test_sorting_by_weight_and_unknown_sort_keys(): void
    {
        $this->seed4();

        $this->show(['status' => 'found', 'sort' => 'weight', 'dir' => 'desc'])->assertInertia(fn (Assert $page) => $page->where('list.rows.0.cas', '900002-00-2'));
        $this->show(['sort' => 'cas', 'dir' => 'asc'])->assertInertia(fn (Assert $page) => $page->where('list.rows.0.cas', '900001-00-1'));
        $this->show(['sort' => 'nope; drop table'])->assertOk();
    }
}
