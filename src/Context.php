<?php

namespace Castor;

use Castor\Console\Output\VerbosityLevel;
use Castor\Helper\PathHelper;
use Castor\Helper\PlatformHelper;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The settings of the commands run by the tasks (working directory,
 * environment variables, TTY, timeout...), and the data of the tasks, which
 * can be read like an array: $context['foo'].
 *
 * It is immutable: the with*() methods return a modified copy.
 */
#[Exclude]
class Context implements \ArrayAccess
{
    /**
     * The options with() accepts, listed in its error messages. Keep in sync
     * with the match of with().
     */
    private const OPTIONS = [
        'data',
        'environment',
        'workingDirectory',
        'tty',
        'pty',
        'timeout',
        'quiet',
        'allowFailure',
        'notify',
        'verbosityLevel',
        'notificationTitle',
        'verboseArguments',
        'input',
        'supportsInteraction',
        'trappedSignals',
        'stdioInherited',
    ];

    public readonly string $workingDirectory;

    public readonly bool $supportsInteraction;

    public readonly bool $stdioInherited;

    /**
     * @param array<string, string|\Stringable|false>            $environment         A list of environment variables to add to the task
     * @param string[]                                           $verboseArguments    A list of arguments to pass to the command to enable verbose output
     * @param string|\Stringable|resource|\Iterator<string>|null $input               The input to send to the process stdin
     * @param ?bool                                              $supportsInteraction Whether the surrounding environment supports interactive
     *                                                                                commands. When null (default), it is auto-detected from
     *                                                                                well-known signals (CI env var, STDIN being a TTY).
     * @param int[]                                              $trappedSignals      A list of signals Castor must trap and forward to the
     *                                                                                process it runs, instead of being interrupted by them
     * @param ?bool                                              $stdioInherited      Whether the process inherits the standard input, output
     *                                                                                and error of Castor, when nothing reads its output. When
     *                                                                                null (default), the CASTOR_STDIO_INHERITED environment
     *                                                                                variable decides.
     *
     * @phpstan-param ContextData $data The input parameter accepts an array or an Object
     */
    public function __construct(
        public readonly array $data = [],
        public readonly array $environment = [],
        ?string $workingDirectory = null,
        public readonly bool $tty = false,
        public readonly bool $pty = true,
        public readonly ?float $timeout = null,
        public readonly bool $quiet = false,
        public readonly bool $allowFailure = false,
        public readonly ?bool $notify = null,
        public readonly VerbosityLevel $verbosityLevel = VerbosityLevel::NOT_CONFIGURED,
        /**
         * @internal
         * Do not use this argument, it is only used internally by the application
         */
        public readonly string $name = '',
        public readonly string $notificationTitle = '',
        public readonly array $verboseArguments = [],
        public readonly mixed $input = null,
        ?bool $supportsInteraction = null,
        public readonly array $trappedSignals = [],
        ?bool $stdioInherited = null,
    ) {
        $this->workingDirectory = $workingDirectory ?? PathHelper::getDefaultWorkingDirectory();
        $this->supportsInteraction = $supportsInteraction ?? self::detectSupportsInteraction();
        $this->stdioInherited = $stdioInherited ?? filter_var(PlatformHelper::getEnv('CASTOR_STDIO_INHERITED'), \FILTER_VALIDATE_BOOL);
    }

    // @phpstan-ignore missingType.iterableValue
    public function getDebugInfo(): array
    {
        return [
            'name' => $this->name,
            'data' => $this->data,
            'environment' => $this->environment,
            'workingDirectory' => $this->workingDirectory,
            'tty' => $this->tty,
            'pty' => $this->pty,
            'timeout' => $this->timeout,
            'quiet' => $this->quiet,
            'allowFailure' => $this->allowFailure,
            'notify' => $this->notify,
            'verbosityLevel' => $this->verbosityLevel,
            'notificationTitle' => $this->notificationTitle,
            'supportsInteraction' => $this->supportsInteraction,
            'trappedSignals' => $this->trappedSignals,
            'stdioInherited' => $this->stdioInherited,
        ];
    }

