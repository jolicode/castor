<?php

namespace Castor\Tests\Console\Command;

use Castor\Attribute\AsArgument;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;
use Castor\Console\Command\TaskCommand;
use Castor\ContextRegistry;
use Castor\Descriptor\TaskDescriptor;
use Castor\Event\AfterExecuteTaskEvent;
use Castor\ExpressionLanguage;
use Castor\Helper\Slugger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\ErrorHandler\ErrorRenderer\FileLinkFormatter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\String\Slugger\AsciiSlugger;

class TaskCommandEnumTest extends TestCase
{
    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideValidValues')]
    public function testValidValues(\Closure $task, array $input, mixed $expected): void
    {
        $result = null;
        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addListener(AfterExecuteTaskEvent::class, static function (AfterExecuteTaskEvent $event) use (&$result): void {
            $result = $event->result;
        });

        new CommandTester($this->createCommand($task, $eventDispatcher))->execute($input);

        $this->assertSame($expected, $result);
    }

    public static function provideValidValues(): \Generator
    {
        yield 'argument' => [static fn (Environment $environment) => $environment, ['environment' => 'prod'], Environment::Prod];
        yield 'int-backed argument' => [static fn (Level $level) => $level, ['level' => '2'], Level::High];
        yield 'argument with default' => [static fn (#[AsArgument] Environment $environment = Environment::Dev) => $environment, [], Environment::Dev];
        yield 'option' => [static fn (Environment $environment = Environment::Dev) => $environment, ['--environment' => 'prod'], Environment::Prod];
        yield 'option with default' => [static fn (Environment $environment = Environment::Dev) => $environment, [], Environment::Dev];
        yield 'int-backed option with default' => [static fn (Level $level = Level::Low) => $level, [], Level::Low];
        yield 'nullable option' => [static fn (?Environment $environment = null) => $environment, [], null];
    }

    /**
     * @param array<string, mixed>     $input
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('provideInvalidValues')]
    public function testInvalidValues(\Closure $task, array $input, string $exception, string $message): void
    {
        $tester = new CommandTester($this->createCommand($task, new EventDispatcher()));

        $this->expectException($exception);
        $this->expectExceptionMessage($message);

        $tester->execute($input);
    }

    public static function provideInvalidValues(): \Generator
    {
        yield 'argument' => [static fn (Environment $environment) => $environment, ['environment' => 'staging'], InvalidArgumentException::class, 'The value "staging" is not valid for the "environment" argument. Supported values are "dev", "prod".'];
        yield 'int-backed argument' => [static fn (Level $level) => $level, ['level' => 'high'], InvalidArgumentException::class, 'The value "high" is not valid for the "level" argument. Supported values are "1", "2".'];
        yield 'int-backed argument written as a float' => [static fn (Level $level) => $level, ['level' => '1.0'], InvalidArgumentException::class, 'The value "1.0" is not valid for the "level" argument. Supported values are "1", "2".'];
        yield 'option' => [static fn (Environment $environment = Environment::Dev) => $environment, ['--environment' => 'staging'], InvalidOptionException::class, 'The value "staging" is not valid for the "environment" option. Supported values are "dev", "prod".'];
        yield 'option without value' => [static fn (Environment $environment = Environment::Dev) => $environment, ['--environment' => null], InvalidOptionException::class, 'The "--environment" option requires a value.'];
    }

    public function testDescription(): void
    {
        $command = $this->createCommand(static fn (
            Level $level,
            #[AsOption(description: 'The environment')]
            Environment $environment = Environment::Dev,
        ) => null, new EventDispatcher());

        $this->assertSame('[possible values: 1, 2]', $command->getDefinition()->getArgument('level')->getDescription());
        $this->assertSame('The environment [possible values: dev, prod]', $command->getDefinition()->getOption('environment')->getDescription());
    }

    private function createCommand(\Closure $task, EventDispatcher $eventDispatcher): TaskCommand
    {
        return new TaskCommand(
            new TaskDescriptor(new AsTask('task'), new \ReflectionFunction($task)),
            $this->createStub(ExpressionLanguage::class),
            $eventDispatcher,
            $this->createStub(ContextRegistry::class),
            new Slugger(new AsciiSlugger()),
            new Filesystem(),
            new FileLinkFormatter(),
        );
    }
}

enum Environment: string
{
    case Dev = 'dev';
    case Prod = 'prod';
}

enum Level: int
{
    case Low = 1;
    case High = 2;
}
