<?php

namespace App\Enums\StartingPoints;

use App\Enums\Concerns\HasOptions;

/** The basis a source states a share in: % w/w (the formula editor's) or % v/v (alcohol-based products). */
enum StartingBasis: string
{
    use HasOptions;

    case WeightWeight = 'ww';
    case VolumeVolume = 'vv';

    /** The spelling the engine's data file uses. */
    public static function fromData(string $basis): self
    {
        return $basis === 'v/v' ? self::VolumeVolume : self::WeightWeight;
    }

    public function label(): string
    {
        return __("starting_points.basis.{$this->value}");
    }
}
