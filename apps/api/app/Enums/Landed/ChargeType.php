<?php

namespace App\Enums\Landed;

use App\Enums\Concerns\HasOptions;

/** The kind of a shipment charge (the engine's ChargeType). */
enum ChargeType: string
{
    use HasOptions;

    case Freight = 'freight';
    case Duty = 'duty';
    case Clearance = 'clearance';
    case Financing = 'financing';
    case Insurance = 'insurance';
    case Port = 'port';
    case Other = 'other';
}
