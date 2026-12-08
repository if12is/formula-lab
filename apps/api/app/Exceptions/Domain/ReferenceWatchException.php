<?php

namespace App\Exceptions\Domain;

/** Thrown by the reference watch (X-02 / X-03). Messages come from lang/{ar,en}/reference_data.php. */
class ReferenceWatchException extends BusinessRuleViolationException
{
    public function __construct(string $message, public readonly ?int $httpStatus = null)
    {
        parent::__construct($message);
    }

    public static function unreachable(string $reason, ?int $httpStatus = null): self
    {
        return new self(__('reference_data.watch.unreachable_reason', ['reason' => $reason]), $httpStatus);
    }

    public static function fixtureMissing(string $path): self
    {
        return new self(__('reference_data.watch.fixture_missing', ['path' => $path]));
    }

    public static function notAChange(): self
    {
        return new self(__('reference_data.watch.not_a_change'));
    }

    public static function alreadyAcknowledged(): self
    {
        return new self(__('reference_data.watch.already_acknowledged'));
    }
}
