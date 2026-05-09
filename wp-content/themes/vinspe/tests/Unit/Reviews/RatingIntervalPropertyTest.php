<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Reviews;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Reviews\Services\ReviewValidator;
use Vinspe\Support\ValidationException;

/**
 * Property-based tests for rating interval validation.
 *
 * **Validates: Requirements 3.1, 3.9**
 *
 * Property 7: Validacao de Intervalo de Rating
 *   - For any float in [0.0, 10.0] with at most one decimal place,
 *     ReviewValidator::validateRating() must pass without throwing.
 *   - For any float strictly outside [0.0, 10.0], it must throw
 *     ValidationException identifying the 'rating' field.
 */
final class RatingIntervalPropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Property 7a — any valid rating in [0.0, 10.0] must pass validation
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.1, 3.9**
     *
     * For any integer N in [0, 100], the value N/10 is a valid rating
     * (one decimal place, within [0.0, 10.0]) and must not throw.
     */
    public function testValidRatingInIntervalNeverThrows(): void
    {
        $validator = new ReviewValidator();

        $this
            ->limitTo(200)
            ->forAll(
                // Generate integers in [0, 100] and divide by 10 to get
                // floats with exactly one decimal place in [0.0, 10.0].
                Generator\choose(0, 100),
            )
            ->then(function (int $tenths) use ($validator): void {
                $rating = $tenths / 10.0;

                $threw = false;
                try {
                    $validator->validateRating($rating);
                } catch (ValidationException) {
                    $threw = true;
                }

                $this->assertFalse(
                    $threw,
                    "validateRating({$rating}) must not throw for a valid rating in [0.0, 10.0].",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 7b — any rating above 10.0 must fail validation
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.1, 3.9**
     *
     * For any value strictly above 10.0, validateRating() must throw
     * ValidationException and the exception must identify the 'rating' field.
     */
    public function testRatingAboveMaxAlwaysThrowsWithRatingField(): void
    {
        $validator = new ReviewValidator();

        $this
            ->limitTo(200)
            ->forAll(
                // Integers in [1, 1000] represent tenths above 10.0:
                // value = 10.0 + (N / 10.0), so range is (10.0, 110.0].
                Generator\choose(1, 1000),
            )
            ->then(function (int $excess) use ($validator): void {
                $rating = 10.0 + ($excess / 10.0);

                try {
                    $validator->validateRating($rating);
                    $this->fail(
                        "validateRating({$rating}) must throw ValidationException for rating > 10.0.",
                    );
                } catch (ValidationException $e) {
                    $this->assertTrue(
                        $e->hasError('rating'),
                        "ValidationException must identify the 'rating' field (got: "
                        . implode(', ', array_keys($e->getErrors())) . ').',
                    );
                }
            });
    }

    // -------------------------------------------------------------------------
    // Property 7c — any rating below 0.0 must fail validation
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.1, 3.9**
     *
     * For any value strictly below 0.0, validateRating() must throw
     * ValidationException and the exception must identify the 'rating' field.
     */
    public function testRatingBelowMinAlwaysThrowsWithRatingField(): void
    {
        $validator = new ReviewValidator();

        $this
            ->limitTo(200)
            ->forAll(
                // Integers in [1, 1000] represent tenths below 0.0:
                // value = -(N / 10.0), so range is [-100.0, -0.1].
                Generator\choose(1, 1000),
            )
            ->then(function (int $deficit) use ($validator): void {
                $rating = -($deficit / 10.0);

                try {
                    $validator->validateRating($rating);
                    $this->fail(
                        "validateRating({$rating}) must throw ValidationException for rating < 0.0.",
                    );
                } catch (ValidationException $e) {
                    $this->assertTrue(
                        $e->hasError('rating'),
                        "ValidationException must identify the 'rating' field (got: "
                        . implode(', ', array_keys($e->getErrors())) . ').',
                    );
                }
            });
    }

    // -------------------------------------------------------------------------
    // Property 7d — boundary values 0.0 and 10.0 are always valid
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.1**
     *
     * The exact boundary values 0.0 and 10.0 must always pass validation.
     */
    public function testBoundaryValuesAreAlwaysValid(): void
    {
        $validator = new ReviewValidator();

        foreach ([0.0, 10.0] as $boundary) {
            $threw = false;
            try {
                $validator->validateRating($boundary);
            } catch (ValidationException) {
                $threw = true;
            }

            $this->assertFalse(
                $threw,
                "validateRating({$boundary}) must not throw for boundary value.",
            );
        }
    }
}
