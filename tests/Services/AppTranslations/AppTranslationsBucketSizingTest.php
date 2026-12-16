<?php

declare(strict_types=1);

namespace DDD\Tests\Translations\Services\AppTranslations;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\AIPromptsService;
use DDD\Domain\Common\Entities\Locales\Locale;
use DDD\Domain\Common\Entities\Texts\Text;
use DDD\Domain\Common\Entities\Texts\Translations\Translations;
use DDD\Domain\Common\Services\AppTranslations\AppTranslationsService;
use DDD\Domain\Common\Services\Translations\TranslationAIModelsService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Translations\Support\RecordingAppTranslationsService;
use PHPUnit\Framework\TestCase;

/**
 * The generate path sizes its buckets by the smaller of the model's share and the setting maxOutputTokensPerCall,
 * and the preview counts the calls the real run makes.
 */
class AppTranslationsBucketSizingTest extends TestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testThePackageDefaultCapsALargeOutputModel(): void
    {
        $translationAIModel = $this->getAppTranslationsAIModel();
        $maxOutputTokensOfModelShare = (int)floor($translationAIModel->settings->maxOutputTokens * AppTranslationsService::SHARE_OF_MODEL_OUTPUT_LIMIT_PER_CALL);
        self::assertGreaterThan(8000, $maxOutputTokensOfModelShare, 'the default model has a large output limit');

        self::assertSame(8000, Config::getSetting(AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL));
        self::assertSame(8000, (new AppTranslationsService())->getMaxOutputTokensPerCall($translationAIModel));
    }

    public function testTheApplicationSettingDecidesWhenBelowTheModelShare(): void
    {
        Config::overrideSettingForTest(AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL, 3000);

        self::assertSame(3000, (new AppTranslationsService())->getMaxOutputTokensPerCall($this->getAppTranslationsAIModel()));
    }

    public function testTheModelShareDecidesWhenBelowTheSetting(): void
    {
        $translationAIModel = clone $this->getAppTranslationsAIModel();
        $translationAIModel->settings = clone $translationAIModel->settings;
        $translationAIModel->settings->maxOutputTokens = 10000;

        self::assertSame(4000, (new AppTranslationsService())->getMaxOutputTokensPerCall($translationAIModel));
    }

    public function testWithoutSettingOnlyTheModelShareCounts(): void
    {
        Config::overrideSettingForTest(AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL, 0);
        $translationAIModel = $this->getAppTranslationsAIModel();

        self::assertSame(
            (int)floor($translationAIModel->settings->maxOutputTokens * AppTranslationsService::SHARE_OF_MODEL_OUTPUT_LIMIT_PER_CALL),
            (new AppTranslationsService())->getMaxOutputTokensPerCall($translationAIModel)
        );
    }

    public function testThePreviewCountsTheCallsTheRunMakesAndNoBucketExceedsTheLimit(): void
    {
        Config::overrideSettingForTest(AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL, 300);
        $untranslatedKeyTextsById = [];
        for ($keyId = 1; $keyId <= 450; $keyId++) {
            $untranslatedKeyTextsById[$keyId] = "Your booking number {$keyId} is confirmed for tomorrow";
        }

        $previewService = new RecordingAppTranslationsService();
        $previewService->untranslatedKeyTextsById = $untranslatedKeyTextsById;
        $previewResult = $previewService->generateAppTranslationsForLocale($this->createGermanLocale(), previewOnly: true);

        $runService = new RecordingAppTranslationsService();
        $runService->untranslatedKeyTextsById = $untranslatedKeyTextsById;
        $runResult = $runService->generateAppTranslationsForLocale($this->createGermanLocale());

        self::assertSame([], $previewService->dispatchedBucketSizes, 'a preview queues nothing');
        self::assertGreaterThan(1, $runResult->apiCalls);
        self::assertSame(count($runService->dispatchedBucketSizes), $runResult->apiCalls);
        self::assertSame($runResult->apiCalls, $previewResult->apiCalls);
        self::assertSame(450, array_sum($runService->dispatchedBucketSizes), 'every key is in exactly one bucket');
        self::assertSame(450, $previewResult->translatedKeysCount);
        self::assertGreaterThan(0, $runResult->requiredInputTokens);
        self::assertSame($runResult->requiredInputTokens, $previewResult->requiredInputTokens);
        self::assertSame($runResult->requiredOuputTokens, $previewResult->requiredOuputTokens);

        // the buckets hold the keys in id order: each bucket's estimated output stays within the limit
        $estimatedOutputTokensOfKeys = [];
        foreach ($untranslatedKeyTextsById as $keyId => $keyText) {
            $estimatedOutputTokensOfKeys[] = AIPromptsService::getTokenCountForStringToTranslate(json_encode([$keyId, $keyText]), 'de');
        }
        $keyOffset = 0;
        foreach ($runService->dispatchedBucketSizes as $bucketSize) {
            self::assertLessThanOrEqual(300, array_sum(array_slice($estimatedOutputTokensOfKeys, $keyOffset, $bucketSize)));
            $keyOffset += $bucketSize;
        }
    }

    public function testALowerSettingMakesMoreCalls(): void
    {
        $untranslatedKeyTextsById = [];
        for ($keyId = 1; $keyId <= 300; $keyId++) {
            $untranslatedKeyTextsById[$keyId] = "Settings page {$keyId}";
        }
        $apiCallsBySetting = [];
        foreach ([2000, 200] as $maxOutputTokensPerCall) {
            Config::overrideSettingForTest(AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL, $maxOutputTokensPerCall);
            $previewService = new RecordingAppTranslationsService();
            $previewService->untranslatedKeyTextsById = $untranslatedKeyTextsById;
            $apiCallsBySetting[$maxOutputTokensPerCall] = $previewService
                ->generateAppTranslationsForLocale($this->createGermanLocale(), writingStyle: Text::WRITING_STYLE_FORMAL, previewOnly: true)
                ->apiCalls;
        }

        self::assertGreaterThan($apiCallsBySetting[2000], $apiCallsBySetting[200]);
    }

    public function testAKeyAboveTheLimitGetsACallOfItsOwnAndNoCallIsEmpty(): void
    {
        Config::overrideSettingForTest(AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL, 5);
        $runService = new RecordingAppTranslationsService();
        $runService->untranslatedKeyTextsById = [1 => str_repeat('long text ', 20), 2 => str_repeat('other text ', 20)];

        $runResult = $runService->generateAppTranslationsForLocale($this->createGermanLocale());

        self::assertSame([1, 1], $runService->dispatchedBucketSizes);
        self::assertSame(2, $runResult->apiCalls);
    }

    protected function getAppTranslationsAIModel(): AIModel
    {
        return (new TranslationAIModelsService())->getAIModelForPurpose(Translations::TRANSLATION_PURPOSE_APP_TRANSLATIONS);
    }

    protected function createGermanLocale(): Locale
    {
        $locale = new Locale();
        $locale->languageId = 2;
        $locale->languageCode = 'de';
        $locale->countryShortCode = 'DE';
        $locale->isDefaultLocaleForLanguage = true;
        return $locale;
    }
}
