<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Services;

use Vinspe\Modules\Ads\Models\AdCreativeDTO;
use Vinspe\Modules\Ads\Models\AdPosition;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;
use Vinspe\Support\CacheManager;

/**
 * Selects the best Ad Creative to serve for a given Ad Position.
 *
 * Requirements:
 *   8.4  — Select the active creative with the lowest delivery ratio for each
 *           position, using a cache layer to avoid redundant DB queries.
 *   8.10 — When no active creative is available for a position, return null so
 *           the caller can render an empty space without breaking the layout.
 */
final class AdSelectionService
{
    private const CACHE_GROUP = 'mvp_ads';
    private const CACHE_TTL   = 60; // seconds

    public function __construct(
        private readonly AdCreativeRepository $creativeRepo,
        private readonly CacheManager         $cache,
    ) {}

    /**
     * Select the best active creative for the given position.
     *
     * The list of active creatives is cached for {@see self::CACHE_TTL} seconds
     * to avoid a DB round-trip on every page load. The repository already orders
     * results by delivery ratio ASC, so the first element is always the best
     * candidate.
     *
     * Requirement 8.4  — Prioritise creative with lowest delivery ratio.
     * Requirement 8.10 — Return null when no active creative is available.
     *
     * @param AdPosition $position  The ad slot to fill.
     * @param int|null   $userId    Authenticated user ID, or null for anonymous.
     * @param string     $sessionId Current session identifier.
     *
     * @return AdCreativeDTO|null The selected creative, or null when none available.
     */
    public function selectForPosition(
        AdPosition $position,
        ?int $userId = null,
        string $sessionId = '',
    ): ?AdCreativeDTO {
        $cacheKey = 'ads:position:' . $position->value;

        /** @var AdCreativeDTO[] $creatives */
        $creatives = $this->cache->remember(
            $cacheKey,
            self::CACHE_GROUP,
            self::CACHE_TTL,
            fn (): array => $this->getActiveForPosition($position),
        );

        if (empty($creatives)) {
            return null;
        }

        return $creatives[0];
    }

    /**
     * Retrieve all active creatives for a position from the repository.
     *
     * Results are ordered by delivery ratio ASC (lowest first) by the
     * repository query, so the first element is always the best candidate.
     *
     * @param AdPosition $position The ad position to query.
     *
     * @return AdCreativeDTO[] Ordered list of active creatives, or empty array.
     */
    public function getActiveForPosition(AdPosition $position): array
    {
        return $this->creativeRepo->findActiveForPosition($position->value);
    }
}
