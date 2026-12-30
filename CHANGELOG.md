# Changelog

Format: [Keep a Changelog](https://keepachangelog.com/pl/1.1.0/), wersje: [SemVer](https://semver.org/lang/pl/).

## [Unreleased]

### Fixed

- `PrivatePackages::prepare()`: `composer.private.lock` dostaje teraz świeżą kopię `composer.lock` przy każdym
  uruchomieniu `composer private:install`, nie tylko przy pierwszym — inaczej po zwykłym `composer update`
  (podbijającym wersje w `composer.lock`) kolejne `private:install` cofało zainstalowane w `vendor/` wersje paczek
  publicznych do stanu sprzed tego `update`, mimo że `composer.lock` już pokazywał nowe wersje.
- `DeployCommand::preproduction()`: gdy `PREPRODUCTION_PATH` wskazuje ten sam katalog, z którego uruchomiono
  `vendor/bin/deploy`, polecenie kasowało tam manifest wdrożeniowy (`removeDeploy()`) tuż po tym, jak sam go zbudował
  w tym samym katalogu, i zaraz potem próbowało skopiować go samego na siebie — `copy()` kończyło się błędem
  „No such file or directory”, bo plik źródłowy już nie istniał. Ten przypadek jest teraz rozpoznawany (porównanie
  `realpath()`) i kopiowanie/kasowanie manifestu jest wtedy pomijane, bo już leży we właściwym miejscu.
- `DeployCommand::copySecret()`: gdy plik instalacji albo wzorzec środowiska przed-produkcji już istnieje z innym
  właścicielem (katalog deweloperski, w którym `.env` i pliki instalacji należą do użytkownika serwera WWW, a
  wdrożenie uruchamia inny użytkownik, choćby z pełnym dostępem przez grupę), `chmod()` do uprawnień tylko dla
  właściciela zawsze kończył się „Operation not permitted” — to systemowe ograniczenie `chmod`, nieobchodzone żadną
  kombinacją uprawnień grupy, i zatrzymywało całe wdrożenie mimo udanego skopiowania pliku. Taki brak uprawnień do
  `chmod` jest teraz tylko ostrzeżeniem (plik zostaje z uprawnieniami, jakie już miał), nie przerywa wdrożenia.
  `remote.sh` miał ten sam problem w dwóch miejscach (`chmod 600` na `.env.production` i na pliku instalacji) —
  `set -euo pipefail` przerywał cały skrypt na tym samym „Operation not permitted”; teraz to też tylko ostrzeżenie.
- `DeployManifest::manifest()`: repozytoria VCS paczek z katalogów `path` dostają teraz `"no-api": true`, więc
  Composer na serwerze i w przed-produkcji pobiera je przez `git clone` (działa z samym dostępem SSH do `origin`,
  tak jak `git push`/`pull`), zamiast przez REST API GitHuba — zipball repozytorium prywatnego wymagał osobnego,
  poprawnie uprawnionego tokenu OAuth (`composer config -g github-oauth.github.com`); jego brak albo zbyt wąski
  zakres kończył się 404 („Not Found”, nie 401/403, jak GitHub zwykł odpowiadać na brak dostępu do prywatnego repo)
  i zatrzymywał całe wdrożenie, mimo że to samo repozytorium było już dostępne przez SSH. Samo `no-api` nie
  wystarczyło: Composer nadal najpierw próbuje zipball GitHuba jako `dist` (szybszy niż `git clone`), a Composer
  2.10 wyłączył automatyczny powrót do `source` po nieudanym `dist` (deprecacja `source-fallback`) — nieudany
  zipball (ten sam problem z tokenem) nadal zatrzymywał instalację. `preferSourceForPackages()` wymusza teraz
  `"config": {"preferred-install": {"<paczka>": "source", ...}}` dla paczek z repozytoriów `path`, więc Composer
  w ogóle nie próbuje zipballa dla nich — od razu `git clone` przez SSH.
- Nawet z `no-api` i `preferred-install: source` Composer dalej próbował zipballa dla paczki, która w katalogu
  przed-produkcji była już zainstalowana przez repozytorium `path` (symlink) — `DownloadManager::getAvailableSources()`
  ustawia na pierwszym miejscu `installationSource` poprzednio zainstalowanej paczki, jeśli jest wśród dostępnych
  źródeł, ignorując przy tym `preferred-install` całkowicie; paczka z repozytorium `path` ma ten `installationSource`
  zapisany jako `dist`, więc aktualizacja do manifestu wdrożeniowego (repozytorium `vcs`) nadal zaczynała od zipballa.
  Nowa klasa `StalePathInstalls`, wywoływana w `DeployCommand::preproduction()` tuż przed uruchomieniem `remote.sh`,
  usuwa z `vendor/composer/installed.json` i z `vendor/` (dowiązania symboliczne) wpisy paczek z repozytoriów `path`
  w manifeście, żeby Composer traktował ich instalację z manifestu jako świeżą, bez poprzedniego `installationSource`.

### Added

- Pierwsza wersja: mechanizm release/deploy wydzielony z `simplysmart/polygon` — wydania SemVer
  (`vendor/bin/version-release`, `Release\*`), wdrożenia przed-produkcja → produkcja (`vendor/bin/deploy`,
  `Deployment\*`, `src/resources/deploy/remote.sh`), paczki prywatne i manifest wdrożeniowy
  (`vendor/bin/composer-private`, `PrivatePackages\*`) oraz bramki paczek projektu (`vendor/bin/package-check`,
  `Checks\*`). W pełni wolny od Laravela i od innych paczek simplysmart (`"require": {"php": "^8.4"}`).
- Wzory `deploy-vendor.env.local.example` i `deploy-vendor.env.production.example` obok dotychczasowego
  `deploy-vendor.env.example` — komplet trzech plików do skopiowania przy konfigurowaniu wdrożenia nowego projektu
  (`<projekt>.env`, `<projekt>.env.local`, `<projekt>.env.production`), z uwagami do kluczy specyficznych dla
  wdrożenia (`APP_KEY`, `POLYGON_HMAC_KEY`, `QUEUE_CONNECTION`, `SESSION_ENCRYPT`…). `deploy-vendor.env.example`
  dostał też wyraźne ostrzeżenie, że `PREPRODUCTION_PATH` musi być innym katalogiem niż ten, z którego uruchamia się
  `vendor/bin/deploy`.
