<?php

namespace Castor\Tests;

use Castor\Tests\Helper\OutputCleaner;
use Castor\Tests\Helper\WebServerHelper;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

abstract class TaskTestCase extends TestCase
{
    public static string $castorBin;
    public static string $castorCacheDir;
    public static bool $binary = false;
    private ?string $coverageDirectory = null;

    public static function setUpBeforeClass(): void
    {
        WebServerHelper::start();

        self::$castorBin = CodeCoverage::instance()->isActive()
            ? __DIR__ . '/bin/castor'
            : $_SERVER['CASTOR_BIN'] ?? __DIR__ . '/../bin/castor';
        self::$castorCacheDir = $_SERVER['CASTOR_CACHE_DIR'] ?? '/tmp/castor-tests/cache';
        if (!self::$castorCacheDir) {
            throw new \RuntimeException('CASTOR_CACHE_DIR is not set or empty.');
        }
        // A native executable (ELF, Mach-O or PE), not a PHP script nor a phar.
        // Not from its MIME type: a static PIE is "application/x-pie-executable"
        $magic = (string) file_get_contents(self::$castorBin, length: 4);
        self::$binary = "\x7FELF" === $magic
            || \in_array(bin2hex($magic), ['cffaedfe', 'cefaedfe', 'cafebabe'], true)
            || str_starts_with($magic, 'MZ');
    }

    /**
     * @param array<string, string> $env
     */
    public function runTask(array $args, ?string $cwd = null, bool $needRemote = false, bool $needResetVendor = false, bool $needResetCache = true, ?string $input = null, array $env = []): Process
    {
        $extraEnv = [
            'ENDPOINT' => $_SERVER['ENDPOINT'],
            'CASTOR_CACHE_DIR' => self::$castorCacheDir,
            'CASTOR_TEST' => 'true',
            'CASTOR_DISABLE_AGENT_DETECTION' => 'true',
        ];

        if (!$needRemote) {
            $extraEnv['CASTOR_NO_REMOTE'] = 1;
        }

        $workingDirectory = $cwd ? str_replace('{{ base }}', __DIR__ . '/..', $cwd) : __DIR__ . '/..';

        $fs = new Filesystem();
        if ($needResetCache) {
            $fs->remove(self::$castorCacheDir);
        }
        if ($needResetVendor) {
            $fs->remove($workingDirectory . '/.castor/vendor');
        }

        $inputStream = $input ? new InputStream() : null;

        $process = new Process(
            $this->getCommand($args),
            cwd: $workingDirectory,
            env: [
                'COLUMNS' => 1000,
                ...$extraEnv,
                ...$env,
            ],
            input: $inputStream,
        );

        if ($inputStream) {
            $process->start();

            // Wait for the interactive prompt to appear before writing input, to
            // avoid the race condition where the PTY I/O loop for the subprocess
            // would consume the input from STDIN before the question is asked.
            $outputBuffer = '';
            if ($process->waitUntil(static function (string $type, string $data) use (&$outputBuffer): bool {
                // Castor asks its own questions on the error output
                $outputBuffer .= $data;

                return str_contains($outputBuffer, ' > ');
            })) {
                $inputStream->write($input);
            }
            $inputStream->close();
            $process->wait();
        } else {
            $process->run();
        }

        return $process;
    }

    public function assertStringEqualsFileWithCleaning(string $expectedFile, string $actualString, string $message = ''): void
    {
        $actualString = OutputCleaner::cleanOutput($actualString);
        self::assertStringEqualsFile($expectedFile, $actualString, $message);
    }

    public function assertSameWithCleaning(string $expected, string $actualString, string $message = ''): void
    {
        self::assertSame($expected, OutputCleaner::cleanOutput($actualString), $message);
    }

    #[Before]
    protected function startCoverageOfProcesses(): void
    {
        if (!CodeCoverage::instance()->isActive()) {
            return;
        }

        $this->coverageDirectory = sys_get_temp_dir() . '/castor-tests/coverage/' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->coverageDirectory);

        // Given by symfony/process to all the processes, even in the tests that do not use runTask()
        $_ENV['CC_OUTPUT_DIRECTORY'] = $this->coverageDirectory;
    }

    #[After]
    protected function mergeCoverageOfProcesses(): void
    {
        if (null === $this->coverageDirectory) {
            return;
        }

        unset($_ENV['CC_OUTPUT_DIRECTORY']);

        foreach (new Finder()->files()->in($this->coverageDirectory)->name('*.coverage') as $file) {
            CodeCoverage::instance()->codeCoverage()->append(unserialize($file->getContents()), $this->valueObjectForEvents()->id());
        }

        new Filesystem()->remove($this->coverageDirectory);
        $this->coverageDirectory = null;
    }

    protected function getCommand(array $args): array
    {
        return [self::$castorBin, '--no-ansi', ...$args];
    }
}
