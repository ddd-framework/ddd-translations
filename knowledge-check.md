# Knowledge check 1.3.1

Version: 1.3.1
Since: v1.3.0

## Changelog entries

- **fix(cache):** the cache keys of `AppTranslatableService` (`appTranslationValue_*`, `appTranslationKey_*`, `languageId_*`, `countryId_*`) carry the active database scope (`buildScopedCacheKey()`, `scope_<16 hex>_` from `EntityManagerFactory::getActiveScopeCacheKeyPrefix()`): a process that switches tenant databases never serves one tenant's translation or id lookup to another. Without an active scope every key is byte-identical to before. Requires `mgamadeus/ddd` ^4.1.0 (3.x and 4.0 no longer accepted: an application on them keeps resolving 1.3.0, which has no database scopes to separate). No host step. — `.claude/skills/ddd-module-translations-specialist/SKILL.md` › the DB-backed `__()` paragraph (the four key families, `AppTranslatableService::buildScopedCacheKey()`, `scope_<16 hex>_` with a scope, unchanged without); the method's docblock; CHANGELOG.md (dependency floor ^4.1.0 named, 3.x and 4.0 keep 1.3.0).

## New symbols

None: no public symbol is new since v1.3.0.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v1.3.0..HEAD` (`AppTranslatableService`, the new
`tests/Services/AppTranslations/AppTranslatableServiceScopedCacheKeysTest.php`, skill, CHANGELOG, `composer.json`)
against Core 4.1.0's `ddd-service-specialist` › `references/database-scopes.md`.

- **Review:**
  - Byte-identical without a scope, checked against the v1.3.0 code: `appTranslationValue_<key>_<lang>_<style>_<country|0>`,
    `appTranslationValue_first_<key>`, `appTranslationKey_<md5>`, `languageId_<code>`, `countryId_<code>` are passed
    through unchanged when `getActiveScopeCacheKeyPrefix()` is `''`; the test pins all five shapes.
  - With a scope: `scope_` + 16 hex of `sha1(<scope>[@<generation>]|)` + `_` in front; no `@` / `|` in a key.
  - Coverage: all five key families depend on database rows (key, value, language and country ids of the tenant's
    tables) and every `Cache::instance()` read and write of the package goes through `buildScopedCacheKey()`. The
    package's Argus repos (DeepL / OpenRouter translations, embeddings, language detection) are content-keyed answers of
    external APIs; their keys belong to ddd-argus (scoped there from 2.0.1), not to this package.
  - No invalidation path writes these keys elsewhere (entries expire with `CACHE_TTL`), so no unscoped delete misses
    a scoped entry.
  - **Version (patch vs minor):** the floor moves from `^3.42.0 || ^4.0` to `^4.1.0`. Patch, 1.3.1: no public API or
    behaviour changes for an application on 4.x without scopes; an application on Core 3.x or 4.0 is not broken —
    Composer keeps resolving 1.3.0 for it, and the defect fixed here cannot occur there (database scopes exist from
    Core 4.1.0). Under the release rules a breaking change is one an application must act on; raising a dependency
    floor asks nothing of a 4.x application. Consistent with ddd-argus 2.0.1 and ddd-clouddrive 1.0.6, which raise
    the same floor in patches. A 3.x application that needs a later fix gets a maintenance patch from `v1.3.0`.
- **Changes in this pass:** CHANGELOG — the floor entry now says what an application on 3.x / 4.0 gets (1.3.0).
- **Gates:** `vendor/bin/phpunit` green (42 tests); `ddd-knowledge-check release --since v1.3.0` green with
  `composer.json` and SKILL.md `metadata.version` set to 1.3.1 for the run and restored afterwards (the skill field
  lags at 1.2.0; the release bump sets it to 1.3.1).
- Skills new or updated, their `description` triggers: `ddd-module-translations-specialist` updated (cache-key
  paragraph); no new skill.
- References and READMEs updated: none needed — README says server texts are cached up to an hour, still true;
  AGENTS.md "All steps APC-cached (1h TTL)" still true.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or
  removed; the 1.3.0 statement "runs on `mgamadeus/ddd` 3.42 or 4.x" belongs to that release's entry and stays.
- **ddd-standards:** no concern of a standard touched (cache keys; no token, secret or foreign input).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "A worker serves several tenant databases; can `__()` return tenant A's translation for tenant B?" →
    `ddd-module-translations-specialist` (DB-backed `__()` paragraph); the scope itself: `ddd-service-specialist` ›
    database scopes.
  - "Can an app still on mgamadeus/ddd 3.x install ddd-common-translations 1.3.1?" → CHANGELOG.md of the package
    (no: it keeps 1.3.0).
