<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Services;

/**
 * Maps raw IMVDb API payloads to mv_music_videos column names.
 *
 * Two mapping modes are provided:
 *
 *  - mapToInternal()      Maps ALL fields (used on first insert).
 *  - mapSyncableFields()  Maps ONLY syncable fields (used on update, so that
 *                         local editorial data is never overwritten).
 *
 * Syncable fields (IMVDb API → mv_music_videos column):
 * ┌─────────────────────┬──────────────────────────────────────────────────┐
 * │ IMVDb payload key   │ mv_music_videos column(s)                        │
 * ├─────────────────────┼──────────────────────────────────────────────────┤
 * │ song_title          │ title_pt_br, title_en_us                         │
 * │ year                │ release_year                                     │
 * │ image.o             │ thumb_original                                   │
 * │ image.l             │ thumb_large                                      │
 * │ image.b             │ thumb_banner                                     │
 * │ image.t             │ thumb_thumb                                      │
 * │ artists             │ (handled separately via relationships)           │
 * │ directors           │ (handled separately via relationships)           │
 * └─────────────────────┴──────────────────────────────────────────────────┘
 *
 * Non-syncable fields (preserved from local data on updates):
 *   slug, description_pt_br, description_en_us, is_verified, status
 *
 * Requirement 2.2 — deduplication before inserting any record.
 * Requirement 2.3 — update only syncable fields, preserving local editorial data.
 * Requirement 13.2 — business logic in Service classes.
 */
class FieldMapper
{
    /**
     * Fields that are NEVER overwritten during a sync update.
     * They are populated only on first insert (via mapToInternal) and then
     * owned by the local editorial team.
     */
    private const NON_SYNCABLE = [
        'slug',
        'description_pt_br',
        'description_en_us',
        'is_verified',
        'status',
    ];

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Map ALL fields from an IMVDb API payload to mv_music_videos columns.
     *
     * Intended for use on first insert. Includes non-syncable fields with
     * computed or default values:
     *   - imvdb_id  → $payload['id']
     *   - slug      → sanitize_title("{song_title}-{id}")
     *   - status    → 'draft'
     *   - is_verified → 0
     *
     * Artists and directors are NOT included in the returned array; they are
     * handled separately via the relationship layer. Use extractArtists()
     * and extractDirectors() to obtain those values.
     *
     * @param array<string, mixed> $payload Decoded IMVDb API response array.
     *
     * @return array<string, mixed> Column → value map ready for $wpdb->insert().
     *
     * Requirement 2.2 — full mapping on insert.
     */
    public function mapToInternal(array $payload): array
    {
        $syncable = $this->mapSyncableFields($payload);

        $songTitle = $this->extractTitle($payload) ?? '';
        $imvdbId   = $payload['id'] ?? '';

        // Non-syncable fields computed from the payload on first insert.
        $nonSyncable = [
            'imvdb_id'           => isset($payload['id']) ? (int) $payload['id'] : null,
            'slug'               => sanitize_title($songTitle . '-' . $imvdbId),
            'description_pt_br'  => '',
            'description_en_us'  => '',
            'is_verified'        => 0,
            'status'             => 'draft',
        ];

        return array_merge($nonSyncable, $syncable);
    }

    /**
     * Map ONLY the syncable fields from an IMVDb API payload.
     *
     * Intended for use on update. Non-syncable fields (slug, descriptions,
     * is_verified, status) are intentionally absent from the returned array
     * so that $wpdb->update() never touches them.
     *
     * @param array<string, mixed> $payload Decoded IMVDb API response array.
     *
     * @return array<string, mixed> Column → value map ready for $wpdb->update().
     *
     * Requirement 2.3 — preserve local editorial data on sync update.
     */
    public function mapSyncableFields(array $payload): array
    {
        $image = $payload['image'] ?? [];

        $mapped = [
            // Title: always sync from IMVDb.
            'title_pt_br'    => $this->extractTitle($payload),
            'title_en_us'    => $this->extractTitle($payload),

            // Release year.
            'release_year'   => isset($payload['year']) ? (int) $payload['year'] : null,
            'aspect_ratio'   => isset($payload['aspect_ratio']) ? $this->nonEmptyString($payload['aspect_ratio']) : null,

            // Thumbnails.
            'thumb_original' => isset($image['o']) ? (string) $image['o'] : null,
            'thumb_large'    => isset($image['l']) ? (string) $image['l'] : null,
            'thumb_banner'   => isset($image['b']) ? (string) $image['b'] : null,
            'thumb_thumb'    => isset($image['t']) ? (string) $image['t'] : null,
        ];

        // Remove null values so callers can safely pass the result to $wpdb->update()
        // without accidentally NULLing columns that simply weren't in the payload.
        return array_filter(
            $mapped,
            static fn(mixed $v): bool => $v !== null,
        );
    }

