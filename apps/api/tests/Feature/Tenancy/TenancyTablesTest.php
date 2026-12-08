<?php

namespace Tests\Feature\Tenancy;

use App\Concerns\BelongsToTenant;
use App\Concerns\BelongsToTenantThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * U-04: the map in config/tenancy.php is complete and true. A table in the database that is in no list fails here (a new table cannot slip past tenancy), a model that
 * does not carry the trait its list says fails, and a table with a tenant_id column that is only "not scoped" must say why.
 */
class TenancyTablesTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function allTables(): array
    {
        return array_map(fn (array $table): string => $table['name'], Schema::getTables());
    }

    /** @return list<string> Every classified table, in every list. */
    private function classified(): array
    {
        return [
            ...array_keys(config('tenancy.scoped')),
            ...array_keys(config('tenancy.through_parent')),
            ...array_keys(config('tenancy.global')),
            ...array_keys(config('tenancy.not_scoped')),
        ];
    }

    public function test_every_table_of_the_database_is_classified_exactly_once(): void
    {
        $classified = $this->classified();

        $this->assertSame([], array_values(array_diff($this->allTables(), $classified)), 'a table is in no list of config/tenancy.php');
        $this->assertSame([], array_values(array_diff($classified, $this->allTables())), 'config/tenancy.php lists a table that does not exist');
        $this->assertSame([], array_keys(array_filter(array_count_values($classified), fn (int $count): bool => $count > 1)), 'a table is in more than one list');
    }

    public function test_a_scoped_table_has_a_tenant_id_and_its_model_carries_the_scope(): void
    {
        foreach (config('tenancy.scoped') as $table => $model) {
            $this->assertTrue(Schema::hasColumn($table, 'tenant_id'), "{$table} has no tenant_id");
            $this->assertContains(BelongsToTenant::class, class_uses_recursive($model), "{$model} does not use BelongsToTenant");
            $this->assertSame($table, (new $model)->getTable());
            $this->assertSame(in_array($table, config('tenancy.shared'), true), (new $model)->tenantRowsMayBeShared(), "{$model}: shared flag differs from config/tenancy.php");
        }
    }

    public function test_a_shared_table_has_a_nullable_tenant_id_and_a_strict_one_does_not(): void
    {
        foreach (config('tenancy.scoped') as $table => $model) {
            $column = collect(Schema::getColumns($table))->firstWhere('name', 'tenant_id');
            $this->assertSame(in_array($table, config('tenancy.shared'), true), $column['nullable'], "{$table}: tenant_id nullability and the shared list disagree");
        }
    }

    public function test_a_child_table_has_no_tenant_id_and_its_model_carries_the_parent_scope(): void
    {
        foreach (config('tenancy.through_parent') as $table => $model) {
            $this->assertFalse(Schema::hasColumn($table, 'tenant_id'), "{$table} has its own tenant_id: list it under scoped");
            $this->assertContains(BelongsToTenantThrough::class, class_uses_recursive($model), "{$model} does not use BelongsToTenantThrough");
            $this->assertSame($table, (new $model)->getTable());
            $this->assertInstanceOf(Model::class, new $model);
        }
    }

    public function test_a_table_that_holds_tenant_data_but_is_not_scoped_says_why(): void
    {
        foreach (config('tenancy.not_scoped') as $table => $reason) {
            $this->assertGreaterThan(30, strlen($reason), "{$table}: give the reason it is not scoped yet");
        }
        foreach (config('tenancy.global') as $table => $reason) {
            $this->assertNotSame('', $reason);
            if (! in_array($table, ['users', 'tenants'], true)) {
                $this->assertFalse(Schema::hasColumn($table, 'tenant_id'), "{$table} is global but has a tenant_id: scope it");
            }
        }
    }
}
