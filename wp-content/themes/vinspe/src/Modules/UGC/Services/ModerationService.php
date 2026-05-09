<?php

declare(strict_types=1);

namespace Vinspe\Modules\UGC\Services;

use Vinspe\Modules\UGC\Repositories\ContributionRepository;
use Vinspe\Modules\UGC\Repositories\EntityHistoryRepository;
use Vinspe\Support\AuditLogger;

/**
 * Business logic for moderating UGC contributions.
 *
 * Approval now writes a real pre-change snapshot, applies the approved payload
 * to the target entity, then marks the contribution as approved. This keeps
 * Requirements 6.3 and 6.5 tied to observable data instead of a status-only
 * moderation flow.
 */
class ModerationService
{
    public function __construct(
        private readonly ContributionRepository  $contributionRepo,
        private readonly EntityHistoryRepository $historyRepo,
        private readonly AuditLogger             $audit,
        private readonly ?\wpdb                  $wpdb = null,
    ) {}

    public function approve(int $contributionId, int $moderatorId): bool
    {
        $contribution = $this->contributionRepo->findById($contributionId);

        if ($contribution === null) {
            throw new \RuntimeException(
                "ModerationService::approve - contribution #{$contributionId} not found."
            );
        }

        $payload = $this->decodePayload((string) $contribution->payload);
        $objectId = $contribution->object_id !== null ? (int) $contribution->object_id : null;

        if ($objectId !== null) {
            $this->historyRepo->insert(
                objectType: $contribution->object_type,
                objectId: $objectId,
                contributionId: $contributionId,
                snapshot: $this->snapshotEntity($contribution->object_type, $objectId),
                createdBy: $moderatorId,
            );
        }

        $appliedObjectId = $this->applyPayload($contribution->object_type, $objectId, $payload);

        if ($objectId === null && $appliedObjectId !== null) {
            $this->contributionRepo->assignObjectId($contributionId, $appliedObjectId);
        }

        $updated = $this->contributionRepo->updateStatus(
            $contributionId,
            'approved',
            $moderatorId,
        );

        if (!$updated) {
            throw new \RuntimeException(
                "ModerationService::approve - failed to update status for contribution #{$contributionId}."
            );
        }

        $this->audit->log(
            $moderatorId,
            'ugc.approved',
            'contribution',
            $contributionId,
        );

        return true;
    }

    public function reject(int $contributionId, int $moderatorId, string $reason): bool
    {
        $updated = $this->contributionRepo->updateStatus(
            $contributionId,
            'rejected',
            $moderatorId,
            $reason,
        );

        if (!$updated) {
            throw new \RuntimeException(
                "ModerationService::reject - failed to update status for contribution #{$contributionId}."
            );
        }

        $this->audit->log(
            $moderatorId,
            'ugc.rejected',
            'contribution',
            $contributionId,
            ['reason' => $reason],
        );

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePayload(string $payload): array
    {
        $decoded = json_decode($payload, true);

        if (!is_array($decoded)) {
            throw new \RuntimeException('ModerationService::approve - invalid contribution payload.');
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotEntity(string $objectType, int $objectId): array
    {
        if ($this->wpdb === null) {
            return [];
        }

        if ($objectType === 'music_video') {
            $table = $this->wpdb->prefix . 'mv_music_videos';
            $row = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $objectId),
                ARRAY_A
            );

            return $row ?: [];
        }

        $postType = $this->postTypeForObject($objectType);
        if ($postType === null) {
            return [];
        }

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT ID, post_author, post_date_gmt, post_content, post_title, post_excerpt, post_status, post_name, post_type
                 FROM `{$this->wpdb->posts}`
                 WHERE ID = %d AND post_type = %s
                 LIMIT 1",
                $objectId,
                $postType
            ),
            ARRAY_A
        );

        $snapshot = $row ?: [];

        if (function_exists('get_post_meta')) {
            $snapshot['meta'] = get_post_meta($objectId);
        }

