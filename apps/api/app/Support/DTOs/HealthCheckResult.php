<?php

namespace App\Support\DTOs;

use App\Enums\Monitoring\HealthCheckKey;
use App\Enums\Monitoring\HealthStatus;

/**
 * The result of one check. `detail` is a translated sentence for the screen; `meta` holds operational facts only (counts, ages in minutes,
 * timestamps), never a formula, cost or price value.
 */
final readonly class HealthCheckResult
{
    /** @param  array<string, scalar|null>  $meta */
    public function __construct(
        public HealthCheckKey $key,
        public HealthStatus $status,
        public string $detail,
        public array $meta = [],
    ) {}

    /** @return array{key: string, label: string, status: string, status_label: string, detail: string, meta: array<string, scalar|null>} */
    public function toArray(): array
    {
        return [
            'key' => $this->key->value,
            'label' => $this->key->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'detail' => $this->detail,
            'meta' => $this->meta,
        ];
    }
}
