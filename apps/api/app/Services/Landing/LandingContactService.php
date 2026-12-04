<?php

namespace App\Services\Landing;

/**
 * Where the landing page's call-to-action goes: a WhatsApp chat or an e-mail, both from config/landing.php (null until the owner decides).
 * A value that is not a plausible number or address is treated as not set, never "fixed up".
 */
final class LandingContactService
{
    /** @return array{channel: string, url: string}|null Null when the owner has not set a channel yet. */
    public function cta(): ?array
    {
        $message = rawurlencode(__('landing.contact.prefill'));

        $whatsapp = config('landing.contact.whatsapp');
        if (is_string($whatsapp) && preg_match('/^\d{8,15}$/', $whatsapp) === 1) {
            return ['channel' => 'whatsapp', 'url' => "https://wa.me/{$whatsapp}?text={$message}"];
        }

        $email = config('landing.contact.email');
        if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            return ['channel' => 'email', 'url' => 'mailto:'.$email.'?subject='.rawurlencode(__('landing.contact.subject')).'&body='.$message];
        }

        return null;
    }
}
