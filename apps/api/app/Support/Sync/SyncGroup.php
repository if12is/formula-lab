<?php

namespace App\Support\Sync;

/**
 * The entries that only make sense together and are applied (or refused) as one: a price; a draft version with its lines; a formula with
 * its versions. `children` are the flat lines of a version group; `subgroups` are the version groups of a formula group.
 */
final readonly class SyncGroup
{
    /**
     * @param  list<PushedEntry>  $children
     * @param  list<SyncGroup>  $subgroups
     */
    public function __construct(public PushedEntry $root, public array $children = [], public array $subgroups = []) {}

    /** @return list<PushedEntry> Every entry of the group, the root first. */
    public function entries(): array
    {
        $all = [$this->root, ...$this->children];
        foreach ($this->subgroups as $sub) {
            $all = [...$all, ...$sub->entries()];
        }

        return $all;
    }
}
