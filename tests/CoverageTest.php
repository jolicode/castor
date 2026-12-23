<?php

namespace Castor\Tests;

use PHPUnit\Framework\TestCase;
use SebastianBergmann\Environment\Runtime;
use Symfony\Component\Process\Process;

class CoverageTest extends TestCase
{
    public function testCodeRunInProcessesIsCovered(): void
    {
        if (!new Runtime()->canCollectCodeCoverage()) {
            $this->markTestSkipped('A code coverage driver is needed.');
        }

        $report = tempnam(sys_get_temp_dir(), 'castor-coverage-');

        try {
            new Process(
                [\PHP_BINARY, 'vendor/bin/phpunit', '--configuration', 'tests/fixtures/code-coverage/phpunit.xml', '--coverage-clover', $report],
                cwd: \dirname(__DIR__),
            )->mustRun();

            $clover = simplexml_load_string((string) file_get_contents($report));
        } finally {
            unlink($report);
        }

        // Only run by the castor processes, never by PHPUnit itself
        $metrics = $clover->xpath(\sprintf('//file[@name="%s/src/Console/Application.php"]/metrics', \dirname(__DIR__)));

        $this->assertCount(1, $metrics);
        $this->assertGreaterThan(0, (int) $metrics[0]['coveredstatements']);
    }
}
