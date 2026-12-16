<?php

declare(strict_types=1);

namespace DDD\Tests\Translations\Entities\AppTranslations;

use DDD\DDDBundle;
use DDD\Domain\Common\Entities\AppTranslations\AppTranslationValue;
use DDD\Domain\Common\Entities\AppTranslations\AppTranslationValues;
use DDD\Domain\Common\Entities\Texts\Text;
use DDD\Domain\Common\Repo\DB\AppTranslations\DBAppTranslationValue;
use DDD\Domain\Common\Repo\DB\AppTranslations\DBAppTranslationValueModel;
use DDD\Tests\Translations\Support\RecordingLogger;
use DDD\Tests\Translations\Support\TestContainer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The identity of an app translation value: key, language, country and writing style (the unique index). The FORMAL
 * and the INFORMAL value of one key and language are two values; a set keeps both, and both reach the batch write.
 */
class AppTranslationValuesIdentityTest extends TestCase
{
    protected RecordingLogger $recordingLogger;

    protected function setUp(): void
    {
        $this->recordingLogger = new RecordingLogger();
        $this->getTestContainer()->setTestInstance('logger', $this->recordingLogger);
    }

    protected function tearDown(): void
    {
        $this->getTestContainer()->removeTestInstance('logger');
    }

    protected function getTestContainer(): TestContainer
    {
        /** @var TestContainer $testContainer */
        $testContainer = (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
        return $testContainer;
    }

    protected function createValue(string $writingStyle, string $text, ?int $countryId = null, ?int $id = null): AppTranslationValue
    {
        $appTranslationValue = new AppTranslationValue();
        if ($id !== null) {
            $appTranslationValue->id = $id;
        }
        $appTranslationValue->appTranslationKeyId = 7;
        $appTranslationValue->languageId = 2;
        $appTranslationValue->countryId = $countryId;
        $appTranslationValue->writingStyle = $writingStyle;
        $appTranslationValue->translation = $text;
        return $appTranslationValue;
    }

    public function testTheFormalAndTheInformalValueOfOneKeyAndLanguageBothStayInTheSet(): void
    {
        $formalValue = $this->createValue(Text::WRITING_STYLE_FORMAL, 'Ihr Preis ist unterwegs');
        $informalValue = $this->createValue(Text::WRITING_STYLE_INFORMAL, 'Dein Preis ist unterwegs');

        $appTranslationValues = new AppTranslationValues();
        $appTranslationValues->add($formalValue, $informalValue);

        $this->assertCount(2, $appTranslationValues->getElements());
        $this->assertNotSame($formalValue->uniqueKey(), $informalValue->uniqueKey());
        $this->assertSame(0, $appTranslationValues->getCountOfDroppedDuplicateValues());
        $this->assertSame([], $this->recordingLogger->recordedMessages);
    }

    public function testBothValuesAreMappedToTheirOwnRowsOfTheBatchWrite(): void
    {
        $appTranslationValues = new AppTranslationValues();
        $formalValue = $this->createValue(Text::WRITING_STYLE_FORMAL, 'Ihr Preis ist unterwegs');
        $informalValue = $this->createValue(Text::WRITING_STYLE_INFORMAL, 'Dein Preis ist unterwegs');
        $appTranslationValues->add($formalValue, $informalValue);

        // what DatabaseRepoEntitySet::batchUpdate() does per element before its one upsert
        $writtenRowsByWritingStyle = [];
        foreach ($appTranslationValues->getElements() as $appTranslationValue) {
            $dbAppTranslationValue = new DBAppTranslationValue();
            $this->assertTrue($dbAppTranslationValue->mapToRepository($appTranslationValue));
            /** @var DBAppTranslationValueModel $appTranslationValueModel */
            $appTranslationValueModel = $dbAppTranslationValue->getOrmInstance();
            $writtenRowsByWritingStyle[$appTranslationValueModel->writingStyle] = $appTranslationValueModel->translation;
        }

        $this->assertSame(
            [Text::WRITING_STYLE_FORMAL => 'Ihr Preis ist unterwegs', Text::WRITING_STYLE_INFORMAL => 'Dein Preis ist unterwegs'],
            $writtenRowsByWritingStyle
        );
    }

    public function testAValueWithoutCountryAndOneWithCountryZeroShareTheIdentityOfTheUniqueIndex(): void
    {
        $this->assertSame(
            $this->createValue(Text::WRITING_STYLE_FORMAL, 'a')->uniqueKey(),
            AppTranslationValue::uniqueKeyForIdentity(7, 2, 0, Text::WRITING_STYLE_FORMAL)
        );
        $this->assertNotSame(
            $this->createValue(Text::WRITING_STYLE_FORMAL, 'a')->uniqueKey(),
            $this->createValue(Text::WRITING_STYLE_FORMAL, 'a', countryId: 5)->uniqueKey()
        );
    }

    public function testALookupByIdentityFindsTheNewValue(): void
    {
        $appTranslationValues = new AppTranslationValues();
        $formalValue = $this->createValue(Text::WRITING_STYLE_FORMAL, 'Ihr Preis ist unterwegs');
        $informalValue = $this->createValue(Text::WRITING_STYLE_INFORMAL, 'Dein Preis ist unterwegs');
        $appTranslationValues->add($formalValue, $informalValue);

        $this->assertSame(
            $informalValue,
            $appTranslationValues->getByUniqueKey(AppTranslationValue::uniqueKeyForIdentity(7, 2, null, Text::WRITING_STYLE_INFORMAL))
        );
    }

    public function testALookupByIdStillFindsAStoredValue(): void
    {
        $appTranslationValues = new AppTranslationValues();
        $storedFormalValue = $this->createValue(Text::WRITING_STYLE_FORMAL, 'Ihr Preis ist unterwegs', id: 41);
        $storedInformalValue = $this->createValue(Text::WRITING_STYLE_INFORMAL, 'Dein Preis ist unterwegs', id: 42);
        $appTranslationValues->add($storedFormalValue, $storedInformalValue);

        $this->assertSame($storedInformalValue, $appTranslationValues->getByUniqueKey(AppTranslationValue::uniqueKeyStatic(42)));
        $this->assertSame($storedFormalValue, $appTranslationValues->getByUniqueKey(AppTranslationValue::uniqueKeyStatic(41)));
    }

    public function testAnotherValueOfTheSameIdentityIsCountedAndLoggedWhenLeftOut(): void
    {
        $appTranslationValues = new AppTranslationValues();
        $firstValue = $this->createValue(Text::WRITING_STYLE_FORMAL, 'Ihr Preis ist unterwegs');
        $secondValue = $this->createValue(Text::WRITING_STYLE_FORMAL, 'Ihr Gewinn ist unterwegs');
        $appTranslationValues->add($firstValue, $secondValue);
        // adding the same object again is no loss
        $appTranslationValues->add($firstValue);

        $this->assertCount(1, $appTranslationValues->getElements());
        $this->assertSame(1, $appTranslationValues->getCountOfDroppedDuplicateValues());
        $this->assertCount(1, $this->recordingLogger->recordedMessages);
        $this->assertStringStartsWith('warning: AppTranslationValues::add() left out a value', $this->recordingLogger->recordedMessages[0]);
    }
}
