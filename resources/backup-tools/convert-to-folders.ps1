<#
Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: ένα πλήρες αντίγραφο ασφαλείας ως κανονικοί φάκελοι, χωρίς την εφαρμογή.
Electronic Protocol ΘΗΣΕΑΣ: a full backup written out as ordinary folders, without the application.

    convert-to-folders.cmd                       ρωτά ποιο αντίγραφο και πού / asks which backup and where
    convert-to-folders.cmd <όνομα> <φάκελος>     το αντίγραφο στο <φάκελος>\<όνομα> / that backup into <folder>\<name>
    convert-to-folders.cmd -List                 τα αντίγραφα αυτού του φακέλου / the backups in this folder
    convert-to-folders.cmd -Root <φάκελος>       αντίγραφα άλλου φακέλου full-backups / another full-backups folder

Γράφει / writes  <φάκελος>\<όνομα>\{database.sql.gz, files\<διαδρομή>, manifest.json, README.txt}.
Το αντίγραφο μόνο διαβάζεται, δεν αλλάζει. / The backup is only read, never changed.
Κρυπτογραφημένο αντίγραφο: από τη σελίδα («Εξαγωγή σε φακέλους») ή με ./ops.sh export-full <όνομα> <φάκελος>.

Κωδικοί εξόδου / exit codes: 0 έτοιμο / done; 1 σταμάτησε, δεν έμεινε τίποτα / stopped, nothing left behind;
2 γράφτηκε, αλλά κάποια αρχεία έλειπαν ή είχαν αλλοιωθεί (README.txt) / written, some files missing or damaged;
3 κρυπτογραφημένο / encrypted.
Windows PowerShell 5.1 ή PowerShell 7. Linux, macOS: python3 convert-to-folders.py κάνει το ίδιο.
#>

# P06 (owner, 2026-12-08): the same as convert-to-folders.py (read that first: the two give the same folder), for
# Windows, where python is not there. Written for Windows PowerShell 5.1 and PowerShell 7 alike: no ?:, ??, ternaries
# or -AsHashtable. JSON: 5.1 has JavaScriptSerializer; 7 has System.Text.Json (its ConvertFrom-Json would turn the
# dates into [datetime] and the manifest written could not be the same). Saved as UTF-8 with BOM (5.1 reads a file
# without one as the ANSI code page).

# no [Parameter()] attributes: they would make it an advanced script, which refuses an unknown option before Main.
# So every [string] is positional in this order: $Surplus takes a third word (e.g. a folder with a space, not in
# quotes) before it could reach -Root, and Main refuses it as the python script does (P06 review).
param(
    [string]$Name,
    [string]$Target,
    [string]$Surplus,
    [switch]$List,
    [string]$Root,
    [switch]$Help
)

$ErrorActionPreference = 'Stop'
$script:Version = '1'
$script:NamePattern = '^(full|plires)-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?$'
$script:OnWindows = ($PSVersionTable.PSEdition -ne 'Core') -or ($IsWindows -eq $true)
$script:Devices = @('CON', 'PRN', 'AUX', 'NUL', 'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9',
    'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9')
$script:Utf8 = New-Object System.Text.UTF8Encoding $false
$script:Invariant = [System.Globalization.CultureInfo]::InvariantCulture
$script:FailCode = 1

try { [Console]::OutputEncoding = $script:Utf8 } catch { }
try { [Console]::InputEncoding = $script:Utf8 } catch { }

function Say([string]$text) {
    [Console]::Out.WriteLine($text)
    [Console]::Out.Flush()
}

function Fail([string]$message, [int]$code = 1) {
    $script:FailCode = $code
    throw (New-Object System.Exception $message)
}

function Join([string]$a, [string]$b) {
    return [System.IO.Path]::Combine($a, $b)
}

