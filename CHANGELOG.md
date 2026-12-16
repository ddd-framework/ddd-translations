# Changelog

Notes on what applications must do after an upgrade. Every release is described in its commit message and tag.

## 1.3.4 (2026-12-16)

- **fix(app-translations): data loss in batch writes of app translation values.** `AppTranslationValue::uniqueKey()`
  keyed a value without an id by key, language and country only, although the writing style is part of its identity
  (the unique index). An `AppTranslationValues` set given the FORMAL and the INFORMAL value of one key and language
  kept only the first; `batchUpdate()` never wrote the other, and nothing reported it (symptom: a host import that
  planned about 20,000 values of one language and style stored 25; a style far below the key count). A new value is
  now keyed by key, language, country (none = 0) and writing style (`AppTranslationValue::uniqueKeyForIdentity()`,
  built from the declaring class); a stored value stays keyed by its id. `AppTranslationValues::add()` counts and logs
  (warning) a value it leaves out because another value of the same identity is in the set
  (`getCountOfDroppedDuplicateValues()`). The module's own writes (one `update()` per value) were not affected.
  **Host step:** a host that wrote values through a set (`batchUpdate()`) counts its values per language and writing
  style against the keys and re-imports (or regenerates) what is missing; the skill shows the query. A host that looked
  up a new value with a hand-built key `<class>_<keyId>_<languageId>_<countryId>` uses `uniqueKeyForIdentity()`.

## 1.3.3 (2026-12-16)

- **fix(app-translations):** the placeholder check of the UI texts (`AppTranslationsMaintenanceService::findPlaceholderProblem()`,
  the `setAppTranslationValue` tool) reads texts as ICU messages (new value object `AppTranslationPlaceholders`). The
  words inside plural, select and selectordinal branches were taken for placeholders: `{count, plural, one {colonne}
  other {colonnes}}` was refused as leaving out `{column}, {columns}`. Now only `%name%`, the arguments (`{count}`),
  `#` in plural branches and the arguments nested in branches count; a dropped `%venue%` or a renamed `%zone%` is
  still refused. A translation that is no valid ICU message (unbalanced braces, a branch without `{…}`) is refused
  with the reason when its reference text is valid; a reference text that is no ICU message keeps the former
  `%name%` / `{name}` reading. `extractPlaceholders()` follows the same reading (signature unchanged). The generation
  prompts (app texts formal / informal, entity texts) and the agent skill `Translations.AppTexts` now say how to
  translate ICU messages (keep argument, keyword, selectors and `#`; translate the branch texts). No host step; a host
  that overrode `findPlaceholderProblem()` only for ICU plurals can drop its override.

## 1.3.2 (2026-12-16)

- **fix(app-translations):** the generate path (`AppTranslationsService::generateAppTranslationsForLocale()`) caps a
  bucket at `Common.Translations.AppTexts.maxOutputTokensPerCall` output tokens (new setting, package default 8000,
  `Config::getSetting()`): the bucket is the smaller of 40 % of the model's output limit and the setting
  (`getMaxOutputTokensPerCall()`). With a large-output model a bucket held thousands of keys, and the calls ran past
  the proxy's timeout with no answer. The preview (`previewOnly: true`) counts calls and tokens by the same rule. A
  bucket is now closed before a key would take it over the limit (it could exceed it by one key, and its token count
  went to the wrong bucket); a key above the limit gets a call of its own, never an empty call. More, smaller calls
  per locale; the costs change only by the prompt sent per call. No host step; an application that wants larger or
  smaller calls sets the key in its `config/app/Common/Translations/AppTexts.php` (0: only the model's share).
  Override points: `createAppTranslationsAIPrompt()`, `dispatchAppTranslationsTextsBucket()` (protected).

## 1.3.1

- **fix(cache):** the cache keys of `AppTranslatableService` (`appTranslationValue_*`, `appTranslationKey_*`,
  `languageId_*`, `countryId_*`) carry the active database scope (`buildScopedCacheKey()`, `scope_<16 hex>_` from
  `EntityManagerFactory::getActiveScopeCacheKeyPrefix()`): a process that switches tenant databases never serves one
  tenant's translation or id lookup to another. Without an active scope every key is byte-identical to before.
  Requires `mgamadeus/ddd` ^4.1.0 (3.x and 4.0 no longer accepted: an application on them keeps resolving 1.3.0, which
  has no database scopes to separate). No host step.

## 1.3.0

- **Core 4.0 accepted:** the package runs on `mgamadeus/ddd` 3.42 or 4.x, `mgamadeus/ddd-ai` 3.3 or 4.x and
  `mgamadeus/ddd-argus` 1.7 or 2.x (development: `mgamadeus/ddd-agents` 0.3 or 1.x). It reads no env variable and no
  setting from env; nothing changes for an application. The docs name the Argus API URL as an env variable of
  `mgamadeus/ddd-argus`.
