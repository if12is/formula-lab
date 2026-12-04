<?php

namespace App\Enums\Sync;

use App\Enums\Concerns\HasOptions;

/** A person's decision on a conflict: keep what the server has, apply the device's change, or apply a record written by hand. */
enum SyncResolution: string
{
    use HasOptions;

    case KeepServer = 'keep_server';
    case KeepLocal = 'keep_local';
    case Merge = 'merge';
}
