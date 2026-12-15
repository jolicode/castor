---
description: >
  Learn how to use the tasks and listeners of a Castor plugin with
  `register_plugin()`, prefix and filter its tasks and listeners, and how to
  write a plugin.
---

# Plugins

A plugin is a Composer package giving tasks and listeners to the projects using
it. Requiring a package in `castor.composer.json` (see
[remote packages](remote-imports.md)) only gives its functions and classes:
its tasks and listeners are exposed once you register it.

## Using a plugin

Require the package, then register it in your `castor.php` file with the
`register_plugin()` function:

```bash
castor composer require vendor/package
```

```php
use function Castor\register_plugin;

register_plugin('vendor/package');
```

When the package is a plugin, `castor composer require` offers to add this call
to your `castor.php` file for you. When it cannot (no `castor.php` file, no
interaction, or code it cannot change safely), it prints the lines to add.
`castor composer remove` does not remove the call: remove it yourself.

`register_plugin()` exposes the tasks and the listeners of the files the plugin
autoloads. The `castor.php` file of the plugin and its contexts are the ones of
its own repository, to work on it: they are not loaded.

> [!NOTE]
> `register_plugin()` takes the name of the package, without `composer://`. The
> package must be required, in the `castor.composer.json` file of the project or
> of a [mounted directory](mount.md): Castor stops with an error otherwise.

### Prefixing the tasks of a plugin

The `namespacePrefix` argument is prepended to the namespace of the tasks of
the plugin, to avoid conflicts with your own tasks, or the ones of another
plugin:

```php
use function Castor\register_plugin;

register_plugin('vendor/package', namespacePrefix: 'app');
```

A task `qa:lint` of the plugin is then available as `app:qa:lint`, and its
alias `lint` as `app:lint`. The listeners of the plugin keep listening to the
same events.

A plugin registered by a [mounted directory](mount.md) gets the prefix of the
directory too, like its own tasks: registered with the prefix `app` by a
directory mounted with the prefix `shop`, the task is available as
`shop:app:qa:lint`.

> [!NOTE]
> The listeners of the plugin see the prefixed names of its tasks: a listener
> checking the name of a task, like `qa:lint`, gets `app:qa:lint` instead.

### Keeping only some tasks and listeners of a plugin

The `taskFilter` argument decides which tasks of the plugin the project keeps.
`TaskFilter::only()` keeps the tasks matching one of the patterns, and
`TaskFilter::except()` the ones matching none of them:

```php
use Castor\TaskFilter;

use function Castor\register_plugin;

register_plugin('vendor/package', taskFilter: TaskFilter::only('qa:*'));
register_plugin('vendor/other', taskFilter: TaskFilter::except('docker:build', 'docker:push'));
```

The patterns match the full name of the task, before the prefix of the plugin:
`*` matches any characters, `:` included.

The filter can also be a callback, which receives the `AsTask` attribute of each
task, and returns whether to keep it:

```php
use Castor\Attribute\AsTask;

use function Castor\register_plugin;

register_plugin('vendor/package', taskFilter: fn (AsTask $task): bool => 'qa' === $task->namespace);
```

The `listenerFilter` argument does the same for the listeners of the plugin:
a callback receiving the `AsListener` attribute and the function of each
listener, and returning whether to keep it:

```php
use Castor\Attribute\AsListener;

use function Castor\register_plugin;

register_plugin('vendor/package', listenerFilter: fn (AsListener $listener, \ReflectionFunction $function): bool => 'Vendor\Package\notify' !== $function->getName());
```

### Working directory

The tasks of a plugin run in the working directory of the context, like your
own tasks. Unlike with [`mount()`](mount.md), they do not run in the directory
of the package, which lives in `.castor/vendor/`: a plugin knows that it is a
package, and uses `__DIR__` to reach its own files.

The `mount` argument gives them another working directory, relative to the
project, like a directory of a monorepo. The listeners of the plugin get it too,
in the context they read:

```php
use function Castor\register_plugin;

register_plugin('vendor/package', mount: 'apps/shop');
```

### Registering a plugin several times

A plugin can be registered several times, like once per application of a
monorepo, each time with its own prefix, task filter and mount:

