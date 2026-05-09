<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social\Models;

/**
 * Value object carrying the data required to post a new comment.
 *
 * Immutable by design — all properties are set at construction time and
 * exposed as readonly, so callers cannot mutate the input after creation.
 *
 * Requirements: 4.9, 4.10
 */
final class CommentInput
{
    /**
     * @param string   $objectType  The type of object being commented on ('music_video' or 'review').
     * @param int      $objectId    The primary key of the object being commented on.
     * @param string   $text        The comment body text.
     * @param int|null $parentId    Optional parent comment ID for nested replies (max depth 2).
     */
    public function __construct(
        public readonly string $objectType,
        public readonly int    $objectId,
        public readonly string $text,
        public readonly ?int   $parentId = null,
    ) {}
}
