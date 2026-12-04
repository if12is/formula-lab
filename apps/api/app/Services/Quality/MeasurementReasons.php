<?php

namespace App\Services\Quality;

/** The words of the reason a figure could not be measured: a key of this page's own lang group, an engine key, or the key itself when neither has text. */
final class MeasurementReasons
{
    public function text(mixed $reason): ?string
    {
        if (! is_string($reason) || $reason === '') {
            return null;
        }
        foreach (['', 'engine.'] as $prefix) {
            $text = __($prefix.$reason);
            if ($text !== $prefix.$reason) {
                return $text;
            }
        }

        return $reason;
    }
}
