<?php

declare(strict_types=1);

namespace Vinspe\Support;

/**
 * Immutable value object representing a paginated query result.
 *
 * Used by all Repository::findAll() implementations and returned
 * by REST API endpoints as part of the standard response envelope.
 * Requirement 9.2, 9.3 — Consistent pagination metadata in API responses.
 */
final class PaginatedResult
{
    /** @var list<object> */
    private readonly array $items;

    /**
     * @param list<object> $items      The items on the current page.
     * @param int          $total      Total number of records matching the query.
     * @param int          $page       Current 1-based page number.
     * @param int          $perPage    Number of items per page.
     */
    public function __construct(
        array $items,
        private readonly int $total,
        private readonly int $page,
        private readonly int $perPage,
    ) {
        $this->items = array_values($items);
    }

    /**
     * Return the items on the current page.
     *
     * @return list<object>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * Return the total number of records matching the query (across all pages).
     */
    public function getTotal(): int
    {
        return $this->total;
    }

    /**
     * Return the current 1-based page number.
     */
    public function getPage(): int
    {
        return $this->page;
    }

    /**
     * Return the number of items per page.
     */
    public function getPerPage(): int
    {
        return $this->perPage;
    }

    /**
     * Return the total number of pages.
     */
    public function getTotalPages(): int
    {
        if ($this->perPage <= 0) {
            return 0;
        }

        return (int) ceil($this->total / $this->perPage);
    }

    /**
     * Return true when there is a next page.
     */
    public function hasNextPage(): bool
    {
        return $this->page < $this->getTotalPages();
    }

    /**
     * Return true when there is a previous page.
     */
    public function hasPreviousPage(): bool
    {
        return $this->page > 1;
    }

    /**
     * Serialise to an array suitable for JSON responses.
     *
     * @return array{items: list<object>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function toArray(): array
    {
        return [
            'items'       => $this->items,
            'total'       => $this->total,
            'page'        => $this->page,
            'per_page'    => $this->perPage,
            'total_pages' => $this->getTotalPages(),
        ];
    }
}
