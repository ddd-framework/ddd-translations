# Changelog

Notes on what applications must do after an upgrade. Every release is described in its commit message and tag.

## Unreleased

- **Core 4.0 accepted:** the package runs on `mgamadeus/ddd` 3.42 or 4.x, `mgamadeus/ddd-ai` 3.3 or 4.x and
  `mgamadeus/ddd-argus` 1.7 or 2.x (development: `mgamadeus/ddd-agents` 0.3 or 1.x). It reads no env variable and no
  setting from env; nothing changes for an application. The docs name the Argus API URL as an env variable of
  `mgamadeus/ddd-argus`.
