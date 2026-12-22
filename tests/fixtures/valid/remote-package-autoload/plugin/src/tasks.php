<?php

namespace CastorTest\Plugin;

use Castor\Attribute\AsContext;
use Castor\Attribute\AsListener;
use Castor\Attribute\AsTask;
use Castor\Context;
use Castor\Event\BeforeExecuteTaskEvent;
use Castor\Event\ContextCreatedEvent;

use function Castor\io;

#[AsTask(namespace: 'plugin', description: 'A task autoloaded by the plugin')]
function hello(): void
{
    io()->writeln('Hello from the plugin');
    io()->writeln('Working directory: ' . getcwd());
}

#[AsListener(BeforeExecuteTaskEvent::class)]
function announce(BeforeExecuteTaskEvent $event): void
{
    io()->writeln('[plugin listener] before ' . $event->task->getName());
}

#[AsListener(ContextCreatedEvent::class)]
function complete_context(ContextCreatedEvent $event): void
{
    $event->context = $event->context->withData(['completed_by' => 'plugin']);
}

#[AsContext(name: 'plugin-context')]
function plugin_context(): Context
{
    return new Context();
}
