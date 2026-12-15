<?php

namespace Castor\Runner;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

/**
 * The built-in web server of PHP, started by serve_php(). It stops when this
 * object is destroyed: keep it in a variable while the server is needed.
 */
final readonly class PhpServer
{
    // \SIGINT and \SIGTERM need the pcntl extension. With their values, Castor
    // warns when it is missing
    private const TRAPPED_SIGNALS = [2, 15];

    /**
     * @internal
     */
    public function __construct(
        public string $url,
        private Process $process,
        private string $extractionDirectory,
        private Filesystem $filesystem,
        private SignalTrapper $signalTrapper,
    ) {
    }

    public function __destruct()
    {
        $this->stop();
    }

    /**
     * Serves until CTRL+C, which stops the server but not the task.
     */
    public function wait(): void
    {
        $this->signalTrapper->trap($this->process, self::TRAPPED_SIGNALS);

        try {
            // Like run(), lets the other functions of parallel() run meanwhile
            if (\Fiber::getCurrent()) {
                while ($this->process->isRunning()) {
                    \Fiber::suspend();
                }
            }

            $this->process->wait();
        } catch (ProcessSignaledException $e) {
            if (!\in_array($e->getSignal(), self::TRAPPED_SIGNALS, true)) {
                throw $e;
            }
        } finally {
            $this->signalTrapper->release($this->process);
            $this->stop();
        }
    }

    /**
     * @internal
     */
    public function getIncrementalOutput(): string
    {
        return $this->process->getIncrementalOutput();
    }

    public function stop(): void
    {
        // SIGTERM stops the workers too, SIGKILL comes after 5 seconds
        $this->process->stop(5);
        $this->filesystem->remove($this->extractionDirectory);
    }
}