```php
use function Castor\register_plugin;

register_plugin('vendor/package', namespacePrefix: 'shop', mount: 'apps/shop');
register_plugin('vendor/package', namespacePrefix: 'blog', mount: 'apps/blog');
```

Registering it again with the same prefix stops Castor with an error, like a
task or an alias of the plugin already defined by the project or by another
plugin, whatever the order of the calls: give each registration its own prefix,
or filter the tasks of the plugin.

PHP defines a function only once, so the listeners of the plugin are added by
its first registration, with its working directory. A listener the plugin marks
as `repeatable` is added by each registration instead, with the working
directory of each (see [writing a plugin](#writing-a-plugin)).

### Disabling plugins

With the `--no-remote` option, or the `CASTOR_NO_REMOTE` environment variable,
the remote packages are neither installed nor loaded, and `register_plugin()`
loads nothing and logs a warning on each run (see [preventing remote imports](remote-imports.md#preventing-remote-imports)).

## Writing a plugin

A plugin is a Composer package like any other: declare its functions, its
classes, and the files of its tasks and listeners in the `autoload` section of
its `composer.json` file. It does not need a `castor.php` file.

```json
{
    "name": "vendor/package",
    "type": "castor-plugin",
    "autoload": {
        "psr-4": {
            "Vendor\\Package\\": "src/"
        },
        "files": [
            "src/functions.php"
        ]
    }
}
```

What the package autoloads is what it exposes: keep the tasks you use to work
on the plugin in its `castor.php` file, or in the files it imports.

A task the plugin autoloads but only uses in its own repository, to release it
for instance, can be marked as internal: it is never exposed to the projects
registering the plugin.

```php
use Castor\Attribute\AsTask;

#[AsTask(internal: true)]
function release(): void
{
    // ...
}
```

A listener acting on the working directory of the tasks of the plugin, like a
check before running them, can be marked as `repeatable`: when a project
registers the plugin several times, it is added for each registration, with its
working directory.

```php
use Castor\Attribute\AsListener;
use Castor\Event\BeforeExecuteTaskEvent;

#[AsListener(BeforeExecuteTaskEvent::class, repeatable: true)]
function check_environment(BeforeExecuteTaskEvent $event): void
{
    // ...
}
```

> [!NOTE]
> The functions and the classes of the package are available as soon as a
> project requires it, even without registering it: a function with the
> `AsTask` attribute is just a function until then.

### The `castor-plugin` type

The `castor-plugin` type is for the repository of the plugin, where you run its
tasks while working on it: when there is no `castor.composer.json` file, Castor
uses the `composer.json` file of a package of this type instead. It installs the
packages of its `require` and `require-dev` sections in `.castor/vendor/`, locks
them in a `castor.composer.lock` file, and autoloads the files of the package from there,
as in a project requiring it. `castor composer` works on this file too.

`castor composer require` also uses this type to know that a package is a
plugin, and offer to register it.

Its `require-dev` section is installed too, as for any root package: the tasks
of the repository can use these packages. When one of them cannot be installed
with the packages bundled with Castor, like a tool requiring another version of
a Symfony component, Castor stops with an error: list the packages the tasks
need in a `castor.composer.json` file instead, as in any other project. Castor
then installs the plugin itself from its own directory, with these packages, so
that its tasks are there as in a project requiring it: there is no need to
require the plugin in this file.

## Migrating from `import()` and `mount()`

Before Castor 1.10, a package was loaded with `import('composer://vendor/package')`
or `mount('composer://vendor/package')`. Both are deprecated, and removed in
Castor 2.0:

| Before                                                   | After                                                                                     |
|----------------------------------------------------------|-------------------------------------------------------------------------------------------|
| `import('composer://vendor/package')`                    | `register_plugin('vendor/package')`                                                       |
| `import('composer://vendor/package', file: 'tasks.php')` | `register_plugin('vendor/package')`, once the package autoloads `tasks.php`               |
| `mount('composer://vendor/package', 'app')`              | `register_plugin('vendor/package', namespacePrefix: 'app')`                               |

Until Castor 2.0, they keep their behavior: they load the `castor.php` file of
the package (or the `file` given) and its contexts, and `mount()` runs its tasks
in the directory of the package. `register_plugin()` does none of this: what a
plugin exposes is what it autoloads.
