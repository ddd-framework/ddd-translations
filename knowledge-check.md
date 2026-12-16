# Knowledge check 1.3.4

Version: 1.3.4
Since: v1.3.3

## Changelog entries

- **fix(app-translations): data loss in batch writes of app translation values.** `AppTranslationValue::uniqueKey()` keyed a value without an id by key, language and country only, although the writing style is part of its identity (the unique index). An `AppTranslationValues` set given the FORMAL and the INFORMAL value of one key and language kept only the first; `batchUpdate()` never wrote the other, and nothing reported it (symptom: a host import that planned about 20,000 values of one language and style stored 25; a style far below the key count). A new value is now keyed by key, language, country (none = 0) and writing style (`AppTranslationValue::uniqueKeyForIdentity()`, built from the declaring class); a stored value stays keyed by its id. `AppTranslationValues::add()` counts and logs (warning) a value it leaves out because another value of the same identity is in the set (`getCountOfDroppedDuplicateValues()`). The module's own writes (one `update()` per value) were not affected. **Host step:** a host that wrote values through a set (`batchUpdate()`) counts its values per language and writing style against the keys and re-imports (or regenerates) what is missing; the skill shows the query. A host that looked up a new value with a hand-built key `<class>_<keyId>_<languageId>_<countryId>` uses `uniqueKeyForIdentity()`. — `.claude/skills/ddd-module-translations-specialist/SKILL.md` › App UI Translations: unique index with `writingStyle`, "Identity in a set (`uniqueKey()`)" (`uniqueKeyForIdentity()`, `uniqueKeyStatic($id)` of the value's own class), "No silent loss in a set" (`add()`, `getCountOfDroppedDuplicateValues()`), "Values lost before 1.3.4 (hosts)" (completeness method, the recovery query, re-import or `generateAppTranslationsForLocale()`); README › database tables (`AppTranslationValues` unique columns, set identity, dropped-value count); the docblocks of `uniqueKey()`, `uniqueKeyForIdentity()`, `add()`, `getCountOfDroppedDuplicateValues()`.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AppTranslationValue::uniqueKeyForIdentity()` | src/Domain/Common/Entities/AppTranslations/AppTranslationValue.php | .claude/skills/ddd-module-translations-specialist/SKILL.md |
| `AppTranslationValues::getCountOfDroppedDuplicateValues()` | src/Domain/Common/Entities/AppTranslations/AppTranslationValues.php | .claude/skills/ddd-module-translations-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked over `git diff v1.3.3..HEAD` (`AppTranslationValue`, `AppTranslationValues`, the new
`tests/Entities/AppTranslations/AppTranslationValuesIdentityTest.php` with its test support, skill, README, CHANGELOG)
against Core's `ObjectSet::add()`, `BaseObject::uniqueKeyStatic()`, `ddd-standards`, `ddd-entity-specialist` and the
raw-SQL rules of `ddd-service-specialist` › `references/raw-sql-on-mariadb-and-postgresql.md`.

- Skills new or updated, their `description` triggers: `ddd-module-translations-specialist` — body sections on the
  identity in a set, the dropped-value count and the host recovery came with the change. Gap fixed in this pass: the
  description named nothing of it; it now names "the identity of a value in a set" and the trigger "FORMAL or
  INFORMAL values are missing after a batch import" (other phrases shortened to stay under 1,024 characters; no hash
  character).
- References and READMEs updated: README › database tables (came with the change). AGENTS.md says nothing about the
  set identity, still true.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the old index
  `(appTranslationKeyId, languageId, virtualCountryId)` and the README's "key + language + virtual country" were
  replaced by the change; no other text in the package gives the old key `<class>_<keyId>_<languageId>_<countryId>`
  (CHANGELOG names it only as what a host replaces). Gaps fixed in this pass: (1) the skill told hosts to look up a
  stored value with `AppTranslationValue::uniqueKeyStatic($id)`; `uniqueKeyStatic()` uses `static::class`, so a
  subclass's stored value is keyed by the subclass — the text now says the value's own class. (2) The recovery query
  was unquoted with a note "quote the camelCase names on PostgreSQL": it is now one text with backticks around every
  identifier and alias (Core's raw-SQL rule; the PostgreSQL connection turns them into double quotes, `app:db:read`
  runs on that connection), says where the table prefix goes (`Base.Database.tablePrefix`), groups by `countryId` too
  (regional values no longer inflate a style's count) and points to `getCompletenessForActiveLocales()` as the
  no-SQL check for active locales. Ran against MariaDB 11.8 (backtick text) and PostgreSQL 18 (the text after Core's
  `BacktickQuoteSqlRewriter::rewrite()`) on throwaway tables: same rows on both.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "After our bulk import of UI texts
  with `batchUpdate()` the FORMAL German texts are almost all missing — what happened and how do I find and refill
  them?" → `ddd-module-translations-specialist` › "Values lost before 1.3.4 (hosts)"; "How do I find a new
  `AppTranslationValue` (not stored yet) in an `AppTranslationValues` set by key, language and writing style?" → the
  same skill › "Identity in a set (`uniqueKey()`)" (`uniqueKeyForIdentity()`).
- Review:
  - Standards (`ddd-standards`): no token, signed link, secret, setting or env variable involved; the warning goes
    through the framework logger (`DDDService::getLogger()`), no own logging channel.
  - `AppTranslationValues::add(?BaseObject &...$elements): void` keeps the by-reference variadic signature of Core's
    `ObjectSet::add()` and hands each element on by reference (`foreach … as &$element`, `unset($element)` after);
    elements that are not `AppTranslationValue` (and null) go to `parent::add()` unchanged. The same object added
    twice is not counted (identity check `!==`).
  - Conventions: `protected` counter, `declare(strict_types=1)`, no array surface; the new static key builder uses
    `self::class` on purpose (a subclass's new values get the same key), documented in the docblock and the skill.
  - Behaviour: stored values (with id) keep their key; only sets of new values change. The module's own write paths
    use one `update()` per value, the sets built in `AppTranslationKey::addAppTranslationValueWithPreferences()` and
    `removeDuplicateAppTranslationValues()` hold stored values — unaffected.
  - **Version:** patch, 1.3.4 — a fix; a host step for data written before it.
- Gates: `vendor/bin/phpunit` green (78 tests, 244 assertions); `ddd-knowledge-check release` green (2 new symbols
  named, 72 symbols checked, 0 findings; a first run flagged a made-up example class name in the skill, reworded) and
  `ddd-server-messages build --check` green (1 message, 0 problems), with `composer.json` and SKILL.md
  `metadata.version` set to 1.3.4 for the run and restored afterwards.
