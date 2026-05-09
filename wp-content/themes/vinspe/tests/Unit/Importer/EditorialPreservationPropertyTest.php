<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Importer;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Importer\Services\FieldMapper;

/**
 * Property-based tests for FieldMapper — Property 5.
 *
 * **Property 5: Preservacao de Campos Editoriais na Sincronizacao**
 * **Validates: Requirements 2.3**
 *
 * Invariant: For any MusicVideo with local editorial data, after an incremental
 * sync (mapSyncableFields), non-syncable fields (slug, local descriptions,
 * is_verified, status) must remain unchanged — i.e., they must NOT appear in
 * the result of mapSyncableFields().
 */
final class EditorialPreservationPropertyTest extends TestCase
{
    use TestTrait;

    private FieldMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new FieldMapper();
    }

    // =========================================================================
    // Property 5 — non-syncable fields are never included in mapSyncableFields()
    // =========================================================================

    /**
     * **Property 5: Preservacao de Campos Editoriais na Sincronizacao**
     * **Validates: Requirements 2.3**
     *
     * For any payload (including one that explicitly contains non-syncable
     * fields), mapSyncableFields() must NOT include any of:
     *   slug, description_pt_br, description_en_us, is_verified, status.
     *
     * This guarantees that local editorial data is never overwritten during
     * an incremental sync update.
     */
    public function testMapSyncableFieldsNeverIncludesNonSyncableFields(): void
    {
        $nonSyncable = ['slug', 'description_pt_br', 'description_en_us', 'is_verified', 'status'];

        $this
            ->limitTo(100)
            ->forAll(
                Generator\associative([
                    'song_title'        => Generator\elements('Track One', 'Track Two', 'My Video', ''),
                    'year'              => Generator\choose(1950, 2030),
                    'slug'              => Generator\elements('my-slug', 'other-slug', 'editorial-slug'),
                    'description_pt_br' => Generator\elements('Descricao editorial', 'Outro texto', ''),
                    'description_en_us' => Generator\elements('Editorial description', 'Other text', ''),
                    'is_verified'       => Generator\elements(0, 1),
                    'status'            => Generator\elements('draft', 'published', 'pending'),
                    'id'                => Generator\choose(1, 999999),
                ]),
            )
            ->then(function (array $payload) use ($nonSyncable): void {
                $result = $this->mapper->mapSyncableFields($payload);

                foreach ($nonSyncable as $field) {
                    $this->assertArrayNotHasKey(
                        $field,
                        $result,
                        "mapSyncableFields() must never include non-syncable field '{$field}' "
                        . "to preserve local editorial data (Requirement 2.3).",
                    );
                }
            });
    }

    /**
     * **Property 5: Preservacao de Campos Editoriais na Sincronizacao**
     * **Validates: Requirements 2.3**
     *
     * For any payload with a non-empty 'song_title', mapSyncableFields() must
     * include 'title_en_us' and 'title_pt_br' with the same value — these are
     * the syncable title fields that ARE updated during incremental sync.
     */
    public function testMapSyncableFieldsIncludesSyncableTitleFields(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\elements(
                    'Bohemian Rhapsody',
                    'Smells Like Teen Spirit',
                    'Thriller',
                    'Like a Prayer',
                    'Lose Yourself',
                ),
                Generator\choose(1, 999999),
            )
            ->then(function (string $songTitle, int $id): void {
                $payload = [
                    'id'         => $id,
                    'song_title' => $songTitle,
                    'year'       => 2000,
                ];

                $result = $this->mapper->mapSyncableFields($payload);

                $this->assertArrayHasKey(
                    'title_en_us',
                    $result,
                    "mapSyncableFields() must include 'title_en_us' when 'song_title' is present.",
                );
                $this->assertArrayHasKey(
                    'title_pt_br',
                    $result,
                    "mapSyncableFields() must include 'title_pt_br' when 'song_title' is present.",
                );
                $this->assertSame(
                    $songTitle,
                    $result['title_en_us'],
                    "mapSyncableFields() must map 'song_title' to 'title_en_us' with the same value.",
                );
                $this->assertSame(
                    $songTitle,
                    $result['title_pt_br'],
                    "mapSyncableFields() must map 'song_title' to 'title_pt_br' with the same value.",
                );
            });
    }

    /**
     * **Property 5: Preservacao de Campos Editoriais na Sincronizacao**
     * **Validates: Requirements 2.3**
     *
     * For any payload with a 'year' value, mapSyncableFields() must include
     * 'release_year' with the same integer value — this is a syncable field.
     */
    public function testMapSyncableFieldsIncludesReleaseYear(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\choose(1950, 2030),
            )
            ->then(function (int $year): void {
                $payload = [
                    'id'         => 1,
                    'song_title' => 'Test Song',
                    'year'       => $year,
                ];

                $result = $this->mapper->mapSyncableFields($payload);

                $this->assertArrayHasKey(
                    'release_year',
                    $result,
                    "mapSyncableFields() must include 'release_year' when 'year' is present.",
                );
                $this->assertSame(
                    $year,
                    $result['release_year'],
                    "mapSyncableFields() must map 'year' to 'release_year' with the same integer value.",
                );
            });
    }
}
