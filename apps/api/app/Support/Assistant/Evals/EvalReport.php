<?php

namespace App\Support\Assistant\Evals;

/**
 * The result of scoring an eval run. `liveModelExercised` is true only when the answers came from a real model during this run; replay and the
 * scripted fake never set it, so a green replay can never be read as a green model.
 */
final readonly class EvalReport
{
    /**
     * @param  list<EvalVerdict>  $verdicts
     * @param  array<string, int>  $minPctByGroup  Group => least pass percentage (whole number) it needs on its own.
     */
    public function __construct(
        public string $mode,
        public string $source,
        public bool $liveModelExercised,
        public array $verdicts,
        public int $minPct,
        public array $minPctByGroup,
    ) {}

    public function total(): int
    {
        return count($this->verdicts);
    }

    public function passedCount(): int
    {
        return count(array_filter($this->verdicts, fn (EvalVerdict $verdict): bool => $verdict->passed()));
    }

    /** @return array<string, array{total: int, passed: int, min_pct: int, ok: bool}> */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->verdicts as $verdict) {
            $groups[$verdict->group] ??= ['total' => 0, 'passed' => 0, 'min_pct' => $this->minPctByGroup[$verdict->group] ?? $this->minPct, 'ok' => true];
            $groups[$verdict->group]['total']++;
            $groups[$verdict->group]['passed'] += $verdict->passed() ? 1 : 0;
        }
        foreach ($groups as $name => $group) {
            // Whole-number arithmetic: passed / total >= min / 100.
            $groups[$name]['ok'] = $group['passed'] * 100 >= $group['min_pct'] * $group['total'];
        }
        ksort($groups);

        return $groups;
    }

    /** Overall at or above the minimum, and every group at or above its own. An empty run never passes. */
    public function passed(): bool
    {
        if ($this->total() === 0 || $this->passedCount() * 100 < $this->minPct * $this->total()) {
            return false;
        }

        return ! in_array(false, array_column($this->groups(), 'ok'), true);
    }

    /** @return list<EvalVerdict> */
    public function failed(): array
    {
        return array_values(array_filter($this->verdicts, fn (EvalVerdict $verdict): bool => ! $verdict->passed()));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'source' => $this->source,
            'live_model_exercised' => $this->liveModelExercised,
            'total' => $this->total(),
            'passed_count' => $this->passedCount(),
            'min_pct' => $this->minPct,
            'passed' => $this->passed(),
            'groups' => $this->groups(),
            'failures' => array_map(fn (EvalVerdict $verdict): array => ['case' => $verdict->caseId, 'group' => $verdict->group, 'codes' => $verdict->failures], $this->failed()),
        ];
    }
}
