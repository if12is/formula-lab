<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** U-01: what is recorded about an account in the append-only user_access_events (who did it is the actor, never the subject's own claim). */
enum UserEventType: string
{
    use HasOptions;

    case Created = 'created';
    case SignedIn = 'signed_in';
    case RoleChanged = 'role_changed';
    case Disabled = 'disabled';
    case Enabled = 'enabled';
    case PasswordChanged = 'password_changed';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case TwoFactorFailed = 'two_factor_failed';
    case RecoveryCodeUsed = 'recovery_code_used';
    case RecoveryCodesRegenerated = 'recovery_codes_regenerated';
    case SessionRevoked = 'session_revoked';
    case OtherSessionsRevoked = 'other_sessions_revoked';
}
