<?php

namespace App\Support\Coa;

/**
 * S-11: the ONE rule that says which certificate of analysis belongs to a Sanad purchase line: an extraction of the trade material linked to
 * the line's Sanad product whose lot number equals the line's batch number (compared trimmed and case-insensitively). A line without a batch
 * number, or whose product is not linked to a material, matches nothing. The status of an extraction is its latest event (append-only), and when
 * several extractions match, a confirmed one wins over one still waiting for a person, which wins over a rejected one.
 *
 * Both the intake list (counted per purchase) and the intake page (per line) build their SQL from here, so they can never disagree.
 */
final class LotCoaSql
{
    /** The status of the best matching certificate of a line (`confirmed`, `extracted`, `rejected`), or null when none matches. */
    public static function status(string $line): string
    {
        return '(select m_c.status from ('.self::matches($line).') m_c order by '.self::priority().' limit 1)';
    }

    /** The id of that same certificate, or null. */
    public static function id(string $line): string
    {
        return '(select m_c.id from ('.self::matches($line).') m_c order by '.self::priority().' limit 1)';
    }

    private static function matches(string $line): string
    {
        return "select c.id, c.created_at, coalesce((select e.status from coa_extraction_events e where e.coa_extraction_id = c.id order by e.id desc limit 1), 'extracted') as status
            from coa_extractions c
            join trade_materials m on m.id = c.trade_material_id
            where m.sanad_product_uuid = {$line}.sanad_product_uuid
              and {$line}.batch_number is not null and c.lot_no is not null
              and lower(btrim(c.lot_no)) = lower(btrim({$line}.batch_number))";
    }

    private static function priority(): string
    {
        return "case m_c.status when 'confirmed' then 0 when 'extracted' then 1 else 2 end, m_c.created_at desc, m_c.id";
    }
}
