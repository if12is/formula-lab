<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * U-01: the role x route-group matrix, in the owner's words (OWNER-DECISIONS item 1): owner everything, chemist formulas/lab/compliance (costs per the
 * field policy), production weights only (no percentages, no prices), accountant costs and prices only (no formula percentages). 200 or 403, never a
 * redirect for a signed-in role. The expectations are written out here, not read from config/rbac.php, so a config slip fails.
 */
class RoleAccessMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    /** @var array<string, string> Route name => the area it belongs to (documentation of the groups). */
    private const GROUPS = [
        'formulas.index' => 'formulas',
        'materials.index' => 'formulas',
        'families.index' => 'formulas',
        'packaging.index' => 'formulas',
        'calculators.index' => 'formulas',
        'lab.trials.index' => 'lab',
        'compliance.index' => 'lab',
        'coa.index' => 'lab',
        'tiers.index' => 'lab',
        'price-lists.index' => 'costs',
        'shipments.index' => 'costs',
        'settings.exchange-rates.index' => 'costs',
        'production.orders.index' => 'production',
        'data-quality.index' => 'quality',
        'exports.index' => 'exports',
        'system.health' => 'system',
        'sync.conflicts.index' => 'system',
        'settings.license.show' => 'system',
        'users.index' => 'users',
    ];

    /**
     * @return array<string, array{0: string, 1: array<string, int>}> Role => route name => expected status.
     */
    public static function reads(): array
    {
        $deny = fn (string ...$allowed): array => array_map(fn (string $route): int => in_array($route, $allowed, true) ? 200 : 403, array_combine(array_keys(self::GROUPS), array_keys(self::GROUPS)));

        return [
            'owner opens everything' => ['owner', $deny(...array_keys(self::GROUPS))],
            // The chemist: formulas, lab, compliance, costs and prices (read), production (read), data quality. Not the export log, system screens or accounts.
            'chemist' => ['chemist', $deny('formulas.index', 'materials.index', 'families.index', 'packaging.index', 'calculators.index', 'lab.trials.index', 'compliance.index', 'coa.index', 'tiers.index', 'price-lists.index', 'shipments.index', 'settings.exchange-rates.index', 'production.orders.index', 'data-quality.index')],
            // Production: weights only: production, data quality; no formula library, lab, costs, prices, system or accounts.
            'production' => ['production', $deny('production.orders.index', 'data-quality.index')],
            // The accountant: costs (and the formula list for the cost report, recipe stripped); the sell-price screens are the price group, which the field policy keeps from this role (U-07); no lab, no system.
            'accountant' => ['accountant', $deny('formulas.index', 'materials.index', 'families.index', 'packaging.index', 'calculators.index', 'shipments.index', 'settings.exchange-rates.index', 'production.orders.index', 'data-quality.index')],
        ];
    }

    /** @param  array<string, int>  $expected */
    #[DataProvider('reads')]
    public function test_each_role_opens_exactly_its_areas(string $role, array $expected): void
    {
        $this->actingAs(User::factory()->withRole(Role::from($role))->create());

        $actual = [];
        foreach (array_keys(self::GROUPS) as $route) {
            $actual[$route] = $this->get(route($route, [], false))->getStatusCode();
        }

        $this->assertSame($expected, $actual, "Role {$role}");
    }

    public function test_every_route_name_in_the_matrix_exists_and_carries_its_area_middleware(): void
    {
        foreach (self::GROUPS as $name => $area) {
            $route = app('router')->getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains("area:{$area}", $route->gatherMiddleware(), $name);
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> */
    public static function writes(): array
    {
        return [
            'chemist creates a formula' => ['chemist', 'post', 'formulas.store', true],
            'accountant cannot create a formula' => ['accountant', 'post', 'formulas.store', false],
            'production cannot create a formula' => ['production', 'post', 'formulas.store', false],
            'accountant writes costs' => ['accountant', 'post', 'shipments.store', true],
            'chemist cannot write costs' => ['chemist', 'post', 'shipments.store', false],
            'production cannot write costs' => ['production', 'post', 'shipments.store', false],
            'production starts a production order' => ['production', 'post', 'production.orders.store', true],
            'accountant cannot start a production order' => ['accountant', 'post', 'production.orders.store', false],
            'chemist cannot create users' => ['chemist', 'post', 'users.store', false],
            'accountant cannot create users' => ['accountant', 'post', 'users.store', false],
            'production cannot create users' => ['production', 'post', 'users.store', false],
            'owner creates users' => ['owner', 'post', 'users.store', true],
            'accountant cannot add a lab trial' => ['accountant', 'post', 'lab.trials.store', false],
            'chemist adds a lab trial' => ['chemist', 'post', 'lab.trials.store', true],
        ];
    }

    #[DataProvider('writes')]
    public function test_a_write_is_refused_with_403_before_anything_runs_unless_the_role_may_manage_the_area(string $role, string $method, string $routeName, bool $allowed): void
    {
        $this->actingAs(User::factory()->withRole(Role::from($role))->create());

        $status = $this->{$method}(route($routeName, [], false), [])->getStatusCode();

        if ($allowed) {
            $this->assertNotSame(403, $status, "{$role} {$routeName}");
            $this->assertNotSame(401, $status);
        } else {
            $this->assertSame(403, $status, "{$role} {$routeName}");
        }
    }

    public function test_a_refusal_is_a_translated_screen_for_a_page_and_json_for_an_api_call(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Production)->create());

        $this->get('/formulas')->assertForbidden()->assertInertia(fn ($page) => $page->component('Errors/Forbidden')->where('message', __('exceptions.area_forbidden', ['area' => __('access.areas.formulas')])));
        $this->getJson('/formulas')->assertForbidden()->assertJson(['message' => __('exceptions.area_forbidden', ['area' => __('access.areas.formulas')])]);
    }

    public function test_the_owner_passes_every_area_gate_and_every_other_role_only_its_own(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        foreach ((array) config('rbac.areas') as $area => $levels) {
            foreach (array_keys($levels) as $level) {
                $this->assertTrue($owner->can("{$area}.{$level}"), "owner {$area}.{$level}");
            }
        }

        $this->assertFalse(User::factory()->withRole(Role::Production)->create()->can('formulas.view'));
        $this->assertFalse(User::factory()->withRole(Role::Accountant)->create()->can('formulas.manage'));
        $this->assertTrue(User::factory()->withRole(Role::Accountant)->create()->can('costs.manage'));
        $this->assertFalse(User::factory()->withRole(Role::Chemist)->create()->can('users.view'));
    }

    public function test_the_four_roles_are_the_only_ones_and_each_has_a_label_in_both_languages(): void
    {
        $this->assertSame(['owner', 'chemist', 'production', 'accountant'], Role::values());
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (Role::cases() as $role) {
                $this->assertNotSame('enums.role.'.$role->value, $role->label());
            }
        }
    }

    public function test_the_assistant_is_for_the_roles_that_read_recipes(): void
    {
        config(['assistant.enabled' => true]);

        foreach ([Role::Production, Role::Accountant] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())->postJson('/api/assistant/ask', ['question' => 'x'])->assertForbidden();
        }
    }
}
