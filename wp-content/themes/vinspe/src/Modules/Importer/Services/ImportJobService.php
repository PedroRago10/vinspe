<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Services;

use Vinspe\Contracts\ImportClientInterface;
use Vinspe\Modules\Importer\Models\ImportJob;
use Vinspe\Modules\Importer\Repositories\IMVDbMapRepository;
use Vinspe\Modules\Importer\Repositories\ImportJobRepository;
use Vinspe\Modules\Importer\Repositories\ImportLogRepository;

/**
 * Orchestrates the IMVDb import pipeline.
 *
 * The importer creates the WordPress CPT first, then writes the custom
 * mv_music_videos row, then synchronizes relationships and embeds inside the
 * same DB transaction. This keeps post_id mandatory and traceable.
 */
class ImportJobService
{
    private const MAX_PAGES = 200;
    private const DEFAULT_MANUAL_MAX_PAGES = 1;
    private const PER_PAGE = 50;

    private const POST_TYPE_MUSIC_VIDEO = 'music_video';
    private const POST_TYPE_ARTIST = 'mv_artist';
    private const POST_TYPE_DIRECTOR = 'mv_director';
    private const POST_TYPE_STUDIO = 'mv_studio';

    public function __construct(
        private readonly ImportJobRepository $jobRepo,
        private readonly ImportLogRepository $logRepo,
        private readonly IMVDbMapRepository $mapRepo,
        private readonly ImportClientInterface $client,
        private readonly DeduplicationService $dedup,
        private readonly FieldMapper $mapper,
        private readonly \wpdb $wpdb,
    ) {}

    public function createJob(
        array $params,
        int $userId,
        string $jobType = 'manual',
    ): int {
        $lastSyncTs = $params['last_sync_ts'] ?? null;
        if ($lastSyncTs !== null) {
            unset($params['last_sync_ts']);
        }

        return $this->jobRepo->insert(
            jobType: $jobType,
            queryParams: $params,
            lastSyncTs: is_string($lastSyncTs) ? $lastSyncTs : null,
            createdBy: $userId,
        );
    }

    public function processNextJob(): bool
    {
        $this->beginTransaction();

        $job = $this->jobRepo->findNextQueued();

        if ($job === null) {
            $this->commit();
            return false;
        }

        $this->jobRepo->updateStatus(
            id: $job->id,
            status: 'running',
            startedAt: current_time('mysql'),
        );

        $this->commit();

        $this->processJob($job);

        return true;
    }

    protected function processJob(ImportJob $job): void
    {
        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $errors = 0;

        try {
            $query = $this->buildSearchQuery($job);
            $page = 1;
            $maxPages = $this->maxPagesForJob($job);
            $hasMore = true;

            while ($hasMore && $page <= $maxPages) {
                $results = $this->client->searchVideos($query, $page);

                if (empty($results)) {
                    $clientError = $this->clientLastError();
                    if ($clientError !== null) {
                        throw new \RuntimeException("IMVDb search failed on page {$page}: {$clientError}");
                    }

                    break;
                }

                foreach ($results as $videoSummary) {
                    $imvdbId = $this->extractImvdbId($videoSummary);

                    if ($imvdbId === null) {
                        $errors++;
                        continue;
                    }

                    try {
                        if ($this->dedup->isDuplicate($imvdbId)) {
                            $this->handleUpdate($job->id, $imvdbId);
                            $updated++;
                        } else {
                            $this->handleInsert($job->id, $imvdbId);
                            $inserted++;
                        }
                    } catch (\Throwable $e) {
                        $errors++;
                        $this->logRepo->insert(
                            jobId: $job->id,
                            imvdbId: $imvdbId,
                            action: 'error',
                            detail: $e->getMessage(),
                        );
                    }
                }

                if (count($results) < self::PER_PAGE) {
                    $hasMore = false;
                }

                $page++;
            }

            $this->jobRepo->updateTotals(
                id: $job->id,
                inserted: $inserted,
                updated: $updated,
                skipped: $skipped,
                errors: $errors,
            );

            $this->jobRepo->updateStatus(
                id: $job->id,
                status: 'completed',
                completedAt: current_time('mysql'),
            );
        } catch (\Throwable $e) {
            $this->jobRepo->updateTotals(
                id: $job->id,
                inserted: $inserted,
                updated: $updated,
                skipped: $skipped,
                errors: $errors + 1,
            );

            $this->jobRepo->updateStatus(
                id: $job->id,
                status: 'failed',
                completedAt: current_time('mysql'),
            );

            error_log(sprintf('[ImportJobService] Job #%d failed: %s', $job->id, $e->getMessage()));
        }
    }

