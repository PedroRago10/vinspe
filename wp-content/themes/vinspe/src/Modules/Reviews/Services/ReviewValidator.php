<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Services;

use Vinspe\Modules\Reviews\Models\ReviewInput;
use Vinspe\Support\ValidationException;

/**
 * Valida os dados de entrada de uma review antes de persistência.
 *
 * Regras:
 *  - rating geral deve estar em [0.0, 10.0] com no máximo uma casa decimal.
 *  - cada sub-rating presente em $input->subRatings deve obedecer ao mesmo
 *    intervalo e precisão.
 *  - em caso de erro, lança ValidationException identificando o campo.
 *
 * Requirement 3.1 — nota geral de 0.0 a 10.0 com precisão de uma casa decimal.
 * Requirement 3.2 — sub-ratings opcionais no mesmo intervalo quando presentes.
 * Requirement 3.9 — rejeitar rating fora do intervalo com campo identificado.
 */
final class ReviewValidator
{
    /** Dimensões de sub-rating aceitas. */
    private const VALID_SUB_RATING_KEYS = [
        'direction',
        'photography',
        'music',
        'editing',
        'creativity',
    ];

    private const MIN_RATING = 0.0;
    private const MAX_RATING = 10.0;

    /**
     * Valida todos os campos de um ReviewInput.
     *
     * @throws ValidationException Se rating ou qualquer sub-rating for inválido.
     */
    public function validate(ReviewInput $input): void
    {
        // Valida nota geral.
        $this->validateRating($input->rating, 'rating');

        // Valida sub-ratings presentes.
        foreach ($input->subRatings as $key => $value) {
            $field = 'sub_rating.' . $key;
            $this->validateRating((float) $value, $field);
        }
    }

    /**
     * Valida um único valor de rating.
     *
     * Verifica:
     *  1. Que o valor está no intervalo [0.0, 10.0].
     *  2. Que o valor tem no máximo uma casa decimal (precisão de 0.1).
     *
     * @param float  $value Valor a validar.
     * @param string $field Nome do campo para identificação no erro.
     *
     * @throws ValidationException Se o valor for inválido.
     */
    public function validateRating(float $value, string $field = 'rating'): void
    {
        if ($value < self::MIN_RATING || $value > self::MAX_RATING) {
            throw ValidationException::forField(
                $field,
                sprintf(
                    'O campo "%s" deve estar entre %.1f e %.1f.',
                    $field,
                    self::MIN_RATING,
                    self::MAX_RATING,
                ),
            );
        }

        // Verifica precisão: round ao décimo deve ser igual ao valor original.
        // Usa comparação com epsilon para evitar problemas de ponto flutuante.
        $rounded = round($value, 1);
        if (abs($rounded - $value) > 1e-9) {
            throw ValidationException::forField(
                $field,
                sprintf(
                    'O campo "%s" aceita no máximo uma casa decimal (ex: 7.5).',
                    $field,
                ),
            );
        }
    }
}
