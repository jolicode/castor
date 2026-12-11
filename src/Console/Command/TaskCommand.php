<?php

namespace Castor\Console\Command;

use Castor\Attribute\AsArgsAfterOptionEnd;
use Castor\Attribute\AsArgument;
use Castor\Attribute\AsCommandArgument;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsPathArgument;
use Castor\Attribute\AsPathOption;
use Castor\Attribute\AsRawTokens;
use Castor\Console\Application;
use Castor\Console\Input\GetRawTokenTrait;
use Castor\ContextRegistry;
use Castor\Descriptor\TaskDescriptor;
use Castor\Event\AfterExecuteTaskEvent;
use Castor\Event\BeforeExecuteTaskEvent;
use Castor\Exception\FunctionConfigurationException;
use Castor\ExpressionLanguage;
use Castor\Helper\PathHelper;
use Castor\Helper\Slugger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Completion\CompletionInput;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\ErrorHandler\ErrorRenderer\FileLinkFormatter;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;

/** @internal */
#[Exclude]
class TaskCommand extends Command implements SignalableCommandInterface
{
    use GetRawTokenTrait;

    /**
     * @var array<string, string>
     */
    private array $argumentsMap = [];

    public function __construct(
        private readonly TaskDescriptor $taskDescriptor,
        private readonly ExpressionLanguage $expressionLanguage,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ContextRegistry $contextRegistry,
        private readonly Slugger $slugger,
        private readonly Filesystem $fs,
        FileLinkFormatter $fileLinkFormatter,
    ) {
        $taskName = $taskDescriptor->taskAttribute->name;

        if ($taskDescriptor->taskAttribute->namespace) {
            $taskName = $taskDescriptor->taskAttribute->namespace . ':' . $taskName;
        }

        parent::__construct($taskName);

        $this->setDescription($taskDescriptor->taskAttribute->description);
        $this->setAliases($taskDescriptor->taskAttribute->aliases);

        $this->setProcessTitle(Application::NAME . ':' . $taskName);

        $file = $taskDescriptor->function->getFileName();
        $line = $taskDescriptor->function->getStartLine();
        if ($file && $line) {
            $link = $fileLinkFormatter->format($file, $line);
            $this->setHelp('Defined in <href=' . ($link ?: 'file://' . $file) . '>' . $file . ':' . $line . '</>');
        }
    }

    /**
     * @return array<int>
     */
    public function getSubscribedSignals(): array
    {
        return array_keys($this->taskDescriptor->taskAttribute->onSignals);
    }

    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        if (!\array_key_exists($signal, $this->taskDescriptor->taskAttribute->onSignals)) {
            return false;
        }

