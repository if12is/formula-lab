<?php

namespace App\Support\License;

use Carbon\CarbonImmutable;

/**
 * The latest time this install has seen (U-09 clock guard): one small file next to the licence. It only moves forward by itself; the one way back is reset(),
 * which the caller may use only with a time it got from an online verification. A missing or unreadable file is "no mark yet".
 */
final class LicenseHighWaterMark
{
    /** Writes are skipped for advances smaller than this, so a busy server does not rewrite the file on every request (the mark is at most this far behind). */
    private const MIN_ADVANCE_SECONDS = 300;

    public function __construct(private readonly string $path) {}

    public function read(): ?CarbonImmutable
    {
        if (! is_file($this->path)) {
            return null;
        }
        $text = file_get_contents($this->path);

        return is_string($text) ? LicenseSigner::parseDate(trim($text)) : null;
    }

    /** Moves the mark forward to $now; never backwards. */
    public function advance(CarbonImmutable $now): void
    {
        $current = $this->read();
        if ($current !== null && $now->diffInSeconds($current, false) > -self::MIN_ADVANCE_SECONDS) {
            return;
        }
        $this->write($now);
    }

    /** Sets the mark to a time confirmed online (the only way to lower it). */
    public function reset(CarbonImmutable $trustedNow): void
    {
        $this->write($trustedNow);
    }

    private function write(CarbonImmutable $time): void
    {
        $directory = dirname($this->path);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents($this->path, $time->utc()->format('Y-m-d\TH:i:s\Z'), LOCK_EX);
    }
}
