<?php

declare(strict_types=1);

/**
 * This file is part of simplysmart/deploy.
 *
 * Copyright (c) 2026 Marcin Ulezalka <marcin.ulezalka@simplysmart.pl>
 *
 * Licensed under the Simplysmart Restricted Source License 1.0.
 * See the LICENSE file distributed with this source code.
 */

namespace Simplysmart\Deploy\Deployment;

use JsonException;

/**
 * Usuwa z `vendor/composer/installed.json` i z `vendor/` wpisy paczek, które w danym katalogu są jeszcze
 * zainstalowane przez repozytorium `path` (symlink), zanim Composer zainstaluje je tam z manifestu wdrożeniowego
 * (repozytorium `vcs`). Composer inaczej traktuje to jako aktualizację, nie świeżą instalację: `installation-source`
 * poprzedniego pakietu (dla repozytorium `path` zapisane jako `dist`) wygrywa z `config.preferred-install`
 * niezależnie od jego treści (`DownloadManager::getAvailableSources()`), więc nadal próbowałby zipballa z REST API
 * GitHuba zamiast `git clone` — dokładnie to, co `config.preferred-install` miało wykluczyć (`DeployManifest`).
 * Dotyczy tylko katalogu dewelopera, w którym `PREPRODUCTION_PATH` pokrywa się z katalogiem projektu (ten sam
 * komputer ma obok siebie katalogi paczek pod `packages`) — produkcja nigdy nie instalowała tych paczek przez
 * `path`.
 */
final readonly class StalePathInstalls
{
    private const string INSTALLED = 'vendor/composer/installed.json';

    /**
     * @param  list<string>  $packages  Pełne nazwy paczek (np. `simplysmart/aptis`).
     *
     * @throws DeployException Gdy `installed.json` jest nieczytelny albo wpis paczki w `vendor/` nie jest
     *                         dowiązaniem symbolicznym (repozytoria `path` tego projektu zawsze używają
     *                         `"symlink": true` — prawdziwy katalog oznacza nieoczekiwaną instalację, którą trzeba
     *                         sprawdzić ręcznie zamiast kasować automatycznie).
     */
    public function remove(string $directory, array $packages): void
    {
        if ($packages === []) {
            return;
        }

        $this->removeInstalledJsonEntries($directory, $packages);

        foreach ($packages as $name) {
            $path = rtrim($directory, '/') . '/vendor/' . $name;

            if (! file_exists($path) && ! is_link($path)) {
                continue;
            }

            if (! is_link($path)) {
                throw new DeployException("{$path} nie jest dowiązaniem symbolicznym — sprawdź ręcznie zamiast kasować automatycznie.");
            }

            if (! unlink($path)) {
                throw new DeployException("Nie udało się usunąć {$path}.");
            }
        }
    }

    /**
     * @param  list<string>  $packages
     *
     * @throws DeployException Gdy plik jest nieczytelny albo nie da się go zapisać.
     */
    private function removeInstalledJsonEntries(string $directory, array $packages): void
    {
        $file = rtrim($directory, '/') . '/' . self::INSTALLED;

        if (! is_file($file)) {
            return;
        }

        $contents = file_get_contents($file);

        if ($contents === false) {
            throw new DeployException("Nie udało się odczytać {$file}.");
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DeployException("{$file} nie jest poprawnym JSON-em: {$exception->getMessage()}.");
        }

        if (! is_array($data) || ! is_array($data['packages'] ?? null)) {
            throw new DeployException("{$file} musi mieć tablicę \"packages\".");
        }

        $filtered = array_values(array_filter(
            $data['packages'],
            static fn(mixed $package): bool => ! (is_array($package) && in_array($package['name'] ?? null, $packages, true)),
        ));

        if ($filtered === $data['packages']) {
            return;
        }

        $data['packages'] = $filtered;
        $temporary = "{$file}.tmp";

        if (file_put_contents($temporary, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n") === false
            || ! rename($temporary, $file)) {
            throw new DeployException("Nie udało się zapisać {$file}.");
        }
    }
}
