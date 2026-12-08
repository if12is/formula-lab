<?php

namespace App\Actions\ReferenceData;

use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Exceptions\Domain\ReferenceWatchException;
use App\Models\ReferenceWatchCheck;
use App\Support\ReferenceWatch\ReferenceWatchFetcher;
use App\Support\ReferenceWatch\WatchPage;

/**
 * X-02 / X-03: one look at one watched page, written to the log. It reads the page (or, for a test, a file on disk, which marks the row synthetic), fingerprints the part
 * that is compared and sets the result against the previous readable look of the same kind. A page that cannot be read, or a source with no address yet, is recorded as such
 * and the earlier look stays the baseline. Nothing here touches a reference table: a change is flagged for a person, never applied.
 */
final class CheckReferenceWatchSourceAction
{
    public function __construct(private readonly ReferenceWatchFetcher $fetcher) {}

    /** @throws ReferenceWatchException When `$fixtureDir` is given and holds no file for this source. */
    public function __invoke(ReferenceWatchSource $source, EtlTrigger $trigger, ?string $fixtureDir = null): ReferenceWatchCheck
    {
        $synthetic = $fixtureDir !== null;
        $base = [
            'source_key' => $source,
            'source_url' => $synthetic ? null : $source->url(),
            'trigger' => $trigger,
            'confidence' => $source->confidence(),
            'checked_at' => now(),
            'synthetic' => $synthetic,
        ];

        if (! $synthetic && $source->url() === null) {
            return ReferenceWatchCheck::query()->create([...$base, 'outcome' => ReferenceWatchOutcome::NotConfigured]);
        }

        try {
            $page = $synthetic ? $this->fixture($source, (string) $fixtureDir) : $this->fetcher->fetch((string) $source->url());
        } catch (ReferenceWatchException $exception) {
            if ($synthetic) {
                throw $exception;
            }

            return ReferenceWatchCheck::query()->create([...$base, 'outcome' => ReferenceWatchOutcome::Unreachable, 'http_status' => $exception->httpStatus, 'error' => $exception->getMessage()]);
        }

        $extractor = $source->extractor();
        $read = $extractor->extract($page->body);
        $previous = ReferenceWatchCheck::query()
            ->where('source_key', $source->value)->where('synthetic', $synthetic)->whereNotNull('content_hash')
            ->orderByDesc('checked_at')->orderByDesc('id')->first();

        $summary = $read['summary'];
        $outcome = match (true) {
            $previous === null => ReferenceWatchOutcome::FirstSeen,
            $previous->content_hash === $read['hash'] => ReferenceWatchOutcome::Unchanged,
            default => ReferenceWatchOutcome::Changed,
        };
        if ($outcome === ReferenceWatchOutcome::Changed && $previous !== null) {
            $summary['diff'] = $extractor->diff((array) $previous->summary, $read['summary']);
            $summary['previous_checked_at'] = $previous->checked_at->toIso8601String();
        }

        return ReferenceWatchCheck::query()->create([
            ...$base,
            'outcome' => $outcome,
            'http_status' => $page->status,
            'content_hash' => $read['hash'],
            'previous_hash' => $previous?->content_hash,
            'summary' => $summary,
        ]);
    }

    /** @throws ReferenceWatchException */
    private function fixture(ReferenceWatchSource $source, string $directory): WatchPage
    {
        $path = rtrim($directory, '/').'/'.$source->value.'.html';
        $body = is_file($path) ? file_get_contents($path) : false;
        if ($body === false) {
            throw ReferenceWatchException::fixtureMissing($path);
        }

        return new WatchPage(200, $body);
    }
}
