<?php

namespace App\Enums\Sync;

use App\Enums\Concerns\HasOptions;

/** What the server decided about one pushed entry. A replay of an entry already answered is reported as `duplicate` on the wire, never stored as a status. */
enum SyncEntryStatus: string
{
    use HasOptions;

    case Applied = 'applied';
    case Conflict = 'conflict';
    case Rejected = 'rejected';
}
