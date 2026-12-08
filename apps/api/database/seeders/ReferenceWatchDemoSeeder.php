<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Models\ReferenceWatchCheck;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo and e2e only (X-02, X-03): clearly SYNTHETIC looks at the watched pages (every row has `synthetic = true` and no address), so the watch tab of the reference-data
 * screen can be walked without the publishers' pages: a first look, an unchanged one, a change nobody has read (two of them: one to look at, one for the acknowledge test),
 * a page that could not be read and a source with no address. The amendment numbers and text lengths are invented and stand for nothing real. Safe to run again.
 * Run with `php artisan db:seed --class=ReferenceWatchDemoSeeder`.
 */
class ReferenceWatchDemoSeeder extends Seeder
{
    private const MARK = 'synthetic-demo-watch-';

    public function run(): void
    {
        DB::transaction(function (): void {
            DB::statement('select pg_advisory_xact_lock(7003)');

            if (! ReferenceWatchCheck::query()->where('content_hash', hash('sha256', self::MARK.'ifra-1'))->exists()) {
                $this->seed();
            }
        });
    }

    private function seed(): void
    {
        $hash = fn (string $key): string => hash('sha256', self::MARK.$key);
        $base = ['trigger' => EtlTrigger::Schedule, 'confidence' => Confidence::L4RegulatoryDb, 'synthetic' => true, 'source_url' => null, 'http_status' => 200];
        $ifra = fn (array $amendments): array => ['kind' => 'ifra_amendments', 'amendments' => $amendments, 'latest' => max($amendments), 'documents' => count($amendments) * 4];
        $text = fn (int $length): array => ['kind' => 'page_text', 'text_length' => $length, 'title' => 'Synthetic demo page'];

        $rows = [
            [ReferenceWatchSource::IfraAmendments, ReferenceWatchOutcome::FirstSeen, '2026-11-24 05:20:00', $hash('ifra-1'), null, $ifra([49, 50, 51])],
            [ReferenceWatchSource::IfraAmendments, ReferenceWatchOutcome::Changed, '2026-12-01 05:20:00', $hash('ifra-2'), $hash('ifra-1'), [...$ifra([49, 50, 51, 52]), 'diff' => ['added_amendments' => [52], 'removed_amendments' => [], 'documents_before' => 12, 'documents_after' => 16], 'previous_checked_at' => '2026-11-24T05:20:00+00:00']],
            [ReferenceWatchSource::CosingPage, ReferenceWatchOutcome::FirstSeen, '2026-11-24 05:21:00', $hash('cosing-1'), null, $text(2971)],
            [ReferenceWatchSource::CosingPage, ReferenceWatchOutcome::Unchanged, '2026-12-01 05:21:00', $hash('cosing-1'), $hash('cosing-1'), $text(2971)],
            [ReferenceWatchSource::EgyptStandards, ReferenceWatchOutcome::FirstSeen, '2026-11-24 05:22:00', $hash('eos-1'), null, $text(1800)],
            [ReferenceWatchSource::EgyptStandards, ReferenceWatchOutcome::Changed, '2026-12-01 05:22:00', $hash('eos-2'), $hash('eos-1'), [...$text(2120), 'diff' => ['length_before' => 1800, 'length_after' => 2120], 'previous_checked_at' => '2026-11-24T05:22:00+00:00']],
            [ReferenceWatchSource::WtoTbtEgypt, ReferenceWatchOutcome::FirstSeen, '2026-11-24 05:23:00', $hash('wto-1'), null, $text(900)],
            [ReferenceWatchSource::WtoTbtEgypt, ReferenceWatchOutcome::Changed, '2026-12-01 05:23:00', $hash('wto-2'), $hash('wto-1'), [...$text(960), 'diff' => ['length_before' => 900, 'length_after' => 960], 'previous_checked_at' => '2026-11-24T05:23:00+00:00']],
        ];
        foreach ($rows as [$source, $outcome, $at, $contentHash, $previous, $summary]) {
            ReferenceWatchCheck::query()->create([...$base, 'source_key' => $source, 'outcome' => $outcome, 'checked_at' => $at, 'content_hash' => $contentHash, 'previous_hash' => $previous, 'summary' => $summary]);
        }

        ReferenceWatchCheck::query()->create([...$base, 'source_key' => ReferenceWatchSource::CosingPage, 'outcome' => ReferenceWatchOutcome::Unreachable, 'checked_at' => '2026-12-08 05:21:00', 'http_status' => null, 'error' => 'Synthetic demo: the page could not be read (connection timed out).']);
        ReferenceWatchCheck::query()->create([...$base, 'source_key' => ReferenceWatchSource::WtoTbtEgypt, 'outcome' => ReferenceWatchOutcome::NotConfigured, 'checked_at' => '2026-12-08 05:23:00', 'http_status' => null]);
    }
}
