<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\CheckReferenceWatchSourceAction;
use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Models\ReferenceWatchCheck;

/** X-02 / X-03: runs the watch over the sources and answers what the screen shows about each (the newest look, the newest change, the changes nobody has read yet). */
final class ReferenceWatchService
{
    public function __construct(private readonly CheckReferenceWatchSourceAction $check) {}

    /**
     * @param  list<ReferenceWatchSource>  $sources
     * @return list<ReferenceWatchCheck>
     */
    public function run(array $sources, EtlTrigger $trigger, ?string $fixtureDir = null): array
    {
        return array_map(fn (ReferenceWatchSource $source): ReferenceWatchCheck => ($this->check)($source, $trigger, $fixtureDir), $sources);
    }

    /** @return list<array<string, mixed>> One entry per watched source. */
    public function statuses(): array
    {
        return array_map(function (ReferenceWatchSource $source): array {
            $latest = ReferenceWatchCheck::query()->where('source_key', $source->value)->orderByDesc('checked_at')->orderByDesc('id')->first();
            $open = ReferenceWatchCheck::query()->where('source_key', $source->value)->where('outcome', ReferenceWatchOutcome::Changed->value)->doesntHave('acknowledgement')->count();

            return [
                'source' => $source->value,
                'label' => $source->label(),
                'task' => $source->task(),
                'url' => $source->url(),
                'configured' => $source->url() !== null,
                'confidence' => $source->confidence()?->value,
                'last_outcome' => $latest?->outcome->value,
                'last_outcome_label' => $latest?->outcome->label(),
                'last_checked_at' => $latest?->checked_at->toDateTimeString(),
                'last_synthetic' => (bool) $latest?->synthetic,
                'open_changes' => $open,
            ];
        }, ReferenceWatchSource::cases());
    }

    /** @return array{frequency: string, at: string, day: int|null, max_age_hours: int} */
    public function schedule(): array
    {
        $config = (array) config('reference_data.watch.schedule');

        return ['frequency' => (string) $config['frequency'], 'at' => (string) $config['at'], 'day' => $config['day'] ?? null, 'max_age_hours' => (int) $config['max_age_hours']];
    }

    public function openChanges(): int
    {
        return ReferenceWatchCheck::query()->where('outcome', ReferenceWatchOutcome::Changed->value)->doesntHave('acknowledgement')->count();
    }
}
