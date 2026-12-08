<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\IfraLimitKind;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Enums\TradeMaterialStatus;
use App\Models\CosingEntry;
use App\Models\Formula;
use App\Models\IfraCategory;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Models\MaterialComposition;
use App\Models\ProductFamily;
use App\Models\ReferenceImport;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo and e2e only (N-03, M-05, N-10): FICTIONAL reference rows (CAS "RC-000x", document version "SYNTHETIC N-03 DEMO") and a few skincare
 * formulas whose materials contain them, so the regulatory screening can be walked in a browser: a prohibited substance (FAIL), a
 * restricted one with and without a decided basis (UNKNOWN "basis unknown"), a preservative written "as acid" (UNKNOWN "basis qualified"),
 * a multi-CAS entry that shares one limit, and IFRA limits per category. Nothing here is regulatory data: the substances, limits and
 * standards stand for nothing real. Safe to run again. Run with `php artisan db:seed --class=ReferenceComplianceDemoSeeder`.
 */
class ReferenceComplianceDemoSeeder extends Seeder
{
    public const VERSION = 'SYNTHETIC N-03 DEMO';

    private const LOCK_KEY = 'reference-compliance-demo-seeder';

    public function run(FormulaVersionService $versions): void
    {
        $this->call(ProductFamilySeeder::class);

        DB::transaction(function () use ($versions): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);

            if (CosingEntry::query()->where('document_version', self::VERSION)->exists()) {
                return;
            }

            $this->reference();
            $this->formulas($versions);
        });
    }

    private function reference(): void
    {
        $import = fn (ReferenceDataset $dataset): ReferenceImport => ReferenceImport::factory()->create(['dataset' => $dataset, 'document_version' => self::VERSION, 'file_name' => 'synthetic-n03-demo']);
        $imports = [
            'II' => $import(ReferenceDataset::CosingAnnexII),
            'III' => $import(ReferenceDataset::CosingAnnexIII),
            'V' => $import(ReferenceDataset::CosingAnnexV),
            'VI' => $import(ReferenceDataset::CosingAnnexVI),
        ];

        // [annex, ref, name, [CAS], raw limit, plain number, product-type text]
        $cosing = [
            [CosingAnnex::II, '9001', 'Synthetic banned substance', ['RC-0001'], null, null, null],
            [CosingAnnex::III, '9002', 'Synthetic restricted substance', ['RC-0002'], '0.5 %', '0.5', null],
            [CosingAnnex::V, '9003', 'Synthetic acid preservative', ['RC-0003'], '2% (acid)', null, null],
            [CosingAnnex::V, '9004', 'Synthetic plain preservative', ['RC-0004'], '0.3%', '0.3', null],
            [CosingAnnex::VI, '9005', 'Synthetic UV filter pair', ['RC-0005', 'RC-0006'], '6 %', '6', null],
            [CosingAnnex::III, '9006', 'Synthetic hair-only substance', ['RC-0009'], '1%', '1', 'Hair products'],
        ];

        foreach ($cosing as [$annex, $ref, $name, $cas, $raw, $percent, $productType]) {
            CosingEntry::factory()->create([
                'annex' => $annex, 'ref_number' => $ref, 'entry_key' => $ref.':n03demo', 'chemical_name' => $name, 'inci_name' => strtoupper($name),
                'cas_raw' => implode(' / ', $cas), 'cas_numbers' => $cas, 'max_concentration_raw' => $raw, 'max_percent' => $percent,
                'product_type' => $productType, 'other' => $ref === '9004' ? 'Not to be used in aerosol dispensers' : null,
                'document_version' => self::VERSION, 'source_url' => 'https://example.test/synthetic-n03-demo', 'row_hash' => hash('sha256', $name),
                'first_import_id' => $imports[$annex->value]->id, 'last_import_id' => $imports[$annex->value]->id,
            ]);
        }

        $standards = ReferenceImport::factory()->create(['dataset' => ReferenceDataset::IfraStandards, 'document_version' => self::VERSION, 'file_name' => 'synthetic-n03-demo']);
        $categories = ReferenceImport::factory()->create(['dataset' => ReferenceDataset::IfraCategories, 'document_version' => self::VERSION, 'file_name' => 'synthetic-n03-demo']);

        foreach (['4' => ['4', 1], '5A' => ['5', 5], '5B' => ['5', 6], '10A' => ['10', 14]] as $code => [$group, $position]) {
            IfraCategory::query()->firstOrCreate(['code' => $code], [
                'group_code' => $group, 'position' => $position, 'description' => 'Synthetic category '.$code, 'source_url' => 'https://example.test/synthetic-n03-demo',
                'retrieved_at' => '2026-12-04', 'document_version' => self::VERSION, 'confidence' => 'L4_regulatory_db', 'last_import_id' => $categories->id,
            ]);
        }

        $standard = fn (string $key, string $name, array $cas, array $types, array $over = []): IfraStandard => IfraStandard::factory()->create([
            'standard_key' => $key, 'name' => $name, 'cas_numbers' => $cas, 'cas_text' => implode(', ', $cas), 'types' => $types, 'document_version' => self::VERSION,
            'first_import_id' => $standards->id, 'last_import_id' => $standards->id, ...$over,
        ]);

        $limited = $standard('IFRA_STD_N03A', 'Synthetic fragrance ingredient', ['RC-0007'], ['restriction'], ['restriction_notes' => 'Synthetic demo note']);
        foreach (['4' => [IfraLimitKind::Limit, '1.2', '1.2'], '5A' => [IfraLimitKind::Limit, '0.8', '0.8'], '5B' => [IfraLimitKind::SeeNotebox, null, 'See Notebox'], '10A' => [IfraLimitKind::NoRestriction, null, 'No restriction']] as $category => [$kind, $percent, $raw]) {
            IfraStandardLimit::factory()->create(['ifra_standard_id' => $limited->id, 'category_code' => $category, 'kind' => $kind, 'limit_percent' => $percent, 'raw_text' => $raw]);
        }
        $standard('IFRA_STD_N03B', 'Synthetic banned fragrance ingredient', ['RC-0008'], ['prohibition'], ['prohibition_notes' => 'Synthetic demo prohibition']);
    }

    private function formulas(FormulaVersionService $versions): void
    {
        $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
        $coa = Source::factory()->create(['kind' => 'coa', 'title' => 'Reference demo composition certificate', 'retrieved_at' => '2026-03-01']);
        $family = ProductFamily::query()->where('code', 'lotion')->firstOrFail();

        $banned = $this->material('Zz Ref Banned Base', 'Additive', $coa, [['RC-0001', 'SYNTHETIC BANNED', '40'], ['7732-18-5', 'AQUA', '60']]);
        $restricted = $this->material('Zz Ref Restricted Base', 'Additive', $coa, [['RC-0002', 'SYNTHETIC RESTRICTED', '20'], ['7732-18-5', 'AQUA', '80']]);
        $preserved = $this->material('Zz Ref Preservative Blend', 'Preservative', $coa, [['RC-0003', 'SYNTHETIC ACID PRESERVATIVE', '50'], ['RC-0004', 'SYNTHETIC PLAIN PRESERVATIVE', '10'], ['7732-18-5', 'AQUA', '40']]);
        $uv = $this->material('Zz Ref UV Pair', 'UV filter', $coa, [['RC-0005', 'SYNTHETIC UV A', '30'], ['RC-0006', 'SYNTHETIC UV B', '30'], ['7732-18-5', 'AQUA', '40']]);
        $oil = $this->material('Zz Ref Fragrance Oil', 'Fragrance', $coa, [['RC-0007', 'SYNTHETIC FRAGRANCE INGREDIENT', '10'], ['TEST-OIL', 'PARFUM', '90']], fragrance: true);
        $banOil = $this->material('Zz Ref Banned Oil', 'Fragrance', $coa, [['RC-0008', 'SYNTHETIC BANNED FRAGRANCE', '5'], ['TEST-OIL', 'PARFUM', '95']], fragrance: true);
        $water = $this->material('Zz Ref Water', 'Solvent', $coa, [['7732-18-5', 'AQUA', '100']]);

        $formula = fn (string $code, string $name, array $lines, ?string $ifra = null): Formula => tap(
            Formula::query()->create(['tenant_id' => $tenant->getKey(), 'code' => $code, 'name' => $name, 'product_type' => $family->code, 'product_family_id' => $family->getKey(), 'ifra_category' => $ifra]),
            fn (Formula $created) => $versions->createVersion($created, $lines, null),
        );
        $qs = ['trade_material_id' => $water->getKey(), 'percent_ww' => null, 'is_qs' => true];

        // RC-0001 = 3 x 40/100 = 1.2 (Annex II: prohibited): FAIL.
        $formula('REF-BANNED', 'Lotion with a prohibited substance (screens)', [['trade_material_id' => $banned->getKey(), 'percent_ww' => '3'], $qs]);
        // RC-0002 = 2 x 20/100 = 0.4 against 0.5 % in Annex III; w/w by the owner decision of 2026-12-07: PASS, margin 0.1.
        $formula('REF-RESTRICTED', 'Lotion with a restricted substance (screens)', [['trade_material_id' => $restricted->getKey(), 'percent_ww' => '2'], $qs]);
        // RC-0003 = 2 x 50/100 = 1 (written "as acid": UNKNOWN); RC-0004 = 2 x 10/100 = 0.2 (plain 0.3 %, w/w by the owner decision: PASS, margin 0.1).
        $formula('REF-PRESERVED', 'Lotion with preservatives (screens)', [['trade_material_id' => $preserved->getKey(), 'percent_ww' => '2'], $qs]);
        // RC-0007 = 8 x 10/100 = 0.8 against IFRA 0.8 % (category 5A): PASS, margin 0; under category 4 (1.2 %) PASS too.
        $formula('REF-IFRA', 'Lotion with a fragrance oil, category 5A (screens)', [['trade_material_id' => $oil->getKey(), 'percent_ww' => '8'], $qs], '5A');
        // RC-0008 prohibited by an IFRA standard: FAIL whatever the category.
        $formula('REF-IFRA-BANNED', 'Lotion with a banned fragrance ingredient (screens)', [['trade_material_id' => $banOil->getKey(), 'percent_ww' => '1'], $qs], '4');
        // UV pair: RC-0005 = RC-0006 = 2 x 30/100 = 0.6 each, against one shared 6 %: sum of ratios 0.1 + 0.1 = 0.2 -> PASS (w/w by the owner decision).
        $formula('REF-UV', 'Lotion with UV filters (screens)', [['trade_material_id' => $uv->getKey(), 'percent_ww' => '2'], $qs]);
    }

    /**
     * @param  list<array{0: string|null, 1: string|null, 2: string}>  $components  [cas, inci, % w/w]
     */
    private function material(string $name, string $function, Source $source, array $components, bool $fragrance = false): TradeMaterial
    {
        $material = TradeMaterial::factory()->mixture()->create([
            'trade_name' => $name, 'function' => $function, 'status' => TradeMaterialStatus::Active,
            'composition_complete' => true, 'is_fragrance' => $fragrance,
        ]);

        foreach ($components as [$cas, $inci, $pct]) {
            MaterialComposition::factory()->create(['trade_material_id' => $material->getKey(), 'cas' => $cas, 'inci' => $inci, 'pct_ww' => $pct, 'source_id' => $source->getKey(), 'confidence' => Confidence::L1CoaBatch, 'valid_from' => '2026-03-01']);
        }

        return $material;
    }
}
