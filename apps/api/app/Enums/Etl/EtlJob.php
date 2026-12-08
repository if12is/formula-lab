<?php

namespace App\Enums\Etl;

use App\Enums\Concerns\HasOptions;

/** The `etl:*` commands that leave a run in etl_runs. The value is the artisan command name. */
enum EtlJob: string
{
    use HasOptions;

    case Cosing = 'etl:cosing';
    case Ifra = 'etl:ifra';
    case Codex = 'etl:codex';
    case Did = 'etl:did';
    case FrameFormulations = 'etl:frame-formulations';
    case Obf = 'etl:obf';
    case Pubchem = 'etl:pubchem';
    case SoapOils = 'etl:soap-oils';
    case Prices = 'etl:prices';

    /** @return list<self> The jobs the scheduler runs (their cadence is in config/reference_data.php). */
    public static function scheduled(): array
    {
        return [self::Cosing, self::Prices];
    }

    public function configKey(): string
    {
        return substr($this->value, 4);
    }
}
