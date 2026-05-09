<?php

declare(strict_types=1);

namespace Vinspe\Support;

use InvalidArgumentException;

/**
 * Exception thrown when user-supplied input fails validation.
 *
 * Carries a map of field names to error messages so that REST
 * controllers can return structured 422 responses.
 * Requirement 3.9 — Validation errors must identify the failing field.
 */
final class ValidationException extends InvalidArgumentException
{
    /**
     * @param array<string, string> $errors  Map of field name → error message.
     * @param string                $message Optional human-readable summary.
     */
    public function __construct(
        private readonly array $errors,
        string $message = 'Validation failed.',
        int $code = 422,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Create an exception for a single field error.
     */
    public static function forField(string $field, string $message): self
    {
        return new self([$field => $message]);
    }

    /**
     * Return the map of field names to error messages.
     *
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Return true when there is an error for the given field.
     */
    public function hasError(string $field): bool
    {
        return isset($this->errors[$field]);
    }
}
