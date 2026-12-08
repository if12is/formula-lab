<?php

namespace Tests\Feature\Tenancy;

use PHPUnit\Framework\TestCase;

/**
 * U-04: a FormRequest asks "does it exist / is it taken" only through App\Rules\TenantExists / TenantUnique, so the answer is narrowed to the tenant. Laravel's raw
 * `exists:` / Rule::exists / `unique:` / Rule::unique check the table itself and would let a foreign id be inferred. The only raw uses allowed are listed here.
 */
class TenantRulesUsageTest extends TestCase
{
    /** Accounts sign in by e-mail and a CAS number identifies a substance: both are unique across the whole install on purpose. */
    private const ALLOWED = [
        "Rule::unique('users', 'email')",
        "Rule::unique('substances', 'cas')",
    ];

    public function test_no_form_request_uses_a_raw_exists_or_unique_rule(): void
    {
        $offences = [];
        foreach ($this->phpFiles(dirname(__DIR__, 3).'/app/Http/Requests') as $file) {
            foreach (file($file) ?: [] as $number => $line) {
                if (preg_match('/[\'"](exists|unique):|Rule::(exists|unique)\(/', $line) !== 1) {
                    continue;
                }
                $allowed = array_filter(self::ALLOWED, fn (string $rule): bool => str_contains($line, $rule));
                if ($allowed === []) {
                    $offences[] = basename($file).':'.($number + 1).' '.trim($line);
                }
            }
        }

        $this->assertSame([], $offences, 'Use App\Rules\TenantExists / TenantUnique in a FormRequest.');
    }

    /** @return list<string> */
    private function phpFiles(string $directory): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
