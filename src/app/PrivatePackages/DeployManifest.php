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

namespace Simplysmart\Deploy\PrivatePackages;

use JsonException;
use stdClass;

/**
 * Manifest wdrożeniowy (`composer.deploy.json`): `composer.json` bez repozytoriów typu path, z repozytorium VCS
 * (adres `origin`) każdej paczki z katalogów tych repozytoriów, którą projekt wymaga (`require`, `require-dev`
 * albo paczki prywatne), i z dopisanymi paczkami prywatnymi. Lokalnie paczki zostają dowiązaniami z katalogów,
 * a na serwerze Composer pobiera je z ich repozytoriów git.
 */
final readonly class DeployManifest
{
    private const string VCS_TYPE = 'vcs';

    private const string PACKAGE_MANIFEST = 'composer.json';

    /**
     * @param  string  $root  Katalog projektu.
     */
    public function __construct(
        private string $root,
        private RepositorySource $repositories,
    ) {}

    /**
     * Paczki z katalogów repozytoriów path wymagane przez projekt: nazwa => katalog. Projekt bez `composer.json`
     * albo bez repozytoriów path nie ma takich paczek.
     *
     * @param  array<string, string>  $private  Paczki prywatne (nazwa => wersja).
     * @param  list<string>  $without  Paczki pominięte we wdrożeniu (pełne nazwy, `DEPLOY_WITHOUT`).
     * @return array<string, string>
     *
     * @throws PrivatePackagesException Gdy composer.json projektu albo paczki jest nieczytelny.
     */
    public function packages(array $private, array $without = []): array
    {
        if (! is_file($this->path(PrivatePackages::PUBLIC_MANIFEST))) {
            return [];
        }

        $manifest = $this->decode($this->path(PrivatePackages::PUBLIC_MANIFEST));
        $required = array_diff([...array_keys(self::map($manifest->require ?? null)), ...array_keys(self::map($manifest->{'require-dev'} ?? null)), ...array_keys($private)], $without);
        $packages = [];

        foreach (PathRepositories::fromManifest($manifest) as $pattern) {
            foreach (glob($this->path($pattern), GLOB_ONLYDIR) ?: [] as $directory) {
                $file = $directory . '/' . self::PACKAGE_MANIFEST;
                $name = is_file($file) ? ($this->decode($file)->name ?? null) : null;

                if (is_string($name) && in_array($name, $required, true)) {
                    $packages[$name] = $directory;
                }
            }
        }

        ksort($packages);

        return $packages;
    }

    /**
     * Treść composer.deploy.json. Paczki z `$without` znikają z `require` i `require-dev` (także prywatne), więc
     * composer usuwa je z composer.deploy.lock, a serwer ich nie instaluje.
     *
     * @param  array<string, string>  $private  Paczki prywatne (nazwa => wersja).
     * @param  array<string, string>  $packages  Paczki z katalogów (nazwa => katalog), zob. packages().
     * @param  list<string>  $without  Paczki pominięte we wdrożeniu (pełne nazwy, `DEPLOY_WITHOUT`).
     *
     * @throws PrivatePackagesException Gdy paczka nie ma repozytorium z `origin` albo manifest jest nieczytelny.
     */
    public function manifest(array $private, array $packages, array $without = []): string
    {
        $manifest = $this->decode($this->path(PrivatePackages::PUBLIC_MANIFEST));
        $require = $manifest->require ?? new stdClass();

        if (! $require instanceof stdClass) {
            throw new PrivatePackagesException('Pole "require" w ' . PrivatePackages::PUBLIC_MANIFEST . ' musi być obiektem.');
        }

        foreach ($private as $name => $constraint) {
            $require->{$name} = $constraint;
        }

        foreach ($without as $name) {
            unset($require->{$name});

            if (($manifest->{'require-dev'} ?? null) instanceof stdClass) {
                unset($manifest->{'require-dev'}->{$name});
            }
        }

        $repositories = PathRepositories::withoutPath($manifest);

        foreach ($packages as $name => $directory) {
            $url = $this->repositories->originUrl($directory)
                ?? throw new PrivatePackagesException("Paczka {$name} ({$directory}) nie ma repozytorium git z origin.");
            // `no-api`: Composer bierze paczkę przez `git clone` (działa z samym dostępem SSH do origin, jak
            // `git push`/`pull`), zamiast przez REST API GitHuba (zipball repozytorium prywatnego wymaga osobnego,
            // poprawnie uprawnionego tokenu OAuth — jego brak albo zbyt wąski zakres kończy się 404, nie 401/403).
            $repositories[] = (object) ['type' => self::VCS_TYPE, 'url' => $url, 'no-api' => true];
        }

        if ($packages !== []) {
            $manifest->config = $this->preferSourceForPackages($manifest->config ?? null, array_keys($packages));
        }

        $manifest->require = $require;
        $manifest->repositories = $repositories;

        return json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * Wymusza instalację z `source` (`git clone`) dla paczek z repozytoriów `path`: domyślny `dist` próbuje
     * najpierw zipball z REST API GitHuba (wymaga tokenu OAuth z dostępem do repozytorium prywatnego — jego brak
     * albo zbyt wąski zakres kończy się 404), a odkąd Composer 2.10 wyłączył automatyczny powrót do `source` po
     * nieudanym `dist` (deprecacja `source-fallback`), nieudany zipball zatrzymuje całą instalację. Reguły tych
     * paczek idą przed istniejącymi (`preferred-install` dopasowuje od góry, pierwsze trafienie wygrywa), żeby nie
     * nadpisać ich nawzajem, gdy projekt już ma własny wzorzec.
     *
     * @param  mixed  $existingConfig  Pole `config` z `composer.json` projektu: `null` albo obiekt.
     * @param  list<string>  $packages  Pełne nazwy paczek z repozytoriów `path`.
     *
     * @throws PrivatePackagesException Gdy `config` projektu nie jest obiektem.
     */
    private function preferSourceForPackages(mixed $existingConfig, array $packages): object
    {
        if ($existingConfig !== null && ! $existingConfig instanceof stdClass) {
            throw new PrivatePackagesException('Pole "config" w ' . PrivatePackages::PUBLIC_MANIFEST . ' musi być obiektem.');
        }

        $config = $existingConfig ?? new stdClass();
        $preferred = $config->{'preferred-install'} ?? 'dist';
        $rules = array_fill_keys($packages, 'source');

        foreach (is_object($preferred) ? get_object_vars($preferred) : ['*' => $preferred] as $pattern => $preference) {
            $rules[$pattern] ??= $preference;
        }

        $config->{'preferred-install'} = (object) $rules;

        return $config;
    }

    /**
     * Paczki z commitami niewypchniętymi (lock wskazałby starszy kod z repozytorium zdalnego).
     *
     * @param  array<string, string>  $packages  Nazwa => katalog.
     * @return list<string>
     */
    public function unpushed(array $packages): array
    {
        return array_keys(array_filter($packages, $this->repositories->hasUnpushedCommits(...)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function map(mixed $value): array
    {
        return $value instanceof stdClass ? get_object_vars($value) : [];
    }

    private function decode(string $file): stdClass
    {
        $contents = is_file($file) ? file_get_contents($file) : false;

        if ($contents === false) {
            throw new PrivatePackagesException("Brak pliku {$file}.");
        }

        try {
            $decoded = json_decode($contents, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new PrivatePackagesException("Plik {$file} nie jest poprawnym JSON-em: {$exception->getMessage()}.");
        }

        return $decoded instanceof stdClass ? $decoded : throw new PrivatePackagesException("Plik {$file} musi zawierać obiekt JSON.");
    }

    private function path(string $file): string
    {
        return rtrim($this->root, '/') . '/' . $file;
    }
}
