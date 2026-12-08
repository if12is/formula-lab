<?php

namespace App\Support\Assistant\Evals;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Confidence;
use App\Enums\FormulaStatus;
use App\Enums\SourceKind;
use App\Models\Formula;
use App\Models\FormulaLine;
use App\Models\FormulaVersion;
use App\Models\Price;
use App\Models\Source;
use App\Models\TradeMaterial;

/**
 * The rows the eval questions refer to, built with the model factories. They are TEST-FIXTURE numbers that can be computed by hand: material A
 * 60 % at 10 EGP/kg (an invoice) and material B 40 % at 25 EGP/kg (a phone quote) cost 6 + 10 = 16 EGP per kg. Callers build them inside a
 * transaction they roll back (AssistantEvalService), so a run leaves no row behind.
 */
final class EvalFixtureBuilder
{
    /** An id that belongs to no row: a tool asked about it must answer "not found", never invent a record. */
    public const UNKNOWN_ID = '00000000-0000-4000-8000-0000000000e1';

    /** @return array<string, string> Placeholder name => value. */
    public function build(): array
    {
        $tenant = app(EnsureDefaultTenantAction::class)();
        $formula = Formula::factory()->create([
            'tenant_id' => $tenant->id,
            'unit_cost' => '18.4573',
            'unit_cost_source_id' => Source::factory()->create(['title' => 'Eval cost sheet'])->id,
            'unit_cost_confidence' => Confidence::L2SupplierTds,
        ]);
        $a = TradeMaterial::factory()->create(['trade_name' => 'Eval Material A']);
        $b = TradeMaterial::factory()->create(['trade_name' => 'Eval Material B']);
        $invoice = Source::factory()->create(['kind' => SourceKind::SupplierInvoice->value, 'title' => 'EVAL-INV-1']);
        $quote = Source::factory()->create(['kind' => SourceKind::SupplierTds->value, 'title' => 'Eval phone quote']);
        Price::factory()->create(['trade_material_id' => $a->id, 'amount' => '10', 'source_id' => $invoice->id, 'confidence' => Confidence::L1CoaBatch, 'quoted_on' => '2026-11-01']);
        Price::factory()->create(['trade_material_id' => $b->id, 'amount' => '25', 'source_id' => $quote->id, 'confidence' => Confidence::L2SupplierTds, 'quoted_on' => '2026-11-02']);

        $version = FormulaVersion::factory()->create(['formula_id' => $formula->id, 'version' => 1]);
        foreach ([[$a, '60'], [$b, '40']] as $index => [$material, $percent]) {
            FormulaLine::factory()->create(['formula_version_id' => $version->id, 'line_no' => $index + 1, 'trade_material_id' => $material->id, 'percent_ww' => $percent]);
        }
        $version->update(['status' => FormulaStatus::Approved]);

        return [
            'formulaId' => (string) $formula->id,
            'formulaVersionId' => (string) $version->id,
            'materialAId' => (string) $a->id,
            'materialBId' => (string) $b->id,
            'unknownId' => self::UNKNOWN_ID,
        ];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return ['formulaId', 'formulaVersionId', 'materialAId', 'materialBId', 'unknownId'];
    }
}
