<?php

namespace App\Rules;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * U-04: the one "this value is not taken yet" rule for a tenant-owned table. Uniqueness is per tenant: the question goes through the model's tenant scope, so two
 * tenants may both have a formula code "F-1" and a tenant never learns that another tenant uses one. (Accounts' e-mail and reference data such as a CAS number are
 * unique across the whole install on purpose and keep Laravel's own unique rule: see Tests/Feature/Tenancy/TenantRulesUsageTest.php.)
 */
final class TenantUnique implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     * @param  (Closure(Builder<Model>): void)|null  $constrain  Narrower scope of the uniqueness (e.g. "per material").
     */
    public function __construct(private readonly string $model, private readonly string $column, private readonly ?string $ignoreId = null, private readonly ?Closure $constrain = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_int($value)) {
            return;
        }

        $taken = app(CurrentTenant::class)->runAs(app(EnsureDefaultTenantAction::class)()->getKey(), function () use ($value): bool {
            $model = new ($this->model);
            $query = ($this->model)::query()->where($model->qualifyColumn($this->column), $value);
            if ($this->ignoreId !== null) {
                $query->whereKeyNot($this->ignoreId);
            }
            if ($this->constrain !== null) {
                ($this->constrain)($query);
            }

            return $query->exists();
        });

        if ($taken) {
            $fail('validation.unique')->translate();
        }
    }
}