    /**
     * Returns a copy of the context with the given options: each one is
     * applied by its with*() method, so it behaves the same way (the data and
     * the environment are merged with the existing ones, a relative working
     * directory is resolved from the current one, a null timeout removes it...).
     *
     * The options must be named, their order is not part of the backward
     * compatibility promise:
     *
     *     $context->with(workingDirectory: 'app', pty: false, timeout: 60);
     *
     * The available options are:
     *
     * - array<(int|string), mixed>                         $data
     * - array<string, string|\Stringable|false>            $environment
     * - string                                             $workingDirectory
     * - bool                                               $tty
     * - bool                                               $pty
     * - ?float                                             $timeout
     * - bool                                               $quiet
     * - bool                                               $allowFailure
     * - ?bool                                              $notify
     * - VerbosityLevel                                     $verbosityLevel
     * - string                                             $notificationTitle
     * - string[]                                           $verboseArguments
     * - string|\Stringable|resource|\Iterator<string>|null $input
     * - bool                                               $supportsInteraction
     * - int[]|null                                         $trappedSignals
     * - bool                                               $stdioInherited
     *
     * @throws \InvalidArgumentException When an option is not named, or is unknown
     */
    public function with(mixed ...$options): self
    {
        $context = $this;

        foreach ($options as $name => $value) {
            if (\is_int($name)) {
                throw new \InvalidArgumentException(\sprintf('The options of %s() must be named, like "pty: false". The available options are: "%s".', __METHOD__, implode('", "', self::OPTIONS)));
            }

            $context = match ($name) {
                'data' => $context->withData($value),
                'environment' => $context->withEnvironment($value),
                'workingDirectory' => $context->withWorkingDirectory($value),
                'tty' => $context->withTty($value),
                'pty' => $context->withPty($value),
                'timeout' => $context->withTimeout($value),
                'quiet' => $context->withQuiet($value),
                'allowFailure' => $context->withAllowFailure($value),
                'notify' => $context->withNotify($value),
                'verbosityLevel' => $context->withVerbosityLevel($value),
                'notificationTitle' => $context->withNotificationTitle($value),
                'verboseArguments' => $context->withVerboseArguments($value),
                'input' => $context->withInput($value),
                'supportsInteraction' => $context->withSupportsInteraction($value),
                'trappedSignals' => $context->withTrappedSignals($value),
                'stdioInherited' => $context->withStdioInherited($value),
                default => throw new \InvalidArgumentException(\sprintf('The option "%s" of %s() does not exist. The available options are: "%s".', $name, __METHOD__, implode('", "', self::OPTIONS))),
            };
        }

        return $context;
    }

    /**
     * @param array<(int|string), mixed> $data
     *
     * @throws \Exception
     */
    public function withData(array $data, bool $keepExisting = true, bool $recursive = true): self
    {
        if (false === $keepExisting && true === $recursive) {
            throw new \Exception('You cannot use the recursive option without keeping the existing data');
        }

        if ($keepExisting) {
            if ($recursive) {
                $data = $this->arrayMergeRecursiveDistinct($this->data, $data);
            } else {
                $data = array_merge($this->data, $data);
            }
        }

        return $this->clone([
            'data' => $data,
        ]);
    }

    /** @param array<string, string|\Stringable|false> $environment */
    public function withEnvironment(array $environment, bool $keepExisting = true): self
    {
        return $this->clone([
            'environment' => $keepExisting ? [...$this->environment, ...$environment] : $environment,
        ]);
    }

    public function withWorkingDirectory(string $workingDirectory): self
    {
        return $this->clone([
            'workingDirectory' => str_starts_with($workingDirectory, '/') ? $workingDirectory : PathHelper::realpath($this->workingDirectory . '/' . $workingDirectory),
        ]);
    }

    public function withTty(bool $tty = true): self
    {
        return $this->clone([
            'tty' => $tty,
        ]);
    }

    public function withPty(bool $pty = true): self
    {
        return $this->clone([
            'pty' => $pty,
        ]);
    }

    public function withStdioInherited(bool $stdioInherited = true): self
    {
        return $this->clone([
            'stdioInherited' => $stdioInherited,
        ]);
    }

    public function withTimeout(?float $timeout): self
    {
        return $this->clone([
            'timeout' => $timeout,
        ]);
    }

    public function withQuiet(bool $quiet = true): self
    {
        return $this->clone([
            'quiet' => $quiet,
        ]);
    }

    public function withAllowFailure(bool $allowFailure = true): self
    {
        return $this->clone([
            'allowFailure' => $allowFailure,
        ]);
    }

    public function withNotify(?bool $notify = true): self
    {
        return $this->clone([
            'notify' => $notify,
        ]);
    }

    public function withVerbosityLevel(VerbosityLevel $verbosityLevel): self
    {
        return $this->clone([
            'verbosityLevel' => $verbosityLevel,
        ]);
    }

    /**
     * @internal
     * Do not use this method, it is only used internally by the application
     */
    public function withName(string $name): self
    {
        return $this->clone([
            'name' => $name,
        ]);
    }

    public function withNotificationTitle(string $notificationTitle): self
    {
        return $this->clone([
            'notificationTitle' => $notificationTitle,
        ]);
    }

    /** @param string[] $arguments */
    public function withVerboseArguments(array $arguments = []): self
    {
        return $this->clone([
            'verboseArguments' => $arguments,
        ]);
    }

