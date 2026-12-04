<?php

namespace App\Exceptions\Domain;

/** Thrown when a data-quality finding cannot be decided (P-06). Messages come from lang/{ar,en}/data_qa.php. */
class DataQaException extends BusinessRuleViolationException
{
    /** The data changed since the scan: the finding is not there any more, so there is nothing to decide. */
    public static function stale(): self
    {
        return new self(__('data_qa.exceptions.stale'));
    }

    public static function alreadyDecided(string $decision): self
    {
        return new self(__('data_qa.exceptions.already_decided', ['decision' => __("enums.data_qa_decision_kind.{$decision}")]));
    }

    /** The row the proposed fix would change is gone or is not this material's. */
    public static function fixTargetMissing(): self
    {
        return new self(__('data_qa.exceptions.fix_target_missing'));
    }
}
