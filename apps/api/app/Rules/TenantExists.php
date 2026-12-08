<?php

namespace App\Rules;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * U-04: the one "this id exists" rule of every FormRequest. It asks the Eloquent model, not the raw table, so the model's tenant scope (TenantScope /
 * TenantParentScope) narrows the question to the caller's tenant: a row of another tenant answers "does not exist", exactly like a missing one, so a foreign
 * id cannot be inferred from the difference between two error messages. With nobody signed in the question is asked as the Default tenant (never unscoped).
 *
 * A model with no tenant (reference data) is a plain existence check; using this rule there too keeps a single rule for every FormRequest
 * (Tests/Feature/Tenancy/TenantRulesUsageTest.php fails for a raw `exists:` / Rule::exists / Rule::unique on a table that is not in its allowlist).
 */
final class TenantExists implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     * @param  (Closure(Builder<Model>): void)|null  $constrain  Extra conditions on the same query (a kind, a parent, "not deleted").
     */
    public function __construct(private readonly string $model, private readonly string $column = 'id', private readonly ?Closure $constrain = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_int($value)) {
            $fail('validation.exists')->translate();

            return;
        }
        // A malformed uuid is reported by the `uuid` rule; asking the database about it would only raise an error.
        if (in_array($this->column, ['id', 'uuid'], true) && ! Str::isUuid((string) $value)) {
            return;
        }

        $exists = app(CurrentTenant::class)->runAs(app(EnsureDefaultTenantAction::class)()->getKey(), function () use ($value): bool {
            $query = ($this->model)::query()->where((new ($this->model))->qualifyColumn($this->column), $value);
            if ($this->constrain !== null) {
                ($this->constrain)($query);
            }

            return $query->exists();
        });

        if (! $exists) {
            $fail('validation.exists')->translate();
        }
    }
}
