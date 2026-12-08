<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;
use App\Enums\Confidence;
use App\Support\ReferenceWatch\IfraAmendmentsExtractor;
use App\Support\ReferenceWatch\PageTextExtractor;
use App\Support\ReferenceWatch\WatchExtractor;

/** X-02 / X-03: the public pages the watch looks at. The value is the key under config('reference_data.watch.sources'). */
enum ReferenceWatchSource: string
{
    use HasOptions;

    case CosingPage = 'cosing_page';
    case IfraAmendments = 'ifra_amendments';
    case WtoTbtEgypt = 'wto_tbt_egypt';
    case EgyptStandards = 'egypt_standards';

    public function url(): ?string
    {
        $url = config('reference_data.watch.sources.'.$this->value.'.url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function confidence(): ?Confidence
    {
        $confidence = config('reference_data.watch.sources.'.$this->value.'.confidence');

        return is_string($confidence) ? Confidence::tryFrom($confidence) : null;
    }

    public function extractor(): WatchExtractor
    {
        return match (config('reference_data.watch.sources.'.$this->value.'.extractor')) {
            'ifra_amendments' => new IfraAmendmentsExtractor,
            default => new PageTextExtractor,
        };
    }

    /** The task of the plan this source serves (X-02 or X-03). */
    public function task(): string
    {
        return match ($this) {
            self::CosingPage, self::IfraAmendments => 'X-03',
            self::WtoTbtEgypt, self::EgyptStandards => 'X-02',
        };
    }
}
