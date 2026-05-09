<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Importer;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Importer\Services\FieldMapper;

/**
 * Property-based tests for FieldMapper.
 *
 * **Validates: Requirements 2.3**
 *
 * Property 5: Preservacao de Campos Editoriais na Sincronizacao
 *   - For any payload, mapSyncableFields() must NOT include 'slug' in the result.
 *   - For any payload with 'song_title', mapToInternal() must map it to 'title_en_us'.
 */
final class FieldMapperPropertyTest extends TestCase
{
    use TestTrait;

    private FieldMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();

        // sanitize_title is a WordPress function; define a stub if not available.
        if (!function_exists('sanitize_title')) {
            // @codeCoverageIgnoreStart
            function sanitize_title(string $title): string
            {
                return strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title) ?? $title);
            }
            // @codeCoverageIgnoreEnd
        }

        $this->mapper = new FieldMapper();
    }

    // -------------------------------------------------------------------------
    // Property 5a — mapSyncableFields() never includes 'slug'
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 2.3**
     *
     * For any associative payload (including one with a 'slug' key),
     * mapSyncableFields() must NOT include 'slug' in the returned array.
     * This guarantees that local editorial slugs are never overwritten on sync.
     */
    public function testMapSyncableFieldsNeverIncludesSlug(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\associative([
                    'song_title' => Generator\elements('Song A', 'Song B', 'My Video', ''),
                    'year'       => Generator\choose(1950, 2030),
                    'slug'       => Generator\elements('some-slug', 'another-slug', 'editorial-slug'),
                    'id'         => Generator\choose(1, 999999),
                ]),
            )
            ->then(function (array $payload): void {
                $result = $this->mapper->mapSyncableFields($payload);

                $this->assertArrayNotHasKey(
                    'slug',
                    $result,
                    "mapSyncableFields() must never include 'slug' in the result to preserve local editorial data.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 5b — mapToInternal() maps 'song_title' to 'title_en_us'
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 2.3**
     *
     * For any payload that contains a non-empty 'song_title',
     * mapToInternal() must include 'title_en_us' in the result with the same value.
     */
    public function testMapToInternalMapsSongTitleToTitleEnUs(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\associative([
                    'song_title' => Generator\elements(
                        'Bohemian Rhapsody',
                        'Smells Like Teen Spirit',
                        'Thriller',
                        'Like a Prayer',
                        'Lose Yourself',
                    ),
                    'id'         => Generator\choose(1, 999999),
                    'year'       => Generator\choose(1950, 2030),
                ]),
            )
            ->then(function (array $payload): void {
                $result = $this->mapper->mapToInternal($payload);

                $this->assertArrayHasKey(
                    'title_en_us',
                    $result,
                    "mapToInternal() must include 'title_en_us' when 'song_title' is present.",
                );

                $this->assertSame(
                    $payload['song_title'],
                    $result['title_en_us'],
                    "mapToInternal() must map 'song_title' to 'title_en_us' with the same value.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 5c — mapSyncableFields() never includes any non-syncable field
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 2.3**
     *
     * For any payload, mapSyncableFields() must not include any of the
     * non-syncable fields: slug, description_pt_br, description_en_us,
     * is_verified, status.
     */
    public function testMapSyncableFieldsNeverIncludesNonSyncableFields(): void
    {
        $nonSyncable = ['slug', 'description_pt_br', 'description_en_us', 'is_verified', 'status'];

        $this
            ->limitTo(100)
            ->forAll(
                Generator\associative([
                    'song_title'       => Generator\elements('Track One', 'Track Two', ''),
                    'year'             => Generator\choose(1950, 2030),
                    'slug'             => Generator\elements('my-slug', 'other-slug'),
                    'description_pt_br'=> Generator\elements('Descricao', ''),
                    'description_en_us'=> Generator\elements('Description', ''),
                    'is_verified'      => Generator\elements(0, 1),
                    'status'           => Generator\elements('draft', 'published', 'pending'),
                    'id'               => Generator\choose(1, 999999),
                ]),
            )
            ->then(function (array $payload) use ($nonSyncable): void {
                $result = $this->mapper->mapSyncableFields($payload);

                foreach ($nonSyncable as $field) {
                    $this->assertArrayNotHasKey(
                        $field,
                        $result,
                        "mapSyncableFields() must never include non-syncable field '{$field}'.",
                    );
                }
            });
    }
}
