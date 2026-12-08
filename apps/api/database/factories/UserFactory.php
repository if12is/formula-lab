<?php

namespace Database\Factories;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // A test account may open everything unless the test says otherwise (withRole); no real account is ever made this way.
            'role' => Role::Owner->value,
            // U-04: the Default tenant unless the test says otherwise (inTenant); it is created on first use.
            'tenant_id' => fn (): string => (string) app(EnsureDefaultTenantAction::class)()->getKey(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** A user holding the given role (a Role or its value; the role is never mass assignable, so it is a factory state). */
    public function withRole(Role|string $role): static
    {
        return $this->state(fn (array $attributes) => ['role' => $role instanceof Role ? $role->value : $role]);
    }

    /** An account of the given tenant (U-04). */
    public function inTenant(Tenant|string $tenant): static
    {
        return $this->state(fn (array $attributes) => ['tenant_id' => $tenant instanceof Tenant ? $tenant->getKey() : $tenant]);
    }

    public function owner(): static
    {
        return $this->withRole(Role::Owner);
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => ['disabled_at' => now()]);
    }
}
