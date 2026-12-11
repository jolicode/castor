---
description: >
  Learn how to use Castor's `ssh_run`, `ssh_upload`, and `ssh_download`
  functions to execute commands on remote servers and transfer files via SCP,
  with detailed parameter explanations.
---

# SSH and remote servers

Castor provide several `ssh_*` functions to run SSH commands on remote servers
or upload/download files through SCP.

## Common parameters

The following parameters are common to all of the `ssh_*()` functions:

- `$host` (string): Host to connect to.
- `$user` (string): Optional user to connect with.
- `$ssh_options` (array): Optional configuration of the connexion.
- `$context` (Context): Optional context to run the SSH client with. By
  default, it is the current context, without its `quiet`, `allowFailure`,
  `notify` and `timeout` options. The TTY and the PTY are always disabled: the
  SSH client handles the terminal.

```php
ssh_run('ls -alh', host: 'server-1.example.com', context: context(quiet: true, timeout: 30));
```

> [!NOTE]
> The `quiet`, `allowFailure`, `notify` and `timeout` arguments of the `ssh_*()`
> functions are deprecated: give these options to the context instead. A given
> context is used as is, so set the four options to keep the previous behavior:
> `context(quiet: true, allowFailure: false, notify: null, timeout: null)`.

The `ssh_options` argument supports the following options:

- `port` (int): port to use to connect to the remote server (default: 22)
- `path_private_key` (string): path to the private key to use to connect to the
remote server
- `jump_host` (string): host to use as a jump host
- `multiplexing_control_path` (string): path to the control socket for
multiplexing connections
- `multiplexing_control_persist` (string): whether to persist the control socket
for multiplexing connections or idle time after which the backgrounded master
connection will automatically terminate (default: no)
- `enable_strict_check` (bool): whether to enable strict host key checking
  (default: true)
- `password_authentication` (bool): whether to use password authentication
  (default: false)

> [!NOTE]
> The host, the user and the options are placed on the `ssh` command line as
> they are: Castor refuses a value that is empty or contains a whitespace or a
> shell metacharacter (`;`, `&`, `|`, `$`, quotes, ...), so a value coming from
> user input cannot turn into a local command. The `path` given to `ssh_run()`
> is quoted for the remote shell, a leading `~` is still expanded.

## The `ssh_run()` function

Castor supports running commands on remote servers through SSH with the
`ssh_run()` function:

```php
use Castor\Attribute\AsTask;

use function Castor\ssh_run;

#[AsTask()]
function ls(): void
{
    // List content of /var/www directory on the remote server
    ssh_run('ls -alh', host: 'server-1.example.com', user: 'debian', sshOptions: [
        'port' => 2222,
    ], path: '/var/www');
}
```

## Upload and download files

Castor provides 2 functions `ssh_upload()` and `ssh_download()` to exchange files
between localhost and a remote server:

### The `ssh_upload()` function

```php
use function Castor\ssh_upload;

#[AsTask()]
function upload_file(): void
{
    ssh_upload('/tmp/test.html', '/var/www/index.html', host: 'server-1.example.com', user: 'debian');
}
```

### The `ssh_download()` function

```php
use function Castor\ssh_download;

#[AsTask()]
function download_file(): void
{
    ssh_download('/tmp/test.html', '/var/www/index.html', host: 'server-1.example.com', user: 'debian');
}
```
