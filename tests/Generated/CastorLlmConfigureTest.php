<?php

namespace Castor\Tests\Generated;

use Castor\Tests\TaskTestCase;
use Symfony\Component\Process\Exception\ProcessFailedException;

class CastorLlmConfigureTest extends TaskTestCase
{
    // castor:llm:configure
    public function test(): void
    {
        $process = $this->runTask(['castor:llm:configure', '--global', '--reset']);

        if (0 !== $process->getExitCode()) {
            throw new ProcessFailedException($process);
        }

        $this->assertStringEqualsFileWithCleaning(__FILE__ . '.output.txt', $process->getOutput());
        $this->assertSameWithCleaning('', $process->getErrorOutput());
    }
}
