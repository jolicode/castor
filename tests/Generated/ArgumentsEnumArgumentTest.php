<?php

namespace Castor\Tests\Generated;

use Castor\Tests\TaskTestCase;
use Symfony\Component\Process\Exception\ProcessFailedException;

class ArgumentsEnumArgumentTest extends TaskTestCase
{
    // arguments:enum-argument
    public function test(): void
    {
        $process = $this->runTask(['arguments:enum-argument', 'prod', '--from=staging']);

        if (0 !== $process->getExitCode()) {
            throw new ProcessFailedException($process);
        }

        $this->assertStringEqualsFileWithCleaning(__FILE__ . '.output.txt', $process->getOutput());
        $this->assertSameWithCleaning('', $process->getErrorOutput());
    }
}
