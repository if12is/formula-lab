<?php

namespace App\Enums\Sync;

use App\Enums\Concerns\HasOptions;

/** Why a pushed change can never be applied as sent (a conflict is different: that one waits for a person). */
enum SyncRejectReason: string
{
    use HasOptions;

    case TableNotSyncable = 'table_not_syncable';
    case OperationNotAllowed = 'operation_not_allowed';
    case PayloadInvalid = 'payload_invalid';
    case KeyMismatch = 'key_mismatch';
    case TenantMismatch = 'tenant_mismatch';
    case ImmutableOnServer = 'immutable_on_server';
    case StatusNotAllowed = 'status_not_allowed';
    case HashMismatch = 'hash_mismatch';
    case UnknownReference = 'unknown_reference';
    case IncompleteGroup = 'incomplete_group';
    case ParentMissing = 'parent_missing';
    case PriceUnitMismatch = 'price_unit_mismatch';
    case DomainRule = 'domain_rule';
    case GroupRejected = 'group_rejected';
}
