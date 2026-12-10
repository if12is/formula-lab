<?php

namespace Tests\Unit\Deployment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * V-01 / V-02: the production deployment files hold together. This reads files only (no Docker needed); that the images build and
 * the stack starts is checked by hand, see orchestration/context/deployment-runbook.md.
 */
class DeploymentFilesTest extends TestCase
{
    private const SECRETS_LEFT_EMPTY = [
        'APP_KEY', 'APP_MASTER_KEY', 'APP_MASTER_KEY_PREVIOUS', 'BACKUP_ENCRYPTION_KEY', 'ANTHROPIC_API_KEY',
        'DB_PASSWORD', 'REDIS_PASSWORD', 'SANAD_TOKEN', 'BASIC_AUTH_HASH',
    ];

    private function root(): string
    {
        return dirname(__DIR__, 5);
    }

    private function read(string $relative): string
    {
        $contents = file_get_contents($this->root().'/'.$relative);
        $this->assertIsString($contents, "{$relative} must exist");

        return $contents;
    }

    /** @return array<string, mixed> */
    private function compose(): array
    {
        return Yaml::parse($this->read('docker-compose.prod.yml'));
    }

    /** @return array<string, string> KEY => value of the active lines of .env.production.example */
    private function exampleEnv(): array
    {
        $values = [];
        foreach (preg_split('/\R/', $this->read('.env.production.example')) as $line) {
            if (preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', $line, $match)) {
                $values[$match[1]] = trim($match[2], " '\"");
            }
        }

        return $values;
    }

    public function test_compose_file_parses_and_has_the_expected_services(): void
    {
        $services = array_keys($this->compose()['services']);

        foreach (['postgres', 'redis', 'migrate', 'api', 'worker', 'etl-cron', 'web'] as $expected) {
            $this->assertContains($expected, $services);
        }
    }

    public function test_only_the_web_service_publishes_ports(): void
    {
        foreach ($this->compose()['services'] as $name => $service) {
            if ($name === 'web') {
                $this->assertEqualsCanonicalizing(['80:80', '443:443', '443:443/udp'], $service['ports']);

                continue;
            }
            $this->assertArrayNotHasKey('ports', $service, "{$name} must not publish ports");
        }
    }

    public function test_postgres_and_redis_sit_only_on_the_internal_network(): void
    {
        $compose = $this->compose();

        $this->assertTrue($compose['networks']['data']['internal']);
        $this->assertSame(['data'], $compose['services']['postgres']['networks']);
        $this->assertSame(['data'], $compose['services']['redis']['networks']);
    }

    public function test_migrations_run_only_in_the_one_shot_service(): void
    {
        $services = $this->compose()['services'];

        $this->assertSame('no', $services['migrate']['restart']);
        $this->assertStringContainsString('migrate', implode(' ', $services['migrate']['command']));

        foreach (['api', 'worker', 'etl-cron'] as $name) {
            $this->assertSame('service_completed_successfully', $services[$name]['depends_on']['migrate']['condition']);
            $this->assertStringNotContainsString('migrate', json_encode($services[$name]['command'] ?? []));
        }

        $this->assertStringNotContainsString('artisan migrate', $this->read('docker/prod/entrypoint.sh'));
        $this->assertDoesNotMatchRegularExpression('/^(CMD|ENTRYPOINT).*migrate/mi', $this->read('docker/prod/Dockerfile'));
    }

    public function test_every_service_has_a_read_only_root_filesystem_and_data_lives_on_named_volumes(): void
    {
        $compose = $this->compose();

        foreach ($compose['services'] as $name => $service) {
            if ($name === 'seed-reference') {
                continue;
            }
            $this->assertTrue($service['read_only'] ?? false, "{$name} should have a read-only root filesystem");
        }
        foreach (['postgres', 'storage', 'backups', 'caddy_data', 'redis'] as $volume) {
            $this->assertArrayHasKey($volume, $compose['volumes']);
        }
    }

