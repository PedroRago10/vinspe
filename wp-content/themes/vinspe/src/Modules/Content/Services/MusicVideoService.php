<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Services;

use Vinspe\Modules\Content\Models\ListingCriteria;
use Vinspe\Modules\Content\Models\MusicVideoInput;
use Vinspe\Modules\Content\Models\RankingCriteria;
use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Content\Repositories\RelationshipRepository;
use Vinspe\Support\AuditLogger;
use Vinspe\Support\CacheManager;
use Vinspe\Support\PaginatedResult;
use Vinspe\Support\ValidationException;

/**
 * Service layer for Music Video business logic.
 *
 * Orchestrates MusicVideoRepository and RelationshipRepository, enforces
 * business rules (artist-before-publish, audit logging, cache invalidation)
 * and keeps all WordPress-specific calls isolated from the repository layer.
 *
 * Requirements: 1.3, 1.8, 1.10, 11.1, 11.2, 12.7
 */
final class MusicVideoService
{
    /** Valid status values for a Music Video. */
    private const VALID_STATUSES = ['draft', 'pending', 'published'];

    /** WordPress post_type slug for Music Videos. */
    private const POST_TYPE = 'music_video';

    /** Entity type used in mv_relationships for primary artists. */
    private const ENTITY_TYPE_ARTIST = 'artist';

    public function __construct(
        private readonly MusicVideoRepository  $mvRepo,
        private readonly RelationshipRepository $relRepo,
        private readonly CacheManager          $cache,
        private readonly AuditLogger           $audit,
    ) {}

    // -------------------------------------------------------------------------
    // Read — cache-first via repository
    // -------------------------------------------------------------------------

    /**
     * Retrieve a single Music Video by its slug.
     *
     * Delegates to MusicVideoRepository::findBySlug(), which applies
     * cache-first reads (Requirement 11.1).
     *
     * @param string $slug   The unique slug stored in mv_music_videos.
     * @param string $locale Locale hint for cache key differentiation (e.g. 'pt-BR').
     *
     * @return object|null The music video row as stdClass, or null when not found.
     */
    public function getBySlug(string $slug, string $locale = 'pt-BR'): ?object
    {
        return $this->mvRepo->findBySlug($slug, $locale);
    }

    /**
     * Retrieve a single Music Video by its numeric primary key.
     *
     * Delegates to MusicVideoRepository::findById().
     *
     * @param int $id The mv_music_videos.id value.
     *
     * @return object|null The music video row as stdClass, or null when not found.
     */
    public function getById(int $id): ?object
    {
        return $this->mvRepo->findById($id);
    }

    /**
     * Return a paginated listing of Music Videos matching the given criteria.
     *
     * Delegates to MusicVideoRepository::getListings(), which applies
     * cache-first reads (Requirement 11.1).
     *
     * @param ListingCriteria $criteria Filter and pagination parameters.
     *
     * @return PaginatedResult
     */
    public function getListings(ListingCriteria $criteria): PaginatedResult
    {
        return $this->mvRepo->getListings($criteria);
    }

    /**
     * Return a paginated ranking of Music Videos ordered by average rating.
     *
     * Delegates to MusicVideoRepository::getRankings(), which applies
     * cache-first reads (Requirement 11.1).
     *
     * @param RankingCriteria $criteria Filter and pagination parameters.
     *
     * @return PaginatedResult
     */
    public function getRankings(RankingCriteria $criteria): PaginatedResult
    {
        return $this->mvRepo->getRankings($criteria);
    }

    // -------------------------------------------------------------------------
    // Write — create / update / delete
    // -------------------------------------------------------------------------

    /**
     * Create a new Music Video.
     *
     * Steps:
     *   1. Validate the input (title required, status must be valid).
     *   2. If status is 'published', verify at least one artist is associated
     *      (Requirement 1.3). Because this is a brand-new record with no
     *      relationships yet, publishing directly on creation is rejected.
     *   3. Insert a wp_post of type music_video.
     *   4. Insert the corresponding row in mv_music_videos via the repository.
     *
     * NOTE: Artist association is NOT required at creation time — only before
     * the status transitions to 'published' (Requirement 1.3).
     *
     * @param MusicVideoInput $input  Validated input data.
     * @param int             $userId The ID of the user performing the action.
     *
     * @return int The new mv_music_videos.id value.
     *
     * @throws ValidationException When input is invalid or publish rules are violated.
     */
    public function create(MusicVideoInput $input, int $userId): int
    {
        $this->validateInput($input);

        // Requirement 1.3 — artist required before publishing.
        // On creation there are no relationships yet, so publishing is not allowed.
        if ($input->status === 'published') {
            throw ValidationException::forField(
                'status',
                'Um videoclipe não pode ser publicado sem ao menos um artista associado.',
            );
        }

        // Insert the WordPress CPT post.
        $postId = $this->insertWpPost($input, $userId);

        // Build the slug: use the provided one or derive from the pt-BR title.
        $slug = $this->resolveSlug($input->slug, $input->titlePtBr, $postId);

        // Insert the custom-table row via the repository.
        $model = (object) [
            'post_id'          => $postId,
            'slug'             => $slug,
            'release_year'     => $input->releaseYear,
            'title_pt_br'      => $input->titlePtBr,
            'title_en_us'      => $input->titleEnUs,
            'description_pt_br' => $input->descriptionPtBr,
            'description_en_us' => $input->descriptionEnUs,
            'status'           => $input->status,
        ];

        $mvId = $this->mvRepo->save($model);

        if ($mvId === 0) {
            // Roll back the wp_post on failure.
            wp_delete_post($postId, true);

            throw new \RuntimeException('Falha ao inserir o videoclipe na tabela customizada.');
        }

        return $mvId;
    }

