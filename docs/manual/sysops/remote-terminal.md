# Remote terminal (SSH)

How to open the server's Ubuntu terminal from another computer of the office (Linux, macOS or Windows), so that the
system operator can run `./ops.sh` without sitting at the server. Everything here is done once, on the server's
**Windows** (in *PowerShell* run as the administrator) and on each client computer. Nothing changes in the application.

In the examples: `<server>` is the server's computer name, `<user>` its Windows account (an administrator), `<short>`
a short name you choose, `<pc name>` the client computer's name, `192.168.1.10` an address in the office network.

## Which SSH server: Windows' own

Use **Windows' OpenSSH server**, with Ubuntu as its shell. Not an SSH server inside Ubuntu (WSL):

- with WSL's default network (NAT) other computers cannot reach anything that listens inside Ubuntu;
- WSL forwards the ports Ubuntu listens on to Windows' `localhost`, so an SSH server in Ubuntu can take port 22 and
  block Windows' one. If one is installed, switch it off in Ubuntu:
  ```bash
  sudo systemctl disable --now ssh.socket ssh.service
  ```
  (both units: since Ubuntu 22.10 `ssh.socket` listens on port 22 and starts the service when needed; or remove it:
  `sudo apt remove openssh-server`).

**Do not** switch WSL to `networkingMode=mirrored` (in `.wslconfig`) for this: with it, the application's ports
published by Docker Desktop (80, and 8090 of a rehearsal) stopped answering from the other computers while
`localhost` on the server still worked. If it was set: remove the line, `wsl --shutdown`, and start Ubuntu again.

## Install the SSH server on Windows

In *PowerShell* as the administrator. The usual way is:

```powershell
Add-WindowsCapability -Online -Name OpenSSH.Server~~~~0.0.1.0
```

