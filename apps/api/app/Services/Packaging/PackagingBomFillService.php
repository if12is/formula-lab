<?php

namespace App\Services\Packaging;

use App\Actions\Packaging\UpdatePackagingBomFillAction;
use App\Enums\ItemKind;
use App\Exceptions\Domain\EngineException;
use App\Models\PackagingBom;
use App\Models\PackagingBomLine;
use App\Support\DecimalNormalizer;
use App\Support\Engine\EngineRunner;
use App\Support\Engine\GapText;

/**
 * The fill spec of a packaging BOM (H-06 / H-07): saves it, and asks the engine for the actual fill (nominal + overfill), its mL and g by the
 * measured density, and whether it fits the container with the headspace. This class gathers the stored figures with their sources and words
 * the answer; it adds, multiplies, converts and compares nothing. A figure not recorded comes back as a gap in `missing`, never as a zero.
 */
final class PackagingBomFillService
{
    private const GAP_SUBJECTS = 'packaging.bom.gap_subjects';

    public function __construct(
        private readonly EngineRunner $engine,
        private readonly UpdatePackagingBomFillAction $updateFill,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function save(PackagingBom $bom, array $data): PackagingBom
    {
        return ($this->updateFill)($bom, $data);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function preview(PackagingBom $bom): array
    {
        $bom->loadMissing('densitySource');
        $container = $this->container($bom);
        $containerName = $container?->tradeMaterial->trade_name;

        $empty = [
            'state' => 'empty', 'nominal_ml' => null, 'overfill_pct' => null, 'actual' => null, 'overfill' => null, 'volume_ml' => null, 'mass_g' => null,
            'check' => null, 'container' => $this->containerInfo($container), 'density' => $this->densityInfo($bom),
            'missing' => [], 'warnings' => [], 'entities' => [], 'sources' => [],
        ];

        if ($bom->fill_nominal_ml === null) {
            return [...$empty, 'missing' => GapText::all([['property' => 'nominal', 'reason' => 'input.missing']], [], self::GAP_SUBJECTS)];
        }

        $answer = $this->engine->run('packaging-fill', array_filter([
            'containerId' => $container === null ? null : (string) $container->trade_material_id,
            'nominal' => ['value' => DecimalNormalizer::normalize($bom->fill_nominal_ml), 'unit' => 'mL'],
            'overfillPct' => $bom->fill_overfill_pct === null ? null : DecimalNormalizer::normalize($bom->fill_overfill_pct),
            'productDensity' => $this->densityValue($bom),
            'brimfulMl' => $this->brimful($container),
            'headspace' => $bom->fill_headspace_pct === null ? null : ['kind' => 'pct', 'value' => DecimalNormalizer::normalize($bom->fill_headspace_pct)],
        ], fn (mixed $part): bool => $part !== null));

        $gaps = [];
        $warnings = [];
        foreach (['actual', 'both'] as $part) {
            if (is_array($answer[$part] ?? null)) {
                $warnings = [...$warnings, ...array_values($answer[$part]['warnings'] ?? [])];
                if (($answer[$part]['ok'] ?? false) !== true) {
                    $gaps = [...$gaps, ...array_values($answer[$part]['missing'] ?? [])];
                }
            }
        }
        $check = $answer['check'] ?? null;
        if (is_array($check)) {
            $warnings = [...$warnings, ...array_values($check['warnings'] ?? [])];
            $gaps = [...$gaps, ...array_values($check['missing'] ?? [])];
        }
        $names = $containerName === null ? [] : [(string) $container->trade_material_id => $containerName];

        $actualOk = ($answer['actual']['ok'] ?? false) === true;
        $bothOk = ($answer['both']['ok'] ?? false) === true;
        $complete = $actualOk && $bothOk && is_array($check) && ($check['status'] ?? 'UNKNOWN') !== 'UNKNOWN';

        return [
            ...$empty,
            'state' => $complete ? 'ok' : 'incomplete',
            'nominal_ml' => ['value' => DecimalNormalizer::normalize($bom->fill_nominal_ml), 'unit' => 'mL'],
            'overfill_pct' => $bom->fill_overfill_pct === null ? null : DecimalNormalizer::normalize($bom->fill_overfill_pct),
            'actual' => $actualOk ? $answer['actual']['value']['actual'] : null,
            'overfill' => $actualOk ? $answer['actual']['value']['overfill'] : null,
            'volume_ml' => $bothOk ? $answer['both']['value']['mL'] : null,
            'mass_g' => $bothOk ? $answer['both']['value']['g'] : null,
            'check' => is_array($check) ? [
                'status' => $check['status'],
                'headspace_ml' => $check['headspaceMl'] ?? null,
                'usable_ml' => $check['usableMl'] ?? null,
                'margin_ml' => $check['marginMl'] ?? null,
                'fill_pct' => $check['fillPctOfBrimful'] ?? null,
            ] : null,
            'missing' => GapText::all($this->unique($gaps), $names, self::GAP_SUBJECTS),
            'warnings' => array_values(array_unique($warnings)),
            'entities' => array_map(fn (string $name): array => ['label' => $name], $names),
            'sources' => array_filter([
                (string) $bom->density_source_id => $bom->densitySource === null ? null : ['title' => $bom->densitySource->title],
                (string) $container?->tradeMaterial->packaging_source_id => $container?->tradeMaterial->packagingSource === null ? null : ['title' => $container->tradeMaterial->packagingSource->title],
            ]),
        ];
    }

    /** The first container line of the BOM: its brimful capacity is what the fill must fit. */
    private function container(PackagingBom $bom): ?PackagingBomLine
    {
        return $bom->lines()->with('tradeMaterial.packagingSource')->get()
            ->first(fn (PackagingBomLine $line): bool => $line->tradeMaterial->item_kind === ItemKind::Container);
    }

    /** @return array<string, mixed>|null */
    private function containerInfo(?PackagingBomLine $line): ?array
    {
        if ($line === null) {
            return null;
        }
        $material = $line->tradeMaterial;

        return [
            'name' => $material->trade_name,
            'brimful_ml' => $material->brimful_capacity_ml === null ? null : DecimalNormalizer::normalize($material->brimful_capacity_ml),
            'confidence' => $material->packaging_confidence?->value,
            'source_title' => $material->packagingSource?->title,
        ];
    }

    /** @return array<string, mixed>|null */
    private function densityInfo(PackagingBom $bom): ?array
    {
        return $bom->product_density_g_ml === null ? null : [
            'value' => DecimalNormalizer::normalize($bom->product_density_g_ml),
            'confidence' => $bom->density_confidence?->value,
            'source_title' => $bom->densitySource?->title,
        ];
    }

    /** @return array<string, mixed>|null */
    private function densityValue(PackagingBom $bom): ?array
    {
        return $bom->product_density_g_ml === null ? null : [
            'value' => DecimalNormalizer::normalize($bom->product_density_g_ml),
            'unit' => 'g/mL',
            'sourceId' => (string) $bom->density_source_id,
            'confidence' => $bom->density_confidence?->value,
            'validFrom' => $bom->densitySource?->retrieved_at?->toDateString() ?? '',
        ];
    }

    /** @return array<string, mixed>|null */
    private function brimful(?PackagingBomLine $line): ?array
    {
        $material = $line?->tradeMaterial;

        return $material === null || $material->brimful_capacity_ml === null ? null : [
            'value' => DecimalNormalizer::normalize($material->brimful_capacity_ml),
            'unit' => 'mL',
            'sourceId' => (string) $material->packaging_source_id,
            'confidence' => $material->packaging_confidence?->value,
            'validFrom' => $material->packagingSource?->retrieved_at?->toDateString() ?? '',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $gaps
     * @return list<array<string, mixed>>
     */
    private function unique(array $gaps): array
    {
        return array_values(collect($gaps)->unique(fn (array $gap): string => ($gap['materialId'] ?? '').'|'.$gap['property'].'|'.$gap['reason'])->all());
    }
}