    /**
     * Extract artist name strings from an IMVDb API payload.
     *
     * Returns a flat array of non-empty name strings. The caller is responsible
     * for resolving or creating Artist CPT posts and writing to mv_relationships.
     *
     * @param array<string, mixed> $payload Decoded IMVDb API response array.
     *
     * @return string[] Array of artist name strings.
     */
    public function extractArtists(array $payload): array
    {
        return $this->extractNamesFromKeys($payload, ['artists', 'artist']);
    }

    /**
     * Extract director name strings from an IMVDb API payload.
     *
     * Returns a flat array of non-empty name strings. The caller is responsible
     * for resolving or creating Director CPT posts and writing to mv_relationships.
     *
     * @param array<string, mixed> $payload Decoded IMVDb API response array.
     *
     * @return string[] Array of director name strings.
     */
    public function extractDirectors(array $payload): array
    {
        $names = $this->extractNamesFromKeys($payload, ['directors', 'director']);

        return array_values(array_unique(array_merge(
            $names,
            $this->extractCreditNamesByPosition($payload, ['dir', 'director']),
        )));
    }

    /**
     * Extract production company / studio names from common IMVDb payload keys.
     *
     * The public API has varied over time, so this method accepts multiple
     * shapes: top-level arrays, singular objects/strings, and credit lists with
     * role labels such as "production company" or "studio".
     *
     * @param array<string, mixed> $payload Decoded IMVDb API response array.
     *
     * @return string[] Array of studio/company name strings.
     */
    public function extractStudios(array $payload): array
    {
        $names = $this->extractNamesFromKeys($payload, [
            'studios',
            'studio',
            'companies',
            'company',
            'production_companies',
            'production_company',
            'productionCompany',
        ]);

        return array_values(array_unique(array_merge(
            $names,
            $this->extractCreditNamesByPosition($payload, ['prod_comp', 'studio', 'production company', 'label']),
        )));
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Extract the primary title from the payload.
     *
     * IMVDb uses the key 'song_title' for the video title.
     */
    private function extractTitle(array $payload): ?string
    {
        foreach (['song_title', 'title', 'name'] as $key) {
            if (!isset($payload[$key])) {
                continue;
            }

            $title = trim((string) $payload[$key]);

            if ($title !== '') {
                return $title;
            }
        }

        return null;
    }

    /**
     * Extract a flat list of non-empty name strings from an array of entity
     * objects (artists or directors) as returned by the IMVDb API.
     *
     * Each element is expected to be an associative array with at least a
     * 'name' key. Elements without a name or with an empty name are skipped.
     *
     * @param array<int, array<string, mixed>> $entities
     *
     * @return string[]
     */
    private function extractNames(array $entities): array
    {
        $names = [];

        foreach ($entities as $entity) {
            if (is_string($entity)) {
                $name = trim($entity);

                if ($name !== '') {
                    $names[] = $name;
                }

                continue;
            }

            if (!is_array($entity)) {
                continue;
            }

            $name = trim((string) (
                $entity['name']
                ?? $entity['artist_name']
                ?? $entity['display_name']
                ?? $entity['entity_name']
                ?? $entity['company_name']
                ?? $entity['title']
                ?? ''
            ));

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param string[] $keys
     * @return string[]
     */
    private function extractNamesFromKeys(array $payload, array $keys): array
    {
        $names = [];

        foreach ($keys as $key) {
            if (!array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if (is_string($value)) {
                $value = [$value];
            } elseif (is_array($value) && !array_is_list($value)) {
                $value = [$value];
            }

            if (is_array($value)) {
                $names = array_merge($names, $this->extractNames($value));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Extract entity names from IMVDb credit lists by matching position labels.
     *
     * @param string[] $needles
     * @return string[]
     */
    private function extractCreditNamesByPosition(array $payload, array $needles): array
    {
        $credits = $payload['credits'] ?? [];
        if (!is_array($credits)) {
            return [];
        }

        $creditRows = [];
        if (array_is_list($credits)) {
            $creditRows = $credits;
        } else {
            foreach (['crew', 'cast'] as $group) {
                if (isset($credits[$group]) && is_array($credits[$group])) {
                    $creditRows = array_merge($creditRows, $credits[$group]);
                }
            }
        }

        $names = [];
        foreach ($creditRows as $credit) {
            if (!is_array($credit)) {
                continue;
            }

            $position = strtolower(trim((string) (
                $credit['position_code']
                ?? $credit['position_name']
                ?? $credit['role']
                ?? $credit['credit']
                ?? $credit['type']
                ?? ''
            )));

            foreach ($needles as $needle) {
                if ($position !== '' && str_contains($position, strtolower($needle))) {
                    $names = array_merge($names, $this->extractNames([$credit]));
                    break;
                }
            }
        }

        return array_values(array_unique($names));
    }

    private function nonEmptyString(mixed $value): ?string
    {
        $string = trim((string) $value);

        return $string !== '' ? $string : null;
    }
}
