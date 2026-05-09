<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Models;

/**
 * DTO imutável representando as estatísticas agregadas de avaliação de um videoclipe.
 *
 * Mapeia os campos desnormalizados da tabela mv_music_videos
 * (avg_rating, rating_count, avg_direction, etc.) calculados pelo RatingCalculator.
 */
final class RatingStats
{
    public function __construct(
        public readonly int    $musicVideoId,
        /** Média geral das notas (0.0–10.0), arredondada a 2 casas decimais. */
        public readonly float  $avgRating,
        /** Total de reviews com status 'published' consideradas no cálculo. */
        public readonly int    $ratingCount,
        /** Médias por dimensão — null quando nenhuma review informou a subnota. */
        public readonly ?float $avgDirection,
        public readonly ?float $avgPhotography,
        public readonly ?float $avgMusic,
        public readonly ?float $avgEditing,
        public readonly ?float $avgCreativity,
    ) {}

    /**
     * Cria uma instância a partir de uma linha do banco de dados ou de um
     * resultado de query de agregação (AVG / COUNT).
     *
     * Aceita tanto as colunas de mv_music_videos (avg_rating, avg_direction…)
     * quanto aliases de query de agregação com os mesmos nomes.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            musicVideoId:   (int) $row['music_video_id'],
            avgRating:      (float) ($row['avg_rating'] ?? 0.0),
            ratingCount:    (int) ($row['rating_count'] ?? 0),
            avgDirection:   isset($row['avg_direction'])   ? (float) $row['avg_direction']   : null,
            avgPhotography: isset($row['avg_photography']) ? (float) $row['avg_photography'] : null,
            avgMusic:       isset($row['avg_music'])       ? (float) $row['avg_music']       : null,
            avgEditing:     isset($row['avg_editing'])     ? (float) $row['avg_editing']     : null,
            avgCreativity:  isset($row['avg_creativity'])  ? (float) $row['avg_creativity']  : null,
        );
    }
}
