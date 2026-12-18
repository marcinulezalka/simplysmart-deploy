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

namespace Simplysmart\Deploy\Tests\Deployment;

use Simplysmart\Deploy\Console\ExitCode;
use Simplysmart\Deploy\Deployment\ProjectConfig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Punkt wejścia bin/deploy w katalogu bez konfiguracji projektów wskazuje wzór.
 */
final class EntryPointTest extends TestCase
{
    private const string BIN = __DIR__ . '/../../bin/deploy';

    private string $vendors;

    protected function setUp(): void
    {
        $this->vendors = sys_get_temp_dir() . '/deploy-entry-point-' . bin2hex(random_bytes(4));
        mkdir($this->vendors, recursive: true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->vendors));
    }

    #[Test]
    public function without_a_project_it_points_to_the_example(): void
    {
        exec(sprintf(
            'cd %s && SIMPLYSMART_DEPLOY_VENDORS_DIRECTORY=%s %s %s --no-production 2>&1',
            escapeshellarg(sys_get_temp_dir()),
            escapeshellarg($this->vendors),
            PHP_BINARY,
            escapeshellarg((string) realpath(self::BIN)),
        ), $output, $exitCode);

        $this->assertSame(ExitCode::FAILURE, $exitCode);
        $this->assertStringContainsString('Podaj projekt.', implode("\n", $output));
        $this->assertStringContainsString(ProjectConfig::example(), implode("\n", $output));
    }
}
