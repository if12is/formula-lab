<?php

namespace App\Services\Sync;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Sync\SyncConflictReason;
use App\Enums\Sync\SyncConflictState;
use App\Enums\Sync\SyncResolution;
use App\Http\Filters\ListQuery;
use App\Models\SyncConflict;
use App\Models\User;
use App\Support\Sync\SyncFieldGuard;
use App\Support\Sync\SyncStateReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Read side of the conflicts screen (V-07): every parked sync conflict of the install's tenant with both sides, record by record, its reason and
 * its decision; filtered, sorted and paginated. Columns the role may not see (U-07) are blanked before they leave the server.
 */
final class SyncConflictListService
{
    public function __construct(
        private readonly EnsureDefaultTenantAction $defaultTenant,
        private readonly SyncFieldGuard $fields,
        private readonly SyncStateReader $state,
    ) {}

    /**
     * The whole `list` prop for /sync/conflicts.
     *
     * @return array<string, mixed>
     */
    public function list(Request $request): array
    {
        $hidden = $this->fields->hiddenColumns($request->user());
        $tables = array_values(array_filter(array_keys($this->state->schema()->tables), fn (string $table): bool => $this->state->schema()->tables[$table]['mutable']));

        return ListQuery::for($this->listing(), $request)
            ->search(['subject', 'device_id', 'table_name'], 'sync.search_placeholder')
            ->select('state', SyncConflictState::class, labelKey: 'sync.filters.state')
            ->select('reason', SyncConflictReason::class, labelKey: 'sync.filters.reason')
            ->select('table_name', array_map(fn (string $table): array => ['value' => $table, 'labelKey' => "sync.tables.{$table}"], $tables), labelKey: 'sync.filters.table')
            ->select('device_id', $this->deviceOptions(), labelKey: 'sync.filters.device')
            ->select('decision', SyncResolution::class, labelKey: 'sync.filters.decision')
            ->dateRange('detected_at', labelKey: 'sync.filters.detected_at')
            ->sortable(['detected' => 'detected_at', 'table' => 'table_name', 'reason', 'state', 'device' => 'device_id'], default: 'detected', direction: 'desc', labelPrefix: 'sync.sorts')
            ->perPage((int) config('sync.list_per_page'), [10, 25, 50, 100])
            ->paginate(fn (SyncConflict $conflict): array => $this->row($conflict, $hidden));
    }

    /** @return Builder<SyncConflict> */
    private function listing(): Builder
    {
        $derived = SyncConflict::query()
            ->select('sync_conflicts.*')
            ->selectRaw("coalesce(sync_conflicts.local_state->'entries'->0->'payload'->>'code', sync_conflicts.local_state->'entries'->0->'payload'->>'name', sync_conflicts.record_id::text) as subject")
            ->selectRaw("case when d.id is null then 'open' else 'resolved' end as state")
            ->selectRaw('d.decision as decision')
            ->selectRaw('d.decided_at as decided_at')
            ->selectRaw('d.reason as decision_reason')
            ->selectRaw('d.user_id as decided_by')
            ->leftJoin('sync_conflict_decisions as d', 'd.sync_conflict_id', '=', 'sync_conflicts.id')
            ->where('sync_conflicts.tenant_id', ($this->defaultTenant)()->getKey());

        return SyncConflict::query()->fromSub($derived, 'sync_conflicts');
    }

    /** @return list<array{value: string, label: string}> */
    private function deviceOptions(): array
    {
        return SyncConflict::query()->where('tenant_id', ($this->defaultTenant)()->getKey())->distinct()->orderBy('device_id')->pluck('device_id')
            ->map(fn (string $device): array => ['value' => $device, 'label' => $device])->values()->all();
    }

    /**
     * @param  array<string, list<string>>  $hidden
     * @return array<string, mixed>
     */
    private function row(SyncConflict $conflict, array $hidden): array
    {
        $attributes = $conflict->getAttributes();
        $entries = (array) $conflict->local_state['entries'];
        $serverRows = [];
        foreach ((array) ($conflict->server_state['rows'] ?? []) as $state) {
            $serverRows["{$state['table']}/{$state['record_id']}"] = $state;
        }

        $records = [];
        foreach ($entries as $entry) {
            $key = "{$entry['table']}/{$entry['record_id']}";
            $server = $serverRows[$key]['row'] ?? null;
            $records[] = [
                'table' => $entry['table'],
                'record_id' => $entry['record_id'],
                'op' => $entry['op'],
                'is_root' => $entry['key'] === $conflict->local_state['root'],
                'is_offender' => $entry['key'] === $conflict->idempotency_key,
                'related' => false,
                'local' => $this->fields->redact($entry['table'], $entry['payload'], $hidden),
                'server' => $this->fields->redact($entry['table'], $server, $hidden),
                'changed' => $this->changed($entry['payload'], $server),
                'hidden' => $hidden[$entry['table']] ?? [],
            ];
            unset($serverRows[$key]);
        }
        foreach ($serverRows as $state) {
            $records[] = [
                'table' => $state['table'], 'record_id' => $state['record_id'], 'op' => null, 'is_root' => false, 'is_offender' => false, 'related' => true,
                'local' => null, 'server' => $this->fields->redact($state['table'], $state['row'], $hidden), 'changed' => [], 'hidden' => $hidden[$state['table']] ?? [],
            ];
        }

        $state = (string) ($attributes['state'] ?? 'open');
        $root = collect($entries)->first(fn (array $entry): bool => $entry['key'] === $conflict->local_state['root']);
        $blind = $this->fields->touchesHiddenIn($entries, $hidden);

        return [
            'id' => (int) $conflict->getKey(),
            'table' => $conflict->table_name,
            'record_id' => $conflict->record_id,
            'subject' => (string) ($attributes['subject'] ?? $conflict->record_id),
            'device_id' => $conflict->device_id,
            'reason' => $conflict->reason->value,
            'state' => $state,
            'base_version' => $conflict->base_version,
            'server_version' => $conflict->server_version,
            'detected_at' => $conflict->detected_at->toIso8601String(),
            'records' => $records,
            'mergeable' => $this->mergeable($root, $hidden),
            'decidable' => $state === 'open' && ! $blind,
            'hidden_for_you' => $blind,
            'decision' => $state === 'open' ? null : [
                'kind' => $attributes['decision'],
                'reason' => $attributes['decision_reason'],
                'at' => Carbon::parse((string) $attributes['decided_at'])->toIso8601String(),
                'by' => $attributes['decided_by'] === null ? null : User::query()->whereKey($attributes['decided_by'])->value('name'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $local
     * @param  array<string, mixed>|null  $server
     * @return list<string> the columns whose values differ between the two sides
     */
    private function changed(?array $local, ?array $server): array
    {
        if ($local === null || $server === null) {
            return [];
        }

        return array_values(array_filter(array_keys($local), fn (string $column): bool => ($local[$column] ?? null) !== ($server[$column] ?? null)));
    }

    /**
     * @param  array<string, mixed>|null  $root
     * @param  array<string, list<string>>  $hidden
     * @return array<string, string|null>|null the columns a person may write by hand, with the device's values
     */
    private function mergeable(?array $root, array $hidden): ?array
    {
        if ($root === null || $root['payload'] === null || isset($hidden[$root['table']])) {
            return null;
        }
        $columns = (array) config("sync.mergeable_columns.{$root['table']}", []);

        return $columns === [] ? null : array_intersect_key($root['payload'], array_flip($columns));
    }
}
