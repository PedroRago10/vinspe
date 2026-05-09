<?php

declare(strict_types=1);

namespace Vinspe\Modules\Embeds\Repositories;

/**
 * Repository for the mv_video_embeds table.
 *
 * All queries use $wpdb->prepare() for SQL injection prevention.
 *
 * Requirements:
 *   7.1 — Store Embeds in mv_video_embeds with provider, external_id, type, language, status.
 *   7.3 — Support multiple Embeds per Music_Video.
 *   7.4 — When an Embed is marked inactive, hide it from public pages without deleting.
 *   12.4 — Sanitize and validate all inputs; use prepared statements.
 *   13.3 — Repository is the sole database access layer.
 */
final class VideoEmbedRepository
{
    private string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $this->wpdb->prefix . 'mv_video_embeds';
    }

    /**
     * Return all embeds for a given music video, ordered by is_primary DESC
     * then created_at ASC (primary embed first, then chronological order).
     *
     * Requirement 7.3 — Support multiple Embeds per Music_Video.
     *
     * @param int $musicVideoId Internal music video ID.
     *
     * @return array<int, object> Array of raw row objects.
     */
    public function findByMusicVideo(int $musicVideoId): array
    {
        $sql = $this->wpdb->prepare(
            "SELECT * FROM `{$this->table}`
             WHERE music_video_id = %d
             ORDER BY is_primary DESC, created_at ASC",
            $musicVideoId,
        );

        return $this->wpdb->get_results($sql) ?? [];
    }

    /**
     * Insert a new embed record and return its new ID.
     *
     * The status defaults to 'active'. Callers should set 'pending_verification'
     * when the external_id fails validation (Requirement 7.6).
     *
     * @param int         $musicVideoId Internal music video ID.
     * @param string      $provider     'youtube' or 'vimeo'.
     * @param string      $externalId   Provider-specific video identifier.
     * @param string      $embedType    One of: official, trailer, backstage, interview, live.
     * @param string|null $language     BCP-47 locale tag, e.g. 'pt-BR'. Null if not specified.
     * @param string      $status       'active', 'inactive', or 'pending_verification'.
     *
     * @return int The new embed ID, or 0 on failure.
     */
    public function insert(
        int $musicVideoId,
        string $provider,
        string $externalId,
        string $embedType = 'official',
        ?string $language = null,
        string $status = 'active',
    ): int {
        $result = $this->wpdb->insert(
            $this->table,
            [
                'music_video_id' => $musicVideoId,
                'provider'       => $provider,
                'external_id'    => $externalId,
                'embed_type'     => $embedType,
                'language'       => $language,
                'status'         => $status,
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s'],
        );

        if ($result === false) {
            return 0;
        }

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Update the status of an embed.
     *
     * Valid status values: 'active', 'inactive', 'pending_verification'.
     *
     * Requirement 7.4 — Marking inactive hides the embed without deleting it.
     *
     * @param int    $id     Embed ID.
     * @param string $status New status value.
     *
     * @return bool True on success, false on failure or no rows affected.
     */
    public function updateStatus(int $id, string $status): bool
    {
        $result = $this->wpdb->update(
            $this->table,
            ['status' => $status],
            ['id'     => $id],
            ['%s'],
            ['%d'],
        );

        return $result !== false;
    }
}
