<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\FrameLimitKind;
use App\Models\FrameFormulationLimit;
use App\Services\ReferenceData\FrameConstraintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** M-04: the frame constraints per product type read the stored rows only, list candidates one by one and report a missing candidate instead of a range. SYNTHETIC rows. */
class FrameConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private function limit(string $code, string $ingredient, FrameLimitKind $kind, ?string $percent, ?string $raw, array $extra = []): void
    {
        FrameFormulationLimit::factory()->create(['formulation_code' => $code, 'ingredient' => $ingredient, 'limit_kind' => $kind, 'max_percent' => $percent, 'max_raw' => $raw] + $extra);
    }

    /** @return array<string, array<string, mixed>> */
    private function byType(): array
    {
        return collect(app(FrameConstraintService::class)->constraints())->keyBy('type')->all();
    }

    public function test_with_nothing_imported_every_type_lists_its_candidates_as_missing_and_no_range(): void
    {
        $types = $this->byType();

        $this->assertSame(['cream', 'lotion', 'gel', 'butter'], array_keys($types));
        foreach ($types as $type) {
            $this->assertFalse($type['complete']);
            $this->assertSame(array_column($type['formulations'], 'code'), $type['missing']);
            $this->assertSame([], array_merge(...array_column($type['formulations'], 'limits')));
        }
        $this->assertSame(['1.1', '1.3'], $types['gel']['missing']);
        $this->assertSame(['1.5'], $types['butter']['missing']);
    }

    public function test_stored_limits_are_shown_as_stored_and_each_candidate_stays_separate(): void
    {
        $this->limit('1.1', 'Synthetic oils', FrameLimitKind::Max, '12.5', '12.5', ['position' => 1]);
        $this->limit('1.1', 'Synthetic water', FrameLimitKind::Balance, null, 'to 100', ['position' => 2]);
        $this->limit('1.3', 'Synthetic thickener', FrameLimitKind::Max, '2', '2');

        $types = $this->byType();

        $this->assertTrue($types['cream']['complete']);
        $this->assertTrue($types['lotion']['complete']);
        $this->assertTrue($types['gel']['complete'], 'gel has 1.1 and 1.3, both stored');
        $this->assertFalse($types['butter']['complete']);
        $this->assertSame(['1.5'], $types['butter']['missing']);

        $cream = $types['cream']['formulations'][0];
        $this->assertSame('Synthetic oils', $cream['limits'][0]['ingredient']);
        $this->assertSame('12.5', $cream['limits'][0]['max_percent']);
        $this->assertSame('balance', $cream['limits'][1]['kind']);
        $this->assertNull($cream['limits'][1]['max_percent'], 'a balance row has no number');
        $this->assertSame('to 100', $cream['limits'][1]['max_raw']);
        $this->assertSame(['1.1', '1.3'], array_column($types['gel']['formulations'], 'code'));
        $this->assertSame('2', $types['gel']['formulations'][1]['limits'][0]['max_percent']);
    }

    public function test_removed_rows_are_ignored_and_unreadable_text_stays_text(): void
    {
        $this->limit('1.5', 'Synthetic gone', FrameLimitKind::Max, '5', '5', ['removed_at' => '2026-12-01 00:00:00']);
        $this->assertSame(['1.5'], $this->byType()['butter']['missing']);

        $this->limit('1.5', 'Synthetic odd', FrameLimitKind::Unreadable, null, 'see note');
        $butter = $this->byType()['butter'];
        $this->assertTrue($butter['complete']);
        $this->assertCount(1, $butter['formulations'][0]['limits']);
        $this->assertNull($butter['formulations'][0]['limits'][0]['max_percent']);
        $this->assertSame('see note', $butter['formulations'][0]['limits'][0]['max_raw']);
    }

    public function test_the_frame_tab_carries_the_constraints_and_other_tabs_do_not(): void
    {
        $this->get(route('reference-data.show', ['view' => 'frame']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('constraints', 4)->where('constraints.0.type', 'cream'));
        $this->get(route('reference-data.show', ['view' => 'cosing']))->assertInertia(fn (Assert $page) => $page->where('constraints', null));
    }
}
