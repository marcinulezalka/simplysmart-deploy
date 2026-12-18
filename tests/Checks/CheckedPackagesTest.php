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

namespace Simplysmart\Deploy\Tests\Checks;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Simplysmart\Deploy\Checks\CheckedPackages;
use Simplysmart\Deploy\Tests\Support\FakeProcessRunner;

/**
 * Rewizje paczek w jednym, scentralizowanym pliku (`CheckedPackages::file()`), rozdzielone na sekcje per projekt —
 * rewizja zapisana przez jeden projekt nie zwalnia z bramek innego, bo testy integracyjne paczki uruchamiają się
 * w kontekście aplikacji projektu, który je wywołuje.
 */
final class CheckedPackagesTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/checked-packages-' . bin2hex(random_bytes(4)) . '.json';
        putenv('SIMPLYSMART_DEPLOY_PACKAGE_CHECK_FILE=' . $this->file);
    }

    protected function tearDown(): void
    {
        putenv('SIMPLYSMART_DEPLOY_PACKAGE_CHECK_FILE');
        @unlink($this->file);
    }

    #[Test]
    public function a_recorded_revision_is_not_seen_by_another_projects_section(): void
    {
        CheckedPackages::in('app', new FakeProcessRunner())->record('core', 'abc123');

        $other = CheckedPackages::in('other-project', new FakeProcessRunner());

        $this->assertFalse($other->passed('core', 'abc123'));
        $this->assertSame(['app' => ['core' => 'abc123']], json_decode((string) file_get_contents($this->file), true));
    }

    #[Test]
    public function the_same_projects_section_sees_its_own_recorded_revision(): void
    {
        CheckedPackages::in('app', new FakeProcessRunner())->record('core', 'abc123');

        $again = CheckedPackages::in('app', new FakeProcessRunner());

        $this->assertTrue($again->passed('core', 'abc123'));
        $this->assertFalse($again->passed('core', 'def456'));
    }

    #[Test]
    public function recording_one_project_leaves_other_projects_sections_untouched(): void
    {
        CheckedPackages::in('app', new FakeProcessRunner())->record('core', 'one');
        CheckedPackages::in('other-project', new FakeProcessRunner())->record('core', 'two');

        $this->assertSame(
            ['app' => ['core' => 'one'], 'other-project' => ['core' => 'two']],
            json_decode((string) file_get_contents($this->file), true),
        );
    }

    #[Test]
    public function without_a_project_name_revisions_go_to_the_shared_all_projects_section(): void
    {
        CheckedPackages::in(null, new FakeProcessRunner())->record('core', 'abc123');

        $this->assertSame(['*' => ['core' => 'abc123']], json_decode((string) file_get_contents($this->file), true));
    }

    #[Test]
    public function a_null_revision_is_never_recorded(): void
    {
        CheckedPackages::in('app', new FakeProcessRunner())->record('core', null);

        $this->assertFileDoesNotExist($this->file);
    }
}
