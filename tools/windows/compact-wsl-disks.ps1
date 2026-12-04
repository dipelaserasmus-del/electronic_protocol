<#
P03: gives back to Windows the space freed inside the application's virtual disks (Ubuntu's ext4.vhdx with the code
and the files; Docker Desktop's disk with the database). A virtual disk only grows: files deleted inside it free space
inside, not on the Windows drive, until it is compacted.

Run in PowerShell AS ADMINISTRATOR, with the application down and Docker Desktop quit
(manual: docs/manual/sysops/data-on-another-drive.md#free-space-and-getting-it-back):

    powershell -ExecutionPolicy Bypass -File tools\windows\compact-wsl-disks.ps1 [-Distro Ubuntu] [-DockerDisk <path>]

Steps: fstrim inside Ubuntu (marks the free space), wsl --shutdown, then diskpart «compact vdisk» on each disk
(attached read-only: the contents are not changed). Prints each file's size before and after.
#>
[CmdletBinding()]
param(
    [string]$Distro = 'Ubuntu',
    [string]$DockerDisk = ''
)
$ErrorActionPreference = 'Stop'

function Stop-WithMessage([string]$Message) {
    Write-Host "STOPPED: $Message" -ForegroundColor Red
    exit 1
}

$identity = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
if (-not $identity.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Stop-WithMessage 'Run PowerShell as administrator (right click -> Run as administrator).'
}
if (Get-Process -Name 'Docker Desktop' -ErrorAction SilentlyContinue) {
    Stop-WithMessage 'Quit Docker Desktop first (its icon by the clock -> Quit Docker Desktop).'
}

# Ubuntu's disk: WSL records each distribution's folder in the registry of the user who installed it
$entry = Get-ChildItem 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Lxss' -ErrorAction SilentlyContinue |
    ForEach-Object { Get-ItemProperty $_.PSPath } |
    Where-Object { $_.DistributionName -eq $Distro } |
    Select-Object -First 1
if (-not $entry) {
    Stop-WithMessage "No WSL distribution named '$Distro' for this Windows user (see: wsl --list --verbose; give -Distro <name>)."
}
$base = $entry.BasePath -replace '^\\\\\?\\', ''
$disks = @(Join-Path $base 'ext4.vhdx')

# Docker's disk: given, or where Docker Desktop keeps it by default (newer, then older versions)
if (-not $DockerDisk) {
    foreach ($candidate in @("$env:LOCALAPPDATA\Docker\wsl\disk\docker_data.vhdx", "$env:LOCALAPPDATA\Docker\wsl\data\ext4.vhdx")) {
        if (Test-Path -LiteralPath $candidate) { $DockerDisk = $candidate; break }
    }
}
if ($DockerDisk -and (Test-Path -LiteralPath $DockerDisk)) {
    $disks += $DockerDisk
} else {
    Write-Warning "Docker's disk was not found: only Ubuntu's is compacted. Its path is in Docker Desktop -> Settings -> Resources -> Advanced; give -DockerDisk <path>."
}
foreach ($disk in $disks) {
    if (-not (Test-Path -LiteralPath $disk)) { Stop-WithMessage "Not found: $disk" }
}

Write-Host '1/3 Marking the free space inside Ubuntu (fstrim)...'
& wsl.exe -d $Distro -u root -- fstrim -av
if ($LASTEXITCODE -ne 0) { Write-Warning 'fstrim did not finish; the compaction may give back less space.' }

Write-Host '2/3 Shutting WSL down...'
& wsl.exe --shutdown
Start-Sleep -Seconds 8

Write-Host '3/3 Compacting (a few minutes per disk)...'
# One DiskPart script for all the disks (Microsoft: successive DiskPart scripts need 15 s between them), written in the
# console's OEM code page, which DiskPart reads: a path with Greek letters (a Windows user name) must arrive intact.
$oem = [System.Text.Encoding]::GetEncoding([System.Globalization.CultureInfo]::CurrentCulture.TextInfo.OEMCodePage)
foreach ($disk in $disks) {
    if ($oem.GetString($oem.GetBytes($disk)) -ne $disk) {
        Stop-WithMessage "The path $disk has characters DiskPart cannot read in this console's code page. Compact it by hand (docs: data-on-another-drive.md), or move the disk to a folder with a plain Latin name."
    }
}
$before = @{}
$lines = @()
foreach ($disk in $disks) {
    $before[$disk] = (Get-Item -LiteralPath $disk).Length
    $lines += "select vdisk file=`"$disk`""
    $lines += 'attach vdisk readonly'
    $lines += 'compact vdisk'
    $lines += 'detach vdisk'
}
$lines += 'exit'
$commands = New-TemporaryFile
[System.IO.File]::WriteAllLines($commands.FullName, [string[]]$lines, $oem)
& diskpart.exe /s $commands.FullName | Out-Host
$code = $LASTEXITCODE
Remove-Item -LiteralPath $commands.FullName -ErrorAction SilentlyContinue
if ($code -ne 0) {
    Stop-WithMessage "DiskPart stopped with exit code $code (its messages are above). A disk it did not reach is unchanged; a disk left attached: diskpart, select vdisk file=<path>, detach vdisk. Then start Docker Desktop again."
}
foreach ($disk in $disks) {
    $after = (Get-Item -LiteralPath $disk).Length
    Write-Host ('{0}: {1:N1} GB -> {2:N1} GB' -f $disk, ($before[$disk] / 1GB), ($after / 1GB))
}

Write-Host ''
Write-Host 'Done. Start Docker Desktop, then in Ubuntu: docker compose exec app php artisan up'