# Windows: every absolute path the conversion reads or writes gets «\\?\», as in the python script, so a file deep in
# files\ past 260 characters is written too (P06 review: only the folder itself had it). Every path below the folder
# is built from it with Join, so it carries the prefix. A .NET that refuses the prefix (Windows PowerShell 5.1 with
# the old path handling) gets the paths as they are: a file past the limit then stops with PathTooLong (Main says what
# to do).
$script:LongPaths = $null
function LongPath([string]$path) {
    if (-not $script:OnWindows -or $path.StartsWith('\\?\')) { return $path }
    if ($null -eq $script:LongPaths) {
        # the temporary folder exists: seen through the prefix only when the prefix works
        $script:LongPaths = $false
        try { $script:LongPaths = [System.IO.Directory]::Exists('\\?\' + [System.IO.Path]::GetTempPath().TrimEnd('\')) } catch { }
    }
    if (-not $script:LongPaths) { return $path }
    if ($path.StartsWith('\\')) { return '\\?\UNC\' + $path.Substring(2) }
    return '\\?\' + $path
}

function Human([long]$size) {
    # as FileBadge::size: «12 KB», «3,4 MB», «1.234 MB»
    $units = @('B', 'KB', 'MB', 'GB')
    $i = 0
    $value = [double]$size
    while ($value -ge 1024 -and $i -lt $units.Count - 1) { $value = $value / 1024; $i++ }
    $decimals = 0
    if ($i -ge 2 -and $value -lt 10) { $decimals = 1 }
    $nf = New-Object System.Globalization.NumberFormatInfo
    $nf.NumberGroupSeparator = '.'
    $nf.NumberDecimalSeparator = ','
    return $value.ToString('N' + $decimals, $nf) + ' ' + $units[$i]
}

function Is-Int($value) {
    return ($value -is [int]) -or ($value -is [long])
}

# ---- JSON: objects become Dictionary[string,object] (keys in file order), arrays ArrayList/object[]

function From-Element($el) {
    $kind = $el.ValueKind.ToString()
    if ($kind -eq 'Object') {
        $d = New-Object 'System.Collections.Generic.Dictionary[string,object]'
        foreach ($p in $el.EnumerateObject()) { $d[$p.Name] = From-Element $p.Value }
        return $d
    }
    if ($kind -eq 'Array') {
        $a = New-Object System.Collections.ArrayList
        foreach ($x in $el.EnumerateArray()) { [void]$a.Add((From-Element $x)) }
        return , $a
    }
    if ($kind -eq 'String') { return $el.GetString() }
    if ($kind -eq 'Number') {
        [long]$l = 0
        if ($el.TryGetInt64([ref]$l)) { return $l }
        return $el.GetDouble()
    }
    if ($kind -eq 'True') { return $true }
    if ($kind -eq 'False') { return $false }
    return $null
}

function Read-Json([string]$path) {
    $text = [System.IO.File]::ReadAllText($path, $script:Utf8)
    if ($PSVersionTable.PSEdition -eq 'Core') {
        $doc = [System.Text.Json.JsonDocument]::Parse($text, (New-Object System.Text.Json.JsonDocumentOptions))
        try { return From-Element $doc.RootElement } finally { $doc.Dispose() }
    }
    Add-Type -AssemblyName System.Web.Extensions
    $serializer = New-Object System.Web.Script.Serialization.JavaScriptSerializer
    $serializer.MaxJsonLength = [int]::MaxValue
    $serializer.RecursionLimit = 256
    return $serializer.DeserializeObject($text)
}

function Quote-Json([string]$s) {
    if ($s -notmatch '[\\"\x00-\x1f]') { return '"' + $s + '"' }
    $sb = New-Object System.Text.StringBuilder
    [void]$sb.Append('"')
    foreach ($c in $s.ToCharArray()) {
        $n = [int]$c
        if ($c -eq '"') { [void]$sb.Append('\"') }
        elseif ($c -eq '\') { [void]$sb.Append('\\') }
        elseif ($n -eq 8) { [void]$sb.Append('\b') }
        elseif ($n -eq 9) { [void]$sb.Append('\t') }
        elseif ($n -eq 10) { [void]$sb.Append('\n') }
        elseif ($n -eq 12) { [void]$sb.Append('\f') }
        elseif ($n -eq 13) { [void]$sb.Append('\r') }
        elseif ($n -lt 32) { [void]$sb.Append('\u' + $n.ToString('x4')) }
        else { [void]$sb.Append($c) }
    }
    [void]$sb.Append('"')
    return $sb.ToString()
}

# compact, unescaped Unicode and slashes: as json_encode(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
function Write-Json($v, [System.Text.StringBuilder]$sb) {
    if ($null -eq $v) { [void]$sb.Append('null') }
    elseif ($v -is [string]) { [void]$sb.Append((Quote-Json $v)) }
    elseif ($v -is [bool]) { if ($v) { [void]$sb.Append('true') } else { [void]$sb.Append('false') } }
    elseif ($v -is [System.Collections.IDictionary]) {
        [void]$sb.Append('{')
        $first = $true
        foreach ($k in $v.Keys) {
            if (-not $first) { [void]$sb.Append(',') }
            $first = $false
            [void]$sb.Append((Quote-Json ([string]$k))).Append(':')
            Write-Json $v[$k] $sb
        }
        [void]$sb.Append('}')
    }
    elseif ($v -is [System.Collections.IList]) {
        [void]$sb.Append('[')
        for ($i = 0; $i -lt $v.Count; $i++) {
            if ($i -gt 0) { [void]$sb.Append(',') }
            Write-Json $v[$i] $sb
        }
        [void]$sb.Append(']')
    }
    elseif (($v -is [double]) -or ($v -is [single])) { [void]$sb.Append($v.ToString('R', $script:Invariant)) }
    else { [void]$sb.Append(([System.IFormattable]$v).ToString($null, $script:Invariant)) }
}

# «, »: a list comes back as it is (PowerShell would unroll it: one item, or $null for an empty one)
function Get-Key($d, [string]$key) {
    if (($d -is [System.Collections.IDictionary]) -and $d.ContainsKey($key)) { return , $d[$key] }
    return $null
}

# ---- the backups

function Find-Backups([string]$rootDir) {
    $copies = Join $rootDir 'copies'
    $names = New-Object System.Collections.ArrayList
    if ([System.IO.Directory]::Exists($copies)) {
        foreach ($dir in [System.IO.Directory]::GetDirectories($copies)) {
            $n = [System.IO.Path]::GetFileName($dir)
            if ($n -cmatch $script:NamePattern) { [void]$names.Add($n) }
        }
    }
    # newest first: by the date, after «full-» / «plires-»
    $keys = New-Object 'string[]' $names.Count
    $items = New-Object 'string[]' $names.Count
    for ($i = 0; $i -lt $names.Count; $i++) {
        $keys[$i] = $names[$i].Substring($names[$i].IndexOf('-') + 1)
        $items[$i] = $names[$i]
    }
    [Array]::Sort($keys, $items, [StringComparer]::Ordinal)
    [Array]::Reverse($items)
    $found = New-Object System.Collections.ArrayList
    foreach ($n in $items) {
        $folder = Join $copies $n
        $kind = 'damaged'
        if ([System.IO.File]::Exists((Join $folder 'manifest.json'))) { $kind = 'plain' }
        elseif ([System.IO.File]::Exists((Join $folder 'manifest.json.enc'))) { $kind = 'encrypted' }
        [void]$found.Add(@($n, $kind))
    }
    return , $found
}

function Label([string]$kind) {
    if ($kind -eq 'encrypted') { return '  (κρυπτογραφημένο: μόνο από τη σελίδα ή με το ops.sh)' }
    if ($kind -eq 'damaged') { return '  (μισό ή κατεστραμμένο)' }
    return ''
}

# the manifest, checked as FullBackups::readManifest does
function Read-Manifest([string]$folder) {
    try { $m = Read-Json (Join $folder 'manifest.json') }
    catch { Fail ('Δεν διαβάζεται το manifest.json του αντιγράφου (' + $_.Exception.Message + ').') }
    $ok = ($m -is [System.Collections.IDictionary]) -and ((Get-Key $m 'format') -eq 1) -and (Is-Int (Get-Key $m 'format')) `
        -and ((Get-Key $m 'files') -is [System.Collections.IList])
    if ($ok) {
        $db = Get-Key $m 'database'
        $ok = ($db -is [System.Collections.IDictionary]) -and ((Get-Key $db 'file') -is [string]) -and ((Get-Key $db 'sha256') -is [string])
    }
    if ($ok) {
        $file = $db['file']
        $ok = ($file -ne '') -and ($file -ne '.') -and ($file -ne '..') -and (-not $file.Contains('/')) -and (-not $file.Contains('\'))
    }
    if ($ok) {
        foreach ($f in $m['files']) {
            if (-not (($f -is [System.Collections.IDictionary]) -and ((Get-Key $f 'path') -is [string]) -and (Is-Int (Get-Key $f 'size')) `
                    -and ((Get-Key $f 'sha256') -is [string]) -and ($f['sha256'] -cmatch '^[0-9a-f]{64}$'))) {
                $ok = $false
                break
            }
        }
    }
    if (-not $ok) { Fail 'Το manifest.json του αντιγράφου είναι κατεστραμμένο ή άλλης μορφής.' }
    return $m
}

# AR01c: the years whose state is «removed» in <root>/detached-years.json (its hmac needs APP_KEY: not checked)
function Removed-Years([string]$rootDir) {
    $removed = @{}
    $path = Join $rootDir 'detached-years.json'
    if (-not [System.IO.File]::Exists($path)) { return $removed }
    try {
        $years = Get-Key (Read-Json $path) 'years'
        if ($years -is [System.Collections.IDictionary]) {
            foreach ($y in $years.Keys) {
                $state = Get-Key $years[$y] 'state'
                [int]$n = 0
                if (($state -eq 'removed') -and [int]::TryParse([string]$y, [ref]$n)) { $removed[[string]$n] = $true }
            }
        }
    } catch { }
    return $removed
}

# as DetachedYears::filterManifest: the files of removed years left out, «released» => {year: files}; $null: none
function Filter-Manifest($m, $removed) {
    $rule = Get-Key $m 'years_rule'
    if ($removed.Count -eq 0 -or -not (Is-Int $rule) -or $rule -lt 2) { return $null }
    $files = New-Object System.Collections.ArrayList
    $counts = @{}
    foreach ($f in $m['files']) {
        $year = Get-Key $f 'year'
        if ((Is-Int $year) -and $removed.ContainsKey([string]$year)) {
            $counts[[string]$year] = 1 + [int](Get-Key $counts ([string]$year))
            continue
        }
        [void]$files.Add($f)
    }
    if ($counts.Count -eq 0) { return $null }
    $out = New-Object 'System.Collections.Generic.Dictionary[string,object]'
    foreach ($k in $m.Keys) { $out[$k] = $m[$k] }
    $out['files'] = $files
    $db = New-Object 'System.Collections.Generic.Dictionary[string,object]'
    foreach ($k in $m['database'].Keys) { $db[$k] = $m['database'][$k] }
    $db['file'] = 'database.sql.gz'
    $out['database'] = $db
    $released = New-Object 'System.Collections.Generic.Dictionary[string,object]'
    foreach ($y in ($counts.Keys | Sort-Object { [int]$_ })) { $released[$y] = $counts[$y] }
    $out['released'] = $released
    return $out
}

# a path from a manifest that stays inside the folder written (the same rule as FullBackupExport::safePath)
function Safe-Path([string]$path) {
    if ($path -eq '' -or $path.StartsWith('/') -or $path.Contains([string][char]0)) { return $false }
    $parts = $path.Split('/')
    return -not (($parts -contains '..') -or ($parts -contains '.'))
}

# Windows: bad characters → «_», no trailing dot or space, «_CON» for a device name
function Windows-Name([string]$part) {
    $fixed = [regex]::Replace($part, '[<>:"|?*\\\x00-\x1f]', '_').TrimEnd('.', ' ')
    if ($fixed -eq '') { $fixed = '_' }
    if ($script:Devices -contains $fixed.Split('.')[0].ToUpperInvariant()) { $fixed = '_' + $fixed }
    return $fixed
}

# a file created new, never over another: «name (2).ext» … when the name is taken (a disk that does not tell
# capitals apart); returns @(stream, the path written)
function New-File([string]$path) {
    $dir = [System.IO.Path]::GetDirectoryName($path)
    $stem = [System.IO.Path]::GetFileNameWithoutExtension($path)
    $ext = [System.IO.Path]::GetExtension($path)
    for ($n = 1; $n -le 100; $n++) {
        $candidate = $path
        if ($n -gt 1) { $candidate = Join $dir ($stem + ' (' + $n + ')' + $ext) }
        try {
            $stream = New-Object System.IO.FileStream($candidate, [System.IO.FileMode]::CreateNew,
                [System.IO.FileAccess]::Write, [System.IO.FileShare]::None)
            return @($stream, $candidate)
        } catch {
            if ([System.IO.File]::Exists($candidate) -or [System.IO.Directory]::Exists($candidate)) { continue }
            throw
        }
    }
    throw (New-Object System.IO.IOException ('δεν βρέθηκε ελεύθερο όνομα για ' + $path))
}

# copies while hashing; returns the path written, or $null (and nothing left) when the content is not the manifest's
function Copy-Checked([string]$source, [string]$dest, [string]$sha256) {
    $in = New-Object System.IO.FileStream($source, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read,
        [System.IO.FileShare]::Read)
    $written = $null
    $hasher = [System.Security.Cryptography.SHA256]::Create()
    try {
        $created = New-File $dest
        $out = $created[0]
        $written = $created[1]
        $buffer = New-Object byte[] 1048576
        try {
            while (($read = $in.Read($buffer, 0, $buffer.Length)) -gt 0) {
                [void]$hasher.TransformBlock($buffer, 0, $read, $null, 0)
                $out.Write($buffer, 0, $read)
            }
            [void]$hasher.TransformFinalBlock($buffer, 0, 0)
        } finally {
            $out.Dispose()
        }
        $hex = -join ($hasher.Hash | ForEach-Object { $_.ToString('x2') })
    } catch {
        if ($null -ne $written) { [System.IO.File]::Delete($written) }
        throw
    } finally {
        $in.Dispose()
        $hasher.Dispose()
    }
    if ($hex -cne $sha256) {
        [System.IO.File]::Delete($written)
        return $null
    }
    return $written
}

function Readme([string]$backupName, $m, [long]$bytes, $clashes, $renamed, $missing, $damaged) {
    $counts = Get-Key $m 'counts'
    $protocols = Get-Key $counts 'protocols'
    if ($null -eq $protocols) { $protocols = '?' }
    $attachments = Get-Key $counts 'attachments'
    if ($null -eq $attachments) { $attachments = '?' }
    $created = Get-Key $m 'created_at'
    if ($null -eq $created) { $created = '?' }
    $commit = Get-Key $m 'app_commit'
    if (-not $commit) { $commit = 'unknown' }
    $migration = Get-Key $m 'last_migration'
    if ($null -eq $migration) { $migration = '?' }
    $now = (Get-Date).ToString('yyyy-MM-ddTHH:mm:sszzz', $script:Invariant)
    $lines = New-Object System.Collections.ArrayList
    [void]$lines.Add('Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: full backup ' + $backupName + ', written out as an ordinary folder')
    [void]$lines.Add('Made: ' + $created + ' · converted: ' + $now + ' with convert-to-folders.ps1 (version ' + $script:Version + ', without the application)')
    [void]$lines.Add('Application version of the backup: ' + $commit + ' (last migration ' + $migration + ')')
    [void]$lines.Add('Protocols: ' + $protocols + ' · attachments: ' + $attachments + ' · files: ' `
        + ($m['files'].Count - $missing.Count - $damaged.Count) + ' (' + (Human $bytes) + ')')
    [void]$lines.Add('')
    [void]$lines.Add('database.sql.gz  the whole database (mysqldump). To look things up, load it into a separate database, e.g.')
    [void]$lines.Add('                 gunzip -c database.sql.gz | mysql -u root -p --default-character-set=utf8mb4 lookup')
    [void]$lines.Add('files/           every file under its path in storage/app: files/arxeio/<folder>/... are the attachments,')
    [void]$lines.Add('                 files/trash/... the trash, files/stamp/... the stamp, files/brand/... the logo')
    [void]$lines.Add('manifest.json    the backup''s list: every file''s path, SHA-256 (sha256sum), size and protocol year')
    [void]$lines.Add('')
    [void]$lines.Add('Not included: the .env file (passwords, APP_KEY); `./ops.sh backup` holds it.')
    $released = Get-Key $m 'released'
    if ($null -ne $released) {
        $parts = @()
        foreach ($y in $released.Keys) { $parts += ($y + ' (' + $released[$y] + ' files)') }
        [void]$lines.Add('Without the files of the years detached to the archive ΑΡΙΑΔΝΗ (in its year packages): ' `
            + ($parts -join ', ') + '. The database still holds their rows; a restore removes them again.')
    }
    [void]$lines.Add('This folder holds the protocols and their attachments: keep it private.')
    [void]$lines.Add('To put this backup back into the application use the backups page (Επαναφορά) or ./ops.sh restore-full,')
    [void]$lines.Add('not this folder.')
    if ($missing.Count + $damaged.Count -gt 0) {
        [void]$lines.Add('')
        [void]$lines.Add('INCOMPLETE: ' + ($missing.Count + $damaged.Count) + ' file(s) of the backup were not copied (missing from store/ or damaged there).')
        [void]$lines.Add('Run «Έλεγχος» for this backup on the backups page, or export it from the page or with')
        [void]$lines.Add('./ops.sh export-full.')
        foreach ($p in $missing) { [void]$lines.Add('  missing  ' + $p) }
        foreach ($p in $damaged) { [void]$lines.Add('  damaged  ' + $p) }
    }
    if ($clashes.Count -gt 0) {
        [void]$lines.Add('')
        [void]$lines.Add('Written under another name (on this disk the name was taken by a file that differs only in capitals):')
        foreach ($c in $clashes) { [void]$lines.Add('  files/' + $c[1] + '   is   ' + $c[0]) }
    }
    if ($renamed.Count -gt 0) {
        [void]$lines.Add('')
        [void]$lines.Add('Written under another name (Windows does not allow the name or some of its characters):')
        foreach ($c in $renamed) { [void]$lines.Add('  files/' + $c[1] + '   is   ' + $c[0]) }
    }
    return (($lines.ToArray()) -join "`n") + "`n"
}

function Full-Path([string]$path) {
    if ($path.StartsWith('~')) { $path = $HOME + $path.Substring(1) }
    if (-not [System.IO.Path]::IsPathRooted($path)) { $path = Join (Get-Location).ProviderPath $path }
    return [System.IO.Path]::GetFullPath($path)
}

function Inside([string]$path, [string]$folder) {
    $comparison = [StringComparison]::Ordinal
    if ($script:OnWindows) { $comparison = [StringComparison]::OrdinalIgnoreCase }
    $folder = $folder.TrimEnd([System.IO.Path]::DirectorySeparatorChar)
    return $path.Equals($folder, $comparison) -or $path.StartsWith($folder + [System.IO.Path]::DirectorySeparatorChar, $comparison)
}

function Free-Space([string]$path) {
    # the drive (Windows) or mount point (elsewhere) that holds $path; -1 when not known
    $best = $null
    try {
        foreach ($drive in [System.IO.DriveInfo]::GetDrives()) {
            $r = $drive.RootDirectory.FullName
            if ((Inside $path $r) -or $path.StartsWith($r, [StringComparison]::OrdinalIgnoreCase)) {
                if (($null -eq $best) -or ($r.Length -gt $best.RootDirectory.FullName.Length)) { $best = $drive }
            }
        }
        if ($null -ne $best) { return $best.AvailableFreeSpace }
    } catch { }
    return -1
}

function Convert-Backup([string]$rootDir, [string]$backupName, [string]$targetDir) {
    $copies = Join $rootDir 'copies'
    $folder = Join $copies $backupName
    if (-not ($backupName -cmatch $script:NamePattern) -or -not [System.IO.Directory]::Exists($folder)) {
        Fail ('Δεν υπάρχει αντίγραφο «' + $backupName + '» στο ' + $copies + '.')
    }
    if (-not [System.IO.File]::Exists((Join $folder 'manifest.json'))) {
        if ([System.IO.File]::Exists((Join $folder 'manifest.json.enc'))) {
            Fail ('Το αντίγραφο ' + $backupName + ' είναι κρυπτογραφημένο: το κλειδί του είναι μόνο στον server. Ένας διαχειριστής ' `
                + 'της εφαρμογής το γράφει σε φακέλους από τη σελίδα Αντίγραφα ασφαλείας («Εξαγωγή σε φακέλους»), ' `
                + 'ή ο διαχειριστής συστήματος με «./ops.sh export-full ' + $backupName + ' <φάκελος>».') 3
        }
        Fail ('Το αντίγραφο ' + $backupName + ' δεν έχει manifest.json: είναι μισό ή κατεστραμμένο.')
    }
    $manifest = Read-Manifest $folder
    if ($manifest.ContainsKey('encryption')) {
        Fail ('Το αντίγραφο ' + $backupName + ' είναι κρυπτογραφημένο: γράψτε το σε φακέλους από τη σελίδα Αντίγραφα ασφαλείας ' `
            + '(«Εξαγωγή σε φακέλους») ή με «./ops.sh export-full ' + $backupName + ' <φάκελος>».') 3
    }
    $database = Join $folder $manifest['database']['file']
    if (-not [System.IO.File]::Exists($database)) {
        Fail ('Λείπει η βάση δεδομένων του αντιγράφου (' + $manifest['database']['file'] + ').')
    }
    $filtered = Filter-Manifest $manifest (Removed-Years $rootDir)
    $exported = $manifest
    if ($null -ne $filtered) { $exported = $filtered }

    $targetDir = Full-Path $targetDir
    if ((Inside $targetDir (Full-Path $copies)) -or (Inside $targetDir (Full-Path (Join $rootDir 'store')))) {
        Fail 'Όχι μέσα στο copies/ ή στο store/ των αντιγράφων: διαλέξτε άλλον φάκελο.'
    }
    $out = Join $targetDir $backupName
    if ([System.IO.File]::Exists($out) -or [System.IO.Directory]::Exists($out)) {
        Fail ('Ο φάκελος ' + $out + ' υπάρχει ήδη: διαλέξτε άλλον ή διαγράψτε τον.')
    }
    $made = New-Object System.Collections.ArrayList   # the target folders created here, removed again when stopped
    $probe = $targetDir
    while (-not [System.IO.Directory]::Exists($probe)) {
        if ([System.IO.File]::Exists($probe)) { Fail ('Το ' + $probe + ' δεν είναι φάκελος.') }
        [void]$made.Add($probe)
        $parent = [System.IO.Path]::GetDirectoryName($probe)
        if ([string]::IsNullOrEmpty($parent) -or $parent -eq $probe) { break }
        $probe = $parent
    }
    [long]$need = (New-Object System.IO.FileInfo $database).Length
    foreach ($f in $exported['files']) { $need += [long]$f['size'] }
    $free = Free-Space $probe
    if ($free -ge 0 -and $free -lt $need + 64MB) {
        Fail ('Δεν χωράει: χρειάζονται ' + (Human $need) + ', ελεύθερα ' + (Human $free) + ' στο ' + $probe + '.')
    }

    $partial = LongPath (Join $targetDir ('.' + $backupName + '.partial'))
    $done = $false
    try {
        [void][System.IO.Directory]::CreateDirectory((LongPath $targetDir))
        if ([System.IO.Directory]::Exists($partial)) { [System.IO.Directory]::Delete($partial, $true) }   # left by a conversion cut off
        $filesRoot = Join $partial 'files'
        [void][System.IO.Directory]::CreateDirectory($filesRoot)
        Say 'Βάση δεδομένων…'
        if ($null -eq (Copy-Checked (LongPath $database) (Join $partial 'database.sql.gz') $manifest['database']['sha256'])) {
            Fail 'Η βάση δεδομένων του αντιγράφου έχει αλλοιωθεί: κάντε «Έλεγχο» του αντιγράφου στη σελίδα.'
        }
        if ($null -eq $filtered) {
            [System.IO.File]::Copy((LongPath (Join $folder 'manifest.json')), (Join $partial 'manifest.json'), $false)   # as it is
        } else {
            $sb = New-Object System.Text.StringBuilder
            Write-Json $exported $sb
            [System.IO.File]::WriteAllText((Join $partial 'manifest.json'), $sb.ToString(), $script:Utf8)
        }

        $store = LongPath (Join $rootDir 'store')
        $total = $exported['files'].Count
        [long]$written = 0
        $clashes = New-Object System.Collections.ArrayList
        $renamed = New-Object System.Collections.ArrayList
        $missing = New-Object System.Collections.ArrayList
        $damaged = New-Object System.Collections.ArrayList
        $i = 0
        foreach ($f in $exported['files']) {
            $i++
            $path = [string]$f['path']
            if (-not (Safe-Path $path)) { Fail ('Μη αποδεκτή διαδρομή στο manifest: ' + $path) }
            $parts = $path.Split('/')
            $fixed = $parts
            if ($script:OnWindows) { $fixed = @($parts | ForEach-Object { Windows-Name $_ }) }
            $changed = (($fixed -join '/') -cne $path)
            $source = Join (Join $store $f['sha256'].Substring(0, 2)) $f['sha256']
            if (-not [System.IO.File]::Exists($source)) {
                [void]$missing.Add($path)
                continue
            }
            $dir = $filesRoot
            for ($j = 0; $j -lt $fixed.Count - 1; $j++) { $dir = Join $dir $fixed[$j] }
            [void][System.IO.Directory]::CreateDirectory($dir)
            $dest = Join $dir $fixed[$fixed.Count - 1]
            $result = Copy-Checked $source $dest $f['sha256']
            if ($null -eq $result) {
                [void]$damaged.Add($path)
                continue
            }
            $asWritten = (@($fixed | Select-Object -First ($fixed.Count - 1)) + [System.IO.Path]::GetFileName($result)) -join '/'
            if ($changed) { [void]$renamed.Add(@($path, $asWritten)) }
            elseif ($result -cne $dest) { [void]$clashes.Add(@($path, $asWritten)) }
            $mtime = Get-Key $f 'mtime'
            if (Is-Int $mtime) {
                try { [System.IO.File]::SetLastWriteTimeUtc($result, [DateTimeOffset]::FromUnixTimeSeconds($mtime).UtcDateTime) } catch { }
            }
            $written += [long]$f['size']
            if ($i % 500 -eq 0) { Say ('Αρχεία: ' + $i + ' από ' + $total + '…') }
        }
        $text = Readme $backupName $exported $written $clashes $renamed $missing $damaged
        [System.IO.File]::WriteAllText((Join $partial 'README.txt'), $text, $script:Utf8)
        [System.IO.Directory]::Move($partial, (LongPath $out))
        $done = $true
    } finally {
        if (-not $done) {
            # stopped, failed or Ctrl+C: nothing left behind
            try { if ([System.IO.Directory]::Exists($partial)) { [System.IO.Directory]::Delete($partial, $true) } } catch { }
            foreach ($d in $made) {   # the deepest first
                try { [System.IO.Directory]::Delete((LongPath $d), $false) } catch { break }
            }
        }
    }
    return @{ Folder = $out; Files = ($total - $missing.Count - $damaged.Count); Bytes = $written;
        Renamed = ($clashes.Count + $renamed.Count); Missing = $missing.Count; Damaged = $damaged.Count }
}

function Ask([string]$question, [string]$default) {
    [Console]::Out.Write($question + ' [' + $default + ']: ')
    [Console]::Out.Flush()
    $answer = [Console]::In.ReadLine()
    if ($null -eq $answer) { [Console]::Out.WriteLine(); $answer = '' }
    $answer = $answer.Trim()
    if ($answer -eq '') { return $default }
    return $answer
}

# P06 review: a folder pasted from Explorer's «Copy as path» ("D:\Αντίγραφα") or dragged into a terminal ('/home/u/a b'):
# the quotes taken off
function Unquote([string]$answer) {
    if ($answer.Length -ge 2 -and $answer[0] -eq $answer[$answer.Length - 1] -and ($answer[0] -eq '"' -or $answer[0] -eq "'")) {
        return $answer.Substring(1, $answer.Length - 2).Trim()
    }
    return $answer
}

function Default-Target {
    $desktop = [Environment]::GetFolderPath('Desktop')
    if ($desktop -and [System.IO.Directory]::Exists($desktop)) { return $desktop }
    if ($HOME -and [System.IO.Directory]::Exists($HOME)) { return $HOME }
    return (Get-Location).ProviderPath
}

function Main {
    if ($Help -or ($Name -eq '--help') -or ($Name -eq '-h') -or ($Name -eq '/?')) {
        $text = [System.IO.File]::ReadAllText($PSCommandPath, $script:Utf8)
        $start = $text.IndexOf('<#') + 2
        Say $text.Substring($start, $text.IndexOf('#>') - $start).Trim()
        return 0
    }
    if ($Name -eq '--list') { $script:List = $true; $script:Name = '' }   # as the python script
    $rootDir = $PSScriptRoot
    if ($Root) { $rootDir = Full-Path $Root }
    if ($args.Count -gt 0) {
        Say ('Άγνωστη επιλογή ' + ($args -join ' ') + '· δείτε: convert-to-folders.cmd -Help')
        return 1
    }
    if ($Surplus) {
        Say ('Δώστε το αντίγραφο και τον φάκελο: convert-to-folders.cmd <όνομα> <φάκελος> (ή χωρίς τίποτα, για να ρωτήσει). ' `
            + 'Φάκελος με κενά: μέσα σε εισαγωγικά, "…".')
        return 1
    }
    $found = Find-Backups $rootDir
    if ($List) {
        foreach ($b in $found) { Say ($b[0] + (Label $b[1])) }
        return 0
    }
    if (-not $Name -and $found.Count -eq 0) {
        Say ('Δεν βρέθηκαν πλήρη αντίγραφα στο ' + (Join $rootDir 'copies') + '.')
        Say 'Το αρχείο αυτό πρέπει να είναι στον φάκελο «full-backups», δίπλα στους φακέλους copies και store.'
        return 1
    }
    if ($Name -and -not $Target) {
        Say 'Δώστε το αντίγραφο και τον φάκελο: convert-to-folders.cmd <όνομα> <φάκελος> (ή χωρίς τίποτα, για να ρωτήσει).'
        return 1
    }
    $backupName = $Name
    $targetDir = $Target
    if (-not $Name) {
        Say ('Πλήρη αντίγραφα στο ' + (Join $rootDir 'copies') + ' (το νεότερο πρώτο):')
        for ($n = 0; $n -lt $found.Count; $n++) {
            Say ('  ' + ($n + 1).ToString().PadLeft(2) + '. ' + $found[$n][0] + (Label $found[$n][1]))
        }
        $choice = Ask 'Ποιο αντίγραφο; (αριθμός ή όνομα)' '1'
        $backupName = $choice
        [int]$number = 0
        if ([int]::TryParse($choice, [ref]$number) -and $number -ge 1 -and $number -le $found.Count) {
            $backupName = $found[$number - 1][0]
        }
        $targetDir = Unquote (Ask 'Σε ποιον φάκελο;' (Default-Target))
    }
    Say ('Μετατροπή του ' + $backupName + ' σε κανονικούς φακέλους στο ' + $targetDir + ' (το αντίγραφο δεν αλλάζει)…')
    try {
        $r = Convert-Backup $rootDir $backupName $targetDir
    } catch {
        $e = $_.Exception
        while (($e -is [System.Management.Automation.MethodInvocationException]) -and ($null -ne $e.InnerException)) { $e = $e.InnerException }
        Say ('ΣΤΑΜΑΤΗΣΕ: ' + $e.Message)
        if ($e -is [System.IO.PathTooLongException]) {
            Say ('Κάποια διαδρομή αρχείου είναι πολύ μεγάλη για αυτά τα Windows. Διαλέξτε φάκελο με σύντομη διαδρομή ' `
                + '(π.χ. D:\ ή C:\Α), ή χρησιμοποιήστε το python convert-to-folders.py ή την «Εξαγωγή σε φακέλους» της σελίδας.')
        }
        return $script:FailCode
    }
    Say ('Έτοιμο: ' + $r.Folder + ' (' + $r.Files + ' αρχεία, ' + (Human $r.Bytes) + ').')
    if ($r.Renamed -gt 0) { Say ([string]$r.Renamed + ' αρχεία γράφτηκαν με άλλο όνομα (δείτε το README.txt).') }
    if ($r.Missing + $r.Damaged -gt 0) {
        Say ('ΠΡΟΣΟΧΗ: ' + $r.Missing + ' αρχεία λείπουν και ' + $r.Damaged + ' έχουν αλλοιωθεί στο αντίγραφο· δεν αντιγράφηκαν (δείτε το README.txt).')
        return 2
    }
    return 0
}

exit (Main @args)
