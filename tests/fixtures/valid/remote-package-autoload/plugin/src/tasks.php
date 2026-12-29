<?php

namespace CastorTest\Plugin;

use Castor\Attribute\AsContext;
use Castor\Attribute\AsListener;
use Castor\Attribute\AsTask;
use Castor\Context;
use Castor\Event\BeforeExecuteTaskEvent;
use Castor\Event\ContextCreatedEvent;

use function Castor\context;
use function Castor\io;

#[AsTask(namespace: 'plugin', description: 'A task autoloaded by the plugin', aliases: ['hi'])]
function hello(): void
{
    io()->writeln('Hello from the plugin');
    io()->writeln('Working directory: ' . getcwd());
}

#[AsTask(namespace: 'plugin', description: 'Another task autoloaded by the plugin')]
function lint(): void
{
}

#[AsTask(namespace: 'plugin', description: 'A task for the repository of the plugin only', internal: true)]
function release(): void
{
}

#[AsListener(BeforeExecuteTaskEvent::class)]
function announce(BeforeExecuteTaskEvent $event): void
{
    io()->writeln('[plugin listener] before ' . $event->task->getName() . ' in ' . context()->workingDirectory);
}

#[AsListener(ContextCreatedEvent::class)]
function complete_context(ContextCreatedEvent $event): void
{
    $event->context = $event->context->withData(['completed_by' => 'plugin']);
}

#[AsListener(BeforeExecuteTaskEvent::class, repeatable: true)]
function announce_each_registration(BeforeExecuteTaskEvent $event): void
{
    io()->writeln('[plugin repeatable listener] in ' . context()->workingDirectory);
}

#[AsContext(name: 'plugin-context')]
function plugin_context(): Context
{
    return new Context();
}
