<?php

namespace App\Support\ReferenceWatch;

/** Reads the part of a watched page that is compared from one look to the next. Pure: the same page text always gives the same answer. */
interface WatchExtractor
{
    /** @return array{hash: string, summary: array<string, mixed>} The fingerprint of the compared part and what was read from it (for the screen). */
    public function extract(string $html): array;

    /**
     * What differs between the summaries of two looks, in terms the screen translates.
     *
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public function diff(array $previous, array $current): array;
}
