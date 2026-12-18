# simplysmart/deploy

Wydania i wdrożenia środowiska simplysmart: wydania SemVer z `CHANGELOG.md` (`vendor/bin/version-release`),
wdrożenia przed-produkcja → produkcja przez SSH (`vendor/bin/deploy`), paczki prywatne spoza repozytorium i manifest
wdrożeniowy (`vendor/bin/composer-private`), bramki paczek simplysmart projektu (`vendor/bin/package-check`).
W pełni wolny od Laravela i od innych paczek simplysmart (`"require": {"php": "^8.4"}`) — narzędzie deweloperskie,
instalowane jako `require-dev`, nigdy na produkcji (serwer dostaje tylko `src/resources/deploy/remote.sh`, przez
`ssh … bash -s`).

Wydzielony z `simplysmart/polygon` (`CHANGELOG.md`, sekcja „Removed”) — dokumentacja mechanizmu: [docs/deploy.md](docs/deploy.md).

## Instalacja w projekcie

```json
"repositories": [
    { "name": "simplysmart-deploy", "type": "path", "url": "../packages/simplysmart/deploy", "options": { "symlink": true } }
]
```

```bash
composer require --dev simplysmart/deploy:@dev
```

Każda konfiguracja projektu w `infrastructure/deploy/vendors/*.env` potrzebuje `DEPLOY_WITHOUT=deploy` (obok
istniejącego `wiki`, jeśli projekt już go pomija) — bez tego manifest wdrożeniowy zażąda dostępnego `origin` dla
paczki, która i tak nigdy nie trafia na serwer.

## Jakość kodu

```bash
composer install
composer test      # PHPUnit
composer analyse   # PHPStan, poziom max
composer lint      # Pint
composer check     # wszystkie trzy
```
