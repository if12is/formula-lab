<?php

namespace App\Actions\Quality;

use App\Enums\Quality\MeasurementKind;
use App\Enums\Quality\MeasurementSource;
use App\Models\PerformanceMeasurement;
use App\Support\Clock\Clock;

/** Appends one measurement (W-03): what, how much (or why it could not be measured), from which source, and when the clock said it happened. */
final class RecordMeasurementAction
{
    public function __construct(private readonly Clock $clock) {}

    /**
     * @param  array{formula_id?: string|null, formula_version_id?: string|null, production_batch_id?: string|null}  $subject
     * @param  array<string, mixed>  $context
     */
    public function __invoke(string $tenantId, MeasurementKind $kind, array $subject, ?string $value, ?string $reason, MeasurementSource $source, ?string $sourceRef, array $context, ?int $userId): PerformanceMeasurement
    {
        return PerformanceMeasurement::query()->create([
            'tenant_id' => $tenantId,
            'kind' => $kind,
            'formula_id' => $subject['formula_id'] ?? null,
            'formula_version_id' => $subject['formula_version_id'] ?? null,
            'production_batch_id' => $subject['production_batch_id'] ?? null,
            'value' => $value,
            'unit' => $kind->unit(),
            'reason' => $value === null ? $reason : null,
            'source_kind' => $source,
            'source_ref' => $sourceRef,
            'context' => $context,
            'measured_at' => $this->clock->now(),
            'recorded_by' => $userId,
        ]);
    }
}
