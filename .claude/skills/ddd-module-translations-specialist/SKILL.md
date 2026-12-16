---
name: ddd-module-translations-specialist
description: "Entity translations, app UI translations, text embeddings and language detection of ddd-common-translations. Covers the model per translation purpose (app UI vs entity, Common.TranslationModels, fast mode), the identity of a value in a set, the bucket size per call of app translation runs (maxOutputTokensPerCall, preview call count, resuming a run), the glossary of default terms, UI text maintenance (areas by key prefix in Common.Translations.AppTexts, completeness, ICU placeholder check) and the agent skill Translations.AppTexts with its package translations.appTexts (beside ddd-agents, right manageTexts). Use when translating entity properties, managing app translation keys, configuring UI text areas, binding the UI text agent tools, generating translations via AI, app translation calls time out or a run stops part-way, a translated ICU plural is refused for placeholders, FORMAL or INFORMAL values are missing after a batch import, choosing the translation model, or working with text embeddings."
metadata:
  author: mgamadeus
  version: 1.3.3
  module: mgamadeus/ddd-common-translations
---

# Translations Module Specialist

Entity translations, app UI translations, embeddings, and language detection.

> **Base patterns:** See core skills in `vendor/mgamadeus/ddd`. For AI integration, see `vendor/mgamadeus/ddd-ai`. For Argus repos, see `vendor/mgamadeus/ddd-argus`.

## When to Use

- Translating `#[Translatable]` entity properties to multiple locales
- Managing app UI translation keys and values
- Generating translations via AI (batch or async)
- Working with text embeddings
- Detecting languages of text content
- Tracking translation completeness per locale

## Entity Property Translation

### Translating `#[Translatable]` Properties

```php
use DDD\Domain\Common\Services\Translations\AITranslationsService;

/** @var AITranslationsService $aiTranslationsService */
$aiTranslationsService = AITranslationsService::getService();

// Translate all #[Translatable] properties on entities
$translatedEntities = $aiTranslationsService->translateEntities(
    entitySet: $products,
    localesToTranslate: $activeLocales,
    storeAutomatically: true,   // Call update() after translating
    async: false                // Or true for background processing
);
```

**Chunking:** Large texts are split automatically (max 1000 chars/bucket). Markdown-aware splitting preserves code blocks. Chunks are reassembled after translation.

### Text / Translation ValueObjects

```php
use DDD\Domain\Common\Entities\Texts\Text;
use DDD\Domain\Common\Entities\Texts\Texts;

// Create texts for translation
$text = new Text(
    content: 'Hello World',
    language: 'en',
    countryShortCode: 'US',
    writingStyle: Text::WRITING_STYLE_FORMAL,
    externalId: 'greeting_1'
);

$texts = new Texts();
$texts->add($text);
$texts->addLocaleToTranslateAtOnce($germanLocale);  // Add target locale

// Translate (sync or async)
$texts->translate(async: false);

// Access translations
foreach ($text->translations->getElements() as $translation) {
    echo $translation->locale->languageCode . ': ' . $translation->content;
}
```

### Writing Styles & Context

- **Writing styles:** `WRITING_STYLE_FORMAL`, `WRITING_STYLE_INFORMAL`
- **Context:** `CONTEXT_ONE` (singular), `CONTEXT_MANY` (plural)

## App UI Translations

### AppTranslationKey

```php
use DDD\Domain\Common\Entities\AppTranslations\AppTranslationKey;

// Properties
$key->key;                              // 'Welcome to {appName}'
$key->translationTemplate;             // Optional: template overriding key for AI
$key->translationHint;                 // Optional: context for AI translator
$key->requiresContext;                 // true = needs singular/plural forms
$key->doNotTranslateAutomatically;     // Skip in batch AI translation
$key->reTranslate;                     // Mark for re-translation
$key->appTranslationValues;            // Lazy-loaded translations
```

### AppTranslationValue

```php
$value->appTranslationKeyId;           // FK to key
$value->languageId;                    // FK to Language
$value->countryId;                     // Optional: country-specific variant
$value->translation;                   // The translated string
$value->writingStyle;                  // FORMAL or INFORMAL
$value->context;                       // ONE or MANY
```

