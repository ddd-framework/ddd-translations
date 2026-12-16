# Knowledge check 1.3.2

Version: 1.3.2
Since: v1.3.1

## Changelog entries

- **fix(app-translations):** the generate path (`AppTranslationsService::generateAppTranslationsForLocale()`) caps a bucket at `Common.Translations.AppTexts.maxOutputTokensPerCall` output tokens (new setting, package default 8000, `Config::getSetting()`): the bucket is the smaller of 40 % of the model's output limit and the setting (`getMaxOutputTokensPerCall()`). With a large-output model a bucket held thousands of keys, and the calls ran past the proxy's timeout with no answer. The preview (`previewOnly: true`) counts calls and tokens by the same rule. A bucket is now closed before a key would take it over the limit (it could exceed it by one key, and its token count went to the wrong bucket); a key above the limit gets a call of its own, never an empty call. More, smaller calls per locale; the costs change only by the prompt sent per call. No host step; an application that wants larger or smaller calls sets the key in its `config/app/Common/Translations/AppTexts.php` (0: only the model's share). Override points: `createAppTranslationsAIPrompt()`, `dispatchAppTranslationsTextsBucket()` (protected). — `.claude/skills/ddd-module-translations-specialist/SKILL.md` › "How `generateAppTranslationsForLocale` runs" (bucket size, the setting with an example, resuming) and the models table; description names the bucket size and the triggers "calls time out", "a run stops part-way"; README › App UI translations; the setting's comment in `config/app/Common/Translations/AppTexts.php`; the constants' and methods' docblocks.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL` | src/Domain/Common/Services/AppTranslations/AppTranslationsService.php | .claude/skills/ddd-module-translations-specialist/SKILL.md |
| `AppTranslationsService::SHARE_OF_MODEL_OUTPUT_LIMIT_PER_CALL` | src/Domain/Common/Services/AppTranslations/AppTranslationsService.php | .claude/skills/ddd-module-translations-specialist/SKILL.md |
| `AppTranslationsService::getMaxOutputTokensPerCall()` | src/Domain/Common/Services/AppTranslations/AppTranslationsService.php | .claude/skills/ddd-module-translations-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked over `git diff v1.3.1..HEAD` (`AppTranslationsService`, `config/app/Common/Translations/AppTexts.php`, the new
`tests/Services/AppTranslations/AppTranslationsBucketSizingTest.php` and `tests/Support/RecordingAppTranslationsService.php`,
skill, README, CHANGELOG) against Core's `ddd-standards` › settings and secrets and `ddd-service-specialist`.

- Skills new or updated, their `description` triggers: `ddd-module-translations-specialist` — description now names
  "the bucket size per model call of app translation runs (maxOutputTokensPerCall, preview call count, resuming a failed
  run)" and the trigger "app translation calls time out or a run stops part-way" (929 characters, under 1,024).
- References and READMEs updated: README › App UI translations (rule, default, preview, resume); the config file's
  header names the key, the rule, 0 and the per-key fallback.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the models table
  said the buckets are sized "by the model's output limit" — now "capped by `maxOutputTokensPerCall`". No symbol was
  renamed or removed; no other package documents the bucket size.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Our app translation run times out
  after 300 s with 0 bytes and only a quarter of the keys arrive — what do I change?" → this skill, the setting;
  "If I run the generate path again after a failed run, does it translate everything twice?" → this skill › Resuming.
- Review:
  - Settings standard: the value is a setting read with `Config::getSetting()`, package default in the module's
    `config/app/`, no env variable. An application file at the same path that sets only `areas` keeps the default
    (per-key resolution); `AppTranslationsMaintenanceService` reads only `areas` from the same file.
  - Rule: `min(floor(maxOutputTokens × 0.4), setting)`; a setting of 0, null or a non-number leaves the model's share.
    Preview and run share the loop, so `apiCalls`, input and output estimates are equal (test).
  - The flush now happens before the key that would overflow, and the key's tokens count to its own bucket (before,
    a bucket could exceed the limit by one key and the key's input tokens were billed to the bucket before). No empty
    call: an oversized first key used to dispatch an empty bucket.
  - Resume: values are stored per bucket as the worker handles it; the next run reads keys without a value for the
    language and writing style (`AppTranslationKeysService::findUntranslatedKeysForLanguageId()`, `NOT IN` over stored
    values), so a partial run resumes with the missing keys only. A re-run while messages of the first run still
    wait in the queue queues those keys again (documented: start it after the queue drained).
  - Signatures: `generateAppTranslationsForLocale()` and `translateAppTranslationsTexts()` unchanged; two new
    protected seams, one new public method, two public constants. No `private` / `final`, strict types.
  - **Version:** patch, 1.3.2 — a fix with a new optional setting; more, smaller calls per locale, no host step.
- Gates: `vendor/bin/phpunit` green (49 tests); `ddd-server-messages build --check` green; `ddd-knowledge-check
  release --since v1.3.1` green with `composer.json` and SKILL.md `metadata.version` set to 1.3.2 for the run and
  restored afterwards.
- Second review (an independent session): entries, trigger questions against the skill descriptions, the sweep and
  the settings standard confirmed (`Config::getSetting()` resolves the key on its own, so an application file with
  only `areas` keeps the default; an application value of 0 leaves the model's share). The inline comment where the
  model is fetched still said the model alone sizes the buckets; it now names the cap. Gates re-run: phpunit (49 tests),
  `ddd-server-messages build --check`, `ddd-knowledge-check release` (version 1.3.2 set for the run) green.
