<?php

namespace App\Support\DTOs;

/**
 * What the preflight found in one pending migration file: the destructive operations inside its up() method (keys of
 * monitoring.deploy.destructive_patterns) and the reason written after the approval marker, if the file carries one.
 */
final readonly class MigrationScan
{
    /** @param  list<string>  $operations */
    public function __construct(
        public string $name,
        public array $operations,
        public bool $hasMarker,
        public ?string $markerReason,
    ) {}

    public function isDestructive(): bool
    {
        return $this->operations !== [];
    }

    /** A marker counts only with a reason: an empty marker is a rubber stamp. */
    public function isApproved(): bool
    {
        return $this->hasMarker && $this->markerReason !== null && $this->markerReason !== '';
    }

    /** @return array{name: string, operations: list<string>, marker: bool, reason: string|null, approved: bool} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'operations' => $this->operations, 'marker' => $this->hasMarker, 'reason' => $this->markerReason, 'approved' => $this->isApproved()];
    }
}
