<?php

namespace App\Enums\Sync;

use App\Enums\Concerns\HasOptions;

/** Why a pushed change was not applied but parked for a person: the server moved since the device last pulled. Nothing here is resolved by itself. */
enum SyncConflictReason: string
{
    use HasOptions;

    /** The record changed on the server after the version the device based its edit on. */
    case BaseVersionMismatch = 'base_version_mismatch';

    /** The record was deleted on the server after the device pulled it. */
    case ServerDeleted = 'server_deleted';

    /** A new record with an id that already exists on the server with other content. */
    case AlreadyExistsDifferent = 'already_exists_different';

    /** A new formula whose code another formula of the tenant already uses. */
    case CodeTaken = 'code_taken';

    /** A new version whose number the formula already has on the server. */
    case VersionNumberTaken = 'version_number_taken';
}
