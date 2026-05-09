<?php

declare(strict_types=1);

namespace Vinspe\Contracts;

use Vinspe\Support\PaginatedResult;

/**
 * Base contract for all repository classes.
 *
 * Repositories are the only layer allowed to execute SQL queries.
 * Requirement 13.3 — Repository pattern as the sole data-access layer.
 */
interface RepositoryInterface
{
    /**
     * Find a single record by its primary key.
     *
     * @param int $id The primary key value.
     *
     * @return object|null The found model/DTO, or null when not found.
     */
    public function findById(int $id): ?object;

    /**
     * Return a paginated list of records matching the given criteria.
     *
     * @param array<string, mixed> $criteria Key-value pairs used as WHERE conditions.
     * @param int                  $page     1-based page number.
     * @param int                  $perPage  Number of items per page (max 100).
     */
    public function findAll(array $criteria = [], int $page = 1, int $perPage = 20): PaginatedResult;

    /**
     * Persist a model (insert or update).
     *
     * @param object $model The model/DTO to persist.
     *
     * @return int The ID of the inserted or updated record.
     */
    public function save(object $model): int;

    /**
     * Delete a record by its primary key.
     *
     * @param int $id The primary key value.
     *
     * @return bool True on success, false when the record was not found.
     */
    public function delete(int $id): bool;
}
