<?php

namespace App\Support\DTOs;

/**
 * What the server answers for one pushed entry. `status` is applied | duplicate | conflict | rejected. A duplicate is an entry whose
 * idempotency key was already answered: nothing was applied again and `originalStatus` says what the first answer was.
 */
final readonly class SyncEntryResult
{
    /**
     * @param  array<string, mixed>|null  $serverRow  conflict only: what the server holds now (null = it is not there)
     * @param  array<string, string>  $reasonParams
     */
    public function __construct(
        public string $key,
        public string $status,
        public ?string $serverVersion = null,
        public ?array $serverRow = null,
        public ?string $reason = null,
        public array $reasonParams = [],
        public ?int $conflictId = null,
        public ?string $originalStatus = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = ['idempotency_key' => $this->key, 'status' => $this->status];

        $answeredAs = $this->originalStatus ?? $this->status;
        if ($answeredAs === 'applied') {
            $out['server_version'] = $this->serverVersion;
        }
        if ($answeredAs === 'conflict') {
            $out['server_row'] = $this->serverRow;
            $out['server_version'] = $this->serverVersion;
        }
        if ($this->originalStatus !== null) {
            $out['original_status'] = $this->originalStatus;
        }
        if ($this->reason !== null) {
            $out['reason'] = $this->reason;
            $out['message'] = __($answeredAs === 'conflict' ? 'sync.conflict.'.$this->reason : 'sync.reject.'.$this->reason, $this->reasonParams);
        }
        if ($this->conflictId !== null) {
            $out['conflict_id'] = $this->conflictId;
        }

        return $out;
    }
}
