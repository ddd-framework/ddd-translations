<?php

declare(strict_types=1);

namespace DDD\Tests\Translations\Services\AppTranslations;

use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Services\AppTranslations\AppTranslatableService;
use PHPUnit\Framework\TestCase;

/**
 * The cache keys of the DB-backed `__()` (translation values, key, language and country id lookups) carry the active
 * database scope: two tenant databases never share a cached translation or id. Without an active scope every key is
 * byte-identical to before.
 */
class AppTranslatableServiceScopedCacheKeysTest extends TestCase
{
    protected const array UNSCOPED_CACHE_KEYS = [
        'appTranslationValue_12_3_FORMAL_0',
        'appTranslationValue_first_12',
        'appTranslationKey_0cc175b9c0f1b6a831c399e269772661',
        'languageId_de',
        'countryId_AT',
    ];

    protected function tearDown(): void
    {
        EntityManagerFactory::setActiveScope(null);
        parent::tearDown();
    }

    /** @return string[] */
    protected function buildCacheKeys(): array
    {
        $appTranslatableService = new class () extends AppTranslatableService {
            public function buildScopedCacheKeyForTest(string $unscopedCacheKey): string
            {
                return $this->buildScopedCacheKey($unscopedCacheKey);
            }
        };
        return array_map($appTranslatableService->buildScopedCacheKeyForTest(...), static::UNSCOPED_CACHE_KEYS);
    }

    public function testWithoutAScopeTheKeysAreUnchanged(): void
    {
        $this->assertSame(static::UNSCOPED_CACHE_KEYS, $this->buildCacheKeys());
    }

    public function testTwoScopesGiveDistinctKeys(): void
    {
        EntityManagerFactory::setActiveScope('TENANT_A');
        $tenantAKeys = $this->buildCacheKeys();
        EntityManagerFactory::setActiveScope('TENANT_B');
        $tenantBKeys = $this->buildCacheKeys();
        EntityManagerFactory::setActiveScope('TENANT_B', 'g2');
        $tenantBNextGenerationKeys = $this->buildCacheKeys();

        foreach (static::UNSCOPED_CACHE_KEYS as $keyIndex => $unscopedCacheKey) {
            $keysOfAllScopes = [$unscopedCacheKey, $tenantAKeys[$keyIndex], $tenantBKeys[$keyIndex], $tenantBNextGenerationKeys[$keyIndex]];
            $this->assertCount(4, array_unique($keysOfAllScopes), $unscopedCacheKey);
            $this->assertMatchesRegularExpression('/^scope_[0-9a-f]{16}_' . preg_quote($unscopedCacheKey, '/') . '$/', $tenantAKeys[$keyIndex]);
        }
    }
}
