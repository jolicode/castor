<?php

namespace Castor\Tests;

/**
 * Importing a Composer package keeps working until Castor 2.0, even with the
 * packages that do not autoload their tasks.
 */
class LegacyRemoteImportTest extends TaskTestCase
{
    public function testTheFunctionsOfTheImportedPackagesAreAvailable(): void
    {
        $process = $this->runTask(['remote-tasks'], '{{ base }}/tests/fixtures/valid/legacy-remote-import', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringEqualsFileWithCleaning(__FILE__ . '.output.txt', $process->getOutput());
    }

    public function testTheTasksOfTheImportedFilesAreExposed(): void
    {
        $process = $this->runTask(['list', '--raw'], '{{ base }}/tests/fixtures/valid/legacy-remote-import', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        // From the castor.php file of a package
        $this->assertStringContainsString('pyrech:hello-example', $process->getOutput());
        // From another file of a package
        $this->assertStringContainsString('pyrech:foobar', $process->getOutput());
    }

    public function testImportingAPackageIsDeprecated(): void
    {
        $process = $this->runTask(['remote-tasks'], '{{ base }}/tests/fixtures/valid/legacy-remote-import', needRemote: true);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Importing a package with "import(\'composer://pyrech/castor-example\')" is deprecated, use "register_plugin(\'pyrech/castor-example\')" instead', $process->getErrorOutput());
        $this->assertStringContainsString('Importing a file of a package with "import(\'composer://pyrech/castor-example\', file: \'foobar.php\')" is deprecated', $process->getErrorOutput());
    }
}
