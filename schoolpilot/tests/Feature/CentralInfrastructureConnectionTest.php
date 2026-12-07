<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class CentralInfrastructureConnectionTest extends TestCase
{
    public function test_database_cache_and_locks_default_to_the_central_connection(): void
    {
        $this->assertSame('central_sqlite', config('cache.stores.database.connection'));
        $this->assertSame('central_sqlite', config('cache.stores.database.lock_connection'));
    }

    public function test_database_queue_defaults_to_the_central_connection(): void
    {
        $this->assertSame('central_sqlite', config('queue.connections.database.connection'));
        $this->assertSame('central_sqlite', config('queue.batching.database'));
        $this->assertSame('central_sqlite', config('queue.failed.database'));
    }

    public function test_sessions_default_to_the_central_connection(): void
    {
        $this->assertSame('central_sqlite', config('session.connection'));
    }
}
