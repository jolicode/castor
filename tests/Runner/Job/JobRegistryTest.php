<?php

namespace Castor\Tests\Runner\Job;

use Castor\Runner\Job\JobRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class JobRegistryTest extends TestCase
{
    private BufferedOutput $output;

    protected function setUp(): void
    {
        $this->output = new BufferedOutput();
    }

    public function testTheCodeOutsideOfAJobHasNoIo(): void
    {
        $this->assertNull($this->createRegistry()->getCurrentIo());
    }

    /**
     * Nobody would see the question: the output of the job is captured.
     */
    public function testAQuestionAskedInAJobGetsItsDefaultAnswer(): void
    {
        $input = new ArrayInput([]);
        $input->setStream(fopen('php://memory', 'r') ?: throw new \RuntimeException('Could not open a memory stream.'));
        $jobRegistry = $this->createRegistry(input: $input);

        try {
            $fiber = new \Fiber(static fn () => $jobRegistry->getCurrentIo()?->ask('Name?', 'Bob'));
            $jobRegistry->attach($fiber, $jobRegistry->get('test'));
            $fiber->start();
        } finally {
            $jobRegistry->stop();
        }

        $this->assertSame('Bob', $fiber->getReturn());
        $this->assertTrue($input->isInteractive());
    }

    public function testRunMakesTheJobCurrentWhileTheCallbackRuns(): void
    {
        $jobRegistry = $this->createRegistry();

        try {
            $names = $jobRegistry->run('outer', static fn ($outer) => [
                $outer->name,
                $jobRegistry->getCurrent()?->name,
                $jobRegistry->run('inner', static fn () => $jobRegistry->getCurrent()?->name),
                $jobRegistry->getCurrent()?->name,
            ]);

            $this->assertSame(['outer', 'outer', 'inner', 'outer'], $names);
            $this->assertNull($jobRegistry->getCurrent());
        } finally {
            $jobRegistry->stop();
        }
    }

    public function testRunEndsTheJobWithTheErrorOfTheCallback(): void
    {
        $jobRegistry = $this->createRegistry();
        $job = $jobRegistry->get('test');

        try {
            $jobRegistry->run('test', static fn () => throw new \RuntimeException('boom'));
            $this->fail('The error of the callback should be thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        } finally {
            $jobRegistry->stop();
        }

        $this->assertTrue($job->hasFailed());
        $this->assertFalse($job->isRunning());
        $this->assertNull($jobRegistry->getCurrent());
    }

    public function testRunInAFiberComesBeforeTheJobOfTheFiber(): void
    {
        $jobRegistry = $this->createRegistry();

        try {
            $fiber = new \Fiber(static fn () => [
                $jobRegistry->run('given', static fn () => $jobRegistry->getCurrent()?->name),
                $jobRegistry->getCurrent()?->name,
            ]);
            $jobRegistry->attach($fiber, $jobRegistry->get('fiber'));
            $fiber->start();

            $this->assertSame(['given', 'fiber'], $fiber->getReturn());
            $this->assertNull($jobRegistry->getCurrent(), 'The job of a fiber is not the one of the code outside of it.');
        } finally {
            $jobRegistry->stop();
        }
    }

    public function testTheJobOfTheFiberIsTheCurrentOne(): void
    {
        $jobRegistry = $this->createRegistry();

        try {
            $fiber = new \Fiber(static fn () => $jobRegistry->getCurrent()?->name);
            $jobRegistry->attach($fiber, $jobRegistry->get('fiber'));
            $fiber->start();

            $this->assertSame('fiber', $fiber->getReturn());
            $this->assertNull($jobRegistry->getCurrent());
        } finally {
            $jobRegistry->stop();
        }
    }

    public function testAJobCanRunSeveralTimes(): void
    {
        $jobRegistry = $this->createRegistry();
        $job = $jobRegistry->get('install');

        $jobRegistry->begin($job);
        $job->output->writeln('first');
        $jobRegistry->end($job);
        $this->assertFalse($job->isRunning());

        $jobRegistry->begin($job);
        $jobRegistry->begin($job);
        $job->output->writeln('second');
        $jobRegistry->end($job);
        $this->assertTrue($job->isRunning(), 'The job runs while something runs in it.');
        $jobRegistry->end($job);
        $jobRegistry->stop();

        $this->assertTrue($job->isSuccessful());
        $this->assertSame(<<<'TXT'
            [install] first
            [install] ✔ Done in X.Xs
            [install] second
            [install] ✔ Done in X.Xs

            TXT, preg_replace('{\d+\.\ds}', 'X.Xs', $this->output->fetch()));
    }

    public function testTheStatusIsPrintedWithTheOutcomeOfTheJob(): void
    {
        $jobRegistry = $this->createRegistry();

        try {
            $jobRegistry->run('web', static function ($job): void {
                $job->setStatus('upgrading');
                $job->output->writeln('Upgrading');
                $job->setStatus('<info>upgraded</info>');
            });
        } finally {
            $jobRegistry->stop();
        }

        $this->assertSame(<<<'TXT'
            [web] Upgrading
            [web] ✔ Done in X.Xs: <info>upgraded</info>

            TXT, preg_replace('{\d+\.\ds}', 'X.Xs', $this->output->fetch()));
    }

    public function testAFailedJobPrintsWhatItWasDoing(): void
    {
        $jobRegistry = $this->createRegistry();
        $test = $jobRegistry->get('test');

        $jobRegistry->begin($test);
        $test->setStatus('running <info>the test suite</info>');
        $jobRegistry->end($test, new \RuntimeException('boom'));
        $jobRegistry->stop();

        $this->assertSame(<<<'TXT'
            [test] ✘ Failed during "running <info>the test suite</info>" after X.Xs

            [test] ✘ Failed during "running <info>the test suite</info>" after X.Xs

            TXT, preg_replace('{\d+\.\ds}', 'X.Xs', $this->output->fetch()));
    }

    public function testAFailedJobIsSummarized(): void
    {
        $jobRegistry = $this->createRegistry();
        $install = $jobRegistry->get('install');
        $test = $jobRegistry->get('test');

        $jobRegistry->begin($install);
        $jobRegistry->end($install);
        $jobRegistry->begin($test);
        $jobRegistry->end($test, new \RuntimeException('boom'));
        $jobRegistry->stop();

        $this->assertTrue($test->hasFailed());
        $this->assertSame(<<<'TXT'
            [install] ✔ Done in X.Xs
            [test]    ✘ Failed after X.Xs

            [install] ✔ Done in X.Xs
            [test]    ✘ Failed after X.Xs

            TXT, preg_replace('{\d+\.\ds}', 'X.Xs', $this->output->fetch()));
    }

    public function testWhatAJobEchoesIsCaptured(): void
    {
        $jobRegistry = $this->createRegistry();

        try {
            $jobRegistry->run('echo', static function (): void {
                echo "echoed\n";
            });
        } finally {
            $jobRegistry->stop();
        }

        $this->assertSame("[echo] echoed\n[echo] ✔ Done in X.Xs\n", preg_replace('{\d+\.\ds}', 'X.Xs', $this->output->fetch()));
    }

    private function createRegistry(?ArrayInput $input = null): JobRegistry
    {
        return new JobRegistry($input ?? new ArrayInput([]), $this->output);
    }
}