    private function handleInsert(int $jobId, int $imvdbId): void
    {
        $detail = $this->client->fetchVideo($imvdbId);

        if ($detail === null) {
            $clientError = $this->clientLastError();
            $suffix = $clientError !== null ? " ({$clientError})" : '';
            throw new \RuntimeException("IMVDb API returned no data for video #{$imvdbId}{$suffix}.");
        }

        $this->beginTransaction();

        try {
            $result = $this->upsertImportedVideo($detail, null);

            if ($result['music_video_id'] === 0) {
                throw new \RuntimeException("DB insert failed for IMVDb video #{$imvdbId}.");
            }

            $this->mapRepo->insert($imvdbId, $result['music_video_id']);
            $this->commit();

            $this->logRepo->insert(
                jobId: $jobId,
                imvdbId: $imvdbId,
                action: 'inserted',
                detail: sprintf(
                    'Internal ID: %d; Post ID: %d',
                    $result['music_video_id'],
                    $result['post_id'],
                ),
            );
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    private function handleUpdate(int $jobId, int $imvdbId): void
    {
        $internalId = $this->dedup->getInternalId($imvdbId);

        if ($internalId === null) {
            throw new \RuntimeException("No internal ID found for IMVDb video #{$imvdbId} during update.");
        }

        $detail = $this->client->fetchVideo($imvdbId);

        if ($detail === null) {
            $clientError = $this->clientLastError();
            $suffix = $clientError !== null ? " ({$clientError})" : '';
            throw new \RuntimeException("IMVDb API returned no data for video #{$imvdbId} during update{$suffix}.");
        }

        $this->beginTransaction();

        try {
            $result = $this->upsertImportedVideo($detail, $internalId);

            if ($result['music_video_id'] === 0) {
                throw new \RuntimeException("DB update failed for IMVDb video #{$imvdbId}.");
            }

            $this->mapRepo->touchSyncedAt($imvdbId, current_time('mysql'));
            $this->commit();

            $this->logRepo->insert(
                jobId: $jobId,
                imvdbId: $imvdbId,
                action: 'updated',
                detail: sprintf(
                    'Internal ID: %d; Post ID: %d',
                    $result['music_video_id'],
                    $result['post_id'],
                ),
            );
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /**
     * @return array{music_video_id:int,post_id:int}
     */
    private function upsertImportedVideo(array $payload, ?int $existingInternalId): array
    {
        $imvdbId = $this->extractImvdbId($payload);
        if ($imvdbId === null) {
            throw new \RuntimeException('IMVDb payload is missing a valid video ID.');
        }

        $existing = $existingInternalId !== null
            ? $this->findMusicVideoByInternalId($existingInternalId)
            : $this->findMusicVideoByImvdbId($imvdbId);

        $isUpdate = $existing !== null;
        $columns = $isUpdate
            ? $this->mapper->mapSyncableFields($payload)
            : $this->mapper->mapToInternal($payload);

        $columns = $this->filterMusicVideoColumns($columns);
        $columns['imvdb_id'] = $imvdbId;

        if (!$isUpdate) {
            $columns['slug'] = $this->resolveImportedSlug($payload, $columns);
            $existing = $this->findMusicVideoBySlug((string) $columns['slug']);
            $isUpdate = $existing !== null;
        }

        $postId = $this->createOrUpdateMusicVideoPost($columns, $payload, $existing);
        $columns['post_id'] = $postId;

        if ($isUpdate && $existing !== null) {
            $musicVideoId = (int) $existing->id;

            if (!$this->updateMusicVideo($musicVideoId, $columns)) {
                throw new \RuntimeException("DB update failed for IMVDb video #{$imvdbId}.");
            }
        } else {
            $musicVideoId = $this->insertMusicVideo($columns);

            if ($musicVideoId === 0) {
                throw new \RuntimeException("DB insert failed for IMVDb video #{$imvdbId}.");
            }

            if ($existingInternalId !== null) {
                $this->repairImvdbMap($imvdbId, $musicVideoId);
            }
        }

        $this->syncRelationships($musicVideoId, $payload);
        $this->syncEmbeds($musicVideoId, $payload);
        $this->syncCountries($musicVideoId, $payload);

        return [
            'music_video_id' => $musicVideoId,
            'post_id' => $postId,
        ];
    }

    private function createOrUpdateMusicVideoPost(array $columns, array $payload, ?object $existingRow): int
    {
        $existingPostId = isset($existingRow->post_id) ? (int) $existingRow->post_id : 0;
        $title = $this->titleFromPayload($payload, $columns);
        $content = $this->descriptionFromPayload($payload, $columns);
        $status = $this->wpPostStatus((string) ($existingRow->status ?? $columns['status'] ?? 'draft'));
        $slug = (string) ($existingRow->slug ?? $columns['slug'] ?? sanitize_title($title));

        if (!$this->hasWordPressPostApi()) {
            return $existingPostId > 0 ? $existingPostId : $this->fallbackPostId($payload);
        }

        if ($existingPostId > 0 && function_exists('get_post') && get_post($existingPostId) === null) {
            $existingPostId = 0;
        }

        $postData = [
            'post_type' => self::POST_TYPE_MUSIC_VIDEO,
            'post_title' => $title,
            'post_content' => $content,
            'post_status' => $status,
            'post_author' => $this->currentUserId(),
            'post_name' => $slug,
        ];

        if ($existingPostId > 0) {
            $postData['ID'] = $existingPostId;
            $postId = wp_update_post($postData, true);
        } else {
            $postId = wp_insert_post($postData, true);
        }

        if (function_exists('is_wp_error') && is_wp_error($postId)) {
            throw new \RuntimeException('Falha ao salvar o CPT music_video: ' . $postId->get_error_message());
        }

        if ((int) $postId <= 0) {
            throw new \RuntimeException('Falha ao salvar o CPT music_video.');
        }

        return (int) $postId;
    }

    private function syncRelationships(int $musicVideoId, array $payload): void
    {
        $groups = [
            'artist' => [self::POST_TYPE_ARTIST, $this->mapper->extractArtists($payload), 'IMVDb artist'],
            'director' => [self::POST_TYPE_DIRECTOR, $this->mapper->extractDirectors($payload), 'IMVDb director'],
            'studio' => [self::POST_TYPE_STUDIO, $this->mapper->extractStudios($payload), 'IMVDb studio'],
        ];

        foreach ($groups as $entityType => [$postType, $names, $roleNotes]) {
            $sortOrder = 0;

            foreach ($names as $name) {
                $entityPostId = $this->upsertEntityPost((string) $postType, (string) $name);

                if ($entityPostId <= 0) {
                    continue;
                }

                $this->insertRelationship(
                    $musicVideoId,
                    $entityPostId,
                    (string) $entityType,
                    (string) $roleNotes,
                    $sortOrder,
                );

                $sortOrder++;
            }
        }
    }

    private function upsertEntityPost(string $postType, string $name): int
    {
        $name = trim($name);
        if ($name === '') {
            return 0;
        }

        $slug = sanitize_title($name);
        if ($slug === '') {
            $slug = 'imvdb-entity-' . substr(md5($postType . '|' . $name), 0, 12);
        }

        if (!$this->hasWordPressPostApi()) {
            return abs(crc32($postType . '|' . $slug)) ?: 1;
        }

        if (function_exists('get_page_by_path')) {
            $existing = get_page_by_path($slug, 'OBJECT', $postType);
            if ($existing !== null && isset($existing->ID)) {
                return (int) $existing->ID;
            }
        }

        if (function_exists('get_posts')) {
            $posts = get_posts([
                'name' => $slug,
                'post_type' => $postType,
                'post_status' => 'any',
                'numberposts' => 1,
                'fields' => 'ids',
                'no_found_rows' => true,
            ]);

            if (!empty($posts)) {
                return (int) $posts[0];
            }
        }

        $postId = wp_insert_post([
            'post_type' => $postType,
            'post_title' => $name,
            'post_status' => 'publish',
            'post_author' => $this->currentUserId(),
            'post_name' => $slug,
        ], true);

        if (function_exists('is_wp_error') && is_wp_error($postId)) {
            throw new \RuntimeException(
                sprintf('Falha ao criar entidade importada "%s": %s', $name, $postId->get_error_message()),
            );
        }

        return (int) $postId;
    }

    private function insertRelationship(
        int $musicVideoId,
        int $entityPostId,
        string $entityType,
        ?string $roleNotes,
        int $sortOrder,
    ): void {
        $table = $this->wpdb->prefix . 'mv_relationships';

        $sql = $this->wpdb->prepare(
            "INSERT INTO `{$table}` (music_video_id, entity_post_id, entity_type, role_notes, sort_order)
             VALUES (%d, %d, %s, %s, %d)
             ON DUPLICATE KEY UPDATE
                role_notes = VALUES(role_notes),
                sort_order = LEAST(sort_order, VALUES(sort_order))",
            $musicVideoId,
            $entityPostId,
            $entityType,
            $roleNotes,
            $sortOrder,
        );

        $this->wpdb->query($sql);
    }

    private function syncEmbeds(int $musicVideoId, array $payload): void
    {
        $candidates = $this->extractEmbedCandidates($payload);
        $seen = [];
        $hasPrimary = $this->hasPrimaryEmbed($musicVideoId);

        foreach ($candidates as $candidate) {
            $key = $candidate['provider'] . ':' . $candidate['external_id'];
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $isPrimary = !$hasPrimary && $candidate['is_primary'];

            if ($isPrimary) {
                $hasPrimary = true;
            }

            $this->upsertEmbed(
                $musicVideoId,
                $candidate['provider'],
                $candidate['external_id'],
                $candidate['embed_type'],
                $candidate['language'],
                $isPrimary,
                $candidate['status'],
            );
        }
    }

    /**
     * @return list<array{provider:string,external_id:string,embed_type:string,language:?string,is_primary:bool,status:string}>
     */
    private function extractEmbedCandidates(array $payload): array
    {
        $rawSources = [];

        if (isset($payload['sources']) && is_array($payload['sources'])) {
            $rawSources = array_merge($rawSources, $payload['sources']);
        }

        foreach ([
            'youtube' => 'youtube',
            'youtube_id' => 'youtube',
            'youtube_url' => 'youtube',
            'vimeo' => 'vimeo',
            'vimeo_id' => 'vimeo',
            'vimeo_url' => 'vimeo',
        ] as $key => $provider) {
            if (!empty($payload[$key])) {
                $rawSources[] = [
                    'source' => $provider,
                    'source_data' => $payload[$key],
                    'is_primary' => false,
                ];
            }
        }

        $candidates = [];
        $position = 0;

        foreach ($rawSources as $source) {
            if (is_string($source)) {
                $source = ['source_data' => $source];
            }

            if (!is_array($source)) {
                continue;
            }

            $provider = $this->normaliseProvider(
                $source['source']
                ?? $source['provider']
                ?? $source['source_slug']
                ?? $source['type']
                ?? $source['site']
                ?? '',
            );

            $externalValue = (string) (
                $source['source_data']
                ?? $source['external_id']
                ?? $source['video_id']
                ?? $source['id']
                ?? $source['url']
                ?? ''
            );

            if ($provider === null) {
                $provider = $this->providerFromExternalValue($externalValue);
            }

            if ($provider === null) {
                continue;
            }

            $externalId = $this->normaliseExternalId($provider, $externalValue);
            if ($externalId === null) {
                continue;
            }

            $candidates[] = [
                'provider' => $provider,
                'external_id' => substr($externalId, 0, 50),
                'embed_type' => $this->normaliseEmbedType($source['embed_type'] ?? $source['type'] ?? null),
                'language' => $this->normaliseLanguage($source['language'] ?? $source['locale'] ?? null),
                'is_primary' => (bool) ($source['is_primary'] ?? $position === 0),
                'status' => 'active',
            ];

            $position++;
        }

        return $candidates;
    }

    private function upsertEmbed(
        int $musicVideoId,
        string $provider,
        string $externalId,
        string $embedType,
        ?string $language,
        bool $isPrimary,
        string $status,
    ): void {
        $table = $this->wpdb->prefix . 'mv_video_embeds';

        $sql = $this->wpdb->prepare(
            "INSERT INTO `{$table}` (music_video_id, provider, external_id, embed_type, language, is_primary, status)
             VALUES (%d, %s, %s, %s, %s, %d, %s)
             ON DUPLICATE KEY UPDATE
                embed_type = VALUES(embed_type),
                language = VALUES(language),
                status = VALUES(status),
                is_primary = GREATEST(is_primary, VALUES(is_primary)),
                updated_at = CURRENT_TIMESTAMP",
            $musicVideoId,
            $provider,
            $externalId,
            $embedType,
            $language,
            $isPrimary ? 1 : 0,
            $status,
        );

        $this->wpdb->query($sql);
    }

    private function syncCountries(int $musicVideoId, array $payload): void
    {
        foreach ($this->extractCountryCodes($payload) as $countryCode) {
            if (!$this->countryExists($countryCode)) {
                continue;
            }

            $table = $this->wpdb->prefix . 'mv_music_video_countries';
            $sql = $this->wpdb->prepare(
                "INSERT IGNORE INTO `{$table}` (music_video_id, country_code) VALUES (%d, %s)",
                $musicVideoId,
                $countryCode,
            );

            $this->wpdb->query($sql);
        }
    }

    /**
     * @return string[]
     */
    private function extractCountryCodes(array $payload): array
    {
        $values = [];

        foreach (['country_code', 'country_codes', 'country', 'countries'] as $key) {
            if (array_key_exists($key, $payload)) {
                $values[] = $payload[$key];
            }
        }

        $codes = [];
        foreach ($this->flattenCountryValues($values) as $value) {
            $code = $this->normaliseCountryCode($value);
            if ($code !== null) {
                $codes[] = $code;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @param list<mixed> $values
     * @return string[]
     */
    private function flattenCountryValues(array $values): array
    {
        $flattened = [];

        foreach ($values as $value) {
            if (is_string($value)) {
                $flattened[] = $value;
                continue;
            }

            if (!is_array($value)) {
                continue;
            }

            if (array_is_list($value)) {
                $flattened = array_merge($flattened, $this->flattenCountryValues($value));
                continue;
            }

            $flattened[] = (string) ($value['code'] ?? $value['country_code'] ?? $value['name'] ?? $value['country'] ?? '');
        }

        return $flattened;
    }

    private function insertMusicVideo(array $columns): int
    {
        $table = $this->wpdb->prefix . 'mv_music_videos';
        $formats = $this->columnFormats($columns);

        $result = $this->wpdb->insert($table, $columns, $formats);

        return $result !== false ? (int) $this->wpdb->insert_id : 0;
    }

    private function updateMusicVideo(int $internalId, array $columns): bool
    {
        if (empty($columns)) {
            return true;
        }

        $table = $this->wpdb->prefix . 'mv_music_videos';
        $formats = $this->columnFormats($columns);

        $result = $this->wpdb->update(
            $table,
            $columns,
            ['id' => $internalId],
            $formats,
            ['%d'],
        );

        return $result !== false;
    }

    private function buildSearchQuery(ImportJob $job): string
    {
        $params = $job->queryParams ?? [];
        $query = (string) ($params['q'] ?? '');

        if ($job->lastSyncTs !== null) {
            $query .= ' since:' . $job->lastSyncTs;
        }

        return trim($query);
    }

    private function maxPagesForJob(ImportJob $job): int
    {
        $requested = isset($job->queryParams['max_pages']) ? (int) $job->queryParams['max_pages'] : 0;

        if ($requested <= 0) {
            $requested = match ($job->jobType) {
                'scheduled_full' => self::MAX_PAGES,
                'scheduled_incremental' => 20,
                default => self::DEFAULT_MANUAL_MAX_PAGES,
            };
        }

        return max(1, min(self::MAX_PAGES, $requested));
    }

    private function extractImvdbId(mixed $item): ?int
    {
        if (!is_array($item)) {
            return null;
        }

        $id = $item['id'] ?? null;

        if ($id === null || !is_numeric($id) || (int) $id <= 0) {
            return null;
        }

        return (int) $id;
    }

    private function clientLastError(): ?string
    {
        if (!method_exists($this->client, 'getLastError')) {
            return null;
        }

        $error = $this->client->getLastError();

        return is_string($error) && $error !== '' ? $error : null;
    }

    private function findMusicVideoByInternalId(int $internalId): ?object
    {
        $table = $this->wpdb->prefix . 'mv_music_videos';

        return $this->wpdb->get_row(
            $this->wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $internalId),
        ) ?: null;
    }

    private function findMusicVideoByImvdbId(int $imvdbId): ?object
    {
        $table = $this->wpdb->prefix . 'mv_music_videos';

        return $this->wpdb->get_row(
            $this->wpdb->prepare("SELECT * FROM `{$table}` WHERE imvdb_id = %d LIMIT 1", $imvdbId),
        ) ?: null;
    }

    private function findMusicVideoBySlug(string $slug): ?object
    {
        if ($slug === '') {
            return null;
        }

        $table = $this->wpdb->prefix . 'mv_music_videos';

        return $this->wpdb->get_row(
            $this->wpdb->prepare("SELECT * FROM `{$table}` WHERE slug = %s LIMIT 1", $slug),
        ) ?: null;
    }

    /**
     * @param array<string,mixed> $columns
     * @return array<string,mixed>
     */
    private function filterMusicVideoColumns(array $columns): array
    {
        $allowed = array_flip([
            'post_id',
            'imvdb_id',
            'slug',
            'release_year',
            'duration_sec',
            'aspect_ratio',
            'avg_rating',
            'rating_count',
            'avg_direction',
            'avg_photography',
            'avg_music',
            'avg_editing',
            'avg_creativity',
            'like_count',
            'thumb_original',
            'thumb_large',
            'thumb_banner',
            'thumb_thumb',
            'title_pt_br',
            'title_en_us',
            'description_pt_br',
            'description_en_us',
            'is_verified',
            'status',
        ]);

        return array_intersect_key($columns, $allowed);
    }

    /**
     * @param array<string,mixed> $columns
     */
    private function resolveImportedSlug(array $payload, array $columns): string
    {
        $existingSlug = trim((string) ($columns['slug'] ?? ''));
        if ($existingSlug !== '') {
            return sanitize_title($existingSlug);
        }

        $title = $this->titleFromPayload($payload, $columns);
        $imvdbId = (string) ($payload['id'] ?? '');
        $slug = sanitize_title(trim($title . '-' . $imvdbId, '-'));

        return $slug !== '' ? $slug : 'imvdb-video-' . substr(md5($this->jsonEncode($payload)), 0, 12);
    }

    /**
     * @param array<string,mixed> $columns
     */
    private function titleFromPayload(array $payload, array $columns): string
    {
        foreach ([
            $columns['title_pt_br'] ?? null,
            $columns['title_en_us'] ?? null,
            $payload['song_title'] ?? null,
            $payload['title'] ?? null,
            $payload['name'] ?? null,
        ] as $candidate) {
            $title = trim((string) $candidate);
            if ($title !== '') {
                return $title;
            }
        }

        return 'IMVDb Video ' . (string) ($payload['id'] ?? substr(md5($this->jsonEncode($payload)), 0, 8));
    }

    /**
     * @param array<string,mixed> $columns
     */
    private function descriptionFromPayload(array $payload, array $columns): string
    {
        foreach ([
            $columns['description_pt_br'] ?? null,
            $columns['description_en_us'] ?? null,
            $payload['description'] ?? null,
            $payload['summary'] ?? null,
        ] as $candidate) {
            $description = trim((string) $candidate);
            if ($description !== '') {
                return $description;
            }
        }

        return '';
    }

    private function wpPostStatus(string $status): string
    {
        return match ($status) {
            'published' => 'publish',
            'pending' => 'pending',
            default => 'draft',
        };
    }

    private function currentUserId(): int
    {
        if ($this->isWordPressRuntime() && function_exists('get_current_user_id')) {
            $userId = (int) get_current_user_id();
            if ($userId > 0) {
                return $userId;
            }
        }

        return 1;
    }

    private function hasWordPressPostApi(): bool
    {
        return $this->isWordPressRuntime() && function_exists('wp_insert_post');
    }

    private function isWordPressRuntime(): bool
    {
        return defined('ABSPATH') && (string) ABSPATH !== '';
    }

    private function fallbackPostId(array $payload): int
    {
        return abs(crc32('imvdb:' . (string) ($payload['id'] ?? $this->jsonEncode($payload)))) ?: 1;
    }

    private function repairImvdbMap(int $imvdbId, int $musicVideoId): void
    {
        $table = $this->wpdb->prefix . 'mv_imvdb_map';
        $sql = $this->wpdb->prepare(
            "UPDATE `{$table}` SET internal_mv_id = %d, last_synced_at = %s WHERE imvdb_id = %d",
            $musicVideoId,
            current_time('mysql'),
            $imvdbId,
        );

        $this->wpdb->query($sql);
    }

    private function hasPrimaryEmbed(int $musicVideoId): bool
    {
        $table = $this->wpdb->prefix . 'mv_video_embeds';

        return (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE music_video_id = %d AND is_primary = 1",
                $musicVideoId,
            ),
        ) > 0;
    }

    private function normaliseProvider(mixed $provider): ?string
    {
        $provider = strtolower(trim((string) $provider));

        if ($provider === '') {
            return null;
        }

        if (str_contains($provider, 'youtube') || str_contains($provider, 'youtu.be')) {
            return 'youtube';
        }

        if (str_contains($provider, 'vimeo')) {
            return 'vimeo';
        }

        return null;
    }

    private function providerFromExternalValue(string $value): ?string
    {
        $value = strtolower($value);

        if (str_contains($value, 'youtube') || str_contains($value, 'youtu.be')) {
            return 'youtube';
        }

        if (str_contains($value, 'vimeo')) {
            return 'vimeo';
        }

        return null;
    }

    private function normaliseExternalId(string $provider, string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return match ($provider) {
                'youtube' => $this->extractYoutubeIdFromUrl($value),
                'vimeo' => $this->extractVimeoIdFromUrl($value),
                default => null,
            };
        }

        if ($provider === 'youtube' && preg_match('/^[A-Za-z0-9_-]{6,50}$/', $value) === 1) {
            return $value;
        }

        if ($provider === 'vimeo' && preg_match('/^\d{5,50}$/', $value) === 1) {
            return $value;
        }

        return null;
    }

    private function extractYoutubeIdFromUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }

        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
            if (!empty($query['v']) && is_string($query['v'])) {
                return preg_match('/^[A-Za-z0-9_-]{6,50}$/', $query['v']) === 1 ? $query['v'] : null;
            }
        }

        $pathParts = array_values(array_filter(explode('/', (string) ($parts['path'] ?? ''))));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (str_contains($host, 'youtu.be') && isset($pathParts[0])) {
            return preg_match('/^[A-Za-z0-9_-]{6,50}$/', $pathParts[0]) === 1 ? $pathParts[0] : null;
        }

        foreach (['embed', 'shorts', 'v'] as $segment) {
            $index = array_search($segment, $pathParts, true);
            if ($index !== false && isset($pathParts[$index + 1])) {
                return preg_match('/^[A-Za-z0-9_-]{6,50}$/', $pathParts[$index + 1]) === 1
                    ? $pathParts[$index + 1]
                    : null;
            }
        }

        return null;
    }

    private function extractVimeoIdFromUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }

