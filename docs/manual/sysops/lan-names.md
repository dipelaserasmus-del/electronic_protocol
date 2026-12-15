# The office's names: theseus.protokollo.local and ariadne.protokollo.local

The users can open the two applications by name instead of by the server's IP address:

| Application | Address |
|---|---|
| ΘΗΣΕΑΣ (this application) | `http://theseus.protokollo.local` |
| ΑΡΙΑΔΝΗ (the archive of old years) | `http://ariadne.protokollo.local:8088` |

The names are written into each PC's **hosts file**, a list of names that Windows reads before it asks any DNS
server. So they work without a DNS server, and **even when the internet connection is down**. Nothing has to be set
up at the router or at sch.gr. The names are optional: the IP address (e.g. `http://192.168.1.10`) and the server's
Windows name keep working.

This page is written for Windows 10 and 11 PCs. Both names lead to the same server: ΘΗΣΕΑΣ answers on port 80 and
ΑΡΙΑΔΝΗ on its own port, 8088. There is no other web server in front of them.

- [Before you start: a fixed address](#before-you-start-a-fixed-address)
- [1. The names on each PC](#1-the-names-on-each-pc)
- [2. The settings on the server](#2-the-settings-on-the-server)
- [3. Check](#3-check)
- [When the server's address changes](#when-the-servers-address-changes)
- [Taking the names away](#taking-the-names-away)
- [Troubleshooting](#troubleshooting)

## Before you start: a fixed address

Every PC's hosts file points at the server's IP address, so that address must never change. A server that gets its
address from the router (DHCP) may get another one some day. Either:

- ask whoever manages the router (in a sch.gr school, usually the network's technical support) to **reserve** the
  server's current address for it; or
- give the server a **static** address outside the range the router hands out: *Settings → Network & internet →
  Ethernet → IP assignment → Edit → Manual*, IPv4 on: the address, the mask (usually `255.255.255.0`), the gateway
  (the router's address) and, as DNS, the router's address again, so the internet keeps working.

`ipconfig` on the server shows the address (line *IPv4 Address*).

## 1. The names on each PC

Do this once on **every PC** that uses the applications, **the server too**. It needs an administrator of that PC.

1. Copy the two files `protokollo-hosts.cmd` and `protokollo-hosts.ps1` from the code folder's `tools\windows` onto a
   USB stick (from Windows the folder is `\\wsl$\Ubuntu\home\<your user>\electronic_protocol\tools\windows`). Keep
   the two files together.
2. On the PC, double-click `protokollo-hosts.cmd` and answer *Yes* when Windows asks whether it may make changes.
3. Type the server's fixed address and press Enter. The window says
   `Done: on this PC theseus.protokollo.local and ariadne.protokollo.local now mean …`. Press a key to close it.

The same in *PowerShell as administrator*, in the folder of the two files:

```powershell
powershell -ExecutionPolicy Bypass -File protokollo-hosts.ps1 -ServerAddress 192.168.1.10
```

What the tool does: it adds two lines to `C:\Windows\System32\drivers\etc\hosts`, under the line
`# theseus / ariadne: protokollo-hosts.ps1 (P20)`, and leaves every other line as it was. Run it again and nothing is
doubled; run it with another address and the old lines are replaced. The first time, it keeps the file as it was in
`hosts.before-protokollo` next to it. It also makes Windows forget the names' old answers, so they work at once.

If the organisation does not allow PowerShell scripts on a PC, add the two lines by hand: *Notepad*, run as
administrator, open `C:\Windows\System32\drivers\etc\hosts` (file type *All files*), add at the end

```
192.168.1.10 theseus.protokollo.local
192.168.1.10 ariadne.protokollo.local
```

with the server's address, and save.

## 2. The settings on the server

1. **ΘΗΣΕΑΣ's `.env`** (in the code folder, [Configuration](configuration.md)):
   ```
   APP_URL=http://theseus.protokollo.local
   APP_EXTRA_HOSTS=192.168.1.10,PROTOCOL-PC
   ```
   `APP_URL` is the address the links in e-mails use. `APP_EXTRA_HOSTS` keeps the server's IP address and its Windows
   name (`hostname` on the server) working: the application answers no name it is not given
   ([Security](security.md#the-servers-names)). Then `docker compose restart app scheduler`.
2. **ΑΡΙΑΔΝΗ's `.env`** (in ΑΡΙΑΔΝΗ's folder): `APP_URL=http://ariadne.protokollo.local:8088`, then `./ariadne.sh up`.
3. **The address ΘΗΣΕΑΣ's server uses for ΑΡΙΑΔΝΗ:** the containers do not read Windows' hosts file, so keep
   `ARIADNE_INTERNAL_URL=http://host.docker.internal:8088` in ΘΗΣΕΑΣ's `.env`
   ([ΑΡΙΑΔΝΗ's address](old-years-archive.md#ariadnes-address)), then `docker compose restart app`.
4. **In the application**, an administrator: *Ρυθμίσεις → Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ) → Διεύθυνση της ΑΡΙΑΔΝΗΣ* =
   `http://ariadne.protokollo.local:8088`. This is the address the users' browsers open.
5. **The firewall** lets the other PCs in on TCP 80 and 8088, for *Private* networks only
   ([Install → Open it to the office network](install.md#7-open-it-to-the-office-network)).

## 3. Check

On a PC where step 1 was done:

1. Open `http://theseus.protokollo.local`: the sign-in page. Make it a **bookmark**, or a shortcut on the desktop, with
   the `http://` in front: a browser may take a name typed without it for a web search.
2. Open `http://ariadne.protokollo.local:8088`: ΑΡΙΑΔΝΗ's first page. In ΘΗΣΕΑΣ, *Άνοιγμα στην ΑΡΙΑΔΝΗ* opens it
   too.
3. In a command prompt, `ping theseus.protokollo.local` names the server's address.

The names keep working with the internet cable unplugged: try it once.

## When the server's address changes

Run the tool again, with the new address, on **every PC and the server**; then change the address in
`APP_EXTRA_HOSTS` and `docker compose restart app scheduler`. Until a PC gets the new address, its names lead to the
old one.

## Taking the names away

`protokollo-hosts.cmd -Remove` (or `protokollo-hosts.ps1 -Remove`, as administrator) takes the two lines out and leaves
the rest of the file as it is. Then the users open the applications by the server's IP address again: set `APP_URL`
back to it first.

## Troubleshooting

| What you see | Why, and what to do |
|---|---|
| The browser shows a web search instead of the page | The name was typed without `http://`. Type `http://theseus.protokollo.local`, then bookmark it. |
| *This site can't be reached* / *Unable to connect* | `ping theseus.protokollo.local`: no address → step 1 was not done on this PC, or did not finish (run it again). The right address → the server, or its firewall (step 2.5). Another address → run the tool again with the right one. |
| *400 Bad Request* | The name is not `APP_URL`'s and not in `APP_EXTRA_HOSTS` (step 2.1). |
| Firefox does not find the name, other browsers do | Firefox's *DNS over HTTPS* may ask a server on the internet. *Settings → Privacy & Security → DNS over HTTPS*: *Default Protection* or *Off*; or add `protokollo.local` to its exceptions. |
| `STOPPED: Could not write …hosts` | An antivirus protects the hosts file. Allow the change in it, then run the tool again. |
| `STOPPED: Run it as administrator` | Answer *Yes* when Windows asks, or run *PowerShell as administrator*. |
| The link *Άνοιγμα στην ΑΡΙΑΔΝΗ* opens the old address | Step 2.4. |

## See also

- [Install a new server](install.md)
- [Configuration](configuration.md)
- [The archive of old years](old-years-archive.md)
- [Security](security.md)
