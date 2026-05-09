<?php

declare(strict_types=1);

namespace Vinspe\Modules\Embeds\Services;

use Vinspe\Modules\Embeds\Repositories\VideoEmbedRepository;

/**
 * Orchestrates embed creation, retrieval and deactivation.
 *
 * Business rules:
 *   - When the external_id fails validation the embed is stored with
 *     status 'pending_verification' instead of 'active'.
 *   - Deactivating an embed sets its status to 'inactive', keeping the
 *     record in the database (soft-delete).
 *
 * Requirements:
 *   7.1 — Store Embeds in mv_video_embeds.
 *   7.2 — Validate external_id format per provider.
 *   7.4 — Inactive embeds are hidden from public pages, not deleted.
 *   7.6 — Mark embed as pending_verification when external_id is invalid.
 *   13.2 — Business rules live in Service classes.
 */
final class EmbedService
{
    public function __construct(
        private readonly VideoEmbedRepository $embedRepo,
        private readonly EmbedValidator $validator,
    ) {}

    /**
     * Add a new embed for a music video.
     *
     * If the external_id does not pass format validation for the given
     * provider, the embed is inserted with status 'pending_verification'
     * (Requirement 7.6). Otherwise it is inserted as 'active'.
     *
     * @param int         $musicVideoId Internal music video ID.
     * @param string      $provider     'youtube' or 'vimeo'.
     * @param string      $externalId   Provider-specific video identifier.
     * @param string      $embedType    One of: official, trailer, backstage, interview, live.
     * @param string|null $language     BCP-47 locale tag, e.g. 'pt-BR'. Null if not specified.
     *
     * @return int The new embed ID, or 0 on failure.
     */
    public function addEmbed(
        int $musicVideoId,
        string $provider,
        string $externalId,
        string $embedType = 'official',
        ?string $language = null,
    ): int {
        $isValid = $this->validator->validateExternalId($provider, $externalId);
        $status  = $isValid ? 'active' : 'pending_verification';

        return $this->embedRepo->insert(
            $musicVideoId,
            $provider,
            $externalId,
            $embedType,
            $language,
            $status,
        );
    }

    /**
     * Return all embeds for a music video, ordered by is_primary DESC, created_at ASC.
     *
     * Requirement 7.3 — Support multiple Embeds per Music_Video.
     *
     * @param int $musicVideoId Internal music video ID.
     *
     * @return array<int, object> Array of raw row objects from the repository.
     */
    public function getForMusicVideo(int $musicVideoId): array
    {
        return $this->embedRepo->findByMusicVideo($musicVideoId);
    }

    /**
     * Deactivate an embed by setting its status to 'inactive'.
     *
     * The record is preserved in the database; it will no longer appear
     * on public pages.
     *
     * Requirement 7.4 — Inactive embeds are hidden without being deleted.
     *
     * @param int $embedId Embed ID to deactivate.
     *
     * @return bool True on success, false on failure.
     */
    public function deactivate(int $embedId): bool
    {
        return $this->embedRepo->updateStatus($embedId, 'inactive');
    }
}
