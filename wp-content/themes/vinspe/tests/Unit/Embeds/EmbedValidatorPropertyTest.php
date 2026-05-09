<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Embeds;

use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Embeds\Services\EmbedValidator;

use function Eris\Generator\choose;
use function Eris\Generator\elements;
use function Eris\Generator\seq;
use function Eris\Generator\string;

/**
 * Property-based tests for EmbedValidator.
 *
 * **Property 17: Validacao de Formato de External ID de Embed**
 * **Validates: Requirements 7.2**
 *
 * Invariants verified:
 *   - For any string of exactly 11 chars from [a-zA-Z0-9_-], isValidYouTubeId() returns true.
 *   - For any string NOT matching that pattern, isValidYouTubeId() returns false.
 *   - For any non-empty numeric string, isValidVimeoId() returns true.
 *   - For any string containing a non-digit character, isValidVimeoId() returns false.
 */
final class EmbedValidatorPropertyTest extends TestCase
{
    use TestTrait;

    private EmbedValidator $validator;

    /** Characters valid in a YouTube ID. */
    private const YT_CHARS = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-';

    /** Decimal digit characters. */
    private const DIGITS = '0123456789';

    /** Characters that are NOT valid in a YouTube ID (a representative sample). */
    private const INVALID_YT_CHARS = ' !@#$%^&*()+=[]{}|;:\'",.<>?/\\~`';

    protected function setUp(): void
    {
        $this->validator = new EmbedValidator();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build a random string of exactly $length characters drawn from $charset.
     */
    private function randomStringFromCharset(string $charset, int $length): string
    {
        $chars  = str_split($charset);
        $result = '';
        $max    = count($chars) - 1;

        for ($i = 0; $i < $length; $i++) {
            $result .= $chars[random_int(0, $max)];
        }

        return $result;
    }

    // -------------------------------------------------------------------------
    // YouTube — valid IDs (exactly 11 chars from [a-zA-Z0-9_-])
    // -------------------------------------------------------------------------

    /**
     * **Property 17: Validacao de Formato de External ID de Embed**
     * **Validates: Requirements 7.2**
     *
     * Any string of exactly 11 characters from [a-zA-Z0-9_-] must be accepted
     * as a valid YouTube ID.
     */
    public function testValidYouTubeIdAcceptsAnyElevenCharAlphanumericString(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                // We use choose() to pick a seed; the actual string is built deterministically.
                choose(0, PHP_INT_MAX),
            )
            ->then(function (int $seed): void {
                // Build a valid 11-char YouTube ID from the allowed charset.
                $id = $this->randomStringFromCharset(self::YT_CHARS, 11);

                $this->assertTrue(
                    $this->validator->isValidYouTubeId($id),
                    "Expected isValidYouTubeId to return true for valid 11-char ID: '{$id}'",
                );
            });
    }

    // -------------------------------------------------------------------------
    // YouTube — invalid IDs (too short: 1–10 chars)
    // -------------------------------------------------------------------------

