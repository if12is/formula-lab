<?php

namespace Tests\Feature\Desktop;

use App\Support\Desktop\MirrorSchema;
use App\Support\Desktop\MirrorSchemaDrift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D-08: the SQLite mirror is a subset of this PostgreSQL schema, described by apps/desktop/db/mirror-schema.json. This test fails when
 * a mirrored table or column drifts (renamed, dropped, retyped, nullability changed) or when a new column of a mirrored table is not
 * accounted for. The drift check itself is proven with deliberately broken copies of the definition.
 */
class MirrorSchemaDriftTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_mirror_matches_postgresql(): void
    {
        $this->assertSame([], (new MirrorSchemaDrift)->differences(MirrorSchema::load()));
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $mutate */
    private function drifted(callable $mutate): MirrorSchema
    {
        $real = MirrorSchema::load();

        return new MirrorSchema($real->schemaVersion, $mutate($real->tables));
    }

    public function test_a_renamed_mirrored_column_is_reported(): void
    {
        $schema = $this->drifted(function (array $tables): array {
            $tables['formulas']['columns'][2]['name'] = 'formula_code';

            return $tables;
        });

        $problems = (new MirrorSchemaDrift)->differences($schema);
        $this->assertContains('formulas.formula_code: mirrored but missing in PostgreSQL', $problems);
        $this->assertContains('formulas.code: exists in PostgreSQL but is neither mirrored nor excluded', $problems);
    }

    public function test_a_changed_type_and_a_changed_nullability_are_reported(): void
    {
        $schema = $this->drifted(function (array $tables): array {
            foreach ($tables['prices']['columns'] as &$column) {
                if ($column['name'] === 'amount') {
                    $column['type'] = 'integer';
                }
                if ($column['name'] === 'fx_rate') {
                    $column['nullable'] = false;
                }
            }

            return $tables;
        });

        $problems = (new MirrorSchemaDrift)->differences($schema);
        $this->assertContains('prices.amount: mirror type integer is not compatible with PostgreSQL numeric', $problems);
        $this->assertContains('prices.fx_rate: nullable differs (mirror no, PostgreSQL yes)', $problems);
    }

    public function test_a_postgresql_column_that_is_neither_mirrored_nor_excluded_is_reported(): void
    {
        $schema = $this->drifted(function (array $tables): array {
            unset($tables['trade_materials']['excluded']['ionicity']);

            return $tables;
        });

        $this->assertContains('trade_materials.ionicity: exists in PostgreSQL but is neither mirrored nor excluded', (new MirrorSchemaDrift)->differences($schema));
    }

    public function test_a_missing_table_and_an_excluded_column_without_a_reason_are_reported(): void
    {
        $schema = $this->drifted(function (array $tables): array {
            $tables['no_such_table'] = ['mutable' => false, 'columns' => [['name' => 'id', 'type' => 'uuid', 'nullable' => false]], 'excluded' => []];
            $tables['tenants']['excluded']['wrapped_data_key'] = ' ';

            return $tables;
        });

        $problems = (new MirrorSchemaDrift)->differences($schema);
        $this->assertContains('no_such_table: table does not exist in PostgreSQL', $problems);
        $this->assertContains('tenants.wrapped_data_key: excluded without a reason', $problems);
    }

    public function test_an_excluded_column_that_is_not_null_without_default_is_reported(): void
    {
        // formulas.code is NOT NULL without a default: excluding it would make an offline-created formula impossible to apply.
        $schema = $this->drifted(function (array $tables): array {
            $tables['formulas']['columns'] = array_values(array_filter($tables['formulas']['columns'], fn (array $c): bool => $c['name'] !== 'code'));
            $tables['formulas']['excluded']['code'] = 'pretend';

            return $tables;
        });

        $this->assertContains('formulas.code: excluded but NOT NULL without a default (an offline row could not be applied)', (new MirrorSchemaDrift)->differences($schema));
    }

    public function test_the_tables_are_in_dependency_order_and_only_derived_tables_are_editable_offline(): void
    {
        $schema = MirrorSchema::load();
        $this->assertSame(['tenants', 'sources', 'trade_materials', 'prices', 'exchange_rates', 'formulas', 'formula_versions', 'formula_lines'], $schema->tableNames());
        $editable = array_keys(array_filter($schema->tables, fn (array $t): bool => $t['mutable']));
        $this->assertSame(['prices', 'formulas', 'formula_versions', 'formula_lines'], $editable);
    }
}
