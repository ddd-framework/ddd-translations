<?php

declare(strict_types=1);

namespace DDD\Domain\Common\Entities\AppTranslations;

use DDD\Domain\Common\Repo\DB\AppTranslations\DBAppTranslationValues;
use DDD\Domain\Common\Services\AppTranslations\AppTranslationValuesService;
use DDD\Domain\Base\Entities\BaseObject;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Infrastructure\Services\DDDService;

/**
 * @property AppTranslationValue[] $elements;
 * @method AppTranslationValue|null first()
 * @method AppTranslationValue|null getByUniqueKey(string $uniqueKey)
 * @method AppTranslationValue[] getElements()
 * @method static AppTranslationValuesService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAppTranslationValues::class)]
class AppTranslationValues extends EntitySet
{
    use QueryOptionsTrait;

    public const string SERVICE_NAME = AppTranslationValuesService::class;

    /** @var int Values add() left out because another value of the same identity was in the set already */
    protected int $countOfDroppedDuplicateValues = 0;

    /**
     * Adds values like every set: an element whose unique key is in the set already is left out. Leaving out ANOTHER
     * object of the same identity (key, language, country, writing style; or the same id) is never silent: it is
     * counted (getCountOfDroppedDuplicateValues()) and logged as a warning, because its text would not be written by
     * a following batchUpdate().
     *
     * @param BaseObject|null ...$elements
     * @return void
     */
    public function add(?BaseObject &...$elements): void
    {
        // one element at a time: two values of one identity in the same call are caught too
        foreach ($elements as &$element) {
            if ($element instanceof AppTranslationValue) {
                $uniqueKeyOfElement = $element->uniqueKey();
                $valueInSet = $this->getByUniqueKey($uniqueKeyOfElement);
                if ($valueInSet !== null && $valueInSet !== $element) {
                    $this->countOfDroppedDuplicateValues++;
                    DDDService::instance()->getLogger()->warning(
                        'AppTranslationValues::add() left out a value: the set holds another value of the same '
                        . 'identity (key, language, country, writing style), so its text is not written by batchUpdate()',
                        [
                            'uniqueKey' => $uniqueKeyOfElement,
                            'textInSet' => $valueInSet->translation ?? null,
                            'textLeftOut' => $element->translation ?? null,
                        ]
                    );
                    continue;
                }
            }
            parent::add($element);
        }
        unset($element);
    }

    /**
     * @return int How many values add() left out because the set held another value of the same identity
     */
    public function getCountOfDroppedDuplicateValues(): int
    {
        return $this->countOfDroppedDuplicateValues;
    }

    /**
     * @return AppTranslationKeys Returns all AppTranslationKeys associated with current AppTranslationValues
     */
    public function getAppTranslationKeys(): AppTranslationKeys
    {
        $appTranslationKeys = new AppTranslationKeys();
        foreach ($this->getElements() as $appTranslationValue) {
            $appTranslationKeys->add($appTranslationValue->appTranslationKey);
        }
        return $appTranslationKeys;
    }
}