    /** @param string|\Stringable|resource|\Iterator<string>|null $input */
    public function withInput(mixed $input): self
    {
        return $this->clone([
            'input' => $input,
        ]);
    }

    public function withSupportsInteraction(bool $supportsInteraction = true): self
    {
        return $this->clone([
            'supportsInteraction' => $supportsInteraction,
        ]);
    }

    /**
     * Traps the given signals: when Castor receives one of them while running a
     * process with this context, the signal is forwarded to that process
     * instead of interrupting Castor itself.
     *
     * This allows, for example, to stop a long running process with CTRL+C
     * without killing Castor, and to keep executing the rest of the task.
     *
     * @param int[]|null $signals The signals to trap. Defaults to SIGINT and
     *                            SIGTERM. Pass an empty array to restore the
     *                            default behavior.
     *
     * @throws \InvalidArgumentException When one of the signals cannot be caught (SIGKILL, SIGSTOP)
     */
    public function withTrappedSignals(?array $signals = null): self
    {
        $signals ??= \defined('SIGINT') && \defined('SIGTERM') ? [\SIGINT, \SIGTERM] : [];

        foreach ($signals as $signal) {
            $this->assertSignalCanBeTrapped($signal);
        }

        return $this->clone([
            'trappedSignals' => array_values(array_unique($signals)),
        ]);
    }

    public function supportsInteraction(): bool
    {
        return $this->supportsInteraction;
    }

    /**
     * Switches the context to interactive mode (TTY enabled, no timeout, allow
     * failure) so that commands like a shell can be run.
     *
     * When the surrounding environment is not interactive (CI, AI agent, piped
     * stdin, ...) this throws a {@see \LogicException} to prevent silent hangs.
     * Pass {@code $throwOnNonInteractiveEnv: false} to bypass this check and
     * force interactive flags anyway.
     */
    public function toInteractive(bool $throwOnNonInteractiveEnv = true): self
    {
        if ($throwOnNonInteractiveEnv && !$this->supportsInteraction) {
            throw new \LogicException('Cannot switch context to interactive mode: the surrounding environment is not interactive (CI, agent, or non-TTY stdin/stdout). Call Context::toInteractive(throwOnNonInteractiveEnv: false) to force it, or guard the call with Context::supportsInteraction().');
        }

        return $this
            ->withTimeout(null)
            ->withTty()
            ->withAllowFailure()
        ;
    }

    public function offsetExists(mixed $offset): bool
    {
        return \array_key_exists($offset, $this->data);
    }

    public function offsetGet(mixed $offset): mixed
    {
        if (!\array_key_exists($offset, $this->data)) {
            throw new \OutOfBoundsException(\sprintf('The property "%s" does not exist in the current context.', $offset));
        }

        return $this->data[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('Context is immutable.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('Context is immutable.');
    }

    private function assertSignalCanBeTrapped(int $signal): void
    {
        foreach (['SIGKILL', 'SIGSTOP'] as $name) {
            if (\defined($name) && \constant($name) === $signal) {
                throw new \InvalidArgumentException(\sprintf('The signal "%s" cannot be trapped: the operating system does not allow it to be caught.', $name));
            }
        }
    }

    /**
     * @param array<(int|string), mixed> $array1
     * @param array<(int|string), mixed> $array2
     *
     * @return array<(int|string), mixed>
     */
    private function arrayMergeRecursiveDistinct(array $array1, array $array2): array
    {
        /** @var array<(int|string), mixed> $merged */
        $merged = $array1;
        foreach ($array2 as $key => $value) {
            if (\is_array($value) && isset($merged[$key]) && \is_array($merged[$key])) {
                $merged[$key] = $this->arrayMergeRecursiveDistinct($merged[$key], $value);
            } else {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $args
     */
    private function clone($args): self
    {
        if (\PHP_VERSION_ID >= 80500) {
            // Leading \ is really important here, to make it work on older PHP versions
            /* @phpstan-ignore-next-line */
            return \clone($this, $args);
        }

        $vars = array_merge(get_object_vars($this), $args);

        return new self(...$vars);
    }

    private static function detectSupportsInteraction(): bool
    {
        if (false !== getenv('CI')) {
            return false;
        }

        if (!\function_exists('stream_isatty')) {
            return false;
        }

        if (!stream_isatty(\STDIN) || !stream_isatty(\STDOUT)) {
            return false;
        }

        // Open it, as the TTY mode does: is_writable() only checks the
        // permissions, and passes without a controlling terminal
        $tty = @fopen('/dev/tty', 'r');
        if (false === $tty) {
            return false;
        }

        fclose($tty);

        return true;
    }
}
