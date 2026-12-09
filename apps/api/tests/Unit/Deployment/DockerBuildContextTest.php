<?php

namespace Tests\Unit\Deployment;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * V-01 / V-02: what a `docker build` needs from the build context is really there, and the compose file names stages the Dockerfile defines. Files only: no Docker daemon
 * exists in the test environment, so this does NOT prove the images build (see the deployment runbook for the smoke test on a machine with Docker).
 */
class DockerBuildContextTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 5);
    }

    /** @return list<string> The text of each Dockerfile instruction, continuation lines joined. */
    private function instructions(string $relative): array
    {
        $text = (string) file_get_contents($this->root().'/'.$relative);
        $text = preg_replace('/\\\\\R/', ' ', $text);
        $instructions = [];
        foreach (preg_split('/\R/', (string) $text) as $line) {
            $line = trim($line);
            if ($line !== '' && $line[0] !== '#') {
                $instructions[] = $line;
            }
        }

        return $instructions;
    }

    /** @return list<string> */
    private function ignorePatterns(): array
    {
        $patterns = [];
        foreach (preg_split('/\R/', (string) file_get_contents($this->root().'/.dockerignore')) as $line) {
            $line = trim($line);
            if ($line !== '' && $line[0] !== '#' && $line[0] !== '!') {
                $patterns[] = $line;
            }
        }

        return $patterns;
    }

    private function ignored(string $path): bool
    {
        foreach ($this->ignorePatterns() as $pattern) {
            $regex = '#^'.str_replace(['\*\*/', '\*\*', '\*'], ['(?:.*/)?', '.*', '[^/]*'], preg_quote($pattern, '#')).'(?:/.*)?$#';
            if (preg_match($regex, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    public function test_every_file_the_dockerfile_copies_from_the_context_exists_and_is_not_ignored(): void
    {
        $seen = 0;
        foreach ($this->instructions('docker/prod/Dockerfile') as $instruction) {
            if (preg_match('/^COPY\s+(?!--from)(?:--\S+\s+)*(\S+)\s+\S+$/', $instruction, $match) !== 1) {
                continue;
            }
            $seen++;
            $source = rtrim($match[1], '/');
            if ($source === '.') {
                continue;
            }
            $this->assertFileExists($this->root().'/'.$source, "COPY {$source} has no source in the repository");
            $this->assertFalse($this->ignored($source), "COPY {$source} is excluded by .dockerignore, so the build would fail");
        }

        $this->assertGreaterThan(15, $seen);
    }

    public function test_every_build_target_of_the_compose_file_is_a_stage_of_the_dockerfile(): void
    {
        $stages = [];
        foreach ($this->instructions('docker/prod/Dockerfile') as $instruction) {
            if (preg_match('/^FROM\s+\S+\s+AS\s+(\S+)$/i', $instruction, $match) === 1) {
                $stages[] = $match[1];
            }
        }
        $compose = Yaml::parse((string) file_get_contents($this->root().'/docker-compose.prod.yml'));

        $targets = 0;
        foreach ($compose['services'] as $name => $service) {
            if (! isset($service['build'])) {
                continue;
            }
            $targets++;
            $this->assertSame('docker/prod/Dockerfile', $service['build']['dockerfile'] ?? 'docker/prod/Dockerfile', "{$name} builds another Dockerfile");
            $this->assertContains($service['build']['target'] ?? '', $stages, "{$name} builds a target the Dockerfile does not define");
        }

        $this->assertGreaterThanOrEqual(4, $targets);
    }

    public function test_every_copy_from_names_an_earlier_stage_and_the_copied_paths_are_not_secrets(): void
    {
        $defined = [];
        foreach ($this->instructions('docker/prod/Dockerfile') as $instruction) {
            if (preg_match('/^FROM\s+\S+\s+AS\s+(\S+)$/i', $instruction, $match) === 1) {
                $defined[] = $match[1];
            }
            if (preg_match('/^COPY\s+--from=(\S+)\s+(\S+)/', $instruction, $match) === 1) {
                $this->assertContains($match[1], $defined, "COPY --from={$match[1]} names a stage defined later or not at all");
                $this->assertDoesNotMatchRegularExpression('/\.env(?!\.example)|\.pem$|\.key$/', $match[2]);
            }
        }
    }

    public function test_the_dev_and_prod_dockerfiles_and_the_hadolint_settings_exist_and_ignore_only_the_documented_rules(): void
    {
        $this->assertFileExists($this->root().'/docker/dev/php.Dockerfile');
        $settings = Yaml::parse((string) file_get_contents($this->root().'/.hadolint.yaml'));

        $this->assertSame(['DL3025', 'DL3008'], $settings['ignored'], 'a new ignored hadolint rule needs a reason in .hadolint.yaml and in this test');
    }
}
