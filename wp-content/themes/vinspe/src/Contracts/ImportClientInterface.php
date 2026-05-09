<?php

declare(strict_types=1);

namespace Vinspe\Contracts;

/**
 * Contract for external import API clients (e.g. IMVDb).
 *
 * Abstracts the HTTP communication so that ImportJobService
 * can be tested without real network calls.
 * Requirement 2.1 — IMVDb API integration via documented endpoints.
 */
interface ImportClientInterface
{
    /**
     * Fetch a single video by its external identifier.
     *
     * @param int|string $externalId The provider-specific video ID.
     *
     * @return array<string, mixed>|null Normalised payload, or null on 404/error.
     */
    public function fetchVideo(int|string $externalId): ?array;

    /**
     * Search for videos matching a query string.
     *
     * @param string $query The search term.
     * @param int    $page  1-based page number for paginated results.
     *
     * @return array<int, array<string, mixed>> List of normalised video payloads.
     */
    public function searchVideos(string $query, int $page = 1): array;

    /**
     * Fetch a single entity (artist, director, studio) by its external identifier.
     *
     * @param int|string $externalId The provider-specific entity ID.
     *
     * @return array<string, mixed>|null Normalised payload, or null on 404/error.
     */
    public function fetchEntity(int|string $externalId): ?array;
}
