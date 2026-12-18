# Changelog

Format: [Keep a Changelog](https://keepachangelog.com/pl/1.1.0/), wersje: [SemVer](https://semver.org/lang/pl/).

## [Unreleased]

### Added

- Pierwsza wersja: mechanizm release/deploy wydzielony z `simplysmart/polygon` — wydania SemVer
  (`vendor/bin/version-release`, `Release\*`), wdrożenia przed-produkcja → produkcja (`vendor/bin/deploy`,
  `Deployment\*`, `src/resources/deploy/remote.sh`), paczki prywatne i manifest wdrożeniowy
  (`vendor/bin/composer-private`, `PrivatePackages\*`) oraz bramki paczek projektu (`vendor/bin/package-check`,
  `Checks\*`). W pełni wolny od Laravela i od innych paczek simplysmart (`"require": {"php": "^8.4"}`).
