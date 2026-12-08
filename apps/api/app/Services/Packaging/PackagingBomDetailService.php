<?php

namespace App\Services\Packaging;

use App\Enums\ItemKind;
use App\Models\PackagingBom;
use App\Models\PackagingBomLine;
use App\Models\SanadProduct;
use App\Models\TradeMaterial;
use App\Support\DecimalNormalizer;
use App\Support\Engine\GapText;

/** What the BOM editor shows: the BOM, its lines as typed (a figure not recorded stays null), and the lookups of the line form. */
final class PackagingBomDetailService
{
    public function __construct(private readonly PackagingRejectObservedService $observedRejects) {}

    /**
     * @return array<string, mixed>
     */
    public function bom(PackagingBom $bom): array
    {
        return [
            'id' => $bom->getKey(),
            'name' => $bom->name,
            'sku_code' => $bom->sku_code,
            'sanad_product_uuid' => $bom->sanad_product_uuid,
            'sanad_product_name' => $bom->sanad_product_uuid === null ? null : SanadProduct::query()->whereKey($bom->sanad_product_uuid)->value('name'),
            'units_per_carton' => $bom->units_per_carton,
            'cartons_per_pallet' => $bom->cartons_per_pallet,
            'note' => $bom->note,
            'fill' => [
                'nominal_ml' => $this->number($bom->fill_nominal_ml),
                'overfill_pct' => $this->number($bom->fill_overfill_pct),
                'headspace_pct' => $this->number($bom->fill_headspace_pct),
                'density_g_ml' => $this->number($bom->product_density_g_ml),
                'density_source_id' => $bom->density_source_id,
                'density_source_title' => $bom->densitySource?->title,
                'density_confidence' => $bom->density_confidence?->value,
            ],
            'image' => $bom->hasImage() ? [
                'name' => $bom->image_name,
                'mime' => $bom->image_mime,
                'size' => $bom->image_size,
                'version' => $bom->updated_at?->getTimestamp(),
            ] : null,
        ];
    }

    private function number(?string $value): ?string
    {
        return $value === null ? null : DecimalNormalizer::normalize($value);
    }

    /** @return list<array<string, mixed>> */
    public function lines(PackagingBom $bom): array
    {
        $number = fn (?string $value): ?string => $value === null ? null : DecimalNormalizer::normalize($value);

        $rows = $bom->lines()->with(['tradeMaterial', 'source'])->get();
        $observed = $this->observedRejects->reports($rows->pluck('trade_material_id')->all());

        return $rows
            ->map(fn (PackagingBomLine $line): array => [
                'id' => $line->getKey(),
                'trade_material_id' => $line->trade_material_id,
                'name' => $line->tradeMaterial->trade_name,
                'item_kind' => $line->tradeMaterial->item_kind->value,
                'neck_finish' => $line->tradeMaterial->neck_finish,
                'level' => $line->level->value,
                'qty_per_unit' => $number($line->qty_per_unit),
                'reject_pct' => $number($line->reject_pct),
                'price_egp' => $number($line->price_egp),
                'source_id' => $line->source_id,
                'source_title' => $line->source?->title,
                'confidence' => $line->confidence?->value,
                'observed_reject' => $this->observed($observed[$line->trade_material_id] ?? null),
            ])
            ->all();
    }

    /**
     * What the finished batches say the reject % is (H-04), for the line to show beside the figure typed by hand.
     *
     * @param  array<string, mixed>|null  $report  The engine's report for the component.
     * @return array<string, mixed>|null
     */
    private function observed(?array $report): ?array
    {
        return $report === null ? null : [
            'ok' => $report['ok'],
            'pct' => $report['displayPct'],
            'value' => $report['value'],
            'trace' => $report['trace'],
            'totals' => $report['totals'],
            'confidence' => $report['value']['confidence'] ?? null,
            'valid_from' => $report['value']['validFrom'] ?? null,
            'missing' => array_map(fn (array $gap): array => GapText::present($gap), $report['missing']),
            'warnings' => $report['warnings'],
        ];
    }

    /** @return list<array{value: string, label: string, description: string}> Every packaging component the library has, to pick a line from. */
    public function componentOptions(): array
    {
        return TradeMaterial::query()->packaging()->orderBy('trade_name')->get()
            ->map(fn (TradeMaterial $item): array => [
                'value' => $item->getKey(),
                'label' => $item->trade_name,
                'description' => collect([$item->item_kind->label(), $item->item_kind === ItemKind::Container || $item->neck_finish !== null ? $item->neck_finish : null])->filter()->implode(' · '),
            ])
            ->all();
    }
}
