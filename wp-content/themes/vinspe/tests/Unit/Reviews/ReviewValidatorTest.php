<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Reviews;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Reviews\Models\ReviewInput;
use Vinspe\Modules\Reviews\Services\ReviewValidator;
use Vinspe\Support\ValidationException;

/**
 * Testes unitários para ReviewValidator.
 *
 * Cobre:
 *  - Requirement 3.1: rating geral de 0.0 a 10.0 com uma casa decimal.
 *  - Requirement 3.2: sub-ratings opcionais no mesmo intervalo.
 *  - Requirement 3.9: rejeitar rating inválido com campo identificado.
 */
final class ReviewValidatorTest extends TestCase
{
    private ReviewValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new ReviewValidator();
    }

    // -------------------------------------------------------------------------
    // validate() — rating geral
    // -------------------------------------------------------------------------

    public function testValidateAcceptsMinimumRating(): void
    {
        $input = new ReviewInput(musicVideoId: 1, rating: 0.0);
        $this->validator->validate($input); // deve passar sem exceção
        $this->addToAssertionCount(1);
    }

    public function testValidateAcceptsMaximumRating(): void
    {
        $input = new ReviewInput(musicVideoId: 1, rating: 10.0);
        $this->validator->validate($input);
        $this->addToAssertionCount(1);
    }

    public function testValidateAcceptsTypicalRating(): void
    {
        $input = new ReviewInput(musicVideoId: 1, rating: 7.5);
        $this->validator->validate($input);
        $this->addToAssertionCount(1);
    }

    public function testValidateAcceptsWholeNumberRating(): void
    {
        $input = new ReviewInput(musicVideoId: 1, rating: 8.0);
        $this->validator->validate($input);
        $this->addToAssertionCount(1);
    }

    public function testValidateRejectsRatingAboveMax(): void
    {
        $this->expectException(ValidationException::class);

        $input = new ReviewInput(musicVideoId: 1, rating: 10.1);
        $this->validator->validate($input);
    }

    public function testValidateRejectsRatingBelowMin(): void
    {
        $this->expectException(ValidationException::class);

        $input = new ReviewInput(musicVideoId: 1, rating: -0.1);
        $this->validator->validate($input);
    }

    public function testValidateRejectsRatingWithTwoDecimalPlaces(): void
    {
        $this->expectException(ValidationException::class);

        $input = new ReviewInput(musicVideoId: 1, rating: 7.55);
        $this->validator->validate($input);
    }

    public function testValidateExceptionCarriesRatingFieldName(): void
    {
        $input = new ReviewInput(musicVideoId: 1, rating: 11.0);

        try {
            $this->validator->validate($input);
            $this->fail('ValidationException expected.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->hasError('rating'));
        }
    }

    // -------------------------------------------------------------------------
    // validate() — sub-ratings
    // -------------------------------------------------------------------------

    public function testValidateAcceptsValidSubRatings(): void
    {
        $input = new ReviewInput(
            musicVideoId: 1,
            rating: 8.0,
            subRatings: [
                'direction'   => 9.0,
                'photography' => 7.5,
                'music'       => 10.0,
                'editing'     => 0.0,
                'creativity'  => 5.5,
            ],
        );
        $this->validator->validate($input);
        $this->addToAssertionCount(1);
    }

    public function testValidateAcceptsPartialSubRatings(): void
    {
        $input = new ReviewInput(
            musicVideoId: 1,
            rating: 6.0,
            subRatings: ['music' => 8.0],
        );
        $this->validator->validate($input);
        $this->addToAssertionCount(1);
    }

    public function testValidateAcceptsEmptySubRatings(): void
    {
        $input = new ReviewInput(musicVideoId: 1, rating: 5.0, subRatings: []);
        $this->validator->validate($input);
        $this->addToAssertionCount(1);
    }

    public function testValidateRejectsSubRatingAboveMax(): void
    {
        $this->expectException(ValidationException::class);

        $input = new ReviewInput(
            musicVideoId: 1,
            rating: 5.0,
            subRatings: ['direction' => 10.1],
        );
        $this->validator->validate($input);
    }

    public function testValidateRejectsSubRatingBelowMin(): void
    {
        $this->expectException(ValidationException::class);

        $input = new ReviewInput(
            musicVideoId: 1,
            rating: 5.0,
            subRatings: ['photography' => -1.0],
        );
        $this->validator->validate($input);
    }

    public function testValidateRejectsSubRatingWithTwoDecimalPlaces(): void
    {
        $this->expectException(ValidationException::class);

        $input = new ReviewInput(
            musicVideoId: 1,
            rating: 5.0,
            subRatings: ['editing' => 3.14],
        );
        $this->validator->validate($input);
    }

    public function testValidateExceptionCarriesSubRatingFieldName(): void
    {
        $input = new ReviewInput(
            musicVideoId: 1,
            rating: 5.0,
            subRatings: ['creativity' => 11.0],
        );

        try {
            $this->validator->validate($input);
            $this->fail('ValidationException expected.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->hasError('sub_rating.creativity'));
        }
    }

    public function testValidateRejectsFirstInvalidSubRatingAndStops(): void
    {
        // Apenas o primeiro campo inválido deve ser reportado.
        $input = new ReviewInput(
            musicVideoId: 1,
            rating: 5.0,
            subRatings: ['direction' => 99.0, 'music' => 99.0],
        );

        try {
            $this->validator->validate($input);
            $this->fail('ValidationException expected.');
        } catch (ValidationException $e) {
            // Deve ter exatamente um erro (o primeiro encontrado).
            $this->assertCount(1, $e->getErrors());
        }
    }

    // -------------------------------------------------------------------------
    // validateRating() — método público isolado
    // -------------------------------------------------------------------------

    public function testValidateRatingAcceptsBoundaryValues(): void
    {
        $this->validator->validateRating(0.0);
        $this->validator->validateRating(10.0);
        $this->addToAssertionCount(2);
    }

    public function testValidateRatingUsesCustomFieldName(): void
    {
        try {
            $this->validator->validateRating(15.0, 'sub_rating.direction');
            $this->fail('ValidationException expected.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->hasError('sub_rating.direction'));
        }
    }

    public function testValidateRatingDefaultFieldNameIsRating(): void
    {
        try {
            $this->validator->validateRating(-1.0);
            $this->fail('ValidationException expected.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->hasError('rating'));
        }
    }

    /**
     * @dataProvider invalidRatingProvider
     */
    public function testValidateRatingRejectsInvalidValues(float $value): void
    {
        $this->expectException(ValidationException::class);
        $this->validator->validateRating($value);
    }

    /**
     * @return array<string, array{float}>
     */
    public static function invalidRatingProvider(): array
    {
        return [
            'above max'           => [10.1],
            'well above max'      => [100.0],
            'below min'           => [-0.1],
            'negative'            => [-5.0],
            'two decimal places'  => [5.55],
            'three decimal places'=> [5.555],
        ];
    }

    /**
     * @dataProvider validRatingProvider
     */
    public function testValidateRatingAcceptsValidValues(float $value): void
    {
        $this->validator->validateRating($value);
        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{float}>
     */
    public static function validRatingProvider(): array
    {
        return [
            'zero'          => [0.0],
            'one decimal'   => [5.5],
            'whole number'  => [7.0],
            'max'           => [10.0],
            'min non-zero'  => [0.1],
            'nine point nine' => [9.9],
        ];
    }
}
