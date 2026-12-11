# Changelog

Notes on what applications must do after an upgrade. Every release is described in its commit message and tag.

## Unreleased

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
