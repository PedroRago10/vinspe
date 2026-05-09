<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Models;

/**
 * Data Transfer Object for a Country row from mv_countries.
 *
 * Requirements:
 *   1.5 — Countries stored in Custom_Table with ISO 3166-1 alpha-2 as PK.
 */
final class CountryDTO
{
    public function __construct(
        public readonly string  $code,
        public readonly string  $namePtBr,
        public readonly string  $nameEnUs,
        public readonly ?string $flagEmoji,
    ) {}

    /**
     * Hydrate a DTO from a raw database row (stdClass or associative array).
     *
     * @param object|array<string,mixed> $row
     */
    public static function fromRow(object|array $row): self
    {
        if (is_array($row)) {
            $row = (object) $row;
        }

        return new self(
            code:       (string) $row->code,
            namePtBr:   (string) $row->name_pt_br,
            nameEnUs:   (string) $row->name_en_us,
            flagEmoji:  isset($row->flag_emoji) ? (string) $row->flag_emoji : null,
        );
    }
}