On a computer whose Windows Update is managed centrally (WSUS, as in many schools' networks) this can hang at about
50 %. `dism` shows the reason instead:

```powershell
dism /Online /Add-Capability /CapabilityName:OpenSSH.Server~~~~0.0.1.0
```

Error `0x800f0954` means that the central management blocks it. Then install it with `winget`:

```powershell
winget install Microsoft.OpenSSH.Preview
```

It installs the `sshd` service; its settings are in `C:\ProgramData\ssh\`.

## Start it with Windows, with Ubuntu as the shell

```powershell
Set-Service -Name sshd -StartupType Automatic
Start-Service sshd
New-ItemProperty -Path "HKLM:\SOFTWARE\OpenSSH" -Name DefaultShell -Value "C:\Windows\System32\wsl.exe" -PropertyType String -Force
```

A sign-in now opens Ubuntu, in `/mnt/c/Users/<user>` (Windows' user folder). Go to the code folder first:

```bash
cd ~/electronic_protocol
```

## The firewall and the network

The installation makes a firewall rule for port 22. With `winget` its name is a code in braces (`{…}`). See it:

```powershell
Get-NetFirewallRule | Where-Object { $_.DisplayName -like "*SSH*" } | Format-Table Name, DisplayName, Enabled, Profile
```

It should be `Enabled` `True` and `Profile` `Private` only (never `Public`). To change a rule whose name is in braces,
put the name in single quotes, for example `Set-NetFirewallRule -Name '{…}' -Profile Private`: without quotes
PowerShell takes the braces for a script block.

The server's network must be *Private* (*Settings → Network & internet → Ethernet → Network profile type*).

Check that it listens:

```powershell
netstat -ano | findstr ":22 "
```

A line `TCP 0.0.0.0:22 … LISTENING` is right.

## Sign in with a key, not a password

On each **client** (Linux or macOS, in a terminal), make a key once:

```bash
ssh-keygen -t ed25519 -C "<pc name>"
cat ~/.ssh/id_ed25519.pub
```

The second command prints one line starting with `ssh-ed25519`: the public key. On the **server**, for an
administrator account the keys go in one file for all administrators, `C:\ProgramData\ssh\administrators_authorized_keys`
(not the user's `.ssh` folder). In *PowerShell* as the administrator, at the server:

```powershell
Add-Content -Path C:\ProgramData\ssh\administrators_authorized_keys -Value '<the key line>'
icacls.exe "C:\ProgramData\ssh\administrators_authorized_keys" /inheritance:r /grant "*S-1-5-32-544:F" /grant "*S-1-5-18:F"
```

The `icacls` line is needed: the server ignores the file if others may change it. It names the groups by their
numbers (`*S-1-5-32-544` = Administrators, `*S-1-5-18` = SYSTEM), which are the same in every language of Windows:
on a Greek Windows the name `Administrators` is not found.

The same from the client is possible: sign in with the password (`ssh <user>@<server>.local`), type `powershell.exe`,
then the `Add-Content` line. If it says *access denied*, do it at the server.

**Do not use `ssh-copy-id`**: with Ubuntu as the shell it writes the key into Ubuntu's `~/.ssh`, which Windows' SSH
server does not read.

Check from the client: `ssh <user>@<server>.local` should sign in **without** asking the password.

### Then switch off passwords

When every client signs in with its key, in *PowerShell* as the administrator:

```powershell
(Get-Content C:\ProgramData\ssh\sshd_config) -replace '^#?PasswordAuthentication .*','PasswordAuthentication no' | Set-Content C:\ProgramData\ssh\sshd_config
Restart-Service sshd
```

The restart may cut the session you typed it in: keep a second session open, and try a new sign-in before closing it.

### A short name on the client

In the client's `~/.ssh/config`:

```
Host <short>
    HostName <server>.local
    User <user>
```

Then `ssh <short>` is enough. If the name `<server>.local` is not found, use the server's address
(`HostName 192.168.1.10`).

## What works differently over SSH

- **Commands on the same line** (`ssh <short> "./ops.sh status"`) may not work: Windows passes the command to
  `wsl.exe` in a form it does not take. Sign in, then type the command.
- **Copying files** (`scp`, `sftp`) is served by Windows, not Ubuntu: the paths on the server are Windows paths. A
  relative path starts in `C:\Users\<user>`; an absolute one is written `/C:/Users/<user>/…`. Ubuntu's own folders
  (`~/protocol-backups`, the code folder) are not reachable this way. Windows' `C:\` is `/mnt/c` in Ubuntu, so move
  files through a folder both see, for example `C:\Users\<user>\transfer`:
  ```bash
  # once, signed in to the server (Ubuntu)
  mkdir -p /mnt/c/Users/<user>/transfer
  # on the client
  scp backup.tar.gz <short>:transfer/
  # then, signed in to the server (Ubuntu)
  cp /mnt/c/Users/<user>/transfer/backup.tar.gz ~/
  ```
- **Building the application's image** over SSH stops with *error getting credentials … A specified logon session
  does not exist*: Docker Desktop keeps its logins in Windows' Credential Manager, which a session signed in with a key
  cannot reach. The cure, confirmed on the server with Docker Desktop's WSL integration (compose and buildx found, the
  image rebuilt, the public images pulled without a login): an **empty Docker configuration**. Since SSH is the usual
  way in, set it **once, for good**, signed in over SSH:
  ```bash
  mkdir -p ~/.docker-nocreds && echo '{}' > ~/.docker-nocreds/config.json
  echo 'export DOCKER_CONFIG=$HOME/.docker-nocreds' >> ~/.bashrc
  ```
  Then sign out and in again (a new SSH session) and check: `echo $DOCKER_CONFIG` shows `/home/<user>/.docker-nocreds`.
  From then on `./ops.sh update` builds the image over SSH as well.
  - *What you give up:* a Docker Hub login saved in Docker Desktop is not used in these sessions. The application
    needs none: it uses public images only.
  - *To undo it:* remove the `export DOCKER_CONFIG=…` line from `~/.bashrc` and sign in again.
  - *Only once instead:* put `DOCKER_CONFIG=~/.docker-nocreds` in front of the one command, e.g.
    `DOCKER_CONFIG=~/.docker-nocreds ./ops.sh update --again`.

  `./ops.sh` explains the error and prints these ways on, with the check commands for when in doubt; or run the command
  in the server's own Ubuntu window ([Updates → If a step fails](updates.md#if-a-step-fails)). Updates that do not
  rebuild the image, backups and restores work over SSH in any case.
- **A dropped connection** stops the command that was running in it. An interrupted update is finished with
  `./ops.sh update --again` (it makes a new backup first and runs every step again).

## From outside the office

**Never** forward port 22 from the office router to the server. If the system operator must reach the server from
home, install **Tailscale** (a VPN) on the server's Windows and on the client, and use the server's Tailscale name or
address in `HostName`. See also [Security → Reaching it from outside the office](security.md#reaching-it-from-outside-the-office-only-if-the-owner-decides-so).

## See also

- [Daily operation](daily-operation.md): the SSH service after a restart
- [Updates](updates.md)
- [The `ops.sh` tool](ops-sh.md)
- [Security](security.md)
