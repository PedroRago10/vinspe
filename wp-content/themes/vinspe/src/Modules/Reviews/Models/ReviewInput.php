<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Models;

/**
 * Value Object imutável representando os dados de entrada para criação ou
 * atualização de uma review.
 *
 * Não contém lógica de validação — a validação é responsabilidade de
 * ReviewValidator. Este objeto apenas transporta os dados do caller até
 * o ReviewService.
 *
 * Requirement 3.1 — rating geral de 0.0 a 10.0 com uma casa decimal.
 * Requirement 3.2 — sub-ratings opcionais por dimensão no mesmo intervalo.
 */
final class ReviewInput
{
    /**
     * @param int        $musicVideoId  ID interno do videoclipe avaliado.
     * @param float      $rating        Nota geral: 0.0 a 10.0.
     * @param array<string, float> $subRatings  Mapa opcional de dimensão → nota.
     *                                 Chaves válidas: direction, photography,
     *                                 music, editing, creativity.
     * @param string|null $reviewText   Texto livre da review (opcional).
     */
    public function __construct(
        public readonly int     $musicVideoId,
        public readonly float   $rating,
        public readonly array   $subRatings = [],
        public readonly ?string $reviewText = null,
    ) {}
}
