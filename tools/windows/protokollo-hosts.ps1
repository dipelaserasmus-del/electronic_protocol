<#
P20: the office's names for the two applications on ONE Windows PC, without a DNS server and without the internet:
theseus.protokollo.local (Theseus, port 80) and ariadne.protokollo.local (Ariadne, port 8088), both written into this
PC's hosts file with the server's fixed IP address. Windows reads that file before it asks any DNS server.

Run once on every PC that uses the applications, the server too. Double-click protokollo-hosts.cmd next to this file
(it asks for administrator rights, then the address), or in PowerShell AS ADMINISTRATOR:

    powershell -ExecutionPolicy Bypass -File protokollo-hosts.ps1 -ServerAddress 192.168.1.10
    powershell -ExecutionPolicy Bypass -File protokollo-hosts.ps1 -Remove

Run it again with a new address after the server's address changes: the old lines are replaced, never doubled. Other
lines of the file are kept as they are. The file as it was before the first change is kept once, next to it, as
hosts.before-protokollo. -Remove takes the two names out again.
Manual: docs/manual/sysops/lan-names.md. Exit code: 0 done (or nothing to change), 1 stopped (the message says why).
Plain ASCII on purpose: Windows PowerShell 5.1 reads a script without a byte-order mark in the PC's own code page.
#>
[CmdletBinding()]
param(
    [string]$ServerAddress = '',
    [switch]$Remove,
    # tests: another file instead of Windows' own (then no administrator rights are needed and DNS is not touched)
    [string]$HostsPath = ''
)
$ErrorActionPreference = 'Stop'

$Names = @('theseus.protokollo.local', 'ariadne.protokollo.local')
$Marker = '# theseus / ariadne: protokollo-hosts.ps1 (P20)'

function Stop-WithMessage([string]$Message) {
    Write-Host "STOPPED: $Message" -ForegroundColor Red
    exit 1
}

$onWindows = [Environment]::OSVersion.Platform -eq [PlatformID]::Win32NT
$systemFile = $false
if (-not $HostsPath) {
    if (-not $onWindows) { Stop-WithMessage 'This script is for Windows PCs (give -HostsPath to try it elsewhere).' }
    $HostsPath = Join-Path $env:SystemRoot 'System32\drivers\etc\hosts'
    $systemFile = $true
}

if ($systemFile) {
    $identity = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
    if (-not $identity.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        Stop-WithMessage 'Run it as administrator (double-click protokollo-hosts.cmd, or right click PowerShell -> Run as administrator).'
    }
}

$address = $null
if (-not $Remove) {
    if (-not $ServerAddress) {
        $ServerAddress = (Read-Host "The server's fixed IP address (for example 192.168.1.10)").Trim()
    }
    $parsed = $null
    $isIPv4 = ($ServerAddress -match '^\d{1,3}(\.\d{1,3}){3}$') -and
        [System.Net.IPAddress]::TryParse($ServerAddress, [ref]$parsed) -and
        $parsed.AddressFamily -eq [System.Net.Sockets.AddressFamily]::InterNetwork
    if (-not $isIPv4) {
        Stop-WithMessage "'$ServerAddress' is not an IP address like 192.168.1.10 (the server's fixed address: ipconfig on the server, line IPv4 Address)."
    }
    if ($ServerAddress.StartsWith('127.') -or $ServerAddress -eq '0.0.0.0') {
        Stop-WithMessage "'$ServerAddress' is not the server's address on the network (ipconfig on the server, line IPv4 Address)."
    }
    $address = $parsed.ToString()
}

$old = ''
if (Test-Path -LiteralPath $HostsPath) {
    if ((Get-Item -LiteralPath $HostsPath).IsReadOnly) {
        Stop-WithMessage "$HostsPath is read-only (an antivirus or a tool locked it): allow changes to it first."
    }
    $old = [System.IO.File]::ReadAllText($HostsPath)
}

# Every other line stays as it is. A line that names one of the two names loses those names (the whole line goes when
# nothing else is left on it); the marker line goes too. So a second run, or a new address, never leaves old lines.
$kept = New-Object System.Collections.Generic.List[string]
foreach ($line in ($old -split "`r?`n")) {
    if ($line.Trim() -eq $Marker) { continue }
    $hash = $line.IndexOf('#')
    $body = $line
    $comment = ''
    if ($hash -ge 0) { $body = $line.Substring(0, $hash); $comment = $line.Substring($hash) }
    $tokens = @($body.Trim() -split '\s+' | Where-Object { $_ -ne '' })
    if ($tokens.Count -ge 2) {
        $hosts = @($tokens[1..($tokens.Count - 1)])
        $others = @($hosts | Where-Object { $Names -notcontains $_.ToLowerInvariant() })
        if ($others.Count -ne $hosts.Count) {
            if ($others.Count -eq 0) { continue }
            $line = (@($tokens[0]) + $others) -join ' '
            if ($comment) { $line = "$line $comment" }
        }
    }
    $kept.Add($line)
}
while ($kept.Count -gt 0 -and $kept[$kept.Count - 1].Trim() -eq '') { $kept.RemoveAt($kept.Count - 1) }

if (-not $Remove) {
    if ($kept.Count -gt 0) { $kept.Add('') }
    $kept.Add($Marker)
    foreach ($name in $Names) { $kept.Add("$address $name") }
}
$new = ''
if ($kept.Count -gt 0) { $new = ($kept -join "`r`n") + "`r`n" }

if ($new -eq $old) {
    if ($Remove) { Write-Host 'Nothing to remove: the two names are not in this PC''s hosts file.' }
    else { Write-Host "Already set: $($Names -join ' and ') -> $address. Nothing changed." }
    exit 0
}

$before = "$HostsPath.before-protokollo"
if ((Test-Path -LiteralPath $HostsPath) -and -not (Test-Path -LiteralPath $before)) {
    Copy-Item -LiteralPath $HostsPath -Destination $before
}
try {
    [System.IO.File]::WriteAllText($HostsPath, $new, (New-Object System.Text.UTF8Encoding($false)))
} catch {
    Stop-WithMessage "Could not write $HostsPath ($($_.Exception.Message)). An antivirus may protect it: allow the change, then run this again."
}

if ($systemFile) {
    # forget the answers Windows kept from before, so the names work at once
    try { Clear-DnsClientCache } catch { ipconfig /flushdns | Out-Null }
}

if ($Remove) {
    Write-Host "Removed $($Names -join ' and ') from $HostsPath."
} else {
    Write-Host "Done: on this PC $($Names[0]) and $($Names[1]) now mean $address."
    Write-Host 'Check in the browser: http://theseus.protokollo.local and http://ariadne.protokollo.local:8088'
}
exit 0
