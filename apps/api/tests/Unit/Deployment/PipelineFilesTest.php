<?php

namespace Tests\Unit\Deployment;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** V-05: the CI/CD workflows and the server-side deploy script hold together. Reads files only; a real run needs GitHub and a server (HUMAN-TODO V-05). */
class PipelineFilesTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 5);
    }

    /** @return array<string, mixed> */
    private function workflow(string $name): array
    {
        return Yaml::parseFile($this->root().'/.github/workflows/'.$name);
    }

    public function test_ci_runs_lint_typecheck_vitest_phpunit_with_postgres_and_the_build(): void
    {
        $ci = $this->workflow('ci.yml');
        $text = (string) file_get_contents($this->root().'/.github/workflows/ci.yml');

        foreach (['js', 'php', 'build', 'e2e', 'migration-safety'] as $job) {
            $this->assertArrayHasKey($job, $ci['jobs']);
        }
        foreach (['pnpm lint', 'pnpm typecheck', 'pnpm test', 'php artisan test', 'pnpm --filter @fl/api build', 'deploy:preflight', 'remote-deploy.test.sh', 'composer audit', 'pnpm audit --prod', 'CI_AUDIT_STRICT'] as $command) {
            $this->assertStringContainsString($command, $text);
        }
        $this->assertStringContainsString('postgres:16', $text);
        // The deploy workflow reuses this pipeline.
        $this->assertArrayHasKey('workflow_call', $ci[true] ?? $ci['on']);
    }

    public function test_deploy_builds_four_images_then_waits_for_the_production_environment_approval(): void
    {
        $deploy = $this->workflow('deploy.yml');
        $jobs = $deploy['jobs'];

        $this->assertSame('./.github/workflows/ci.yml', $jobs['verify']['uses']);
        $this->assertSame('verify', $jobs['images']['needs']);
        $this->assertSame(['api', 'web', 'worker', 'etl-cron'], $jobs['images']['strategy']['matrix']['target']);
        $this->assertSame('images', $jobs['deploy']['needs']);
        // The manual approval gate is the required reviewers of this GitHub environment.
        $this->assertSame('production', $jobs['deploy']['environment']['name']);
        $this->assertSame('deploy-production', $deploy['concurrency']['group']);
        $this->assertFalse($deploy['concurrency']['cancel-in-progress']);
    }

    public function test_the_workflows_name_no_server_domain_or_registry_value(): void
    {
        $text = (string) file_get_contents($this->root().'/.github/workflows/deploy.yml');

        foreach (['DEPLOY_HOST', 'DEPLOY_USER', 'DEPLOY_SSH_KEY', 'REGISTRY_TOKEN', 'TAIF_KIT_READ_TOKEN'] as $secret) {
            $this->assertStringContainsString('secrets.'.$secret, $text);
        }
        foreach (['REGISTRY', 'DEPLOY_PATH', 'DEPLOY_HEALTH_URL'] as $variable) {
            $this->assertStringContainsString('vars.'.$variable, $text);
        }
        $this->assertDoesNotMatchRegularExpression('~ghcr\.io/|https?://[a-z0-9.-]+\.[a-z]{2,}~i', preg_replace('~#.*$~m', '', $text));
    }

    public function test_the_deploy_script_takes_a_backup_and_preflights_before_it_migrates(): void
    {
        $script = (string) file_get_contents($this->root().'/scripts/deploy/remote-deploy.sh');
        // Compare the commands, not the header comment that describes them.
        $script = (string) preg_replace('~^\s*#.*$~m', '', $script);
        $order = ['backup:run', 'backup:verify', 'deploy:preflight --require-backup', 'migrate:status --pending', 'migrate --pretend --force', 'up -d --remove-orphans', 'monitoring:self-check'];

        $last = -1;
        foreach ($order as $step) {
            $position = strpos($script, $step);
            $this->assertNotFalse($position, $step);
            $this->assertGreaterThan($last, $position, $step.' must come after the previous step');
            $last = $position;
        }
        $this->assertStringContainsString('do NOT run migrate:rollback', $script);
        $this->assertDoesNotMatchRegularExpression('~artisan\s+migrate:rollback~', $script);
    }
}
