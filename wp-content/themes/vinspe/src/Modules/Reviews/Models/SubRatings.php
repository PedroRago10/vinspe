<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews\Models;

/**
 * Value Object imutável representando as subnotas opcionais de uma review.
 *
 * Cada dimensão aceita um float de 0.0 a 10.0 ou null quando não informada.
 */
final class SubRatings
{
    public function __construct(
        public readonly ?float $direction,
        public readonly ?float $photography,
        public readonly ?float $music,
        public readonly ?float $editing,
        public readonly ?float $creativity,
    ) {}

    /**
     * Cria uma instância a partir de uma linha do banco de dados.
     *
     * Espera as chaves: rating_direction, rating_photography, rating_music,
     * rating_editing, rating_creativity (todas nullable).
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            direction:   isset($row['rating_direction'])   ? (float) $row['rating_direction']   : null,
            photography: isset($row['rating_photography']) ? (float) $row['rating_photography'] : null,
            music:       isset($row['rating_music'])       ? (float) $row['rating_music']       : null,
            editing:     isset($row['rating_editing'])     ? (float) $row['rating_editing']     : null,
            creativity:  isset($row['rating_creativity'])  ? (float) $row['rating_creativity']  : null,
        );
    }

    /**
     * Retorna true se todas as subnotas são null (nenhuma foi informada).
     */
    public function isEmpty(): bool
    {
        return $this->direction === null
            && $this->photography === null
            && $this->music === null
            && $this->editing === null
            && $this->creativity === null;
    }

    /**
     * Serializa as subnotas para array associativo.
     * Chaves com valor null são incluídas para manter estrutura consistente.
     *
     * @return array<string, float|null>
     */
    public function toArray(): array
    {
        return [
            'direction'   => $this->direction,
            'photography' => $this->photography,
            'music'       => $this->music,
            'editing'     => $this->editing,
            'creativity'  => $this->creativity,
        ];
    }
}
