<?php

namespace App\Support\Assistant\Evals;

/** The score of one eval question: passed, or the failure codes (each one a key of `assistant_eval.failure.*`). */
final readonly class EvalVerdict
{
    /** @param  list<string>  $failures */
    public function __construct(public string $caseId, public string $group, public array $failures) {}

    public function passed(): bool
    {
        return $this->failures === [];
    }
}
