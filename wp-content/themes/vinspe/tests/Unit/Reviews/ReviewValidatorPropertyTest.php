<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Reviews;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Reviews\Services\ReviewValidator;
use Vinspe\Support\ValidationException;

/**
 * Property-based tests for ReviewValidator.
 *
 * **Validates: Requirements 3.1, 3.9**
 *
 * Property 7: Validacao de Intervalo de Rating
 *   - For any float in [0.0, 10.0] with at most 1 decimal place, validation passes.
 *   - For any float strictly outside [0.0, 10.0], validation throws ValidationException.
 */
final class ReviewValidatorPropertyTest extends TestCase
{
    use TestTrait;

    private ReviewValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new ReviewValidator();
    }

    // -------------------------------------------------------------------------
    // Property 7a — valid ratings in [0.0, 10.0] with 1 decimal place always pass
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.1, 3.9**
     *
     * For any integer n in [0, 100], the value n/10 is a valid rating.
     * This covers all 101 representable values with exactly one decimal place
     * in the range [0.0, 10.0].
     */
    public function testValidRatingInRangeNeverThrows(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // Generate integers in [0, 100] and divide by 10 to get
                // floats with exactly one decimal place in [0.0, 10.0].
                Generator\choose(0, 100),
            )
            ->then(function (int $n): void {
                $rating = round($n / 10, 1);

                // Must not throw any exception.
                $this->validator->validateRating($rating);

                // If we reach here the property holds.
                $this->addToAssertionCount(1);
            });
    }

    // -------------------------------------------------------------------------
    // Property 7b — ratings above 10.0 always throw ValidationException
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.1, 3.9**
     *
     * For any float strictly above 10.0, validateRating() must throw
     * ValidationException identifying the 'rating' field.
     */
    public function testRatingAboveMaxAlwaysThrows(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // Generate integers in [1, 1000] and add to 10.0 to get values > 10.0.
                Generator\choose(1, 1000),
            )
            ->then(function (int $delta): void {
                // Values: 10.1, 10.2, …, 110.0
                $rating = 10.0 + ($delta / 10);

                $thrown = false;
                try {
                    $this->validator->validateRating($rating);
                } catch (ValidationException $e) {
                    $thrown = true;
                    $this->assertTrue(
                        $e->hasError('rating'),
                        "ValidationException must identify the 'rating' field for value {$rating}.",
                    );
                }

                $this->assertTrue(
                    $thrown,
                    "Expected ValidationException for rating={$rating} (above 10.0).",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 7c — ratings below 0.0 always throw ValidationException
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 3.1, 3.9**
     *
     * For any float strictly below 0.0, validateRating() must throw
     * ValidationException identifying the 'rating' field.
     */
    public function testRatingBelowMinAlwaysThrows(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // Generate integers in [1, 1000] to produce negative offsets.
                Generator\choose(1, 1000),
            )
            ->then(function (int $delta): void {
                // Values: -0.1, -0.2, …, -100.0
                $rating = 0.0 - ($delta / 10);

                $thrown = false;
                try {
                    $this->validator->validateRating($rating);
                } catch (ValidationException $e) {
                    $thrown = true;
                    $this->assertTrue(
                        $e->hasError('rating'),
                        "ValidationException must identify the 'rating' field for value {$rating}.",
                    );
                }

                $this->assertTrue(
                    $thrown,
                    "Expected ValidationException for rating={$rating} (below 0.0).",
                );
            });
    }
}