    /**
     * Update an existing Music Video.
     *
     * Steps:
     *   1. Validate the input.
     *   2. If status is 'published', verify at least one artist is associated
     *      (Requirement 1.3).
     *   3. Persist changes via the repository (which handles cache invalidation,
     *      Requirement 11.2).
     *
     * @param int             $id     The mv_music_videos.id to update.
     * @param MusicVideoInput $input  New data.
     * @param int             $userId The ID of the user performing the action.
     *
     * @throws ValidationException When input is invalid or publish rules are violated.
     * @throws \RuntimeException   When the record does not exist.
     */
    public function update(int $id, MusicVideoInput $input, int $userId): void
    {
        $this->validateInput($input);

        // Requirement 1.3 — artist required before publishing.
        if ($input->status === 'published') {
            $this->assertHasArtist($id);
        }

        $existing = $this->mvRepo->findById($id);

        if ($existing === null) {
            throw new \RuntimeException("Music Video com id={$id} não encontrado.");
        }

        $model = (object) [
            'id'               => $id,
            'post_id'          => $existing->post_id,
            'slug'             => $this->resolveSlug($input->slug, $input->titlePtBr, (int) $existing->post_id),
            'release_year'     => $input->releaseYear,
            'title_pt_br'      => $input->titlePtBr,
            'title_en_us'      => $input->titleEnUs,
            'description_pt_br' => $input->descriptionPtBr,
            'description_en_us' => $input->descriptionEnUs,
            'status'           => $input->status,
        ];

        // Repository::save() with a non-zero id performs UPDATE.
        $this->mvRepo->save($model);

        // Requirement 11.2 — Invalidate detail cache after update.
        $this->cache->flushGroup('mv_detail');

        // Also sync the wp_post status.
        wp_update_post([
            'ID'          => (int) $existing->post_id,
            'post_status' => $this->wpPostStatus($input->status),
            'post_title'  => $input->titlePtBr,
        ]);
    }

    /**
     * Delete a Music Video and log the action to the audit trail.
     *
     * The mv_relationships rows referencing this music video will be removed
     * automatically by the ON DELETE CASCADE FK on mv_relationships.music_video_id.
     * Entity rows (Artist, Director, Studio) are preserved because the FK on
     * mv_relationships.entity_post_id is ON DELETE RESTRICT — deleting an entity
     * that still has relationships will fail at the DB level (Requirement 1.8).
     *
     * Requirement 12.7 — Audit log for entity deletion.
     *
     * @param int $id     The mv_music_videos.id to delete.
     * @param int $userId The ID of the user performing the deletion.
     *
     * @throws \RuntimeException When the record does not exist or deletion fails.
     */
    public function delete(int $id, int $userId): void
    {
        $existing = $this->mvRepo->findById($id);

        if ($existing === null) {
            throw new \RuntimeException("Music Video com id={$id} não encontrado.");
        }

        $deleted = $this->mvRepo->delete($id);

        if (!$deleted) {
            throw new \RuntimeException("Falha ao excluir o Music Video com id={$id}.");
        }

        // Delete the corresponding wp_post (force = true skips trash).
        wp_delete_post((int) $existing->post_id, true);

        // Requirement 12.7 — audit log.
        $this->audit->logEntityDeleted($userId, 'music_video', $id);
    }

    // -------------------------------------------------------------------------
    // Relationship management
    // -------------------------------------------------------------------------

    /**
     * Associate an artist (or featured artist) with a Music Video.
     *
     * Delegates to RelationshipRepository::insert() which uses INSERT IGNORE
     * to handle duplicate associations gracefully.
     *
     * If the Music Video is already published, the association is allowed
     * (it can only improve the artist coverage). The artist-required check
     * is enforced at publish time, not here.
     *
     * @param int    $mvId     The mv_music_videos.id.
     * @param int    $artistId The artist's wp_posts.ID.
     * @param string $role     Entity type: 'artist' or 'featured_artist' (default: 'artist').
     *
     * @throws ValidationException When the role is not a valid artist type.
     */
    public function associateArtist(int $mvId, int $artistId, string $role = self::ENTITY_TYPE_ARTIST): void
    {
        $allowedRoles = [self::ENTITY_TYPE_ARTIST, 'featured_artist'];

        if (!in_array($role, $allowedRoles, true)) {
            throw ValidationException::forField(
                'role',
                sprintf(
                    'Papel inválido "%s". Use um dos seguintes: %s.',
                    $role,
                    implode(', ', $allowedRoles),
                ),
            );
        }

        $this->relRepo->insert($mvId, $artistId, $role);
    }