Unique index: `(appTranslationKeyId, languageId, virtualCountryId, writingStyle)` -- uses virtual column
`IFNULL(countryId, 0)` for NULL-safe uniqueness. The FORMAL and the INFORMAL value of one key and language are two rows.

**Identity in a set (`uniqueKey()`).** A stored value is keyed by its id; a value without an id by the columns of the
unique index: `AppTranslationValue::uniqueKeyForIdentity($appTranslationKeyId, $languageId, $countryId, $writingStyle)`
(no country = 0, built from the declaring class, so an application's subclass gets the same key). Look up a value not
stored yet with that key (`$appTranslationValues->getByUniqueKey(AppTranslationValue::uniqueKeyForIdentity(…))`), a
stored one with `uniqueKeyStatic($id)` of the value's own class (`static::class`: a stored value of an application's
subclass is looked up with the subclass's `uniqueKeyStatic($id)`). An `AppTranslationValues` set therefore keeps both styles
of one key and language, and `batchUpdate()` writes both.

**No silent loss in a set.** `AppTranslationValues::add()` leaves out an element whose identity is in the set already
(as every set). When that element is ANOTHER object, it is counted (`AppTranslationValues::getCountOfDroppedDuplicateValues()`) and logged as
a warning with both texts: a host import compares the count with its input before `batchUpdate()`.

**Values lost before 1.3.4 (hosts).** Until 1.3.3 the key of a new value left the writing style out: a set holding the
FORMAL and the INFORMAL value of one key and language kept only the one added first, and a batch import wrote only
that one, without an error (one import planned about 20,000 values of a language and style and stored 25). The values
written one by one (`update()`: generation, `setValue()`, the agent tool, `importFromTranslationsConfig()`) were not
affected. To find the gap, compare the values per language and writing style with the keys: for the active locales
`AppTranslationKeysService::getCompletenessForActiveLocales()` gives it without SQL ([Completeness
Tracking](#completeness-tracking), values without a country); over every language and country:

```sql
SELECT `l`.`languageCode`, `v`.`writingStyle`, `v`.`countryId`, COUNT(*) AS `storedValues`,
       (SELECT COUNT(*) FROM `AppTranslationKeys`) AS `keyCount`
FROM `AppTranslationValues` `v` JOIN `Languages` `l` ON `l`.`id` = `v`.`languageId`
GROUP BY `l`.`languageCode`, `v`.`writingStyle`, `v`.`countryId`
ORDER BY `l`.`languageCode`, `v`.`writingStyle`, `v`.`countryId`
```

Read-only, through `app:db:read "<statement>"`. One text for MariaDB and PostgreSQL: the backticks are kept on MariaDB
and turned into double quotes by the framework's PostgreSQL connection (without them PostgreSQL lower-cases the
camelCase names and finds no such table or column; a client outside the framework writes `"…"` there). The table names
are the module's; with a table prefix (`Base.Database.tablePrefix`) put it before `AppTranslationKeys`,
`AppTranslationValues` and `Languages`. A row with a country counts a regional variant only, compare the rows without
one (`countryId` empty) with the key count. A style far below
the key count is the loss: run the host's import again on this version (it upserts, stored values are kept), or
generate the missing values (`generateAppTranslationsForLocale($locale, writingStyle: …)` translates only keys without
a value in that language and style).

### Generating Translations

```php
/** @var AppTranslationsService $appTranslationsService */
$appTranslationsService = AppTranslationsService::getService();

// Generate for a specific locale
$result = $appTranslationsService->generateAppTranslationsForLocale(
    locale: $germanLocale,
    writingStyle: 'FORMAL',
    previewOnly: false           // true = estimate costs only
);

// Generate for all active locales
$results = $appTranslationsService->generateAppTranslationsForActiveLocales(
    previewOnly: false
);

// Result contains: translatedKeysCount, apiCalls, estimatedCosts, translationAIModel
$results->calculateTotalCosts();
echo $results->totalCosts->amount;  // MoneyAmount
```

### How `generateAppTranslationsForLocale` runs

Internally it walks the untranslated-keys table with a cursor-paginated `id ASC` loop (page size `AppTranslationsService::APP_TRANSLATIONS_KEYS_PAGE_SIZE`, currently 200) and dispatches each filled token-bucket as an `AppTranslationsMessage` via `$texts->translate(async: true)`. The caller's HTTP request returns once all dispatches are queued — the actual Argus calls happen in the messenger worker. So:

- Calling this from an admin button doesn't block the request on translation throughput.
- After clicking, expect many `AppTranslationsMessage` rows in the queue, drained by workers in parallel.
- `previewOnly: true` walks the same pagination but skips dispatch — token/cost estimates now cover the full untranslated set, not just the first page.

**Bucket size (one model call each).** A bucket is closed before the next key would take its estimated output over
`AppTranslationsService::getMaxOutputTokensPerCall($model)` = the smaller of the model's output limit ×
`AppTranslationsService::SHARE_OF_MODEL_OUTPUT_LIMIT_PER_CALL` (0.4) and the setting `Common.Translations.AppTexts.maxOutputTokensPerCall`
(`AppTranslationsService::SETTING_MAX_OUTPUT_TOKENS_PER_CALL`, package default 8000, read with `Config::getSetting()`; 0 leaves only the
model's share). A key above the limit alone gets a call of its own; no call is empty. The preview sizes its buckets by
the same value, so its `apiCalls` and token estimates are those of the run. Without the cap a large-output model
(128k output) planned about 51k tokens per call: a few thousand keys in one request, which ran past the proxy's
timeout and answered nothing. Lower the setting in `config/app/Common/Translations/AppTexts.php` (or a stage file) when
calls still time out; an application file that only sets `areas` keeps the default.

```php
// config/app/Common/Translations/AppTexts.php of an application
return [
    'maxOutputTokensPerCall' => 4000,
    'areas' => [/* … */],
];
```

**Resuming.** Each bucket stores its values as its message is handled; a failed bucket stores nothing (transient
failures are retried, see Async Processing). The next run reads only keys without a value for the language and
writing style, so it translates what is still missing and nothing twice. Start it after the queue of the first run
is drained: keys of messages still waiting count as missing and would be queued again.

### Active filter: `Language.isActive` vs `Locale.isActive`

There is an asymmetry between the "generate" path and the "completeness" path that has caused real bugs (a Locale showing as fully translated in the UI but not picked up by generate-all):

| Method | Filters on |
|---|---|
| `generateAppTranslationsForActiveLocales()` | `Language.isActive` (via `LanguagesService::findActiveLanguages`) |
| `AppTranslationKeysService::getCompletenessForActiveLocales()` | `Locale.isActive` (via `Locales` QueryOptions filter) |

If a Locale is `isActive=true` but its underlying `Language.isActive=false`, completeness will count it but generate-all will silently skip it. When a language "looks active" in the admin but isn't being translated, check **both** the Language row and the Locale row.

### Importing from Config

```php
$keysService = AppTranslationKeys::getService();
$result = $keysService->importFromTranslationsConfig();
// Reads from config/app/Common/Translations.php
// Returns: ['keysCreated' => N, 'valuesCreated' => N, ...]
```

### Completeness Tracking

```php
$keysService = AppTranslationKeys::getService();
$completenesses = $keysService->getCompletenessForActiveLocales();

foreach ($completenesses->getElements() as $completeness) {
    echo $completeness->locale->languageCode . ': '
        . $completeness->getInformalCompletenessPercent() . '% informal, '
        . $completeness->getFormalCompletenessPercent() . '% formal';
}
```

### AppTranslatableService (DB-Backed `__()`)

Override core `TranslatableService` to read from DB instead of config:

```yaml
# services.yaml
DDD\Domain\Base\Services\TranslatableService:
    class: DDD\Domain\Common\Services\Translations\AppTranslatableService
    public: true
```

Then `__('Welcome')` reads from `AppTranslationKey`/`AppTranslationValue` with APC caching (1h). Every cache key
(`appTranslationValue_*`, `appTranslationKey_*`, `languageId_*`, `countryId_*`) goes through
`AppTranslatableService::buildScopedCacheKey()`: unchanged without an active database scope, `scope_<16 hex>_` in front
with one (`EntityManagerFactory::getActiveScopeCacheKeyPrefix()` of `mgamadeus/ddd`, hashed), so a process that
switches tenant databases never serves one tenant's translation or id to another. No cache clear between tenants.

**Fallback chain:** exact match -> no country -> alt writing style -> default language -> first available -> key itself.

## Models per Translation Purpose

Each purpose runs on its own model; an application overrides model and fast mode in
`config/app/Common/TranslationModels.php` (`TranslationAIModelsService`, config path `Common.TranslationModels`):

| Purpose (`Translations::TRANSLATION_PURPOSE_*`) | Used by | Default |
|---|---|---|
| `appTranslations` | `AppTranslationsService` (SingleLocale prompts; also sizes the buckets by the model's output limit, capped by `maxOutputTokensPerCall`) | GPT-6.1 Sol, no fast mode |
| `entityTranslations` | `AITranslationsService` (Translatable properties, messages; ENTITY_TRANSLATABLE prompt) | GPT-6 Luna, fast mode |

```php
// config/app/Common/TranslationModels.php — every key optional; a missing one keeps the default
return [
    'appTranslations' => ['model' => AIModel::MODEL_OPENAI_GPT6_1_SOL, 'fastMode' => false],
    'entityTranslations' => ['model' => AIModel::MODEL_OPENAI_GPT6_LUNA, 'fastMode' => true],
];
```

- The services set `Translations::$translationPurpose`; `ArgusTranslations` resolves model and tier from it. Without a
  purpose the repository's declaration applies (GPT-6 Luna, fast mode).
- Fast mode sends the priority tier only when the model supports it (`AIModel::$supportsFastMode`); otherwise no tier.
- A configured model missing from the catalog throws an `InternalErrorException`.
- Language detection (`ArgusDetectedLanguage`) runs on GPT-6 Luna in fast mode.
- Not `Common.Translations`: that file holds the translation keys `importFromTranslationsConfig()` imports.

## Text Embeddings

```php
use DDD\Domain\Common\Services\Texts\Embeddings\AITextEmbeddingsService;

$embeddingsService = AITextEmbeddingsService::getService();
$embedding = $embeddingsService->generateEmbeddingForText($content, $dimensions);
// Returns TextEmbedding (Vector) via ArgusTextEmbedding
```

Models: `text-embedding-3-small` (default), `text-embedding-3-large`

## Language Detection

Lazy-loaded on Text entities via ArgusDetectedLanguage:

```php
$text = new Text(content: 'Bonjour le monde');
$detectedLanguage = $text->detectedLanguage;  // Lazy-loaded via Argus
echo $detectedLanguage->languageCode;         // 'fr'
```

Uses first 100 words for efficiency.

## Async Processing

```yaml
# messenger.yaml
framework:
    messenger:
        transports:
            app_translations:
                dsn: '%env(MESSENGER_TRANSPORT_DSN_RABBITMQ)%/app_translations'
                # transient failures are retried by this strategy; give a rollout time to finish
                retry_strategy: { max_retries: 3, delay: 30000, multiplier: 2 }
        routing:
            'DDD\Domain\Common\MessageHandlers\AppTranslationsMessage': app_translations
```

```php
// Dispatch async translation
$texts->translate(async: true);
// Dispatches AppTranslationsMessage -> AppTranslationsHandler
```

A batch whose model call brings no translations throws `AppTranslationsLoadFailedException` instead of storing
nothing. The handler retries a TRANSIENT failure (no connection, timeout, cURL 6/7/28/35/52/55/56, HTTP
408/425/429/5xx — nothing was translated or billed) through the transport's `retry_strategy` (Messenger default: 3
retries, 1 s doubling; set a longer delay as above). Every other failure (an unreadable model answer, a 4xx) is
unrecoverable and goes to the failure transport: a retry could bill the same texts again.

## Prompt Templates

| Constant | Path | Purpose |
|----------|------|---------|
| `ENTITY_TRANSLATABLE` | `Common/Translations/Entity/Translatable.md` | Entity property translation |
| `APP_TRANSLATIONS_SINGLE_LOCALE_FORMAL` | `Common/Translations/AppTranslations/SingleLocaleFormal.md` | App UI formal |
| `APP_TRANSLATIONS_SINGLE_LOCALE_INFORMAL` | `Common/Translations/AppTranslations/SingleLocaleInformal.md` | App UI informal |
| `DETECTED_LANGUAGE` | `Common/Texts/DetectedLanguage.md` | Language detection |

Override by placing file at same path in your project's `config/app/AI/Prompts/`.

## Default Terms (Glossary)

`AppTranslationDefaultTerm` entities define consistent terminology per language:

```php
$termsService = AppTranslationDefaultTerms::getService();
$terms = $termsService->findDefaultTermsForLanguageCode('de');
echo $terms->getDefaultTermsAsStringPairs();
// "Einstellungen;Settings\nAbmelden;Logout\n"
```

These are injected into translation prompts for consistency (the `{%glossary%}` parameter of the app translation
prompts, built by `getDefaultTermsAsAssociationPairs()` as `<variant>, <variant> => <default term>` lines).

- `findDefaultTermsForLanguageId()` / `…ForLanguage()` / `…ForLanguageCode()` return EVERY term of the language,
  ordered by id: the read ignores the set's default query options (no default top 50, no request filters).
- A variant row points to its default term through `defaultTermId`; `defaultTerm` is no lazy load. The finders, and
  both pair methods, link each variant to its default term from the same set (`linkVariantTermsToDefaultTerms()`).
  A variant whose default term is not in the set gives no glossary line.

## UI text maintenance and the agent tools (`Translations.AppTexts`)

`AppTranslationsMaintenanceService` (`Services\AppTranslations\`, container service) reads and writes UI text keys as
a person maintains them: `findKeyCoverages()` / `countKeys()` with `AppTranslationKeyListCriteria` (search text,
area, missing language), `findStoredTextsOfKeys()` (projections, `AppTranslationStoredTexts`), `getCompleteness()`
(`AppTranslationAreaCompletenesses` per area, language, writing style), `findStoredText()`, `setValue()`,
`createKey()`, `findReferenceText()`, `findPlaceholderProblem()`.

- **Areas** come from the config `Common.Translations.AppTexts` (`areas` by name: `label`, `keyPrefix`,
  `isSyncedFromCode`, `writingStyles`, `liveNote`). No column stores the area; the longest matching key prefix
  decides, the area without a prefix holds the rest. The module ships one area `SERVER`; a host with an app or a web
  replaces the file.
- **Placeholders** of the reference text must stay. Texts are read as ICU messages (`AppTranslationPlaceholders::fromText()`,
  `extractPlaceholders()`): `%name%` anywhere, the arguments `{name}` (also of `{count, plural|select|selectordinal, …}`),
  `#` in plural branches and the arguments nested in branches are placeholders; the words of a branch
  (`one {column}`) are text to translate. A translation that is no valid ICU message (a `{` never closed, a stray
  `}`, a branch without `{…}`) is refused with the reason (`syntaxProblem`) when its reference text is valid; a reference
  text that is no ICU message falls back to the `%name%` / `{name}` patterns
  (`AppTranslationPlaceholders::extractPlaceholdersByPattern()`). The generation prompts tell the model the same. A host
  with markup placeholders overrides `findPlaceholderProblem()` in a same-path subclass.
- **Agent part** (only beside `mgamadeus/ddd-agents` ≥ 0.3, `getNamespacesRequiringClasses()`): skill file
  `config/app/AI/Skills/Translations/AppTexts.md`, package `TranslationsAppTextsMCPPackage` (id
  `translations.appTexts`, seven tools: `findAppTranslationKeys`, `getAppTranslationKey`,
  `getAppTranslationCompleteness`, `listActiveLocales`, `listTranslationDefaultTerms`, `createAppTranslationKey`,
  `setAppTranslationValue`). Gated by `#[MCPRequiresAccountRights(AgentAccountRights::MANAGE_TEXTS)]` and
  `#[MCPRequiresAdminWithAccessToAllResources]`; the skill names `requiredAccountRights: ['manageTexts']`. The host
  binds it by class: `'Translations.AppTexts' => [TranslationsAppTextsMCPPackage::class]`.
- The texts of records (`Translations.RecordTexts`) are not part of the module yet.
