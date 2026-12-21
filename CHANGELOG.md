# Changelog

Format: [Keep a Changelog](https://keepachangelog.com/pl/1.1.0/), wersje: [SemVer](https://semver.org/lang/pl/).

## [Unreleased]

### Fixed

- `PrivatePackages::prepare()`: `composer.private.lock` dostaje teraz świeżą kopię `composer.lock` przy każdym
  uruchomieniu `composer private:install`, nie tylko przy pierwszym — inaczej po zwykłym `composer update`
  (podbijającym wersje w `composer.lock`) kolejne `private:install` cofało zainstalowane w `vendor/` wersje paczek
  publicznych do stanu sprzed tego `update`, mimo że `composer.lock` już pokazywał nowe wersje.

### Added

- Pierwsza wersja: mechanizm release/deploy wydzielony z `simplysmart/polygon` — wydania SemVer
  (`vendor/bin/version-release`, `Release\*`), wdrożenia przed-produkcja → produkcja (`vendor/bin/deploy`,
  `Deployment\*`, `src/resources/deploy/remote.sh`), paczki prywatne i manifest wdrożeniowy
  (`vendor/bin/composer-private`, `PrivatePackages\*`) oraz bramki paczek projektu (`vendor/bin/package-check`,
  `Checks\*`). W pełni wolny od Laravela i od innych paczek simplysmart (`"require": {"php": "^8.4"}`).
