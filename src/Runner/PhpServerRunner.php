<?php

namespace Castor\Runner;

use Castor\Context;
use Castor\ContextRegistry;
use Castor\Exception\ProblemException;
use JoliCode\PhpOsHelper\OsHelper;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** @internal */
final readonly class PhpServerRunner
{
    public const PHP_CLI_DIRECTORY = '.castor-php-cli';

    public function __construct(
        private ContextRegistry $contextRegistry,
        private Filesystem $filesystem,
        private SignalTrapper $signalTrapper,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Returns once the server accepts requests.
     *
     * @param string      $address The address to listen on: port 0 lets the system pick a free port
     * @param string|null $router  A script of the document root that handles every request
     */
    public function start(string $documentRoot, ?Context $context = null, string $address = '127.0.0.1:0', ?string $router = null): PhpServer
    {
        $context ??= $this->contextRegistry->getCurrentContext();

        // Neither a binary nor a document root can be used from inside a phar
        $extractionDirectory = sys_get_temp_dir() . '/castor-php-server-' . bin2hex(random_bytes(8));
        $this->filesystem->mkdir($extractionDirectory, 0o700);

        $process = null;
        $server = null;

        try {
            // Not run(), which waits for the end of the process. With -q, the
            // server does not log each request: nothing reads its output while
            // the task does something else
            $documentRoot = $this->getDocumentRoot($documentRoot, $extractionDirectory);
            $process = new Process(
                [$this->getPhpCli($extractionDirectory), '-q', '-S', $address, '-t', $documentRoot, ...(null === $router ? [] : ["{$documentRoot}/{$router}"])],
                $context->workingDirectory,
                [...$context->environment, 'PHP_CLI_SERVER_WORKERS' => '4'],
                timeout: null,
            );
            $this->logger->notice(\sprintf('Running command: "%s".', $process->getCommandLine()), ['process' => $process]);
            $process->start();

            $output = '';
            $url = null;
            $process->waitUntil(static function (string $type, string $bytes) use (&$output, &$url): bool {
                $output .= $bytes;
                $url = preg_match('{Development Server \((http://[^)]+)\) started}', $output, $matches) ? $matches[1] : null;

                return null !== $url;
            });

            if (null === $url) {
                throw new ProblemException(\sprintf('The PHP web server could not start: %s', trim($output)));
            }

            $server = new PhpServer($url, $process, $extractionDirectory, $this->filesystem, $this->signalTrapper);
        } finally {
            if (null === $server) {
                $process?->stop(0);
                $this->filesystem->remove($extractionDirectory);
            }
        }

        return $server;
    }

    private function getPhpCli(string $extractionDirectory): string
    {
        if (!get_cfg_var('castor.static')) {
            return \PHP_BINARY;
        }

        $binary = OsHelper::isWindows() ? 'php.exe' : 'php';
        $embeddedPhpCli = \Phar::running() . '/' . self::PHP_CLI_DIRECTORY . '/' . $binary;

        if (!is_file($embeddedPhpCli)) {
            return new ExecutableFinder()->find('php')
                ?? throw new ProblemException('This static binary cannot start a web server: install PHP, or compile your application with the "--php-cli" option.');
        }

        $phpCli = "{$extractionDirectory}/{$binary}";
        $this->filesystem->copy($embeddedPhpCli, $phpCli);
        $this->filesystem->chmod($phpCli, 0o755);

        return $phpCli;
    }

    private function getDocumentRoot(string $documentRoot, string $extractionDirectory): string
    {
        if (!str_starts_with($documentRoot, 'phar://')) {
            return $documentRoot;
        }

        $extractedDocumentRoot = "{$extractionDirectory}/document-root";
        $this->filesystem->mirror($documentRoot, $extractedDocumentRoot);

        return $extractedDocumentRoot;
    }
}
