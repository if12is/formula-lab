<?php

namespace App\Services\ReferenceData;

use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Http\Filters\ListQuery;
use App\Models\ReferenceWatchCheck;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** X-02 / X-03: the log of every look at a watched page, newest first, with the changes nobody has read yet flagged. */
final class ReferenceWatchListService
{
    private const STATES = ['open', 'reviewed'];

    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        $states = array_map(fn (string $state): array => ['value' => $state, 'labelKey' => "reference_data.watch.state.{$state}"], self::STATES);

        return ListQuery::for(ReferenceWatchCheck::query()->with('acknowledgement.user'), $request)
            ->search(['source_url', 'error'], 'reference_data.watch.search_placeholder')
            ->select('source', ReferenceWatchSource::class, column: 'source_key', labelKey: 'reference_data.watch.filters.source')
            ->select('outcome', ReferenceWatchOutcome::class, labelKey: 'reference_data.watch.filters.outcome')
            ->select('state', $states, labelKey: 'reference_data.watch.filters.state', using: fn (Builder $query, string $value): Builder => $value === 'open'
                ? $query->where('outcome', ReferenceWatchOutcome::Changed->value)->doesntHave('acknowledgement')
                : $query->where('outcome', ReferenceWatchOutcome::Changed->value)->has('acknowledgement'))
            ->select('trigger', EtlTrigger::class, labelKey: 'reference_data.watch.filters.trigger')
            ->boolean('synthetic', labelKey: 'reference_data.watch.filters.synthetic')
            ->dateRange('checked', 'checked_at', 'reference_data.watch.filters.checked')
            ->sortable(['checked' => 'checked_at', 'source' => 'source_key', 'outcome' => 'outcome'], default: 'checked', direction: 'desc', labelPrefix: 'reference_data.watch.sorts')
            ->perPage(10, [10, 25, 50, 100])
            ->paginate(fn (ReferenceWatchCheck $check): array => $this->row($check));
    }

    /** @return array<string, mixed> */
    private function row(ReferenceWatchCheck $check): array
    {
        $acknowledgement = $check->acknowledgement;
        $changed = $check->outcome === ReferenceWatchOutcome::Changed;

        return [
            'id' => $check->getKey(),
            'source' => $check->source_key->value,
            'source_label' => $check->source_key->label(),
            'task' => $check->source_key->task(),
            'url' => $check->source_url,
            'trigger_label' => $check->trigger->label(),
            'outcome' => $check->outcome->value,
            'outcome_label' => $check->outcome->label(),
            'checked_at' => $check->checked_at->toDateTimeString(),
            'http_status' => $check->http_status,
            'confidence' => $check->confidence?->value,
            'content_hash' => $check->content_hash,
            'synthetic' => $check->synthetic,
            'error' => $check->error,
            'detail' => $this->detail($check),
            'open' => $changed && $acknowledgement === null,
            'acknowledgement' => $acknowledgement === null ? null : [
                'by' => $acknowledgement->user?->name,
                'at' => $acknowledgement->acknowledged_at->toDateTimeString(),
                'note' => $acknowledgement->note,
            ],
            'acknowledge_url' => $changed && $acknowledgement === null ? route('reference-data.watch.acknowledge', $check, false) : null,
        ];
    }

    /**
     * What was read or what differs, as plain facts the screen puts in a sentence (never a judgement of what the change means).
     *
     * @return array<string, mixed>|null
     */
    private function detail(ReferenceWatchCheck $check): ?array
    {
        $summary = (array) $check->summary;
        if ($summary === []) {
            return null;
        }

        return [
            'kind' => $summary['kind'] ?? null,
            'latest' => $summary['latest'] ?? null,
            'amendments' => $summary['amendments'] ?? null,
            'text_length' => $summary['text_length'] ?? null,
            'title' => $summary['title'] ?? null,
            'diff' => $check->outcome === ReferenceWatchOutcome::Changed ? ($summary['diff'] ?? null) : null,
        ];
    }
}
