<?php

namespace Castor\Tests;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class WaitForHttpRequestTest extends TaskTestCase
{
    private const FIXTURE = __DIR__ . '/fixtures/valid/wait-for-http-request';
    private const ROOT = __DIR__ . '/..';

    public function testAnswersTheRequestOnThePathAndReturnsItsQuery(): void
    {
        $url = 'http://127.0.0.1:' . self::findFreePort();

        $process = $this->startTask(['callback', "{$url}/callback"], self::FIXTURE);
        self::waitUntilListening($process);

        // Opened first, a connection that sends nothing must not hold up the others
        $idleConnection = stream_socket_client(str_replace('http://', 'tcp://', $url));

        $this->assertSame(404, self::request('GET', "{$url}/favicon.ico")[0]);
        $this->assertSame([200, 'Signed in, you can close this tab.'], self::request('GET', "{$url}/callback?code=abc&state=xyz"));

        $process->wait();
        fclose($idleConnection);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame("{\"code\":\"abc\",\"state\":\"xyz\"}\n", $process->getOutput());
        $this->assertFalse(@stream_socket_client(str_replace('http://', 'tcp://', $url)), 'The task must stop listening.');
    }

    public function testReturnsTheFieldsOfAForm(): void
    {
        $url = 'http://127.0.0.1:' . self::findFreePort() . '/callback';

        $process = $this->startTask(['callback', $url], self::FIXTURE);
        self::waitUntilListening($process);

        $this->assertSame([200, 'Signed in, you can close this tab.'], self::request('POST', $url, 'color=blue&features%5B%5D=a&features%5B%5D=b', 'application/x-www-form-urlencoded; charset=UTF-8'));

        $process->wait();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame("{\"color\":\"blue\",\"features\":[\"a\",\"b\"]}\n", $process->getOutput());
    }

    public function testOauthLoginExample(): void
    {
        $process = $this->startTask(['wait-for:http-request'], self::ROOT);
        self::waitUntilListening($process);
        $this->assertSame(1, preg_match('{[?&]state=([0-9a-f]{32})}', $process->getOutput(), $matches), $process->getOutput());

        $this->assertSame([200, 'Back to the terminal: you can close this tab.'], self::request('GET', "http://127.0.0.1:8765/callback?code=abc&state={$matches[1]}"));

        $process->wait();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Signed in.', $process->getOutput());
    }

    public function testWizardExample(): void
    {
        $temporaryDirectory = self::createTemporaryDirectory();
        $process = $this->startTask(['serve-php:wizard'], self::ROOT, $temporaryDirectory);
        $serverUrl = self::waitForServerUrl($process);
        // The task starts listening after it starts the wizard
        self::waitUntilListening($process);

        [$status, $firstPage] = self::request('GET', $serverUrl);
        $this->assertSame(200, $status);
        $this->assertStringContainsString('name="name"', (string) $firstPage);

        [$status, $lastPage] = self::request('POST', $serverUrl, 'name=Ada', 'application/x-www-form-urlencoded');
        $this->assertSame(200, $status);
        $this->assertMatchesRegularExpression('{action="(http://127\.0\.0\.1:\d+/[0-9a-f]{32})"}', (string) $lastPage);
        preg_match('{action="([^"]+)"}', (string) $lastPage, $matches);

        [$status, $savedPage] = self::request('POST', $matches[1], 'name=Ada&color=blue', 'application/x-www-form-urlencoded');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<h1>Saved</h1>', (string) $savedPage);

        $process->wait();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('Saved: {"name":"Ada","color":"blue"}', $process->getOutput());
        $this->assertServerStoppedAndCleanedUp($serverUrl, $temporaryDirectory);
    }

