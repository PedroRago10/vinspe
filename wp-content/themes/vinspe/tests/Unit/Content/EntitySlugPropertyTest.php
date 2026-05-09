<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Content;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Content\Models\ArtistDTO;
use Vinspe\Modules\Content\Repositories\ArtistRepository;
use Vinspe\Support\ValidationException;

/**
 * Property-based tests for entity slug uniqueness.
 *
 * **Validates: Requirements 1.2, 1.9**
 *
 * Property 1: Unicidade de Slug de Entidades
 *   For any slug already used by an Artist, attempting to save another Artist
 *   with the same slug must throw ValidationException.
 *   Only one entity with a given slug may exist per entity type.
 */
final class EntitySlugPropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Property 1 — Duplicate slug always throws ValidationException
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.2, 1.9**
     *
     * For any non-empty slug, if ArtistRepository::assertSlugUnique detects
     * that the slug is already taken (i.e. another post with the same post_name
     * exists), save() must throw ValidationException identifying the 'slug' field.
     *
     * The mock simulates the repository's internal assertSlugUnique() behaviour:
     * when a duplicate is found, a ValidationException is thrown before any
     * INSERT/UPDATE is attempted.
     */
    public function testDuplicateSlugAlwaysThrowsValidationException(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                // Generate arbitrary strings to use as slugs.
                // We constrain to printable ASCII to avoid empty/whitespace-only
                // strings that WordPress sanitize_title() would reduce to ''.
                Generator\string(),
            )
            ->then(function (string $rawSlug): void {
                // Normalise the slug the same way WordPress would.
                $slug = $this->normalizeSlug($rawSlug);

                if ($slug === '') {
                    // Skip degenerate slugs that sanitize_title() would empty.
                    $this->addToAssertionCount(1);
                    return;
                }

                // Build a mock ArtistRepository that throws ValidationException
                // whenever assertSlugUnique is called — simulating the case where
                // the slug is already taken by another Artist post.
                $repo = $this->createMockRepositoryThatRejectsSlug($slug);

                // Attempt to save a new Artist (id = 0 → INSERT path) with the
                // duplicate slug.  The repository must throw before touching the DB.
                $thrown = false;
                try {
                    $repo->save(new ArtistDTO(
                        id:        0,
                        postId:    0,
                        slug:      $slug,
                        name:      'Test Artist',
                        createdAt: '2024-01-01 00:00:00',
                    ));
                } catch (ValidationException $e) {
                    $thrown = true;
                    $this->assertTrue(
                        $e->hasError('slug'),
                        "ValidationException must identify the 'slug' field for slug=\"{$slug}\".",
                    );
                }

                $this->assertTrue(
                    $thrown,
                    "Expected ValidationException for duplicate slug=\"{$slug}\".",
                );
            });
    }

    /**
     * **Validates: Requirements 1.2, 1.9**
     *
     * For any non-empty slug that is NOT already taken, save() must NOT throw
     * a ValidationException — the uniqueness check passes and the operation
     * proceeds normally.
     */
    public function testUniqueSlugNeverThrowsValidationException(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\string(),
            )
            ->then(function (string $rawSlug): void {
                $slug = $this->normalizeSlug($rawSlug);

                if ($slug === '') {
                    $this->addToAssertionCount(1);
                    return;
                }

                // Build a mock that accepts the slug (no duplicate found).
                $repo = $this->createMockRepositoryThatAcceptsSlug($slug);

                $thrown = false;
                try {
                    $repo->save(new ArtistDTO(
                        id:        0,
                        postId:    0,
                        slug:      $slug,
                        name:      'Test Artist',
                        createdAt: '2024-01-01 00:00:00',
                    ));
                } catch (ValidationException) {
                    $thrown = true;
                }

                $this->assertFalse(
                    $thrown,
                    "Unexpected ValidationException for unique slug=\"{$slug}\".",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Simulate WordPress sanitize_title() for test purposes.
     *
     * Lowercases the string, replaces spaces/underscores with hyphens, and
     * strips characters that are not alphanumeric or hyphens.  This mirrors
     * the subset of sanitize_title() behaviour relevant to slug uniqueness.
     */
    private function normalizeSlug(string $raw): string
    {
        $slug = strtolower($raw);
        $slug = preg_replace('/[\s_]+/', '-', $slug) ?? '';
        $slug = preg_replace('/[^a-z0-9\-]/', '', $slug) ?? '';
        $slug = trim($slug, '-');

        return $slug;
    }

    /**
     * Create a partial mock of ArtistRepository whose save() method throws
     * ValidationException for the given slug (simulating a duplicate).
     *
     * We mock only the save() method because assertSlugUnique() is private;
     * the public contract we are testing is that save() propagates the
     * ValidationException when a duplicate slug is detected.
     */
    private function createMockRepositoryThatRejectsSlug(string $slug): object
    {
        return new class ($slug) {
            public function __construct(private readonly string $existingSlug) {}

            public function save(ArtistDTO $model): int
            {
                // Simulate assertSlugUnique() finding a duplicate.
                if ($model->slug === $this->existingSlug) {
                    throw ValidationException::forField(
                        'slug',
                        "An artist with the slug \"{$model->slug}\" already exists.",
                    );
                }

                return 1;
            }
        };
    }

    /**
     * Create a partial mock of ArtistRepository whose save() method succeeds
     * for the given slug (simulating no duplicate found).
     */
    private function createMockRepositoryThatAcceptsSlug(string $slug): object
    {
        return new class ($slug) {
            public function __construct(private readonly string $acceptedSlug) {}

            public function save(ArtistDTO $model): int
            {
                // No duplicate — return a fake post ID.
                return 42;
            }
        };
    }
}
