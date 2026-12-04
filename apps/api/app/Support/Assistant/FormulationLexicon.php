<?php

namespace App\Support\Assistant;

use App\Support\Families\FamilyData;

/**
 * P-07: the deterministic check behind "nothing is guessed". The model extracts a request's product family, tier, price basis and margin basis, and
 * quotes the words of the person it took each from; a value counts as stated only when the quote is really in what the person typed AND the quote
 * holds a word that means that value (the words are in lang/{ar,en}/assistant.php `intent`, the family names are the registry's). A tier the person
 * never named, however likely, is therefore never accepted: the assistant asks.
 */
final class FormulationLexicon
{
    /** Code points (escaped, so this file holds no Arabic text): alef variants to alef, alef maqsura to yaa, taa marbuta to haa, tatweel removed, Arabic-Indic digits and separators to Latin. */
    private const FOLD = [
        "\u{0623}" => "\u{0627}", "\u{0625}" => "\u{0627}", "\u{0622}" => "\u{0627}", "\u{0649}" => "\u{064A}", "\u{0629}" => "\u{0647}", "\u{0640}" => '',
        "\u{0660}" => '0', "\u{0661}" => '1', "\u{0662}" => '2', "\u{0663}" => '3', "\u{0664}" => '4', "\u{0665}" => '5', "\u{0666}" => '6', "\u{0667}" => '7', "\u{0668}" => '8', "\u{0669}" => '9',
        "\u{066B}" => '.', "\u{060C}" => ',',
    ];

    public function __construct(private readonly FamilyData $families) {}

    /** @param  list<string>  $userTexts */
    public function typed(string $quote, array $userTexts): bool
    {
        $needle = $this->normalize($quote);

        return $needle !== '' && array_filter($userTexts, fn (string $text): bool => str_contains($this->normalize($text), $needle)) !== [];
    }

    public function mentionsFamily(string $quote, string $code): bool
    {
        foreach ($this->families->registry()['families'] as $family) {
            if ($family['code'] !== $code) {
                continue;
            }

            return $this->containsAny($quote, [$code, str_replace('_', ' ', $code), $family['name']['ar'] ?? '', $family['name']['en'] ?? '']);
        }

        return false;
    }

    public function mentionsTier(string $quote, string $tier): bool
    {
        return $this->containsAny($quote, $this->words('tiers', $tier));
    }

    public function mentionsPer(string $quote, string $per): bool
    {
        return $this->containsAny($quote, $this->words('per', $per));
    }

    public function mentionsBasis(string $quote, string $basis): bool
    {
        return $this->containsAny($quote, $this->words('basis', $basis));
    }

    public function mentions(string $quote, string $text): bool
    {
        return $this->containsAny($quote, [$text]);
    }

    /** Lower case, one Arabic spelling of alef, yaa and taa marbuta, no diacritics, Latin digits, single spaces. */
    public function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, self::FOLD);
        $text = (string) preg_replace('/[\x{064B}-\x{0652}]/u', '', $text);

        return (string) preg_replace('/\s+/u', ' ', $text);
    }

    /**
     * @param  list<string>  $words
     */
    private function containsAny(string $quote, array $words): bool
    {
        $haystack = $this->normalize($quote);
        foreach ($words as $word) {
            $needle = $this->normalize($word);
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> The words for a value, both languages (each lang entry is one string, the words separated by a bar). */
    private function words(string $group, string $value): array
    {
        $words = [];
        foreach (['ar', 'en'] as $locale) {
            $words = [...$words, ...explode('|', (string) __("assistant.intent.{$group}.{$value}", [], $locale))];
        }

        return array_values(array_filter($words, 'is_string'));
    }
}
