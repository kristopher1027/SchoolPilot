<?php

namespace Tests\\Feature;

use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use Tests\\TestCase;

class LibrarySchemaTest extends TestCase
{
    protected function tearDown(): void
    {
        DB::setDefaultConnection('sqlite');
        DB::purge('tenant_sqlite');
        parent::tearDown();
    }

    public function test_library_tables_create_and_rollback_with_required_integrity_columns(): void
    {
        config(['database.connections.tenant_sqlite' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::purge('tenant_sqlite');
        DB::setDefaultConnection('tenant_sqlite');

        Schema::create('users', fn (Blueprint $table) => $table->id());
        $migration = require database_path('migrations/tenant/2026_11_13_000001_create_library_management_tables.php');
        $migration->up();

        foreach (['library_categories', 'library_books', 'library_copies', 'library_loans', 'library_reservations'] as $table) {
            $this->assertTrue(Schema::connection('tenant_sqlite')->hasTable($table), "Missing table: {$table}");
        }

        $this->assertTrue(Schema::connection('tenant_sqlite')->hasColumn('library_loans', 'returned_at'));
        $this->assertTrue(Schema::connection('tenant_sqlite')->hasColumn('library_loans', 'fine_amount'));
        $this->assertTrue(Schema::connection('tenant_sqlite')->hasColumn('library_reservations', 'fulfilled_at'));

        $migration->down();
        $this->assertFalse(Schema::connection('tenant_sqlite')->hasTable('library_loans'));
        $this->assertFalse(Schema::connection('tenant_sqlite')->hasTable('library_books'));
    }
}
