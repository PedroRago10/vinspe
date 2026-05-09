<?php

declare(strict_types=1);

namespace Vinspe\Modules\API;

/**
 * Builds consistent JSON response envelopes for the REST API.
 *
 * Every public endpoint must return one of the three shapes produced here so
 * that consumers always receive the same top-level keys: `data`, `meta` and
 * `errors`.
 *
 * Requirement 9.2 — Responses must contain `data`, `meta` (pagination) and
 * `errors` (when applicable).
 */
final class ResponseFactory
{
    /**
     * Successful response with optional metadata.
     *
     * @param mixed       $data Payload to return (object, array, scalar, null).
     * @param array<string, mixed> $meta Arbitrary metadata (e.g. custom fields).
     *
     * @return array{data: mixed, meta: array<string, mixed>, errors: null}
     */
    public static function success(mixed $data, array $meta = []): array
    {
        return [
            'data'   => $data,
            'meta'   => $meta,
            'errors' => null,
        ];
    }

    /**
     * Error response.
     *
     * When `$errors` is a plain string it is wrapped in a single-item array
     * using the standard `{message, code}` shape so callers always receive an
     * array of error objects.
     *
     * @param array<int, array<string, mixed>>|string $errors Error list or a
     *        single error message string.
     * @param int $code Optional error code used only when `$errors` is a string.
     *
     * @return array{data: null, meta: null, errors: list<array<string, mixed>>}
     */
    public static function error(array|string $errors, int $code = 0): array
    {
        $normalised = is_string($errors)
            ? [['message' => $errors, 'code' => $code]]
            : $errors;

        return [
            'data'   => null,
            'meta'   => null,
            'errors' => $normalised,
        ];
    }

    /**
     * Paginated list response.
     *
     * Calculates `total_pages` from `$total` and `$perPage` and embeds the
     * pagination metadata in the `meta` key.
     *
     * @param array<int, mixed> $items    Items for the current page.
     * @param int               $page     Current page number (1-based).
     * @param int               $perPage  Items per page.
     * @param int               $total    Total number of items across all pages.
     *
     * @return array{
     *     data: array<int, mixed>,
     *     meta: array{page: int, per_page: int, total: int, total_pages: int},
     *     errors: null
     * }
     */
    public static function paginated(array $items, int $page, int $perPage, int $total): array
    {
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 0;

        return [
            'data'   => $items,
            'meta'   => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $totalPages,
            ],
            'errors' => null,
        ];
    }
}
