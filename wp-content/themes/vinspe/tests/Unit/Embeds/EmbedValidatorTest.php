<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Embeds;

use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Embeds\Services\EmbedValidator;

/**
 * Unit tests for EmbedValidator.
 *
 * Covers concrete examples and edge cases for YouTube and Vimeo ID validation.
 *
 * Requirements: 7.2, 13.7
 */
final class EmbedValidatorTest extends TestCase
{
    private EmbedValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new EmbedValidator();
    }

    // =========================================================================
    // isValidYouTubeId — valid IDs
    // =========================================================================

    public function testValidYouTubeIdWithKnownRealId(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('dQw4w9WgXcQ'));
    }

    public function testValidYouTubeIdWithAllLowercaseLetters(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('abcdefghijk'));
    }

    public function testValidYouTubeIdWithAllUppercaseLetters(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('ABCDEFGHIJK'));
    }

    public function testValidYouTubeIdWithMixedAlphanumeric(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('abc12345678'));
    }

    public function testValidYouTubeIdWithUnderscore(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('abc_1234567'));
    }

    public function testValidYouTubeIdWithHyphen(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('abc-1234567'));
    }

    public function testValidYouTubeIdWithAllDigits(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('12345678901'));
    }

    public function testValidYouTubeIdWithUnderscoreAndHyphen(): void
    {
        $this->assertTrue($this->validator->isValidYouTubeId('a_b-c_d-e_f'));
    }

    // =========================================================================
    // isValidYouTubeId — invalid IDs (too short)
    // =========================================================================

    public function testInvalidYouTubeIdWhenEmpty(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId(''));
    }

    public function testInvalidYouTubeIdWhenSingleChar(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('a'));
    }

    public function testInvalidYouTubeIdWhenTenChars(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abcdefghij'));
    }

    // =========================================================================
    // isValidYouTubeId — invalid IDs (too long)
    // =========================================================================

    public function testInvalidYouTubeIdWhenTwelveChars(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abcdefghijkl'));
    }

    public function testInvalidYouTubeIdWhenTwentyChars(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abcdefghijklmnopqrst'));
    }

    // =========================================================================
    // isValidYouTubeId — invalid IDs (special characters)
    // =========================================================================

    public function testInvalidYouTubeIdWithSpace(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abc 1234567'));
    }

    public function testInvalidYouTubeIdWithAtSign(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abc@1234567'));
    }

    public function testInvalidYouTubeIdWithDot(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abc.1234567'));
    }

    public function testInvalidYouTubeIdWithSlash(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abc/1234567'));
    }

    public function testInvalidYouTubeIdWithExclamation(): void
    {
        $this->assertFalse($this->validator->isValidYouTubeId('abc!1234567'));
    }

    // =========================================================================
    // validateExternalId — YouTube dispatch
    // =========================================================================

    public function testValidateExternalIdAcceptsValidYouTubeId(): void
    {
        $this->assertTrue($this->validator->validateExternalId('youtube', 'dQw4w9WgXcQ'));
    }

    public function testValidateExternalIdAcceptsYouTubeProviderCaseInsensitive(): void
    {
        $this->assertTrue($this->validator->validateExternalId('YouTube', 'dQw4w9WgXcQ'));
        $this->assertTrue($this->validator->validateExternalId('YOUTUBE', 'dQw4w9WgXcQ'));
    }

    public function testValidateExternalIdRejectsInvalidYouTubeId(): void
    {
        $this->assertFalse($this->validator->validateExternalId('youtube', 'tooshort'));
    }

    // =========================================================================
    // isValidVimeoId — valid IDs
    // =========================================================================

    public function testValidVimeoIdWithTypicalNumericId(): void
    {
        $this->assertTrue($this->validator->isValidVimeoId('123456789'));
    }

    public function testValidVimeoIdWithSingleDigit(): void
    {
        $this->assertTrue($this->validator->isValidVimeoId('1'));
    }

    public function testValidVimeoIdWithZero(): void
    {
        $this->assertTrue($this->validator->isValidVimeoId('0'));
    }

    public function testValidVimeoIdWithLargeNumber(): void
    {
        $this->assertTrue($this->validator->isValidVimeoId('9999999999'));
    }

    public function testValidVimeoIdWithLeadingZeros(): void
    {
        $this->assertTrue($this->validator->isValidVimeoId('007'));
    }

    // =========================================================================
    // isValidVimeoId — invalid IDs
    // =========================================================================

    public function testInvalidVimeoIdWhenEmpty(): void
    {
        $this->assertFalse($this->validator->isValidVimeoId(''));
    }

    public function testInvalidVimeoIdWithAlphabeticString(): void
    {
        $this->assertFalse($this->validator->isValidVimeoId('abc'));
    }

    public function testInvalidVimeoIdWithDecimalPoint(): void
    {
        $this->assertFalse($this->validator->isValidVimeoId('12.34'));
    }

    public function testInvalidVimeoIdWithNegativeSign(): void
    {
        $this->assertFalse($this->validator->isValidVimeoId('-123'));
    }

    public function testInvalidVimeoIdWithSpace(): void
    {
        $this->assertFalse($this->validator->isValidVimeoId('123 456'));
    }

    public function testInvalidVimeoIdWithMixedAlphanumeric(): void
    {
        $this->assertFalse($this->validator->isValidVimeoId('123abc'));
    }

    // =========================================================================
    // validateExternalId — Vimeo dispatch
    // =========================================================================

    public function testValidateExternalIdAcceptsValidVimeoId(): void
    {
        $this->assertTrue($this->validator->validateExternalId('vimeo', '123456789'));
    }

    public function testValidateExternalIdAcceptsVimeoProviderCaseInsensitive(): void
    {
        $this->assertTrue($this->validator->validateExternalId('Vimeo', '123456789'));
        $this->assertTrue($this->validator->validateExternalId('VIMEO', '123456789'));
    }

    public function testValidateExternalIdRejectsInvalidVimeoId(): void
    {
        $this->assertFalse($this->validator->validateExternalId('vimeo', 'abc'));
    }

    // =========================================================================
    // validateExternalId — unknown provider
    // =========================================================================

    public function testValidateExternalIdReturnsFalseForUnknownProvider(): void
    {
        $this->assertFalse($this->validator->validateExternalId('dailymotion', 'x7tgad0'));
    }

    public function testValidateExternalIdReturnsFalseForEmptyProvider(): void
    {
        $this->assertFalse($this->validator->validateExternalId('', 'dQw4w9WgXcQ'));
    }
}
