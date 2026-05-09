<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Models;

/**
 * DTO imutável representando uma review completa de um videoclipe.
 *
 * Mapeia diretamente a tabela mv_reviews, com subnotas encapsuladas
 * em SubRatings e datas representadas como DateTimeImmutable.
 */
final class ReviewDTO
{
    public function __construct(
        public readonly int                $id,
        public readonly int                $userId,
        public readonly int                $musicVideoId,
        /** Nota geral: 0.0 a 10.0 com uma casa decimal. */
        public readonly float              $rating,
        /** Subnotas opcionais por dimensão. */
        public readonly ?SubRatings        $subRatings,
        /** Texto livre da review, opcional. */
        public readonly ?string            $reviewText,
        public readonly int                $likeCount,
        /** Status: 'published' | 'hidden' | 'pending' */
        public readonly string             $status,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $updatedAt,
    ) {}

    /**
     * Cria uma instância a partir de uma linha do banco de dados.
     *
     * Espera as colunas da tabela mv_reviews, incluindo as colunas de
     * sub-rating (rating_direction, rating_photography, etc.).
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $subRatings = SubRatings::fromRow($row);

        return new self(
            id:           (int) $row['id'],
            userId:       (int) $row['user_id'],
            musicVideoId: (int) $row['music_video_id'],
            rating:       (float) $row['rating'],
            subRatings:   $subRatings->isEmpty() ? null : $subRatings,
            reviewText:   isset($row['review_text']) ? (string) $row['review_text'] : null,
            likeCount:    (int) ($row['like_count'] ?? 0),
            status:       (string) ($row['status'] ?? 'published'),
            createdAt:    new \DateTimeImmutable((string) $row['created_at']),
            updatedAt:    new \DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
