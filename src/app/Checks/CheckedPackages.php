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

namespace Simplysmart\Deploy\Checks;

use Simplysmart\Deploy\Process\ProcessRunner;

/**
 * Rewizje paczek, których bramki przeszły (`package-check --changed`, wywoływany przez `composer deploy`): plik
 * scentralizowany dla całego środowiska simplysmart (`file()`, w tej paczce, poza repozytorium), jedna sekcja na
 * projekt (krótka nazwa projektu => krótka nazwa paczki => commit `git rev-parse HEAD` katalogu paczki). Sekcje są
 * rozdzielone, bo testy integracyjne paczki uruchamiają się w kontekście aplikacji projektu, który je wywołuje —
 * rewizja zapisana przez jeden projekt nie zwalnia z bramek innego. Paczka bez repozytorium git albo
 * z niezacommitowanymi zmianami nie ma rewizji, więc zawsze jest sprawdzana i nie trafia do pliku.
 */
final class CheckedPackages
{
    /** Domyślny, scentralizowany plik z rewizjami — w tej paczce, nie w projekcie. */
    private const string DEFAULT_FILE = __DIR__ . '/../../../infrastructure/deploy/package-check.json';

    /** Zmienna środowiskowa nadpisująca plik — tylko do izolacji testów, produkcyjny kod jej nie ustawia. */
    private const string FILE_OVERRIDE = 'SIMPLYSMART_DEPLOY_PACKAGE_CHECK_FILE';

    /** Sekcja wywołań bez podanego projektu (sprawdzają wszystkie paczki). */
    private const string ALL_PROJECTS_SECTION = '*';

    /**
     * @param  array<string, array<string, string>>  $sections  Nazwa projektu (albo ALL_PROJECTS_SECTION) => rewizje.
     */
    private function __construct(
        private readonly string $file,
        private readonly string $section,
        private array $sections,
        private readonly ProcessRunner $processes,
    ) {}

    /**
     * Scentralizowany plik z rewizjami: domyślnie w tej paczce (DEFAULT_FILE), nadpisywalny zmienną środowiskową
     * FILE_OVERRIDE (izolacja testów).
     */
    public static function file(): string
    {
        $override = getenv(self::FILE_OVERRIDE);

        return $override === false || $override === '' ? self::DEFAULT_FILE : $override;
    }

    /**
     * Wczytuje sekcję rewizji dla projektu $project (bez podanego projektu — wspólna sekcja ALL_PROJECTS_SECTION).
     */
    public static function in(?string $project, ProcessRunner $processes): self
    {
        $file = self::file();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        $sections = [];

        foreach (is_array($data) ? $data : [] as $sectionName => $revisions) {
            if (! is_string($sectionName) || ! is_array($revisions)) {
                continue;
            }

            foreach ($revisions as $package => $revision) {
                if (is_string($package) && is_string($revision)) {
                    $sections[$sectionName][$package] = $revision;
                }
            }
        }

        return new self($file, $project ?? self::ALL_PROJECTS_SECTION, $sections, $processes);
    }

    /**
     * Bieżąca rewizja paczki w katalogu $directory albo null (bez git albo z niezacommitowanymi zmianami).
     */
    public function revision(string $directory): ?string
    {
        $head = $this->processes->capture(['git', '-C', $directory, 'rev-parse', 'HEAD']);
        $status = $this->processes->capture(['git', '-C', $directory, 'status', '--porcelain']);

        return $head === null || $head === '' || $status === null || $status !== '' ? null : $head;
    }

    /**
     * Czy bramki paczki przeszły już dla rewizji $revision, w sekcji tego projektu.
     */
    public function passed(string $package, ?string $revision): bool
    {
        return $revision !== null && ($this->sections[$this->section][$package] ?? null) === $revision;
    }

    /**
     * Zapisuje rewizję paczki, której bramki właśnie przeszły, w sekcji tego projektu (bez rewizji — nic). Pozostałe
     * sekcje pliku (inne projekty) zostają bez zmian.
     */
    public function record(string $package, ?string $revision): void
    {
        if ($revision === null) {
            return;
        }

        $this->sections[$this->section][$package] = $revision;
        ksort($this->sections[$this->section]);
        ksort($this->sections);
        $directory = dirname($this->file);

        if (is_dir($directory) || @mkdir($directory, 0o775, true)) {
            @file_put_contents($this->file, json_encode($this->sections, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }
    }
}
