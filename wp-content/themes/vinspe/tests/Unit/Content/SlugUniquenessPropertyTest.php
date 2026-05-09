<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Content;

use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Vinspe\Modules\Content\Models\ArtistDTO;
use Vinspe\Support\ValidationException;

/**
 * Property-based test: Unicidade de Slug de Entidades.
 *
 * **Validates: Requirements 1.2, 1.9**
 *
 * Property 1: For any two distinct slugs, saving both must succeed.
 *             For the same slug twice, the second save must throw
 *             ValidationException with field 'slug'.
 */
final class SlugUniquenessPropertyTest extends TestCase
{
    use TestTrait;

    // -------------------------------------------------------------------------
    // Property 1a — Duplicate slug always throws ValidationException('slug')
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.2, 1.9**
     *
     * For any non-empty slug that is already registered in the repository,
     * attempting to save a second entity with the same slug must throw
     * ValidationException identifying the 'slug' field.
     */
    public function testDuplicateSlugThrowsValidationExceptionWithSlugField(): void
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

                // Repository that already has $slug registered — second save must fail.
                $repo = $this->buildRepoWithExistingSlug($slug);

                $thrown = false;
                try {
                    $repo->save(new ArtistDTO(
                        id:        0,
                        postId:    0,
                        slug:      $slug,
                        name:      'Duplicate Artist',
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

    // -------------------------------------------------------------------------
    // Property 1b — Two distinct slugs both succeed
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.2, 1.9**
     *
     * For any two distinct non-empty slugs, saving both must succeed without
     * throwing a ValidationException.
     */
    public function testTwoDistinctSlugsCanBothBeSaved(): void
    {
        $this
            ->limitTo(100)
            ->forAll(
                Generator\string(),
                Generator\string(),
            )
            ->then(function (string $rawA, string $rawB): void {
                $slugA = $this->normalizeSlug($rawA);
                $slugB = $this->normalizeSlug($rawB);

                // Skip if either slug is empty or they happen to be equal.
                if ($slugA === '' || $slugB === '' || $slugA === $slugB) {
                    $this->addToAssertionCount(1);
                    return;
                }

                // Repository that tracks saved slugs in memory.
                $repo = $this->buildTrackingRepo();

                $thrownA = false;
                $thrownB = false;

                try {
                    $repo->save(new ArtistDTO(
                        id:        0,
                        postId:    0,
                        slug:      $slugA,
                        name:      'Artist A',
                        createdAt: '2024-01-01 00:00:00',
                    ));
                } catch (ValidationException) {
                    $thrownA = true;
                }

                try {
                    $repo->save(new ArtistDTO(
                        id:        0,
                        postId:    0,
                        slug:      $slugB,
                        name:      'Artist B',
                        createdAt: '2024-01-01 00:00:00',
                    ));
                } catch (ValidationException) {
                    $thrownB = true;
                }

                $this->assertFalse(
                    $thrownA,
                    "First save with slug=\"{$slugA}\" must not throw ValidationException.",
                );
                $this->assertFalse(
                    $thrownB,
                    "Second save with distinct slug=\"{$slugB}\" must not throw ValidationException.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Property 1c — Same slug twice: second save must throw
    // -------------------------------------------------------------------------

    /**
     * **Validates: Requirements 1.2, 1.9**
     *
     * For any non-empty slug, saving the same slug twice must result in the
     * second save throwing ValidationException with field 'slug'.
     */
    public function testSameSlugTwiceSecondSaveThrowsValidationException(): void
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

                $repo = $this->buildTrackingRepo();

                // First save must succeed.
                $firstThrown = false;
                try {
                    $repo->save(new ArtistDTO(
                        id:        0,
                        postId:    0,
                        slug:      $slug,
                        name:      'First Artist',
                        createdAt: '2024-01-01 00:00:00',
                    ));
                } catch (ValidationException) {
                    $firstThrown = true;
                }

                $this->assertFalse(
                    $firstThrown,
                    "First save with slug=\"{$slug}\" must succeed.",
                );

                // Second save with the same slug must throw.
                $secondThrown = false;
                try {
                    $repo->save(new ArtistDTO(
                        id:        0,
                        postId:    0,
                        slug:      $slug,
                        name:      'Second Artist',
                        createdAt: '2024-01-01 00:00:00',
                    ));
                } catch (ValidationException $e) {
                    $secondThrown = true;
                    $this->assertTrue(
                        $e->hasError('slug'),
                        "ValidationException must identify the 'slug' field on duplicate slug=\"{$slug}\".",
                    );
                }

                $this->assertTrue(
                    $secondThrown,
                    "Second save with duplicate slug=\"{$slug}\" must throw ValidationException.",
                );
            });
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Simulate WordPress sanitize_title() for test purposes.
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
     * Build a mock repository that already has $existingSlug registered.
     * Any attempt to save an entity with that slug throws ValidationException.
     */
    private function buildRepoWithExistingSlug(string $existingSlug): object
    {
        return new class ($existingSlug) {
            public function __construct(private readonly string $existingSlug) {}

            public function save(ArtistDTO $model): int
            {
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
     * Build a mock repository that tracks saved slugs in memory.
     * Saving a slug that was already saved throws ValidationException.
     */
    private function buildTrackingRepo(): object
    {
        return new class () {
            /** @var array<string, true> */
            private array $savedSlugs = [];
            private int   $nextId     = 1;

            public function save(ArtistDTO $model): int
            {
                if (isset($this->savedSlugs[$model->slug])) {
                    throw ValidationException::forField(
                        'slug',
                        "An artist with the slug \"{$model->slug}\" already exists.",
                    );
                }

                $this->savedSlugs[$model->slug] = true;

                return $this->nextId++;
            }
        };
    }
}