    public function testWizardExampleStoppedByCtrlC(): void
    {
        if (null === $setsid = new ExecutableFinder()->find('setsid')) {
            $this->markTestSkipped('The "setsid" command of util-linux is needed to send a CTRL+C.');
        }

        $temporaryDirectory = self::createTemporaryDirectory();
        $process = $this->startTask(['serve-php:wizard'], self::ROOT, $temporaryDirectory, [$setsid]);
        $serverUrl = self::waitForServerUrl($process);
        self::waitUntilListening($process);

        // Like a CTRL+C, to the whole process group
        posix_kill(-$process->getPid(), \SIGINT);
        $process->wait();

        $this->assertSame(130, $process->getExitCode(), $process->getErrorOutput());
        $this->assertServerStoppedAndCleanedUp($serverUrl, $temporaryDirectory);
    }

    public function testTimeout(): void
    {
        $process = $this->runTask(['callback', 'http://127.0.0.1:' . self::findFreePort() . '/callback', '--timeout=1'], self::FIXTURE);

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('Timeout of 1 seconds reached', $process->getErrorOutput());
    }

    public function testLocalhostIsRefused(): void
    {
        $process = $this->runTask(['callback', 'http://localhost:8888/callback'], self::FIXTURE);

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('it must be an http:// URL on 127.0.0.1 or [::1], with a port', $process->getErrorOutput());
    }

    public function testPortInUse(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($server, false);

        $process = $this->runTask(['callback', "http://{$address}/callback"], self::FIXTURE);
        fclose($server);

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString("Failed to listen on {$address}", $process->getErrorOutput());
    }

    /**
     * @param list<string> $arguments
     * @param list<string> $prefix
     */
    private function startTask(array $arguments, string $workingDirectory, ?string $temporaryDirectory = null, array $prefix = []): Process
    {
        $process = new Process(
            [...$prefix, ...$this->getCommand($arguments)],
            $workingDirectory,
            [
                'CASTOR_CACHE_DIR' => self::$castorCacheDir,
                'CASTOR_DISABLE_AGENT_DETECTION' => 'true',
                'CASTOR_NO_REMOTE' => '1',
                'CASTOR_TEST' => 'true',
                ...(null === $temporaryDirectory ? [] : ['TMPDIR' => $temporaryDirectory]),
            ],
        );
        $process->start();

        return $process;
    }

    private function assertServerStoppedAndCleanedUp(string $serverUrl, string $temporaryDirectory): void
    {
        $this->assertFalse(@stream_socket_client(str_replace('http://', 'tcp://', $serverUrl)), 'The server must be stopped.');
        $this->assertSame([], glob($temporaryDirectory . '/*'), 'The task must remove its temporary files.');

        new Filesystem()->remove($temporaryDirectory);
    }

    private static function createTemporaryDirectory(): string
    {
        $temporaryDirectory = sys_get_temp_dir() . '/castor-test-wait-for-http-request';
        $fs = new Filesystem();
        $fs->remove($temporaryDirectory);
        $fs->mkdir($temporaryDirectory);

        return $temporaryDirectory;
    }

    private static function waitForServerUrl(Process $process): string
    {
        $url = null;
        $process->waitUntil(static function (string $type, string $data) use (&$url): bool {
            $url = preg_match('{^Open (\S+) to set up}m', $data, $matches) ? $matches[1] : null;

            return null !== $url;
        });

        if (null === $url) {
            self::fail($process->getOutput() . $process->getErrorOutput());
        }

        return $url;
    }

    private static function waitUntilListening(Process $process): void
    {
        if (!str_contains($process->getErrorOutput(), 'Waiting for a request')) {
            $process->waitUntil(static fn (): bool => str_contains($process->getErrorOutput(), 'Waiting for a request'));
        }
    }

    private static function findFreePort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        fclose($server);

        return $port;
    }

    /**
     * @return array{int, string|false} The status and the body
     */
    private static function request(string $method, string $url, ?string $content = null, ?string $contentType = null): array
    {
        $body = file_get_contents($url, context: stream_context_create(['http' => [
            'method' => $method,
            'timeout' => 5,
            'ignore_errors' => true,
            ...(null === $content ? [] : ['content' => $content, 'header' => "Content-Type: {$contentType}"]),
        ]]));

        return [(int) explode(' ', http_get_last_response_headers()[0] ?? '')[1], $body];
    }
}
