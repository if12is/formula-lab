<?php

namespace App\Support\Coa;

/**
 * S-11: the ONE rule that says which certificate of analysis belongs to a Sanad purchase line, and how sure that is. Sanad's `batch_number` is an
 * internal id generated at receipt, NOT the supplier's lot, so it is never compared with a certificate. A line has two ways to a certificate:
 *
 *   verified  a person linked it (coa_lot_links: who, when, why). The newest link of the line is the one in force.
 *   probable  the line carries the supplier's own lot (`supplier_lot_no`, contract request S8) and a certificate of the SAME trade material has an
 *             equal lot after normalization (trimmed, case-insensitive). The system never promotes this to verified: only a person's link does.
 *
 * A line with neither is `unlinked`. A certificate's lot is the one a person confirmed on review (the confirming event's `lot_no`), else the one the
 * model read. The status of an extraction is its latest event (append-only); among probable matches a confirmed one wins over one waiting for a
 * person, which wins over a rejected one, then the newest.
 *
 * U-04: the probable match only looks at certificates of the line's own tenant (the raw SQL here bypasses the model scope, so it narrows by hand).
 *
 * Both the intake list (counted per purchase) and the intake page (per line) build their SQL from here, so they can never disagree.
 */
final class LotCoaSql
{
    /** @var string The normalization of a lot number, in SQL; keep it the only definition (see normalize() for the PHP twin used in tests). */
    private const NORMALIZED = 'lower(btrim(%s))';

    /** `verified`, `probable` or null (unlinked). */
    public static function link(string $line): string
    {
        return '(select m_c.link from ('.self::matches($line).') m_c order by '.self::priority().' limit 1)';
    }

    /** The status of the best matching certificate (`confirmed`, `extracted`, `rejected`), or null when none matches. */
    public static function status(string $line): string
    {
        return '(select m_c.status from ('.self::matches($line).') m_c order by '.self::priority().' limit 1)';
    }

    /** The id of that same certificate, or null. */
    public static function id(string $line): string
    {
        return '(select m_c.id from ('.self::matches($line).') m_c order by '.self::priority().' limit 1)';
    }

    /** The PHP twin of the SQL normalization: for tests and for showing which two lots were compared. */
    public static function normalize(?string $lot): ?string
    {
        $lot = mb_strtolower(trim((string) $lot));

        return $lot === '' ? null : $lot;
    }

    private static function matches(string $line): string
    {
        $certificateLot = "coalesce((select e_l.decisions->>'lot_no' from coa_extraction_events e_l where e_l.coa_extraction_id = c.id and e_l.status = 'confirmed' limit 1), c.lot_no)";
        $normalizedCertificateLot = sprintf(self::NORMALIZED, $certificateLot);
        $normalizedLine = sprintf(self::NORMALIZED, "{$line}.supplier_lot_no");
        $status = "coalesce((select e.status from coa_extraction_events e where e.coa_extraction_id = c.id order by e.id desc limit 1), 'extracted')";

        return "select c.id, {$status} as status, 'verified' as link, 0 as rank, l.linked_at as sort_at
            from coa_lot_links l
            join coa_extractions c on c.id = l.coa_extraction_id
            where l.sanad_purchase_line_uuid = {$line}.sanad_uuid
              and l.id = (select l2.id from coa_lot_links l2 where l2.sanad_purchase_line_uuid = l.sanad_purchase_line_uuid order by l2.linked_at desc, l2.id desc limit 1)
            union all
            select c.id, {$status} as status, 'probable' as link,
                   1 + case {$status} when 'confirmed' then 0 when 'extracted' then 1 else 2 end as rank, c.created_at as sort_at
            from coa_extractions c
            join trade_materials m on m.id = c.trade_material_id
            where m.sanad_product_uuid = {$line}.sanad_product_uuid
              and (c.tenant_id = {$line}.tenant_id or {$line}.tenant_id is null)
              and nullif(btrim({$line}.supplier_lot_no), '') is not null
              and nullif(btrim({$certificateLot}), '') is not null
              and {$normalizedCertificateLot} = {$normalizedLine}";
    }

    private static function priority(): string
    {
        return 'm_c.rank, m_c.sort_at desc, m_c.id';
    }
}