        $pathParts = array_values(array_filter(explode('/', (string) ($parts['path'] ?? ''))));
        foreach (array_reverse($pathParts) as $part) {
            if (preg_match('/^\d{5,50}$/', $part) === 1) {
                return $part;
            }
        }

        return null;
    }

    private function normaliseEmbedType(mixed $value): string
    {
        $value = strtolower(trim((string) $value));

        return match (true) {
            str_contains($value, 'trailer') => 'trailer',
            str_contains($value, 'backstage') || str_contains($value, 'behind') => 'backstage',
            str_contains($value, 'interview') => 'interview',
            str_contains($value, 'live') => 'live',
            default => 'official',
        };
    }

    private function normaliseLanguage(mixed $value): ?string
    {
        $value = str_replace('_', '-', trim((string) $value));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^([a-z]{2})(?:-([a-z]{2}))?$/i', $value, $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]) . (!empty($matches[2]) ? '-' . strtoupper($matches[2]) : '');
    }

    private function normaliseCountryCode(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $candidate = strtoupper($value);
        if (preg_match('/^[A-Z]{2}$/', $candidate) === 1) {
            return $candidate;
        }

        $table = $this->wpdb->prefix . 'mv_countries';
        $code = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT code FROM `{$table}` WHERE LOWER(name_pt_br) = LOWER(%s) OR LOWER(name_en_us) = LOWER(%s) LIMIT 1",
                $value,
                $value,
            ),
        );

        return is_string($code) && preg_match('/^[A-Za-z]{2}$/', $code) === 1 ? strtoupper($code) : null;
    }

    private function countryExists(string $countryCode): bool
    {
        $table = $this->wpdb->prefix . 'mv_countries';

        return (int) $this->wpdb->get_var(
            $this->wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE code = %s", $countryCode),
        ) > 0;
    }

    /**
     * @param array<string,mixed> $data
     * @return list<string>
     */
    private function columnFormats(array $data): array
    {
        $intColumns = [
            'post_id',
            'imvdb_id',
            'release_year',
            'duration_sec',
            'rating_count',
            'like_count',
            'is_verified',
        ];

        $floatColumns = [
            'avg_rating',
            'avg_direction',
            'avg_photography',
            'avg_music',
            'avg_editing',
            'avg_creativity',
        ];

        $formats = [];

        foreach (array_keys($data) as $column) {
            if (in_array($column, $intColumns, true)) {
                $formats[] = '%d';
            } elseif (in_array($column, $floatColumns, true)) {
                $formats[] = '%f';
            } else {
                $formats[] = '%s';
            }
        }

        return $formats;
    }

    private function jsonEncode(array $payload): string
    {
        $json = function_exists('wp_json_encode') ? wp_json_encode($payload) : json_encode($payload);

        return is_string($json) ? $json : '';
    }

    private function beginTransaction(): void
    {
        $this->wpdb->query('START TRANSACTION');
    }

    private function commit(): void
    {
        $this->wpdb->query('COMMIT');
    }

    private function rollback(): void
    {
        $this->wpdb->query('ROLLBACK');
    }
}