    /**
     * Dissociate any entity (Artist, Director, Studio) from a Music Video.
     *
     * Logs the dissociation to the audit trail (Requirement 1.8, 12.7).
     *
     * @param int    $mvId     The mv_music_videos.id.
     * @param int    $entityId The entity's wp_posts.ID.
     * @param string $role     Entity type: 'artist', 'featured_artist', 'director' or 'studio'.
     * @param int    $userId   The ID of the user performing the action.
     */
    public function dissociateEntity(int $mvId, int $entityId, string $role, int $userId): void
    {
        $this->relRepo->delete($mvId, $entityId, $role);

        // Requirement 1.8 / 12.7 — audit log for dissociation.
        $this->audit->log(
            $userId,
            'entity.dissociated',
            'music_video',
            $mvId,
            [
                'entity_post_id' => $entityId,
                'entity_type'    => $role,
            ],
        );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Validate a MusicVideoInput value object.
     *
     * @throws ValidationException When any field fails validation.
     */
    private function validateInput(MusicVideoInput $input): void
    {
        $errors = [];

        if (trim($input->titlePtBr) === '') {
            $errors['titlePtBr'] = 'O título em pt-BR é obrigatório.';
        }

        if (!in_array($input->status, self::VALID_STATUSES, true)) {
            $errors['status'] = sprintf(
                'Status inválido "%s". Use um dos seguintes: %s.',
                $input->status,
                implode(', ', self::VALID_STATUSES),
            );
        }

        if ($input->releaseYear !== null && ($input->releaseYear < 1888 || $input->releaseYear > 9999)) {
            $errors['releaseYear'] = 'O ano de lançamento deve estar entre 1888 e 9999.';
        }

        if (!empty($errors)) {
            throw new ValidationException($errors);
        }
    }

    /**
     * Assert that a Music Video has at least one artist associated.
     *
     * Used to enforce Requirement 1.3 before allowing status = 'published'.
     *
     * @param int $mvId The mv_music_videos.id.
     *
     * @throws ValidationException When no artist relationship exists.
     */
    private function assertHasArtist(int $mvId): void
    {
        $artists = $this->relRepo->findByMusicVideo($mvId);

        $hasArtist = false;

        foreach ($artists as $rel) {
            if (in_array($rel->entityType, [self::ENTITY_TYPE_ARTIST, 'featured_artist'], true)) {
                $hasArtist = true;
                break;
            }
        }

        if (!$hasArtist) {
            throw ValidationException::forField(
                'status',
                'Um videoclipe não pode ser publicado sem ao menos um artista associado.',
            );
        }
    }

    /**
     * Insert a new wp_post of type music_video and return its ID.
     *
     * @param MusicVideoInput $input  The input data.
     * @param int             $userId The author user ID.
     *
     * @return int The new wp_posts.ID.
     *
     * @throws \RuntimeException When wp_insert_post fails.
     */
    private function insertWpPost(MusicVideoInput $input, int $userId): int
    {
        $postId = wp_insert_post([
            'post_type'   => self::POST_TYPE,
            'post_title'  => $input->titlePtBr,
            'post_status' => $this->wpPostStatus($input->status),
            'post_author' => $userId,
        ], true);

        if (is_wp_error($postId)) {
            throw new \RuntimeException(
                'Falha ao criar o post WordPress: ' . $postId->get_error_message(),
            );
        }

        return (int) $postId;
    }

    /**
     * Resolve the slug to use for a Music Video.
     *
     * If an explicit slug is provided, sanitise and return it.
     * Otherwise, derive a slug from the pt-BR title using WordPress helpers,
     * appending the post ID to guarantee uniqueness.
     *
     * @param string|null $explicitSlug The slug provided by the caller, or null.
     * @param string      $titlePtBr    The pt-BR title used as fallback source.
     * @param int         $postId       The wp_posts.ID used as uniqueness suffix.
     *
     * @return string A non-empty, URL-safe slug.
     */
    private function resolveSlug(?string $explicitSlug, string $titlePtBr, int $postId): string
    {
        if ($explicitSlug !== null && trim($explicitSlug) !== '') {
            return sanitize_title($explicitSlug);
        }

        $base = sanitize_title($titlePtBr);

        if ($base === '') {
            $base = 'music-video';
        }

        return $base . '-' . $postId;
    }

    /**
     * Map a platform status string to the corresponding WordPress post_status.
     *
     * @param string $status One of 'draft', 'pending', 'published'.
     *
     * @return string WordPress post_status value.
     */
    private function wpPostStatus(string $status): string
    {
        return match ($status) {
            'published' => 'publish',
            'pending'   => 'pending',
            default     => 'draft',
        };
    }
}
