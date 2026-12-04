<?php

namespace App\Support\StartingPoints;

use JsonException;
use RuntimeException;

/** The one reader of the starting points data file (config/starting_points.php). */
final class StartingPointsData
{
    /** @var array<string, mixed>|null */
    private ?array $document = null;

    /** @return array<string, mixed> */
    public function document(): array
    {
        if ($this->document !== null) {
            return $this->document;
        }

        $path = (string) config('starting_points.data_path');

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Starting points data file [{$path}] is not valid JSON.", 0, $exception);
        }

        return $this->document = $decoded;
    }

    /** @return list<array<string, mixed>> */
    public function sources(): array
    {
        return $this->document()['sources'];
    }

    /** @return list<array<string, mixed>> */
    public function ranges(): array
    {
        return $this->document()['ranges'];
    }

    /** @return list<array<string, mixed>> */
    public function formulas(): array
    {
        return $this->document()['formulas'];
    }
}
