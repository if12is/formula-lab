<?php

namespace App\Services\Sanad;

use App\Enums\Sanad\SanadEntity;
use App\Exceptions\Domain\SanadIntegrationException;
use App\Integrations\Sanad\SanadClient;
use App\Models\SanadSyncCursor;
use App\Support\DTOs\SanadPage;
use App\Support\DTOs\SanadPullResult;
use App\Support\Sanad\SanadFeedRow;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * G-06: the suppliers and purchases feeds of Sanad (contract 4.1) read over LAN into the read-only mirror, incrementally.
 * Each page goes through the same SanadChangesService a push uses, so a pulled and a pushed purchase end in the same cache and ref
 * (a tombstone removes the purchase's lines / marks the supplier deleted). Nothing is ever written back to Sanad.
 *
 * Where a run stopped is kept per tenant and entity (sanad_sync_cursors): a run cut short by the page limit continues from its
 * cursor; a run read to the end remembers the newest `updated_at` it saw and the next one asks only for what changed since
 * (`updated_since`; a boundary row read twice is harmless, applying is idempotent). A page that fails leaves the cursor where the
 * last good page put it, and the failure is recorded on the cursor row.
 */
final class SanadPurchaseSyncService
{
    /** Suppliers first, so a purchase finds its supplier name when it is shown. */
    private const ENTITIES = [SanadEntity::Supplier, SanadEntity::Purchase];

    public function __construct(
        private readonly SanadClient $client,
        private readonly SanadChangesService $changes,
    ) {}

    /**
     * @param  bool  $full  Forget where the last run stopped and read everything again.
     *
     * @throws SanadIntegrationException
     */
    public function pull(string $tenantId, bool $full = false): SanadPullResult
    {
        $maxPages = (int) config('sanad.client.max_pages_per_pull');
        $accepted = $conflicts = $pages = 0;
        $hasMore = false;
        $cursors = [];

        foreach (self::ENTITIES as $entity) {
            $state = SanadSyncCursor::query()->firstOrNew(['tenant_id' => $tenantId, 'entity' => $entity->value]);
            $cursor = $full ? null : $state->cursor;
            $since = $full || $cursor !== null ? null : $state->updated_since?->utc()->format('Y-m-d\TH:i:s\Z');
            $newest = $full ? null : $state->updated_since?->utc()->format('Y-m-d\TH:i:s\Z');

            try {
                do {
                    if ($pages >= $maxPages) {
                        $hasMore = true;
                        $state->forceFill(['cursor' => $cursor, 'last_status' => 'partial'])->save();
                        break;
                    }

                    $page = $this->read($entity, $cursor, $since);
                    $pages++;

                    $items = [];
                    foreach ($page->data as $row) {
                        $item = SanadFeedRow::toChangeItem($entity, $row);
                        if ($item === null) {
                            $conflicts++;

                            continue;
                        }
                        $items[] = $item;
                        $newest = max($newest ?? '', SanadFeedRow::stamp($row) ?? '') ?: null;
                    }

                    $result = $this->changes->applyItems($tenantId, $items);
                    $conflicts += count($result->conflicts);
                    $accepted += $result->accepted;
                    $cursor = $page->nextCursor ?? $cursor;

                    if ($page->hasMore()) {
                        $state->forceFill(['cursor' => $cursor, 'last_status' => 'partial'])->save();
                    }
                } while ($page->hasMore());
            } catch (Throwable $exception) {
                $state->forceFill(['last_status' => 'failed'])->save();

                throw $exception;
            }

            if (! $hasMore) {
                $state->forceFill([
                    'cursor' => null,
                    'updated_since' => $newest === null ? $state->updated_since : CarbonImmutable::parse($newest),
                    'last_synced_at' => now(),
                    'last_status' => 'ok',
                ])->save();
            }
            $cursors[$entity->value] = $hasMore ? $cursor : null;
        }

        return new SanadPullResult($accepted, $conflicts, $pages, $cursors, $hasMore);
    }

    /** @throws SanadIntegrationException */
    private function read(SanadEntity $entity, ?string $cursor, ?string $since): SanadPage
    {
        return $entity === SanadEntity::Supplier
            ? $this->client->suppliers($cursor, $since)
            : $this->client->purchases($since, $cursor);
    }
}
