<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content\Models;

/**
 * Value Object carrying the user-supplied data for creating or updating a Music Video.
 *
 * Passed to MusicVideoService::create() and MusicVideoService::update().
 * All properties are intentionally nullable (except titlePtBr and status) so
 * that partial updates can be expressed without ambiguity.
 *
 * Requirements: 1.1, 1.3, 1.10
 */
final class MusicVideoInput
{
    /**
     * @param string      $titlePtBr        Primary title in pt-BR (required).
     * @param string|null $titleEnUs        Optional title in en-US.
     * @param string|null $descriptionPtBr  Optional description in pt-BR.
     * @param string|null $descriptionEnUs  Optional description in en-US.
     * @param int|null    $releaseYear      Optional four-digit release year.
     * @param string|null $slug             Optional slug override; auto-generated when null.
     * @param string      $status           Publication status: 'draft', 'pending' or 'published'.
     */
    public function __construct(
        public readonly string  $titlePtBr,
        public readonly ?string $titleEnUs       = null,
        public readonly ?string $descriptionPtBr = null,
        public readonly ?string $descriptionEnUs = null,
        public readonly ?int    $releaseYear     = null,
        public readonly ?string $slug            = null,
        public readonly string  $status          = 'draft',
    ) {}
}
