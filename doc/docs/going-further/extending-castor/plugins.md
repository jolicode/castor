---
description: >
  Learn how to use the tasks and listeners of a Castor plugin with
  `register_plugin()`, prefix its tasks, and how to write a plugin.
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

`register_plugin()` exposes the tasks and the listeners of the files the plugin
autoloads. The `castor.php` file of the plugin and its contexts are the ones of
its own repository, to work on it: they are not loaded.

> [!NOTE]
> `register_plugin()` takes the name of the package, without `composer://`. The
> package must be required, in the `castor.composer.json` file of the project or
> of a [mounted directory](mount.md): Castor stops with an error otherwise.
> Registering a plugin again does nothing.

### Prefixing the tasks of a plugin

The `prefix` argument is prepended to the namespace of the tasks of the plugin,
to avoid conflicts with your own tasks, or the ones of another plugin:

```php
use function Castor\register_plugin;

register_plugin('vendor/package', prefix: 'app');
```

A task `qa:lint` of the plugin is then available as `app:qa:lint`. Like with
[`mount()`](mount.md), only the namespace of the tasks changes: the names of
the listeners and the aliases of the tasks are left as they are.

A plugin is registered once, with a single prefix: registering it again with
another prefix stops Castor with an error.

### Working directory

The tasks of a plugin run in the working directory of the context, like your
own tasks. Unlike with [`mount()`](mount.md), they do not run in the directory
of the package, which lives in `.castor/vendor/`: a plugin knows that it is a
package, and uses `__DIR__` to reach its own files.

### Disabling plugins

With the `--no-remote` option, or the `CASTOR_NO_REMOTE` environment variable,
the remote packages are neither installed nor loaded, and `register_plugin()`
does nothing (see [preventing remote imports](remote-imports.md#preventing-remote-imports)).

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

> [!NOTE]
> The functions and the classes of the package are available as soon as a
> project requires it, even without registering it: a function with the
> `AsTask` attribute is just a function until then.

A project importing the package with `import('composer://vendor/package')`
instead also gets the tasks, contexts and listeners of the files it autoloads.
When they are meant to be there as soon as the package is required, set
`extra.castor.expose-without-import` to `true` in its `composer.json` file.
Projects requiring it can then no longer leave them out.

```json
{
    "extra": {
        "castor": {
            "expose-without-import": true
        }
    }
}
```

### The `castor-plugin` type

The `castor-plugin` type is for the repository of the plugin, where you run its
tasks while working on it: when there is no `castor.composer.json` file, Castor
uses the `composer.json` file of a package of this type instead. It installs the
packages of its `require` section in `.castor/vendor/`, locks them in a
`castor.composer.lock` file, and autoloads the files of the package from there,
as in a project requiring it. `castor composer` works on this file too.

Its `require-dev` section is left out: the tools you use to work on the package
run from the usual `vendor/` directory, locked by its `composer.lock` file.

## Migrating from `import()` and `mount()`

Before Castor 1.10, a package was loaded with `import('composer://vendor/package')`
or `mount('composer://vendor/package')`. Both are deprecated, and removed in
Castor 2.0:

| Before                                                   | After                                                                                     |
|----------------------------------------------------------|-------------------------------------------------------------------------------------------|
| `import('composer://vendor/package')`                    | `register_plugin('vendor/package')`                                                       |
| `import('composer://vendor/package', file: 'tasks.php')` | `register_plugin('vendor/package')`, once the package autoloads `tasks.php`               |
| `mount('composer://vendor/package', 'app')`              | `register_plugin('vendor/package', prefix: 'app')`                                        |

Until Castor 2.0, they keep their behavior: they load the `castor.php` file of
the package (or the `file` given) and its contexts, and `mount()` runs its tasks
in the directory of the package. `register_plugin()` does none of this: what a
plugin exposes is what it autoloads.
