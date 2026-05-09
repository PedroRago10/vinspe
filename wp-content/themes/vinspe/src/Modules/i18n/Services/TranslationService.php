<?php

declare(strict_types=1);

namespace Vinspe\Modules\i18n\Services;

/**
 * Translation service for localised content fields.
 *
 * Resolves locale-specific column values (title, description, or any
 * arbitrary field) from a database row object or associative array,
 * applying a pt-BR fallback when the requested locale's value is absent.
 *
 * Column naming convention used throughout the platform:
 *   {fieldBase}_pt_br  — Portuguese (Brazil)
 *   {fieldBase}_en_us  — English (United States)
 *
 * Requirements:
 *   10.6 — Display content in the active locale with fallback to pt-BR.
 *   10.7 — Store translations in locale columns without duplicating records.
 */
final class TranslationService
{
    /** Default locale used as fallback when a translation is unavailable. */
    public const DEFAULT_LOCALE = 'pt-BR';

    /**
     * Maps BCP-47 locale tags to their corresponding column suffix.
     *
     * @var array<string, string>
     */
    private const LOCALE_SUFFIX_MAP = [
        'pt-BR' => 'pt_br',
        'en-US' => 'en_us',
    ];

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Return the localised title for the given row.
     *
     * Resolution order:
     *   - 'en-US': title_en_us → title_pt_br → ''
     *   - 'pt-BR' (default): title_pt_br → title_en_us → ''
     *
     * @param object|array<string, mixed> $row    Database row (object or assoc array).
     * @param string                      $locale BCP-47 locale tag (default: 'pt-BR').
     *
     * @return string Resolved title, or empty string when no value is found.
     */
    public function getTitle(object|array $row, string $locale = self::DEFAULT_LOCALE): string
    {
        return $this->getField($row, 'title', $locale);
    }

    /**
     * Return the localised description for the given row.
     *
     * Resolution order:
     *   - 'en-US': description_en_us → description_pt_br → ''
     *   - 'pt-BR' (default): description_pt_br → description_en_us → ''
     *
     * @param object|array<string, mixed> $row    Database row (object or assoc array).
     * @param string                      $locale BCP-47 locale tag (default: 'pt-BR').
     *
     * @return string Resolved description, or empty string when no value is found.
     */
    public function getDescription(object|array $row, string $locale = self::DEFAULT_LOCALE): string
    {
        return $this->getField($row, 'description', $locale);
    }

    /**
     * Return the localised value of an arbitrary field for the given row.
     *
     * The method constructs the column name as `{fieldBase}_{suffix}` where
     * the suffix is derived from the locale (e.g. 'pt-BR' → 'pt_br').
     *
     * Resolution order:
     *   1. Locale-specific column: {fieldBase}_{localeSuffix}
     *   2. pt-BR fallback column:  {fieldBase}_pt_br
     *   3. Empty string
     *
     * @param object|array<string, mixed> $row       Database row (object or assoc array).
     * @param string                      $fieldBase Base field name without locale suffix (e.g. 'title').
     * @param string                      $locale    BCP-47 locale tag (e.g. 'pt-BR', 'en-US').
     *
     * @return string Resolved field value, or empty string when no value is found.
     */
    public function getField(object|array $row, string $fieldBase, string $locale): string
    {
        $suffix        = $this->normalizeLocale($locale);
        $fallbackSuffix = $this->normalizeLocale(self::DEFAULT_LOCALE);

        $localeColumn   = $fieldBase . '_' . $suffix;
        $fallbackColumn = $fieldBase . '_' . $fallbackSuffix;

        // Resolve locale-specific value.
        $localeValue = $this->readColumn($row, $localeColumn);

        if ($localeValue !== null && $localeValue !== '') {
            return $localeValue;
        }

        // Fallback to pt-BR when locale-specific value is absent or empty.
        if ($localeColumn !== $fallbackColumn) {
            $fallbackValue = $this->readColumn($row, $fallbackColumn);

            if ($fallbackValue !== null && $fallbackValue !== '') {
                return $fallbackValue;
            }
        }

        return '';
    }

    /**
     * Normalise a BCP-47 locale tag to the column suffix used in the database.
     *
     * Examples:
     *   'pt-BR' → 'pt_br'
     *   'en-US' → 'en_us'
     *
     * For unrecognised locales the tag is lowercased and hyphens are replaced
     * with underscores, providing a best-effort suffix.
     *
     * @param string $locale BCP-47 locale tag.
     *
     * @return string Column suffix (lowercase, underscored).
     */
    public function normalizeLocale(string $locale): string
    {
        if (isset(self::LOCALE_SUFFIX_MAP[$locale])) {
            return self::LOCALE_SUFFIX_MAP[$locale];
        }

        // Best-effort normalisation for unregistered locales.
        return strtolower(str_replace('-', '_', $locale));
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Read a named column from a row that may be an object or an array.
     *
     * @param object|array<string, mixed> $row    Database row.
     * @param string                      $column Column name to read.
     *
     * @return string|null Column value cast to string, or null when absent.
     */
    private function readColumn(object|array $row, string $column): ?string
    {
        if (is_array($row)) {
            if (!array_key_exists($column, $row)) {
                return null;
            }

            $value = $row[$column];
        } else {
            if (!property_exists($row, $column)) {
                return null;
            }

            $value = $row->{$column};
        }

        if ($value === null) {
            return null;
        }

        return (string) $value;
    }
}
