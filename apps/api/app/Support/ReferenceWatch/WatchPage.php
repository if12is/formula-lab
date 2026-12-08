<?php

namespace App\Support\ReferenceWatch;

/** A page as read: the status the publisher answered with and the body. */
final readonly class WatchPage
{
    public function __construct(public int $status, public string $body) {}
}