        return $snapshot;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function applyPayload(string $objectType, ?int $objectId, array $payload): ?int
    {
        if ($this->wpdb === null) {
            return $objectId;
        }

        return $objectType === 'music_video'
            ? $this->applyMusicVideoPayload($objectId, $payload)
            : $this->applyPostEntityPayload($objectType, $objectId, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function applyMusicVideoPayload(?int $objectId, array $payload): ?int
    {
        $table = $this->wpdb->prefix . 'mv_music_videos';

        if ($objectId === null) {
            $postId = $this->createEntityPost('music_video', $payload);
            $slug = $this->payloadSlug($payload);

            $insertData = [
                'post_id' => $postId,
                'slug' => $slug !== '' ? $slug : 'music-video-' . $postId,
                'status' => $this->payloadStatus($payload, 'draft'),
                'title_pt_br' => $this->payloadText($payload, ['title_pt_br', 'title', 'name']),
                'description_pt_br' => $this->payloadText($payload, ['description_pt_br', 'description']),
            ];

            foreach ($this->musicVideoColumns() as $column => $format) {
                if (array_key_exists($column, $payload)) {
                    $insertData[$column] = $this->normaliseScalar($payload[$column]);
                }
            }

            $result = $this->wpdb->insert(
                $table,
                $insertData,
                $this->formatsForData($insertData, $this->musicVideoColumns())
            );

            if ($result === false) {
                throw new \RuntimeException('Failed to create music video from UGC: ' . $this->wpdb->last_error);
            }

            return (int) $this->wpdb->insert_id;
        }

        $data = [];
        foreach ($this->musicVideoColumns() as $column => $format) {
            if (array_key_exists($column, $payload)) {
                $data[$column] = $this->normaliseScalar($payload[$column]);
            }
        }

        if ($data !== []) {
            $result = $this->wpdb->update(
                $table,
                $data,
                ['id' => $objectId],
                $this->formatsForData($data, $this->musicVideoColumns()),
                ['%d']
            );

            if ($result === false) {
                throw new \RuntimeException('Failed to update music video from UGC: ' . $this->wpdb->last_error);
            }
        }

        $postId = (int) $this->wpdb->get_var(
            $this->wpdb->prepare("SELECT post_id FROM `{$table}` WHERE id = %d LIMIT 1", $objectId)
        );

        if ($postId > 0) {
            $this->updateEntityPost($postId, 'music_video', $payload);
        }

        return $objectId;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function applyPostEntityPayload(string $objectType, ?int $objectId, array $payload): ?int
    {
        $postType = $this->postTypeForObject($objectType);

        if ($postType === null) {
            throw new \RuntimeException("Unsupported UGC object type: {$objectType}");
        }

        if ($objectId === null) {
            return $this->createEntityPost($postType, $payload);
        }

        $this->updateEntityPost($objectId, $postType, $payload);

        return $objectId;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createEntityPost(string $postType, array $payload): int
    {
        $title = $this->payloadText($payload, ['name', 'title', 'post_title']);
        $title = $title !== '' ? $title : 'Untitled';
        $slug = $this->payloadSlug($payload);

        $postData = [
            'post_type' => $postType,
            'post_title' => $this->cleanText($title),
            'post_name' => $slug !== '' ? $slug : $this->slugify($title),
            'post_content' => $this->cleanTextarea($this->payloadText($payload, ['description', 'bio', 'post_content'])),
            'post_status' => $this->payloadPostStatus($payload, 'draft'),
        ];

        if (function_exists('wp_insert_post')) {
            $result = wp_insert_post($postData, true);

            if (function_exists('is_wp_error') && is_wp_error($result)) {
                throw new \RuntimeException('Failed to create entity from UGC: ' . $result->get_error_message());
            }

            return (int) $result;
        }

        $result = $this->wpdb->insert($this->wpdb->posts, $postData, ['%s', '%s', '%s', '%s', '%s']);

        if ($result === false) {
            throw new \RuntimeException('Failed to create entity from UGC: ' . $this->wpdb->last_error);
        }

        return (int) $this->wpdb->insert_id;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function updateEntityPost(int $postId, string $postType, array $payload): void
    {
        $postData = ['ID' => $postId, 'post_type' => $postType];

        $title = $this->payloadText($payload, ['name', 'title', 'post_title']);
        if ($title !== '') {
            $postData['post_title'] = $this->cleanText($title);
        }

        $slug = $this->payloadSlug($payload);
        if ($slug !== '') {
            $postData['post_name'] = $slug;
        }

        $description = $this->payloadText($payload, ['description', 'bio', 'post_content']);
        if ($description !== '') {
            $postData['post_content'] = $this->cleanTextarea($description);
        }

        if (isset($payload['status'])) {
            $postData['post_status'] = $this->payloadPostStatus($payload, 'draft');
        }

        if (count($postData) <= 2) {
            return;
        }

        if (function_exists('wp_update_post')) {
            $result = wp_update_post($postData, true);

            if (function_exists('is_wp_error') && is_wp_error($result)) {
                throw new \RuntimeException('Failed to update entity from UGC: ' . $result->get_error_message());
            }

            return;
        }

        unset($postData['ID']);
        $result = $this->wpdb->update($this->wpdb->posts, $postData, ['ID' => $postId], null, ['%d']);

        if ($result === false) {
            throw new \RuntimeException('Failed to update entity from UGC: ' . $this->wpdb->last_error);
        }
    }

    private function postTypeForObject(string $objectType): ?string
    {
        return match ($objectType) {
            'artist' => 'mv_artist',
            'director' => 'mv_director',
            'studio' => 'mv_studio',
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    private function musicVideoColumns(): array
    {
        return [
            'slug' => '%s',
            'release_year' => '%d',
            'duration_sec' => '%d',
            'aspect_ratio' => '%s',
            'thumb_original' => '%s',
            'thumb_large' => '%s',
            'thumb_banner' => '%s',
            'thumb_thumb' => '%s',
            'title_pt_br' => '%s',
            'title_en_us' => '%s',
            'description_pt_br' => '%s',
            'description_en_us' => '%s',
            'is_verified' => '%d',
            'status' => '%s',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $formats
     * @return list<string>
     */
    private function formatsForData(array $data, array $formats): array
    {
        return array_map(
            static fn (string $column): string => $formats[$column] ?? '%s',
            array_keys($data)
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $keys
     */
    private function payloadText(array $payload, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($payload[$key]) && is_scalar($payload[$key])) {
                return trim((string) $payload[$key]);
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function payloadSlug(array $payload): string
    {
        $slug = $this->payloadText($payload, ['slug', 'post_name']);

        return $slug !== '' ? $this->slugify($slug) : '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function payloadStatus(array $payload, string $default): string
    {
        $status = isset($payload['status']) && is_scalar($payload['status'])
            ? (string) $payload['status']
            : $default;

        return in_array($status, ['published', 'draft', 'pending', 'publish'], true) ? $status : $default;
    }

    /**
     * WordPress posts use "publish"; mv_music_videos.status uses "published".
     *
     * @param array<string, mixed> $payload
     */
    private function payloadPostStatus(array $payload, string $default): string
    {
        $status = $this->payloadStatus($payload, $default);

        return $status === 'published' ? 'publish' : $status;
    }

    private function cleanText(string $value): string
    {
        return function_exists('sanitize_text_field') ? sanitize_text_field($value) : trim(strip_tags($value));
    }

    private function cleanTextarea(string $value): string
    {
        return function_exists('wp_kses_post') ? wp_kses_post($value) : trim(strip_tags($value));
    }

    private function slugify(string $value): string
    {
        if (function_exists('sanitize_title')) {
            return sanitize_title($value);
        }

        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $value), '-'));

        return $slug !== '' ? $slug : 'untitled';
    }

    private function normaliseScalar(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        return function_exists('wp_json_encode') ? wp_json_encode($value) : json_encode($value);
    }
}
