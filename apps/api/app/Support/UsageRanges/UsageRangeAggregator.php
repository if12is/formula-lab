<?php

namespace App\Support\UsageRanges;

use App\Enums\UsageRanges\UsageRangeLevel;
use App\Exceptions\Domain\UsageRangeImportException;
use App\Support\Engine\EngineRunner;

/**
 * E-06: collects reported records and gives, per substance and product category, the lowest, median and highest reported percent. The numbers are
 * the engine's (scripts/usage-stats.ts, summariseScaledUsage): this class only groups records and hands whole numbers over, so no statistic
 * is computed in PHP.
 *
 * Per record: "low" and "high" are the bounds the product states (both equal its single figure when it states one); the minimum is the lowest
 * "low", the maximum the highest "high", and the median is taken over each record's point (its single figure, or the half-way point of its range).
 *
 * Memory stays bounded for a very large file: each record is appended to one of `usage_ranges.stats.buckets` temporary files chosen by the group it
 * belongs to (so a group is never split), then one bucket at a time is read back, grouped and sent to the engine in batches. Peak memory is about
 * one bucket plus one batch, never the whole file. The groups and their statistics come out in a fixed order whatever order records arrive in.
 */
final class UsageRangeAggregator
{
    private ?string $directory = null;

    /** @var array<int, resource> */
    private array $handles = [];

    public function __construct(private EngineRunner $engine) {}

    public function __destruct()
    {
        $this->discard();
    }

    public function add(CpdatRecord $record): void
    {
        if ($record->family === '') {
            return;
        }

        $this->spool(UsageRangeLevel::Family, $record, '');

        if ($record->type !== '') {
            $this->spool(UsageRangeLevel::Type, $record, $record->type);
        }
    }

    /** @return list<UsageRangeGroup> In a fixed order (category, family, type, substance, level), so a rerun lists the same. */
    public function groups(): array
    {
        foreach ($this->handles as $handle) {
            fclose($handle);
        }
        $this->handles = [];

        $result = [];
        $pending = [];
        $pendingValues = 0;
        $maxGroups = (int) config('usage_ranges.stats.batch_groups');
        $maxValues = (int) config('usage_ranges.stats.batch_values');

        foreach ($this->bucketFiles() as $file) {
            foreach ($this->readBucket($file) as $key => $group) {
                $pending[$key] = $group;
                $pendingValues += count($group['amounts']);

                if (count($pending) >= $maxGroups || $pendingValues >= $maxValues) {
                    array_push($result, ...$this->summarise($pending));
                    $pending = [];
                    $pendingValues = 0;
                }
            }
        }

        if ($pending !== []) {
            array_push($result, ...$this->summarise($pending));
        }

        $this->discard();
        usort($result, fn (UsageRangeGroup $a, UsageRangeGroup $b): int => strcmp($a->key(), $b->key()));

        return $result;
    }

    private function spool(UsageRangeLevel $level, CpdatRecord $record, string $type): void
    {
        $key = $this->key($level->value, $record->generalCategory, $record->family, $type, $record->substanceKey);
        $bucket = crc32($key) % (int) config('usage_ranges.stats.buckets');
        $this->handles[$bucket] ??= $this->open($bucket);

        fwrite($this->handles[$bucket], json_encode([
            $level->value, $record->generalCategory, $record->family, $type, $record->substanceKey, $record->dtxsid, $record->cas, $record->substanceName,
            $record->documentId, $record->dataSource, $record->low, $record->high, $record->central,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    }

    /** @return resource */
    private function open(int $bucket)
    {
        if ($this->directory === null) {
            $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cpdat-'.bin2hex(random_bytes(8));
            mkdir($directory, 0700);
            $this->directory = $directory;
        }

        return fopen($this->directory.DIRECTORY_SEPARATOR.$bucket.'.ndjson', 'ab');
    }

    /** @return list<string> */
    private function bucketFiles(): array
    {
        if ($this->directory === null) {
            return [];
        }

        $files = glob($this->directory.DIRECTORY_SEPARATOR.'*.ndjson') ?: [];
        sort($files, SORT_NATURAL);

        return $files;
    }

    /**
     * @return array<string, array{level: UsageRangeLevel, general: string, family: string, type: string, substanceKey: string, dtxsid: ?string, cas: ?string, name: string, amounts: list<array{0: string, 1: string, 2: ?string}>, documents: array<string, true>, sources: array<string, true>}>
     */
    private function readBucket(string $file): array
    {
        $groups = [];
        $handle = fopen($file, 'rb');

        while (($line = fgets($handle)) !== false) {
            [$level, $general, $family, $type, $substance, $dtxsid, $cas, $name, $document, $source, $low, $high, $central] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $key = $this->key($level, $general, $family, $type, $substance);
            $groups[$key] ??= ['level' => UsageRangeLevel::from($level), 'general' => $general, 'family' => $family, 'type' => $type, 'substanceKey' => $substance, 'dtxsid' => $dtxsid, 'cas' => $cas, 'name' => $name, 'amounts' => [], 'documents' => [], 'sources' => []];

            // The same substance can carry different spellings across records; the alphabetically first one is kept so the name never depends on read order.
            if (strcmp($name, $groups[$key]['name']) < 0) {
                $groups[$key]['name'] = $name;
                $groups[$key]['dtxsid'] = $dtxsid;
                $groups[$key]['cas'] = $cas;
            }

            $groups[$key]['amounts'][] = [(string) $low, (string) $high, $central === null ? null : (string) $central];
            $groups[$key]['documents'][$document] = true;
            $groups[$key]['sources'][$source] = true;
        }

        fclose($handle);
        unlink($file);

        return $groups;
    }

    /**
     * Sends the groups to the engine and builds the result groups from its answers.
     *
     * @param  array<string, array<string, mixed>>  $pending
     * @return list<UsageRangeGroup>
     */
    private function summarise(array $pending): array
    {
        $lines = [];

        foreach ($pending as $key => $group) {
            $lines[] = ['key' => (string) $key, 'scale' => FractionScale::DECIMALS, 'amounts' => $group['amounts']];
        }

        $answers = $this->engine->runLines('usage-stats', $lines);
        $result = [];

        foreach ($answers as $index => $answer) {
            $line = $lines[$index];
            $group = $pending[$line['key']];

            if (($answer['key'] ?? null) !== $line['key'] || ($answer['ok'] ?? false) !== true) {
                $reason = $answer['missing'][0]['property'] ?? 'unexpected answer';
                $reason .= isset($answer['missing'][0]['reason']) ? ': '.$answer['missing'][0]['reason'] : '';

                throw UsageRangeImportException::statisticRefused($group['name'].' ('.$group['family'].')', $reason);
            }

            $result[] = new UsageRangeGroup(
                $group['level'], $group['general'], $group['family'], $group['type'], $group['substanceKey'], $group['dtxsid'], $group['cas'], $group['name'],
                (int) $answer['records'], count($group['documents']), count($group['sources']),
                (string) $answer['min'], (string) $answer['median'], (string) $answer['max'],
            );
        }

        return $result;
    }

    private function key(string $level, string $general, string $family, string $type, string $substance): string
    {
        return implode("\x1f", [$level, $general, $family, $type, $substance]);
    }

    private function discard(): void
    {
        foreach ($this->handles as $handle) {
            fclose($handle);
        }
        $this->handles = [];

        if ($this->directory !== null && is_dir($this->directory)) {
            array_map('unlink', glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: []);
            rmdir($this->directory);
        }

        $this->directory = null;
    }
}
