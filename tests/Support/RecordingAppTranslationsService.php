<?php

declare(strict_types=1);

namespace DDD\Tests\Translations\Support;

use DDD\Domain\AI\Entities\Prompts\AIPrompt;
use DDD\Domain\Common\Entities\AppTranslations\AppTranslationKey;
use DDD\Domain\Common\Entities\AppTranslations\AppTranslationKeys;
use DDD\Domain\Common\Entities\Locales\Locale;
use DDD\Domain\Common\Entities\Texts\Texts;
use DDD\Domain\Common\Services\AppTranslations\AppTranslationsService;

/**
 * AppTranslationsService over keys held in memory: the untranslated keys are a list (paged by id like the table), the
 * prompt is fixed and every bucket the run would queue is recorded instead.
 */
class RecordingAppTranslationsService extends AppTranslationsService
{
    /** @var string[] Key text by key id: the keys without a translation */
    public array $untranslatedKeyTextsById = [];

    /** @var int[] The number of texts of each dispatched bucket, in order */
    public array $dispatchedBucketSizes = [];

    public function findUntranslatedKeysForLanguage(
        int $languageId,
        ?int $limit = 50,
        ?int $minAppTranslationId = null,
        bool $randomOrder = false,
        bool $ignoreKeysThatShouldNotBeTranslatedAutomatically = true,
        bool $translateReTranslateSetKeys = false,
        ?string $writingStyle = null,
    ): AppTranslationKeys {
        $appTranslationKeys = new AppTranslationKeys();
        ksort($this->untranslatedKeyTextsById);
        foreach ($this->untranslatedKeyTextsById as $keyId => $keyText) {
            if ($minAppTranslationId !== null && $keyId < $minAppTranslationId) {
                continue;
            }
            if ($limit !== null && $appTranslationKeys->count() >= $limit) {
                break;
            }
            $appTranslationKey = new AppTranslationKey();
            $appTranslationKey->id = $keyId;
            $appTranslationKey->key = $keyText;
            $appTranslationKeys->add($appTranslationKey);
        }
        return $appTranslationKeys;
    }

    protected function createAppTranslationsAIPrompt(Locale $locale, string $writingStyle): AIPrompt
    {
        $aiPrompt = new AIPrompt();
        $aiPrompt->name = 'test';
        $aiPrompt->promptText = 'Translate the rows into {%default_locale%}.';
        $aiPrompt->setParameter('default_locale', $locale->languageCode . '-' . $locale->countryShortCode);
        return $aiPrompt;
    }

    protected function dispatchAppTranslationsTextsBucket(Texts $texts): void
    {
        $this->dispatchedBucketSizes[] = $texts->count();
    }
}
