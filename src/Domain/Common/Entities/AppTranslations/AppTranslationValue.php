<?php

declare(strict_types=1);

namespace DDD\Domain\Common\Entities\AppTranslations;

use DDD\Domain\Common\Entities\Languages\Language;
use DDD\Domain\Common\Entities\PoliticalEntities\Countries\Country;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Texts\Text;
use DDD\Domain\Common\Repo\DB\AppTranslations\DBAppTranslationValue;
use DDD\Domain\Common\Services\AppTranslations\AppTranslationValuesService;
use DDD\Domain\Base\Entities\Attributes\RolesRequiredForUpdate;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Domain\Base\Repo\DB\Database\DatabaseVirtualColumn;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * @method static AppTranslationValuesService getService()
 * @method static DBAppTranslationValue getRepoClassInstance(string $repoType = null)
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAppTranslationValue::class)]
#[RolesRequiredForUpdate(Role::ADMIN)]
// writingStyle is part of the identity: a FORMAL and an INFORMAL value of one key, language and country coexist
// (AppTranslatableService falls back from one to the other) — without it a FORMAL save overwrote the INFORMAL value
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['appTranslationKeyId', 'languageId', 'virtualCountryId', 'writingStyle'])]
class AppTranslationValue extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var int|null The id of the associated AppTranslationKey */
    public ?int $appTranslationKeyId;

    /** @var AppTranslationKey|null The associated AppTranslationKey */
    #[LazyLoad(addAsParent: true)]
    public ?AppTranslationKey $appTranslationKey;

    /** @var int|null The language ID of the translation */
    public ?int $languageId = null;

    /** @var Language|null The language of the translation */
    #[LazyLoad(addAsParent: true)]
    public ?Language $language;

    /** @var string The translated content */
    #[Length(max: 2048)]
    public string $translation;

    /** @var int|null Individual Country id for translation */
    #[DatabaseVirtualColumn(as: '(IFNULL(countryId, 0))')]
    public ?int $countryId = null;

    /** @var Country|null Individual Country for translation */
    // RESTRICT (not the derived CASCADE): countryId is the base of a STORED virtual column ((IFNULL(countryId, 0)) for
    // the nullable-safe unique key), and MariaDB forbids CASCADE / SET NULL FK actions on the base of a stored
    // generated column (error 138 on DELETE). Also semantically correct — a Country with existing translation values
    // must not cascade-delete them. (DDD core downgrades this automatically now, but the explicit declaration documents
    // the intent and keeps the DDL stable.)
    #[LazyLoad(addAsParent: true)]
    #[DatabaseForeignKey(
        onUpdateAction: DatabaseForeignKey::ACTION_RESTRICT,
        onDeleteAction: DatabaseForeignKey::ACTION_RESTRICT
    )]
    public ?Country $country;

    /** @var string The translation context, one or many for singular and plural differentiation (e.g. for Project, Projects depending on number) */
    #[Choice(choices: [Text::CONTEXT_ONE, Text::CONTEXT_MANY])]
    public string $context = Text::CONTEXT_ONE;

    /** @var string The writing style of the translation */
    #[Choice(choices: [Text::WRITING_STYLE_FORMAL, Text::WRITING_STYLE_INFORMAL])]
    public string $writingStyle = Text::WRITING_STYLE_INFORMAL;

    /**
     * A stored value is keyed by its id. A value without an id is keyed by its identity, the columns of the unique
     * index: key, language, country (none = 0) and writing style. The FORMAL and the INFORMAL value of one key and
     * language are two values; an EntitySet (add(), batchUpdate()) keeps both.
     *
     * @return string
     */
    public function uniqueKey(): string
    {
        if (isset($this->id) && $this->id) {
            return self::uniqueKeyStatic($this->id);
        }
        return self::uniqueKeyForIdentity(
            $this->appTranslationKeyId ?? null,
            $this->languageId ?? null,
            $this->countryId ?? null,
            $this->writingStyle ?? null
        );
    }

    /**
     * The unique key of a value without an id, built from its identity (the columns of the unique index). Built from
     * the declaring class, so a value of an application's subclass has the same key: use it for getByUniqueKey() of
     * values not stored yet.
     *
     * @param int|null $appTranslationKeyId
     * @param int|null $languageId
     * @param int|null $countryId null = no country (stored as 0 in the unique index)
     * @param string|null $writingStyle Text::WRITING_STYLE_*
     * @return string
     */
    public static function uniqueKeyForIdentity(
        ?int $appTranslationKeyId,
        ?int $languageId,
        ?int $countryId,
        ?string $writingStyle
    ): string {
        return self::class
            . '_' . ($appTranslationKeyId ?? '')
            . '_' . ($languageId ?? '')
            . '_' . ($countryId ?? 0)
            . '_' . ($writingStyle ?? '');
    }
}
