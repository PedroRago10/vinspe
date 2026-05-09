<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer\Models;

/**
 * DTO representing the raw payload returned by the IMVDb API for a single video.
 *
 * Used as a typed transfer object between IMVDbClient and ImportJobService/FieldMapper.
 * Requirement 2.1, 2.2, 2.3
 */
final class IMVDbVideoPayload
{
    public function __construct(
        /** IMVDb numeric identifier. */
        public readonly int     $imvdbId,

        /** Primary video title. */
        public readonly string  $title,

        /** Release year (nullable when unknown). */
        public readonly ?int    $year,

        /** Artist names as returned by the API. */
        public readonly array   $artists,

        /** Director names as returned by the API. */
        public readonly array   $directors,

        /** Thumbnail URLs keyed by size: 'original', 'large', 'banner', 'thumb'. */
        public readonly array   $thumbnails,

        /** Raw API response array for fields not yet mapped. */
        public readonly array   $raw,
    ) {}

    /**
     * Hydrate from a decoded IMVDb API response array.
     *
     * @param array<string, mixed> $data Decoded JSON from the IMVDb API.
     */
    public static function fromApiResponse(array $data): self
    {
        $artists = [];
        foreach ($data['artists'] ?? [] as $artist) {
            $artists[] = $artist['name'] ?? '';
        }

        $directors = [];
        foreach ($data['directors'] ?? [] as $director) {
            $directors[] = $director['name'] ?? '';
        }

        $image = $data['image'] ?? [];
        $thumbnails = [
            'original' => $image['o'] ?? null,
            'large'    => $image['l'] ?? null,
            'banner'   => $image['b'] ?? null,
            'thumb'    => $image['t'] ?? null,
        ];

        return new self(
            imvdbId:    (int) ($data['id'] ?? 0),
            title:      (string) ($data['song_title'] ?? ''),
            year:       isset($data['year']) ? (int) $data['year'] : null,
            artists:    array_filter($artists),
            directors:  array_filter($directors),
            thumbnails: array_filter($thumbnails),
            raw:        $data,
        );
    }
}
