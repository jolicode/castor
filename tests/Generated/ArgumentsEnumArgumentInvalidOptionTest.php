<?php

namespace Castor\Tests\Generated;

use Castor\Tests\TaskTestCase;
use Symfony\Component\Process\Exception\ProcessFailedException;

class ArgumentsEnumArgumentInvalidOptionTest extends TaskTestCase
{
    // arguments:enum-argument
    public function test(): void
    {
        $process = $this->runTask(['arguments:enum-argument', 'prod', '--from=qa']);

        if (1 !== $process->getExitCode()) {
            throw new ProcessFailedException($process);
        }

        $this->assertStringEqualsFileWithCleaning(__FILE__ . '.output.txt', $process->getOutput());
        $this->assertStringEqualsFileWithCleaning(__FILE__ . '.err.txt', $process->getErrorOutput());
    }
}
