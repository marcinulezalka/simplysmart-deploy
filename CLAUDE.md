# simplysmart/deploy

Wydania i wdrożenia środowiska simplysmart — wydzielone z `simplysmart/polygon`. Opis: `README.md`,
mechanizm: `docs/deploy.md`.

## Granice paczki

- **Zero zależności poza PHP wbudowanym** (`RuntimeException`, `JsonException`, `stdClass`, `DateTimeImmutable`,
  `Stringable`…) — żadnego Laravela, żadnej innej paczki simplysmart. `bin/*` wywołują tylko artisan commands
  wdrażanej aplikacji (`polygon:install`, `POLYGON_HMAC_KEY` w `remote.sh`) jako zewnętrzny proces, nie jako
  zależność PHP.
- **`require-dev` wszędzie, nigdy `require`.** Narzędzia działają wyłącznie na komputerze deweloperskim — serwer
  i CI nigdy nie instalują tej paczki (`composer install --no-dev`). Serwer dostaje tylko `src/resources/deploy/remote.sh`
  (bash, przez `ssh … bash -s`). Konsekwencja: żaden kod produkcyjny innej paczki (np. `polygon`) nie może zależeć
  od klas tej paczki — jeśli coś w aplikacji potrzebuje np. parsować `CHANGELOG.md` w runtime, to ma własną, osobną,
  minimalną implementację (patrz `polygon`: `View\ApplicationVersion::latestRelease()`), nie `use Simplysmart\Deploy\*`.
  Każda konfiguracja projektu (`infrastructure/deploy/vendors/*.env`) potrzebuje `DEPLOY_WITHOUT=deploy`.
- **Konfiguracja scentralizowana w pakiecie, nie w projekcie.** `infrastructure/deploy/vendors/` i
  `infrastructure/deploy/package-check.json` leżą w tym repozytorium (poza gitem — `.gitignore`: `/infrastructure/`),
  rozwiązywane `__DIR__`-względnie (`Deployment\ProjectConfig::VENDORS_DIRECTORY`,
  `Checks\CheckedPackages::CENTRAL_FILE`), nie względem katalogu projektu, z którego uruchomiono `vendor/bin/deploy`.
  Działa to, bo lokalne pakiety są zawsze instalowane przez repozytorium `path` z `"symlink": true`.
- **Układ:** `src/app/{Console,Release,Checks,Deployment,PrivatePackages,Process}/`, `bin/` (punkty wejścia),
  `src/resources/deploy/` (`remote.sh`, wzór `.env`), `tests/` (lustrzany układ, framework-free — bez `Integration`,
  bo paczka nie zależy od Laravela).

## Bramki

PHP ^8.4, `declare(strict_types=1);`, nagłówek licencji z `pint.json`, PER (Pint). `composer check` (Pint, PHPStan
max, PHPUnit) w paczce.

**Język:** docs, CHANGELOG, PHPDoc i commity po polsku; identyfikatory po angielsku.
