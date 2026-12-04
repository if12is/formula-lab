<?php

namespace App\Exceptions\Domain;

/** Thrown when a shipping document cannot be read or a reading cannot be decided (P-12). Messages come from lang/{ar,en}/ship_docs.php. */
class ShippingDocumentException extends BusinessRuleViolationException
{
    public static function unreadableAnswer(): self
    {
        return new self(__('ship_docs.exceptions.unreadable_answer'));
    }

    public static function documentUnreadable(): self
    {
        return new self(__('ship_docs.exceptions.document_unreadable'));
    }

    public static function fileMissing(): self
    {
        return new self(__('ship_docs.exceptions.file_missing'));
    }

    public static function alreadyDecided(string $status): self
    {
        return new self(__('ship_docs.exceptions.already_decided', ['status' => __("ship_docs.enums.status.{$status}")]));
    }

    public static function nothingAccepted(): self
    {
        return new self(__('ship_docs.exceptions.nothing_accepted'));
    }

    public static function rowNotOfDraft(): self
    {
        return new self(__('ship_docs.exceptions.row_not_of_draft'));
    }
}
