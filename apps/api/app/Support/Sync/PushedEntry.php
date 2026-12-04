<?php

namespace App\Support\Sync;

/** One outbox entry of a push, as the device sent it. */
final readonly class PushedEntry
{
    /** @param  array<string, mixed>|null  $payload */
    public function __construct(
        public string $key,
        public string $table,
        public string $recordId,
        public string $op,
        public ?array $payload,
        public ?string $baseVersion,
    ) {}

    public function isDelete(): bool
    {
        return $this->op === 'delete';
    }

    /** @return array{key: string, table: string, record_id: string, op: string, payload: array<string, mixed>|null, base_version: string|null} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'table' => $this->table, 'record_id' => $this->recordId, 'op' => $this->op, 'payload' => $this->payload, 'base_version' => $this->baseVersion];
    }

    /** @param  array{key: string, table: string, record_id: string, op: string, payload: array<string, mixed>|null, base_version: string|null}  $data */
    public static function fromArray(array $data): self
    {
        return new self($data['key'], $data['table'], $data['record_id'], $data['op'], $data['payload'], $data['base_version']);
    }
}
