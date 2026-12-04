<?php

namespace Tests\Unit;

use App\Support\Sync\SyncIdempotencyKey;
use PHPUnit\Framework\TestCase;

/** V-07: the key is computed on the desktop (TypeScript) and on the server (PHP); the two must agree byte for byte. */
class SyncIdempotencyKeyTest extends TestCase
{
    /** The same vector is asserted in apps/desktop/tests/sync-auto.test.ts ("golden vector"). */
    public function test_php_matches_the_vector_the_typescript_outbox_computes(): void
    {
        $key = SyncIdempotencyKey::of('device-one', 'formulas', '00000000-0000-4000-8000-000000000001', 'upsert', null, [
            'id' => '00000000-0000-4000-8000-000000000001', 'n' => 5, 'name' => 'x', 'flag' => true, 'none' => null,
        ]);

        $this->assertSame('3126311a92914971f97515c30d0f3fda4f6283e81da98a4ac52066ef5c9db399', $key);
    }

    public function test_another_payload_or_base_gives_another_key(): void
    {
        $a = SyncIdempotencyKey::of('d', 'formulas', 'r', 'upsert', null, ['n' => 1]);

        $this->assertNotSame($a, SyncIdempotencyKey::of('d', 'formulas', 'r', 'upsert', null, ['n' => 2]));
        $this->assertNotSame($a, SyncIdempotencyKey::of('d', 'formulas', 'r', 'upsert', str_repeat('a', 64), ['n' => 1]));
        $this->assertSame($a, SyncIdempotencyKey::of('d', 'formulas', 'r', 'upsert', null, ['n' => 1]));
    }
}
