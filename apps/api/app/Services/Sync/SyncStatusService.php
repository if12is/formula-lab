<?php

namespace App\Services\Sync;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Models\SyncChange;
use App\Models\SyncConflict;
use App\Models\SyncConflictDecision;
use App\Models\SyncEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** V-07: what the sync is doing right now, for `php artisan sync:status`, the scheduler's log line and the conflicts screen: the feed head, entries by answer, open conflicts, and each device's last push. */
final class SyncStatusService
{
    public function __construct(private readonly EnsureDefaultTenantAction $defaultTenant) {}

    /**
     * @return array{head_seq: int, entries: array<string, int>, open_conflicts: int, resolved_conflicts: int, devices: list<array{device_id: string, tenant_id: string, last_push_at: string|null, entries: int, applied: int, conflicts: int, rejected: int}>}
     */
    public function all(): array
    {
        return $this->build(null);
    }

    /**
     * The same, for the install's own tenant (the screen: no accounts exist yet, U-01).
     *
     * @return array{head_seq: int, entries: array<string, int>, open_conflicts: int, resolved_conflicts: int, devices: list<array{device_id: string, tenant_id: string, last_push_at: string|null, entries: int, applied: int, conflicts: int, rejected: int}>}
     */
    public function summary(): array
    {
        return $this->build(($this->defaultTenant)()->getKey());
    }

    /**
     * @return array{head_seq: int, entries: array<string, int>, open_conflicts: int, resolved_conflicts: int, devices: list<array{device_id: string, tenant_id: string, last_push_at: string|null, entries: int, applied: int, conflicts: int, rejected: int}>}
     */
    private function build(?string $tenantId): array
    {
        $entries = SyncEntry::query()->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId));
        $conflicts = SyncConflict::query()->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId));
        $decided = SyncConflictDecision::query()->whereIn('sync_conflict_id', (clone $conflicts)->select('id'))->count();
        $total = (clone $conflicts)->count();

        $devices = (clone $entries)->select('tenant_id', 'device_id')
            ->selectRaw('count(*) as entries')
            ->selectRaw("count(*) filter (where status = 'applied') as applied")
            ->selectRaw("count(*) filter (where status = 'conflict') as conflicts")
            ->selectRaw("count(*) filter (where status = 'rejected') as rejected")
            ->selectRaw('max(received_at) as last_push_at')
            ->groupBy('tenant_id', 'device_id')->orderBy('device_id')->get();

        return [
            'head_seq' => (int) SyncChange::query()->max('seq'),
            'entries' => (clone $entries)->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status')->map(fn ($count): int => (int) $count)->all(),
            'open_conflicts' => $total - $decided,
            'resolved_conflicts' => $decided,
            'devices' => $devices->map(fn ($row): array => [
                'device_id' => $row->device_id,
                'tenant_id' => $row->tenant_id,
                'last_push_at' => $row->last_push_at === null ? null : Carbon::parse($row->last_push_at)->toIso8601String(),
                'entries' => (int) $row->entries,
                'applied' => (int) $row->applied,
                'conflicts' => (int) $row->conflicts,
                'rejected' => (int) $row->rejected,
            ])->all(),
        ];
    }
}
