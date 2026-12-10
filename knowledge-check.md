# Knowledge check 1.3.0

Version: 1.3.0
Since: v1.2.2

## Changelog entries

- **Core 4.0 accepted:** the package runs on `mgamadeus/ddd` 3.42 or 4.x, `mgamadeus/ddd-ai` 3.3 or 4.x and `mgamadeus/ddd-argus` 1.7 or 2.x (development: `mgamadeus/ddd-agents` 0.3 or 1.x). It reads no env variable and no setting from env; nothing changes for an application. The docs name the Argus API URL as an env variable of `mgamadeus/ddd-argus`. — CHANGELOG.md (the dependency ranges are package metadata, no skill teaches them); README.md › "Argus endpoints" (the Argus API URL as an env variable of ddd-argus, pointing to its README instead of the old name)

## New symbols

None: no public symbol is new since v1.2.2.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: `git diff v1.2.2..HEAD` (dependency ranges in composer.json, the
README line on the Argus API URL, the new `tests/ShippedDoctrineModelsTest.php`, contributing rules in AGENTS.md) read
against README.md, AGENTS.md and the skill `ddd-module-translations-specialist`; the PHP suite run green on the
env-cut chain (Core 4.0, ddd-ai 4.0, ddd-argus 2.0, ddd-common-money 1.3.0, ddd-common-political 1.1.0, ddd-agents
1.0); `ddd-knowledge-check release --since v1.2.2` run after the pass.

- Skills new or updated, their `description` triggers: none. The package adds no capability; the description of
  `ddd-module-translations-specialist` (751 characters, quoted, no `#`) stays as it is.
- References and READMEs updated: README.md names the Argus API URL as an env variable of ddd-argus (links its README)
  instead of the old `ARGUS_API_ENDPOINT`.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no old env name is
  left in code, README, AGENTS.md or the skill. The package reads no env variable itself (`getenv`, `$_ENV`,
  `Config::getEnv`, `Config::getSetting` absent from `src/`), so it needs no `renames.json`.
  `MESSENGER_TRANSPORT_DSN_RABBITMQ` in README and skill is the application's own Messenger DSN, not a renamed name.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Does ddd-common-translations work with mgamadeus/ddd 4.0, and which env variable points it at Argus?" →
    ddd-module-translations-specialist (Argus repos → ddd-argus) and README › Argus endpoints; the URL variable is
    ddd-argus's (`PLATFORM_ARGUS_API_URL`).
  - "Upgrading an app to Core 4.0 — do I rename anything for the translations module?" → CHANGELOG (nothing changes for
    an application); renames come from ddd-argus and Core via `vendor/bin/ddd-renames`.
- Findings and fixes: none. `tests/ShippedDoctrineModelsTest.php` (Core's `ShippedDoctrineModelsTestCase`) passes:
  every concrete DB repository ships its model.
- Open points: the `suggest` entry of composer.json still says `mgamadeus/ddd-agents` `^0.3.0` while the changelog
  accepts 0.3 or 1.x; informational only, to align when the release fixes the dependency ranges.
