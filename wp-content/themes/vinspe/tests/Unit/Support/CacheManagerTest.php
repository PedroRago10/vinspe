<?php

declare(strict_types=1);

namespace Vinspe\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Vinspe\Support\CacheManager;
use WP_Mock;

final class CacheManagerTest extends TestCase
{
    protected function setUp(): void
    {
        WP_Mock::setUp();
    }

    protected function tearDown(): void
    {
        WP_Mock::tearDown();
    }

    public function testGetUsesDefaultGroupVersionWhenNoVersionExists(): void
    {
        $cache = new CacheManager();

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->with('__group_version__mv_listing', 'cache_versions')
            ->andReturn(false);

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->with('v1:page:1', 'mv_listing')
            ->andReturn(['cached']);

        $this->assertSame(['cached'], $cache->get('page:1', 'mv_listing'));
    }

    public function testFlushGroupFallbackIncrementsVersionUsedByFutureWrites(): void
    {
        $cache = new CacheManager();

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->with('__group_version__mv_listing', 'cache_versions')
            ->andReturn(false);

        WP_Mock::userFunction('wp_cache_set')
            ->once()
            ->with('__group_version__mv_listing', 2, 'cache_versions', 0)
            ->andReturn(true);

        $cache->flushGroup('mv_listing');

        WP_Mock::userFunction('wp_cache_get')
            ->once()
            ->with('__group_version__mv_listing', 'cache_versions')
            ->andReturn(2);

        WP_Mock::userFunction('wp_cache_set')
            ->once()
            ->with('v2:page:1', ['fresh'], 'mv_listing', 60)
            ->andReturn(true);

        $this->assertTrue($cache->set('page:1', ['fresh'], 'mv_listing', 60));
    }
}
