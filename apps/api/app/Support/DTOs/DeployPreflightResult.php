<?php

namespace App\Support\DTOs;

/**
 * The verdict of `deploy:preflight`. `blocked` are pending destructive migrations without a marker and reason; `approved` carry one.
 * `backupProblem` is a translated reason when a fresh backup was required and there is none. A fresh install (nothing migrated yet) has
 * nothing to lose, so its destructive-operation scan is skipped.
 */
final readonly class DeployPreflightResult
{
    /**
     * @param  list<string>  $pending
     * @param  list<MigrationScan>  $blocked
     * @param  list<MigrationScan>  $approved
     */
    public function __construct(
        public array $pending,
        public bool $freshInstall,
        public array $blocked,
        public array $approved,
        public bool $backupRequired,
        public ?string $backupProblem,
    ) {}

    public function passed(): bool
    {
        return $this->blocked === [] && $this->backupProblem === null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'passed' => $this->passed(),
            'pending' => $this->pending,
            'fresh_install' => $this->freshInstall,
            'blocked' => array_map(fn (MigrationScan $scan): array => $scan->toArray(), $this->blocked),
            'approved' => array_map(fn (MigrationScan $scan): array => $scan->toArray(), $this->approved),
            'backup_required' => $this->backupRequired,
            'backup_problem' => $this->backupProblem,
        ];
    }
}