    public function test_third_party_images_are_pinned_to_an_exact_tag(): void
    {
        foreach ($this->compose()['services'] as $name => $service) {
            if (isset($service['build']) || str_starts_with($service['image'], '${REGISTRY')) {
                continue;
            }
            $this->assertMatchesRegularExpression('/^[a-z0-9.\/-]+:\d+\.\d+(\.\d+)?[\w.-]*$/', $service['image'], "{$name} image must be pinned to a version, not latest");
        }

        $dockerfile = $this->read('docker/prod/Dockerfile');
        preg_match_all('/^ARG (PHP|NODE|CADDY)_VERSION=(\S+)$/m', $dockerfile, $versions, PREG_SET_ORDER);
        $this->assertCount(3, $versions);
        foreach ($versions as [, $which, $version]) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version, "{$which}_VERSION must be an exact version");
        }
    }

    /** @return array<string, array{string}> */
    public static function runtimeTargets(): array
    {
        return ['api' => ['api'], 'worker' => ['worker'], 'etl-cron' => ['etl-cron'], 'web' => ['web']];
    }

    #[DataProvider('runtimeTargets')]
    public function test_each_runtime_image_is_non_root_and_has_a_healthcheck(string $target): void
    {
        $dockerfile = $this->read('docker/prod/Dockerfile');
        $this->assertSame(1, preg_match('/^FROM .* AS '.preg_quote($target, '/').'$(.*?)(?=^FROM |\z)/ms', $dockerfile, $stage), "target {$target}");

        $this->assertStringContainsString('HEALTHCHECK', $stage[1]);

        // The user is set on the stage the target builds on (runtime-base for PHP, the stage itself for web).
        $effective = $target === 'web' ? $stage[1] : $this->stage($dockerfile, 'runtime-base');
        $this->assertMatchesRegularExpression('/^USER 10001:10001$/m', $effective);
    }

    private function stage(string $dockerfile, string $name): string
    {
        $this->assertSame(1, preg_match('/^FROM .* AS '.preg_quote($name, '/').'$(.*?)(?=^FROM |\z)/ms', $dockerfile, $stage));

        return $stage[1];
    }

    public function test_no_secret_is_baked_into_the_dockerfile_or_the_build_context(): void
    {
        $dockerfile = $this->read('docker/prod/Dockerfile');

        $this->assertDoesNotMatchRegularExpression('/^\s*(ENV|ARG)\s+\S*(KEY|PASSWORD|TOKEN|SECRET)\S*=\S+/mi', $dockerfile);
        $this->assertDoesNotMatchRegularExpression('/COPY\s+\S*\.env(\s|$)/', $dockerfile);

        $ignore = $this->read('.dockerignore');
        $this->assertStringContainsString('**/.env', $ignore);
        $this->assertStringContainsString('**/node_modules', $ignore);
        $this->assertStringContainsString('**/vendor', $ignore);
    }

    public function test_the_php_image_carries_node_the_engine_packages_and_the_extensions_the_app_needs(): void
    {
        $dockerfile = $this->read('docker/prod/Dockerfile');

        foreach (['pdo_pgsql', 'zip', 'pcntl', 'intl', 'redis', 'postgresql-client-', 'poppler-utils'] as $needle) {
            $this->assertStringContainsString($needle, $dockerfile);
        }
        $this->assertStringContainsString('COPY --from=node-bin /usr/local/bin/node', $dockerfile);
        $this->assertStringContainsString('COPY packages/engine /app/packages/engine', $dockerfile);
        $this->assertStringContainsString('COPY packages/optimizer /app/packages/optimizer', $dockerfile);
        $this->assertStringContainsString('pnpm install --frozen-lockfile --prod --filter @fl/optimizer...', $dockerfile);
    }

    public function test_the_example_env_leaves_secrets_empty_and_the_assistant_off(): void
    {
        $env = $this->exampleEnv();

        foreach (self::SECRETS_LEFT_EMPTY as $key) {
            $this->assertArrayHasKey($key, $env, "{$key} must be documented");
            $this->assertSame('', $env[$key], "{$key} must be empty in the example");
        }
        $this->assertSame('false', $env['ASSISTANT_ENABLED']);
        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG']);
        $this->assertSame('true', $env['TERMS_GATE_ENFORCED']);
        $this->assertSame('true', $env['SESSION_SECURE_COOKIE']);
    }

    public function test_every_variable_the_compose_file_reads_is_documented_in_the_example(): void
    {
        $compose = $this->read('docker-compose.prod.yml');
        $documented = $this->exampleEnv();

        preg_match_all('/\$\{([A-Z][A-Z0-9_]*)[:?}-]/', $compose, $matches);
        foreach (array_unique($matches[1]) as $variable) {
            $this->assertArrayHasKey($variable, $documented, "{$variable} is read by docker-compose.prod.yml but missing from .env.production.example");
        }

        preg_match_all('/REQUIRE_ENV: "([^"]+)"/', $compose, $required);
        foreach (explode(' ', implode(' ', $required[1])) as $variable) {
            $this->assertArrayHasKey($variable, $documented, "{$variable} is required at start but missing from .env.production.example");
        }
    }

    /** @return array<string, array{string}> */
    public static function configFilesWithOperatorSettings(): array
    {
        return ['backup' => ['backup'], 'crypto' => ['crypto'], 'terms' => ['terms'], 'sanad' => ['sanad']];
    }

    #[DataProvider('configFilesWithOperatorSettings')]
    public function test_every_env_key_of_these_config_files_is_documented_in_the_example(string $file): void
    {
        $config = file_get_contents(dirname(__DIR__, 3)."/config/{$file}.php");
        $example = $this->read('.env.production.example');

        preg_match_all("/env\('([A-Z][A-Z0-9_]*)'/", $config, $matches);
        foreach (array_unique($matches[1]) as $key) {
            if (str_starts_with($key, 'SANAD_MOCK_')) {
                continue;
            }
            $this->assertMatchesRegularExpression('/^#?\s*'.preg_quote($key, '/').'=/m', $example, "{$key} (config/{$file}.php) is missing from .env.production.example");
        }
    }

    public function test_the_caddyfile_takes_its_domain_from_the_environment_and_keeps_the_health_route_open(): void
    {
        $caddyfile = $this->read('docker/prod/Caddyfile');

        $this->assertStringContainsString('{$SITE_ADDRESS}', $caddyfile);
        $this->assertStringContainsString('{$ACME_EMAIL}', $caddyfile);
        // Outside the edge login: the health routes (/up and the V-04 probes, statuses only), the public landing page with its hashed assets (W-05, owner decision 11)
        // and the device APIs that carry their own Authorization token (Sanad, desktop sync).
        $this->assertStringContainsString('not path /up /health/live /health/ready /welcome /build/* /api/sanad/* /api/sync/*', $caddyfile);
        $this->assertStringNotContainsString('auto_https off', $caddyfile);
    }

    public function test_the_filled_in_env_file_cannot_be_committed(): void
    {
        $this->assertMatchesRegularExpression('/^\.env\.production$/m', $this->read('.gitignore'));
    }
}