        return $this->taskDescriptor->taskAttribute->onSignals[$signal]($signal);
    }

    public function isEnabled(): bool
    {
        if (\is_bool($this->taskDescriptor->taskAttribute->enabled)) {
            return $this->taskDescriptor->taskAttribute->enabled;
        }

        return $this->expressionLanguage->evaluate($this->taskDescriptor->taskAttribute->enabled);
    }

    /**
     * @template T of object
     *
     * Returns an array of function attributes.
     *
     * @param class-string<T>|null $name  Name of an attribute class
     * @param int                  $flags сriteria by which the attribute is searched
     *
     * @return \ReflectionAttribute<T>[]
     */
    public function getAttributes(?string $name = null, int $flags = 0): array
    {
        return $this->taskDescriptor->function->getAttributes($name, $flags);
    }

    protected function configure(): void
    {
        if ($this->taskDescriptor->taskAttribute->ignoreValidationErrors) {
            $this->ignoreValidationErrors();
        }

        $argsAfterOptionEndParameters = array_filter(
            $this->taskDescriptor->function->getParameters(),
            static fn (\ReflectionParameter $parameter): bool => (bool) ($parameter->getAttributes(AsArgsAfterOptionEnd::class)[0] ?? null),
        );

        if (\count($argsAfterOptionEndParameters) > 1) {
            throw new FunctionConfigurationException('The "AsArgsAfterOptionEnd" attribute cannot be used on more than one parameter.', $this->taskDescriptor->function);
        }

        foreach ($this->taskDescriptor->function->getParameters() as $parameter) {
            if (($attribute = $parameter->getAttributes(AsRawTokens::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null) && AsArgsAfterOptionEnd::class !== $attribute->getName()) {
                $this->ignoreValidationErrors();

                continue;
            }

            $isArgsAfterOptionEnd = (bool) ($parameter->getAttributes(AsArgsAfterOptionEnd::class)[0] ?? null);
            $taskArgumentAttribute = $parameter->getAttributes(AsCommandArgument::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;

            if ($taskArgumentAttribute) {
                $taskArgumentAttribute = $taskArgumentAttribute->newInstance();
            } elseif ($parameter->isOptional() && !$isArgsAfterOptionEnd) {
                $taskArgumentAttribute = new AsOption();
            } else {
                $taskArgumentAttribute = new AsArgument();
            }

            $name = $this->setParameterName($parameter, $taskArgumentAttribute->name);
            $enumClass = $this->getBackedEnumClass($parameter);

            try {
                if ($taskArgumentAttribute instanceof AsArgument) {
                    if ($parameter->isOptional() || $isArgsAfterOptionEnd) {
                        $mode = InputArgument::OPTIONAL;
                    } else {
                        $mode = InputArgument::REQUIRED;
                    }
                    if (($type = $parameter->getType()) instanceof \ReflectionNamedType && 'array' === $type->getName()) {
                        $mode |= InputArgument::IS_ARRAY;
                    }

                    $this->addArgument(
                        $name,
                        $mode,
                        $this->getParameterDescription($taskArgumentAttribute->description, $enumClass),
                        $parameter->isOptional() ? $this->getDefaultValue($parameter) : ($isArgsAfterOptionEnd ? [] : null),
                        $this->getSuggestedValues($taskArgumentAttribute, $enumClass),
                    );
                } elseif ($taskArgumentAttribute instanceof AsOption) {
                    if ('verbose' === $name) {
                        throw new FunctionConfigurationException('You cannot re-define a "verbose" option. But you can use "output()->isVerbose()" in your code instead.', $this->taskDescriptor->function);
                    }

                    $mode = $taskArgumentAttribute->mode;
                    $defaultValue = $parameter->isOptional() ? $this->getDefaultValue($parameter) : null;

                    if (!$mode) {
                        if (($type = $parameter->getType()) instanceof \ReflectionNamedType && 'bool' === $type->getName()) {
                            $mode |= InputOption::VALUE_NONE;
                            // Fix Symfony limitation: "Cannot set a default value when using InputOption::VALUE_NONE mode.
                            $defaultValue = null;
                        } elseif ($enumClass) {
                            // An enum option without a value would be null, which is never a case of the enum
                            $mode = InputOption::VALUE_REQUIRED;
                        } else {
                            $mode = InputOption::VALUE_OPTIONAL;
                        }
                    }

                    $this->addOption(
                        $name,
                        $taskArgumentAttribute->shortcut,
                        $mode,
                        $this->getParameterDescription($taskArgumentAttribute->description, $enumClass),
                        $defaultValue,
                        $this->getSuggestedValues($taskArgumentAttribute, $enumClass),
                    );
                }
            } catch (LogicException $e) {
                throw new FunctionConfigurationException(\sprintf('The argument "%s" cannot be configured: "%s".', $parameter->getName(), $e->getMessage()), $this->taskDescriptor->function, $e);
            }
        }
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        $this->validateArgsAfterOptionEnd($input);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $args = [];

        foreach ($this->taskDescriptor->function->getParameters() as $parameter) {
            if ($asRawToken = $parameter->getAttributes(AsRawTokens::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null) {
                $args[] = $this->getRawTokens($input, AsArgsAfterOptionEnd::class === $asRawToken->getName());

                continue;
            }

            $name = $this->getParameterName($parameter);
            if ($input->hasArgument($name)) {
                $args[] = $this->getArgumentValue($input, $parameter, $name);

                continue;
            }

            $args[] = $this->getOptionValue($input, $parameter, $name);
        }

        try {
            $function = $this->taskDescriptor->function->getClosure();
            // @phpstan-ignore function.alreadyNarrowedType
            if (!\is_callable($function)) {
                throw new \LogicException('The function is not a callable.');
            }

            $initialContext = $this->contextRegistry->getCurrentContext();

            try {
                if ($this->taskDescriptor->workingDirectory) {
                    $this->contextRegistry->setCurrentContext(
                        $initialContext->withWorkingDirectory($this->taskDescriptor->workingDirectory)
                    );
                }

                $this->eventDispatcher->dispatch(new BeforeExecuteTaskEvent($this));

                $result = $function(...$args);

                $this->eventDispatcher->dispatch(new AfterExecuteTaskEvent($this, $result));
            } finally {
                $this->contextRegistry->setCurrentContext($initialContext);
            }
        } catch (\Error $e) {
            $castorFunctions = array_filter(get_defined_functions()['user'], static fn (string $functionName): bool => str_starts_with($functionName, 'castor\\'));
            $castorFunctionsWithoutNamespace = array_map(static fn (string $functionName): string => substr($functionName, \strlen('castor\\')), $castorFunctions);
            foreach ($castorFunctionsWithoutNamespace as $function) {
                if ("Call to undefined function {$function}()" === $e->getMessage()) {
                    throw new \LogicException(\sprintf('Call to undefined function %s(). Did you forget to import it? Try to add "use function Castor\%s;" in top of "%s" file.', $function, $function, $this->taskDescriptor->function->getFileName()), 0, $e);
                }
            }

            throw $e;
        }

        if (null === $result) {
            return Command::SUCCESS;
        }

        if (\is_int($result)) {
            return $result;
        }

        return Command::SUCCESS;
    }

    /**
     * Tokens placed after the first "--" belong exclusively to the
     * AsArgsAfterOptionEnd argument. Symfony's own binding/validation does
     * not know about that rule (it happily lets a trailing array argument
     * swallow extra tokens, or lets required arguments be filled from
     * tokens located after "--"), so we replay the tokens preceding "--"
     * (or all of them, when there is no "--") against a definition that
     * excludes the AsArgsAfterOptionEnd argument. This reuses Symfony's own
     * parser to get correctly worded "not enough arguments" / "too many
     * arguments" errors.
     */
    private function validateArgsAfterOptionEnd(InputInterface $input): void
    {
        if (!$input instanceof ArgvInput) {
            return;
        }

        $rawArgumentNames = [];
        foreach ($this->taskDescriptor->function->getParameters() as $parameter) {
            if ($parameter->getAttributes(AsArgsAfterOptionEnd::class)[0] ?? null) {
                $rawArgumentNames[] = $this->getParameterName($parameter);
            }
        }

        if (!$rawArgumentNames) {
            return;
        }

        $tokens = $this->getRawArgvTokens($input);

        $delimiterIndex = array_search('--', $tokens, true);
        $tokensBeforeDelimiter = false === $delimiterIndex ? $tokens : \array_slice($tokens, 0, $delimiterIndex);

        $definition = clone $this->getDefinition();
        $arguments = $definition->getArguments();
        foreach ($rawArgumentNames as $name) {
            unset($arguments[$name]);
        }
        $definition->setArguments($arguments);

        new ArgvInput(['castor', ...$tokensBeforeDelimiter], $definition);
    }

    private function setParameterName(\ReflectionParameter $parameter, ?string $name): string
    {
        $name = $this->slugger->slug($name ?? $parameter->getName());

        $this->argumentsMap[$parameter->getName()] = $name;

        return $name;
    }

    private function getParameterName(\ReflectionParameter $parameter): string
    {
        return $this->argumentsMap[$parameter->getName()];
    }

    private function getArgumentValue(InputInterface $input, \ReflectionParameter $parameter, string $name): mixed
    {
        $value = $input->getArgument($name);
        $enumClass = $this->getBackedEnumClass($parameter);

        // null is passed as is, to a nullable parameter
        if (!$enumClass || null === $value) {
            return $value;
        }

        return $this->getEnumCase($enumClass, $value)
            ?? throw new InvalidArgumentException(\sprintf('The value "%s" is not valid for the "%s" argument. Supported values are "%s".', $value, $name, implode('", "', $this->getEnumValues($enumClass))));
    }

    private function getOptionValue(InputInterface $input, \ReflectionParameter $parameter, string $name): mixed
    {
        $value = $input->getOption($name);
        $enumClass = $this->getBackedEnumClass($parameter);

        // null is passed as is, to a nullable parameter
        if (!$enumClass || null === $value) {
            return $value;
        }

        return $this->getEnumCase($enumClass, $value)
            ?? throw new InvalidOptionException(\sprintf('The value "%s" is not valid for the "%s" option. Supported values are "%s".', $value, $name, implode('", "', $this->getEnumValues($enumClass))));
    }

    /**
     * @return class-string<\BackedEnum>|null
     */
    private function getBackedEnumClass(\ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();

        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin() || !is_subclass_of($type->getName(), \BackedEnum::class)) {
            return null;
        }

        return $type->getName();
    }

    /**
     * @param class-string<\BackedEnum> $enumClass
     *
     * @return list<string>
     */
    private function getEnumValues(string $enumClass): array
    {
        return array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enumClass::cases());
    }

    /**
     * @param class-string<\BackedEnum> $enumClass
     */
    private function getEnumCase(string $enumClass, mixed $value): ?\BackedEnum
    {
        if (!\is_scalar($value)) {
            return null;
        }

        // The values are compared as strings: the typed values are strings, even
        // for an int-backed enum, and the default value is the one of the case
        foreach ($enumClass::cases() as $case) {
            if ((string) $case->value === (string) $value) {
                return $case;
            }
        }

        return null;
    }

    private function getDefaultValue(\ReflectionParameter $parameter): mixed
    {
        $defaultValue = $parameter->getDefaultValue();

        return $defaultValue instanceof \BackedEnum ? $defaultValue->value : $defaultValue;
    }

    /**
     * @param class-string<\BackedEnum>|null $enumClass
     */
    private function getParameterDescription(string $description, ?string $enumClass): string
    {
        if (!$enumClass) {
            return $description;
        }

        return ltrim(\sprintf('%s [possible values: %s]', $description, implode(', ', $this->getEnumValues($enumClass))));
    }

    /**
     * @param class-string<\BackedEnum>|null $enumClass
     *
     * @return array<string>|\Closure
     */
    private function getSuggestedValues(AsArgument|AsOption $attribute, ?string $enumClass): array|\Closure
    {
        if ($attribute instanceof AsPathArgument || $attribute instanceof AsPathOption) {
            $directory = $attribute->directory;
            $filter = $attribute->filter;

            return \Closure::fromCallable(function (CompletionInput $input) use ($directory, $filter): array {
                $rootDir = PathHelper::getRoot();

                $baseDir = $rootDir;
                if (null !== $directory) {
                    $baseDir = $this->fs->isAbsolutePath($directory)
                        ? $directory
                        : "{$rootDir}/{$directory}";
                }

                $value = $input->getCompletionValue();

                // If no value is typed, we suggest items in the base directory
                if (!$value || '.' === $value) {
                    return $this->getPathSuggestions($baseDir, '', $filter);
                }

                $path = $value;

                // If the currently typed value is not an absolute path, we resolve it against the base directory
                if (!$this->fs->isAbsolutePath($value)) {
                    $path = "{$baseDir}/{$value}";
                }

                // If the typed value exists and is a directory, we will suggest items in that directory
                if ($this->fs->exists($path) && is_dir($path) && is_readable($path) && !str_ends_with($value, '.')) {
                    return $this->getPathSuggestions($path, rtrim($value, '/\\') . \DIRECTORY_SEPARATOR, $filter);
                }

                $parentDir = \dirname($path);

                // If the "parent directory" of the currently typed value does not exist, there is nothing to suggest
                if (!$this->fs->exists($parentDir) || !is_dir($parentDir) || !is_readable($parentDir)) {
                    return [];
                }

                // If the user typed "foo/b":
                // - $value will be "foo/b"
                // - $path wil be "/path/to/castor/project/foo/b"
                // - $parentDir will be "/path/to/castor/project/foo"
                //
                // So we want to:
                // - suggest items in the $parentDir directory
                // - but items should be relative to typed value and start with "foo/"
                $baseValue = mb_substr($value, 0, 1 + mb_strlen($value) - mb_strlen(str_replace($parentDir, '', $path)));

                return $this->getPathSuggestions($parentDir, $baseValue, $filter);
            });
        }

        if (!$attribute->autocomplete) {
            return $enumClass ? $this->getEnumValues($enumClass) : [];
        }

        if (\is_array($attribute->autocomplete)) {
            // @phpstan-ignore return.type (bug phpstan)
            return $attribute->autocomplete;
        }

        // @phpstan-ignore booleanNot.alwaysFalse
        if (!\is_callable($attribute->autocomplete)) {
            throw new FunctionConfigurationException(\sprintf('The value provided in the "autocomplete" option on parameter "%s" is not callable.', $attribute->name), $this->taskDescriptor->function);
        }

        return \Closure::fromCallable($attribute->autocomplete);
    }

    /**
     * @param string|array<string>|null $filter A glob pattern or array of glob patterns to filter file suggestions
     *
     * @return array<string>
     */
    private function getPathSuggestions(string $path, string $baseValue, string|array|null $filter = null): array
    {
        $items = scandir($path);

        if (false === $items) {
            return [];
        }

        $filters = null !== $filter ? (array) $filter : null;

        return array_map(
            static fn (string $item): string => $baseValue . $item . (is_dir("{$path}/{$item}") ? \DIRECTORY_SEPARATOR : ''),
            array_filter(
                $items,
                static function (string $item) use ($path, $filters): bool {
                    if ('.' === $item || '..' === $item) {
                        return false;
                    }

                    if (is_dir("{$path}/{$item}")) { // directories are always shown to allow navigation
                        return true;
                    }

                    if (null === $filters) {
                        return true;
                    }

                    foreach ($filters as $pattern) {
                        if (fnmatch($pattern, $item)) {
                            return true;
                        }
                    }

                    return false;
                },
            ),
        );
    }
}
