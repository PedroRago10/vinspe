<?php

declare(strict_types=1);

namespace Vinspe\Modules\Embeds\Services;

/**
 * Validates provider-specific external video identifiers.
 *
 * Requirements:
 *   7.2 — Validate external_id format per provider:
 *          YouTube: exactly 11 alphanumeric characters (a-z, A-Z, 0-9, _, -).
 *          Vimeo:   numeric only.
 */
final class EmbedValidator
{
    /**
     * Validate an external_id for the given provider.
     *
     * @param string $provider   'youtube' or 'vimeo' (case-insensitive).
     * @param string $externalId The provider-specific video identifier.
     *
     * @return bool True when the external_id matches the expected format.
     */
    public function validateExternalId(string $provider, string $externalId): bool
    {
        return match (strtolower($provider)) {
            'youtube' => $this->isValidYouTubeId($externalId),
            'vimeo'   => $this->isValidVimeoId($externalId),
            default   => false,
        };
    }

    /**
     * Check whether a string is a valid YouTube video ID.
     *
     * YouTube IDs are exactly 11 characters long and may contain
     * letters (a-z, A-Z), digits (0-9), underscores (_) and hyphens (-).
     *
     * Requirement 7.2 — YouTube: 11 alphanumeric characters.
     *
     * @param string $id Candidate YouTube video ID.
     *
     * @return bool True when the ID matches /^[a-zA-Z0-9_-]{11}$/.
     */
    public function isValidYouTubeId(string $id): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9_-]{11}$/', $id);
    }

    /**
     * Check whether a string is a valid Vimeo video ID.
     *
     * Vimeo IDs consist exclusively of decimal digits and must be
     * at least one character long.
     *
     * Requirement 7.2 — Vimeo: numeric only.
     *
     * @param string $id Candidate Vimeo video ID.
     *
     * @return bool True when the ID matches /^\d+$/.
     */
    public function isValidVimeoId(string $id): bool
    {
        return (bool) preg_match('/^\d+$/', $id);
    }
}
