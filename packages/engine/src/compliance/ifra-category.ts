/**
 * The spelling of an IFRA product category (L-09). A certificate, a formula and the imported guidance may write the same category
 * differently ("Cat 5a", " 5A ", "category 5A"): only the spelling is normalised here, nothing is guessed. Whether the code is one the
 * imported guidance lists is a separate question (see `isOfficialIfraCategory`).
 */

/** "Cat 4", "category 4", " 5a " -> "4", "5A"; blank or absent -> null. */
export function normalizeIfraCategory(text: string | undefined): string | null {
  const trimmed = (text ?? '').trim().toUpperCase().replace(/^(CATEGORY|CAT)\b\.?\s*/, '').trim();
  return trimmed === '' ? null : trimmed;
}

/** True when the text, once its spelling is normalised, is one of the category codes given (the imported guidance's list). */
export function isOfficialIfraCategory(text: string | undefined, officialCodes: readonly string[]): boolean {
  const code = normalizeIfraCategory(text);
  return code !== null && officialCodes.map((c) => c.trim().toUpperCase()).includes(code);
}
