# Knowledge check 1.3.3

Version: 1.3.3
Since: v1.3.2

## Changelog entries

- **fix(app-translations):** the placeholder check of the UI texts (`AppTranslationsMaintenanceService::findPlaceholderProblem()`, the `setAppTranslationValue` tool) reads texts as ICU messages (new value object `AppTranslationPlaceholders`). The words inside plural, select and selectordinal branches were taken for placeholders: `{count, plural, one {colonne} other {colonnes}}` was refused as leaving out `{column}, {columns}`. Now only `%name%`, the arguments (`{count}`), `#` in plural branches and the arguments nested in branches count; a dropped `%venue%` or a renamed `%zone%` is still refused. A translation that is no valid ICU message (unbalanced braces, a branch without `{…}`) is refused with the reason when its reference text is valid; a reference text that is no ICU message keeps the former `%name%` / `{name}` reading. `extractPlaceholders()` follows the same reading (signature unchanged). The generation prompts (app texts formal / informal, entity texts) and the agent skill `Translations.AppTexts` now say how to translate ICU messages (keep argument, keyword, selectors and `#`; translate the branch texts). No host step; a host that overrode `findPlaceholderProblem()` only for ICU plurals can drop its override. — `.claude/skills/ddd-module-translations-specialist/SKILL.md` › UI text maintenance, "Placeholders" (ICU reading, branch words are text, `syntaxProblem` refusal, pattern fallback via `AppTranslationPlaceholders::extractPlaceholdersByPattern()`); description names the ICU placeholder check and the trigger "a translated ICU plural is refused for placeholders"; README › App UI translations › Placeholders (with the `colonne` example); the agent skill `config/app/AI/Skills/Translations/AppTexts.md` (branch words are text, ask the operator on an ICU syntax refusal); the ICU section of the three generation prompts; the `setAppTranslationValue` tool description; the docblocks of `AppTranslationPlaceholders`, `findPlaceholderProblem()`, `extractPlaceholders()`.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AppTranslationPlaceholders` | src/Domain/Common/Entities/AppTranslations/Maintenance/AppTranslationPlaceholders.php | .claude/skills/ddd-module-translations-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked over `git diff v1.3.2..HEAD` (`AppTranslationPlaceholders`, `AppTranslationsMaintenanceService`, the three
generation prompts, the agent skill `Translations.AppTexts`, the new `tests/Entities/AppTranslations/AppTranslationIcuPlaceholdersTest.php`,
skill, README, CHANGELOG) against Core's `ddd-standards`, `ddd-entity-specialist` (value object) and the agent tool
descriptions of `TranslationsAppTextsMCPPackage`.

- Skills new or updated, their `description` triggers: `ddd-module-translations-specialist` — body section
  "Placeholders" rewritten with the change; the description named only "placeholder check", now "placeholder check
  over ICU messages" and the trigger "a translated ICU plural is refused for placeholders" (1,000 characters, under
  1,024, no hash character).
- References and READMEs updated: README › App UI translations › Placeholders; the agent skill file
  `config/app/AI/Skills/Translations/AppTexts.md`; the ICU section in `SingleLocaleFormal.md`, `SingleLocaleInformal.md`
  and `Entity/Translatable.md`. AGENTS.md names `findPlaceholderProblem()` as the host hook only, still true.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the skill and README
  no longer say that `%name%` and `{name}` anywhere are placeholders, nor that ICU plurals need a host override
  (the README and skill text was already rewritten by the change). Gap fixed in this pass: the `setAppTranslationValue`
  tool description (the text the agent model reads) still said the text keeps "(%name% or {name})"; it now names
  `#` in an ICU plural and says the words inside the branches are text to translate. `PERCENT_PLACEHOLDER_PATTERN`
  and `BRACE_PLACEHOLDER_PATTERN` of `AppTranslationsMaintenanceService` stay (aliases of the value object's
  constants), so no symbol was renamed or removed. No other package documents the placeholder check.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "The agent refuses my French text
  `{count, plural, one {colonne} other {colonnes}}` because it leaves out `{column}` — do I have to override
  `findPlaceholderProblem()`?" → `ddd-module-translations-specialist` › Placeholders (no: branch words are text since
  1.3.3, the override can go); "Why is my translation with a stray `}` refused as no valid ICU message?" → the same
  skill › Placeholders (`syntaxProblem`, a literal brace is written `'{'`).
- Review:
  - Standards (`ddd-standards`): no token, link, secret, setting or env variable involved; the change reads only
    strings already in memory. The parser is plain string scanning (no `eval`, no regex built from input, nesting
    capped by `MAX_NESTING_DEPTH`), so a hostile text cannot run code (untrusted-input rule kept).
  - Conventions: one class per file, `protected` members only, `declare(strict_types=1)`; the public surface is a
    flat `string[]` of placeholders and a nullable string reason (allowed flat array).
  - Behaviour: a reference text that is a valid ICU message requires the translation to be one too; an invalid
    reference keeps the former pattern reading, so legacy texts with stray braces are not newly refused. `#` and
    arguments are compared as a set over the whole text, so a target language may drop `#` in one branch (`one
    {une colonne}`) as long as another branch keeps it.
  - Signatures: `findPlaceholderProblem()` and `extractPlaceholders()` unchanged; one new value object.
  - **Version:** patch, 1.3.3 — a fix of the check, no host step.
- Gates: `vendor/bin/phpunit` green (72 tests, 228 assertions); `ddd-server-messages build --check` and
  `ddd-knowledge-check release` green with `composer.json` and SKILL.md `metadata.version` set to 1.3.3 for the run
  and restored afterwards.