    /**
     * **Property 17: Validacao de Formato de External ID de Embed**
     * **Validates: Requirements 7.2**
     *
     * Any string shorter than 11 characters must be rejected as a YouTube ID,
     * even when it only contains valid characters.
     */
    public function testInvalidYouTubeIdRejectsTooShortStrings(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                choose(1, 10),  // length in [1, 10]
            )
            ->then(function (int $length): void {
                $id = $this->randomStringFromCharset(self::YT_CHARS, $length);

                $this->assertFalse(
                    $this->validator->isValidYouTubeId($id),
                    "Expected isValidYouTubeId to return false for short ID (len={$length}): '{$id}'",
                );
            });
    }

    // -------------------------------------------------------------------------
    // YouTube — invalid IDs (too long: 12+ chars)
    // -------------------------------------------------------------------------

    /**
     * **Property 17: Validacao de Formato de External ID de Embed**
     * **Validates: Requirements 7.2**
     *
     * Any string longer than 11 characters must be rejected as a YouTube ID.
     */
    public function testInvalidYouTubeIdRejectsTooLongStrings(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                choose(12, 50),  // length in [12, 50]
            )
            ->then(function (int $length): void {
                $id = $this->randomStringFromCharset(self::YT_CHARS, $length);

                $this->assertFalse(
                    $this->validator->isValidYouTubeId($id),
                    "Expected isValidYouTubeId to return false for long ID (len={$length}): '{$id}'",
                );
            });
    }

    // -------------------------------------------------------------------------
    // YouTube — invalid IDs (special characters in 11-char string)
    // -------------------------------------------------------------------------

    /**
     * **Property 17: Validacao de Formato de External ID de Embed**
     * **Validates: Requirements 7.2**
     *
     * Any 11-character string that contains at least one character outside
     * [a-zA-Z0-9_-] must be rejected as a YouTube ID.
     */
    public function testInvalidYouTubeIdRejectsStringsWithSpecialChars(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                choose(0, 10),  // position of the invalid char (0–10)
            )
            ->then(function (int $invalidPos): void {
                // Build 10 valid chars + 1 invalid char at $invalidPos.
                $validPart   = $this->randomStringFromCharset(self::YT_CHARS, 10);
                $invalidChar = self::INVALID_YT_CHARS[random_int(0, strlen(self::INVALID_YT_CHARS) - 1)];

                // Insert the invalid char at the chosen position.
                $id = substr($validPart, 0, $invalidPos) . $invalidChar . substr($validPart, $invalidPos);

                // The resulting string is exactly 11 chars.
                $this->assertSame(11, strlen($id));

                $this->assertFalse(
                    $this->validator->isValidYouTubeId($id),
                    "Expected isValidYouTubeId to return false for ID with special char at pos {$invalidPos}: '{$id}'",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Vimeo — valid IDs (non-empty numeric strings)
    // -------------------------------------------------------------------------

    /**
     * **Property 17: Validacao de Formato de External ID de Embed**
     * **Validates: Requirements 7.2**
     *
     * Any non-empty string consisting exclusively of decimal digits must be
     * accepted as a valid Vimeo ID.
     */
    public function testValidVimeoIdAcceptsAnyNonEmptyNumericString(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                choose(1, 20),  // length in [1, 20]
            )
            ->then(function (int $length): void {
                $id = $this->randomStringFromCharset(self::DIGITS, $length);

                $this->assertTrue(
                    $this->validator->isValidVimeoId($id),
                    "Expected isValidVimeoId to return true for numeric ID: '{$id}'",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Vimeo — invalid IDs (strings with at least one non-digit)
    // -------------------------------------------------------------------------

    /**
     * **Property 17: Validacao de Formato de External ID de Embed**
     * **Validates: Requirements 7.2**
     *
     * Any string that contains at least one non-digit character must be
     * rejected as a Vimeo ID.
     */
    public function testInvalidVimeoIdRejectsStringsWithNonDigitChars(): void
    {
        $this
            ->limitTo(200)
            ->forAll(
                choose(0, 9),   // number of leading digits (0–9)
                choose(0, 9),   // number of trailing digits (0–9)
            )
            ->then(function (int $leadingDigits, int $trailingDigits): void {
                // Build: [digits][letter][digits] — guaranteed to contain a letter.
                $leading  = $leadingDigits > 0
                    ? $this->randomStringFromCharset(self::DIGITS, $leadingDigits)
                    : '';
                $letter   = chr(random_int(ord('a'), ord('z')));
                $trailing = $trailingDigits > 0
                    ? $this->randomStringFromCharset(self::DIGITS, $trailingDigits)
                    : '';

                $id = $leading . $letter . $trailing;

                $this->assertFalse(
                    $this->validator->isValidVimeoId($id),
                    "Expected isValidVimeoId to return false for non-numeric ID: '{$id}'",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Vimeo — invalid IDs (empty string)
    // -------------------------------------------------------------------------

    /**
     * **Property 17: Validacao de Formato de External ID de Embed**
     * **Validates: Requirements 7.2**
     *
     * An empty string must always be rejected as a Vimeo ID.
     */
    public function testInvalidVimeoIdRejectsEmptyString(): void
    {
        $this->assertFalse(
            $this->validator->isValidVimeoId(''),
            'Expected isValidVimeoId to return false for empty string',
        );
    }
}
