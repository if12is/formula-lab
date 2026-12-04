<?php

namespace App\Support\Families;

use JsonException;
use RuntimeException;

/**
 * The one reader of the product family data files (config/families.php). The vocabulary (which calculations and measured
 * properties exist, what a template line role can be) is part of the registry file, so the database rows and the screens
 * resolve it from here and never keep a second list.
 */
final class FamilyData
{
    /** @var array<string, mixed>|null */
    private ?array $registry = null;

    /** @var array<string, mixed>|null */
    private ?array $ifraMap = null;

    /** @return array<string, mixed> */
    public function registry(): array
    {
        return $this->registry ??= $this->readJson((string) config('families.registry_path'));
    }

    /** @return list<array<string, mixed>> The template files' templates, in file order. */
    public function templates(): array
    {
        $templates = [];

        foreach (glob((string) config('families.templates_glob')) ?: [] as $file) {
            $document = $this->readJson($file);

            foreach ($document['templates'] ?? [] as $template) {
                $templates[] = $template;
            }
        }

        return $templates;
    }

    /** @return array<string, mixed> The disinfectant flag data (N-12): the EDA path, the claims that trigger it and the groups that imply it. */
    public function disinfectantFlag(): array
    {
        return $this->readJson((string) config('families.disinfectant_flag_path'));
    }

    /** @return list<string> The claim codes a formula may carry, in the data file's order. */
    public function claimCodes(): array
    {
        return array_column($this->disinfectantFlag()['claims'], 'code');
    }

    /**
     * The E-13 entry of a product family: its IFRA category as the IFRA guidance settles it (or null), how sure that is, and what else it could be.
     *
     * @return array{familyCode: string, ifraCategory: string|null, basis: string, otherCandidates: list<string>, familyFileCategory: string|null, agreesWithFamilyFile: bool}|null
     */
    public function ifraMappingFor(string $familyCode): ?array
    {
        $this->ifraMap ??= $this->readJson((string) config('families.ifra_map_path'));

        foreach ($this->ifraMap['mappings'] as $mapping) {
            if ($mapping['familyCode'] === $familyCode) {
                return $mapping;
            }
        }

        return null;
    }

    /** @return array{document: string, confidence: string}|null The source of the E-13 map. */
    public function ifraMapSource(): ?array
    {
        $this->ifraMap ??= $this->readJson((string) config('families.ifra_map_path'));

        return $this->ifraMap['source'] ?? null;
    }

    /** @return list<array{id: string, status: string, calculatorKey: string|null}> */
    public function calculations(): array
    {
        return $this->registry()['vocabulary']['calculations'];
    }

    /** @return array{id: string, status: string, calculatorKey: string|null}|null */
    public function calculation(string $id): ?array
    {
        foreach ($this->calculations() as $entry) {
            if ($entry['id'] === $id) {
                return $entry;
            }
        }

        return null;
    }

    /** @return list<array{id: string, labProperty: string|null}> */
    public function measuredProperties(): array
    {
        return $this->registry()['vocabulary']['measuredProperties'];
    }

    /** The lab loop's property (App\Enums\LabProperty value) a measured property id is recorded as, or null while the lab cannot record it. */
    public function labPropertyOf(string $id): ?string
    {
        foreach ($this->measuredProperties() as $entry) {
            if ($entry['id'] === $id) {
                return $entry['labProperty'];
            }
        }

        return null;
    }

    /** @return list<string> */
    public function roles(): array
    {
        return $this->registry()['vocabulary']['roles'];
    }

    /** @return list<array{id: string, title: string, confidence: string}> */
    public function sources(): array
    {
        return $this->registry()['sources'];
    }

    /** @return array<string, mixed> */
    private function readJson(string $file): array
    {
        try {
            $document = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $document = null;
        }

        if (! is_array($document)) {
            throw new RuntimeException("Not a family data file: {$file}");
        }

        return $document;
    }
}
