<?php

namespace App\Support\DTOs;

use App\Enums\Monitoring\HealthStatus;

/** All checks of one run and the overall verdict. `ready` is false only when a critical check is failing. */
final readonly class HealthReport
{
    /** @param  list<HealthCheckResult>  $results */
    public function __construct(
        public array $results,
        public HealthStatus $overall,
        public bool $ready,
        public string $checkedAt,
    ) {}

    /** @return array{overall: string, overall_label: string, ready: bool, checked_at: string, checks: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'overall' => $this->overall->value,
            'overall_label' => $this->overall->label(),
            'ready' => $this->ready,
            'checked_at' => $this->checkedAt,
            'checks' => array_map(fn (HealthCheckResult $result): array => $result->toArray(), $this->results),
        ];
    }

    /**
     * What the public probe may show: no detail text, no timestamps of internal jobs, no counts.
     *
     * @return array{status: string, ready: bool, checks: array<string, string>}
     */
    public function toPublicArray(): array
    {
        $checks = [];
        foreach ($this->results as $result) {
            $checks[$result->key->value] = $result->status->value;
        }

        return ['status' => $this->overall->value, 'ready' => $this->ready, 'checks' => $checks];
    }
}
