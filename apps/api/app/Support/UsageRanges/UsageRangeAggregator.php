<?php

namespace App\Support\UsageRanges;

use App\Enums\UsageRanges\UsageRangeLevel;

/**
 * E-06: collects reported records and computes, per substance and product category, the lowest, median and highest reported percent. Deterministic:
 * whole-number arithmetic only (FractionScale), groups and statistics independent of the order records arrive in.
 *
 * Per record: "low" and "high" are the bounds the product states (both equal its single figure when it states one); the minimum is the lowest
 * "low", the maximum the highest "high", and the median is taken over each record's point (its single figure, or the half-way point of its range).
 */
final class UsageRangeAggregator
{
    /** @var array<string, array{level: UsageRangeLevel, general: string, family: string, type: string, record: CpdatRecord, lows: list<int>, highs: list<int>, points: list<int>, documents: array<string, true>, sources: array<string, true>}> */
    private array $groups = [];

    public function add(CpdatRecord $record): void
    {
        if ($record->family === '') {
            return;
        }

        $this->put(UsageRangeLevel::Family, $record, '');

        if ($record->type !== '') {
            $this->put(UsageRangeLevel::Type, $record, $record->type);
        }
    }

    /** @return list<UsageRangeGroup> In a fixed order (category, family, type, substance, level), so a rerun lists the same. */
    public function groups(): array
    {
        $result = [];

        foreach ($this->groups as $group) {
            sort($group['points']);
            $record = $group['record'];
            $result[] = new UsageRangeGroup(
                $group['level'], $group['general'], $group['family'], $group['type'], $record->substanceKey, $record->dtxsid, $record->cas, $record->substanceName,
                count($group['points']), count($group['documents']), count($group['sources']),
                FractionScale::toPercent(min($group['lows'])), FractionScale::toPercent(FractionScale::median($group['points'])), FractionScale::toPercent(max($group['highs'])),
            );
        }

        usort($result, fn (UsageRangeGroup $a, UsageRangeGroup $b): int => strcmp($a->key(), $b->key()));

        return $result;
    }

    private function put(UsageRangeLevel $level, CpdatRecord $record, string $type): void
    {
        $key = implode("\x1f", [$level->value, $record->generalCategory, $record->family, $type, $record->substanceKey]);
        $this->groups[$key] ??= ['level' => $level, 'general' => $record->generalCategory, 'family' => $record->family, 'type' => $type, 'record' => $record, 'lows' => [], 'highs' => [], 'points' => [], 'documents' => [], 'sources' => []];
        // The same substance can carry different spellings across records; the alphabetically first one is kept so the name never depends on read order.
        if (strcmp($record->substanceName, $this->groups[$key]['record']->substanceName) < 0) {
            $this->groups[$key]['record'] = $record;
        }

        $this->groups[$key]['lows'][] = $record->low;
        $this->groups[$key]['highs'][] = $record->high;
        $this->groups[$key]['points'][] = $record->point;
        $this->groups[$key]['documents'][$record->documentId] = true;
        $this->groups[$key]['sources'][$record->dataSource] = true;
    }
}
