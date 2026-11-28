<#
.SYNOPSIS
  Puts a new XLRstats release over the installed one (Windows, PowerShell 5.1 or newer).

.DESCRIPTION
  1. checks that PHP can run the new release (PHP version and extensions),
  2. copies the installed version to a backup folder (default: xlrstats-backups next to the application folder),
  3. replaces the program files (src, vendor, plugins, templates, webroot, bin, ...) with the new ones,
  4. keeps YOUR files: config\app_local.php, config\install.lock, config\image_sources.json, config\location.json, config\games\local\,
     logs\, tmp\, your own logos in webroot\img\branding\ and every picture below webroot\img\games\ (only
     pictures that do not exist yet are added),
  5. empties the cache.
  Your database is not touched. If a release needs database changes, its release notes say so.

.PARAMETER Release
  The release package: a .zip (or .tar.gz) file, or an already unpacked folder.

.PARAMETER DryRun
  Only list what would change; nothing is touched.

.PARAMETER Yes
  Do not ask for confirmation.

.PARAMETER NoBackup
  Skip the backup of the installed version (not recommended).

.PARAMETER NoGeoip
  Do not download the IP location database at the end.

.PARAMETER Php
  Path of php.exe when it is not in the PATH, for example C:\xampp\php\php.exe

.PARAMETER BackupDir
  Folder for the backup (default: <application folder>\..\xlrstats-backups).

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File bin\upgrade.ps1 C:\Users\me\Downloads\xlrstats-3.2.0.zip -Php C:\xampp\php\php.exe
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true, Position = 0)][string]$Release,
    [switch]$DryRun,
    [switch]$Yes,
    [switch]$NoBackup,
    [switch]$NoGeoip,
    [string]$Php = 'php',
    [string]$BackupDir = ''
)

$ErrorActionPreference = 'Stop'

function Fail([string]$Message) {
    Write-Host "ERROR: $Message" -ForegroundColor Red
    exit 1
}

function Read-Version([string]$Folder) {
    $file = Join-Path $Folder 'VERSION'
    if (Test-Path -LiteralPath $file) { return (Get-Content -LiteralPath $file -Raw).Trim() }
    return 'unknown'
}

# robocopy: exit codes 0-7 mean "fine" (files copied, extra files, ...), 8 and above are errors
function Run-Robocopy([string[]]$RoboArgs) {
    & robocopy @RoboArgs | Out-Null
    if ($LASTEXITCODE -ge 8) { Fail "robocopy failed (exit code $LASTEXITCODE)" }
}

$App = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
if (-not ((Test-Path -LiteralPath (Join-Path $App 'bin\cake.php')) -and (Test-Path -LiteralPath (Join-Path $App 'src')))) {
    Fail "$App does not look like an XLRstats folder"
}
if (-not (Test-Path -LiteralPath (Join-Path $App 'config\install.lock'))) {
    Write-Host 'NOTE: config\install.lock is missing: this folder looks like it was never installed.'
}
if (-not (Test-Path -LiteralPath $Release)) { Fail "$Release does not exist" }
if ((Get-Command $Php -ErrorAction SilentlyContinue) -eq $null) {
    Fail "php was not found. Give the path of php.exe, for example: -Php C:\xampp\php\php.exe"
}
if ($BackupDir -eq '') { $BackupDir = Join-Path (Split-Path -Parent $App) 'xlrstats-backups' }

$Work = Join-Path ([System.IO.Path]::GetTempPath()) ('xlr-upgrade-' + [System.Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $Work | Out-Null

try {
    # ---- 1. unpack ------------------------------------------------------------------------------------------
    $Release = (Resolve-Path -LiteralPath $Release).Path
    if (Test-Path -LiteralPath $Release -PathType Container) {
        $Src = $Release
    } else {
        $Src = Join-Path $Work 'new'
        New-Item -ItemType Directory -Path $Src | Out-Null
        if ($Release -like '*.zip') {
            Expand-Archive -LiteralPath $Release -DestinationPath $Src -Force
        } elseif (($Release -like '*.tar.gz') -or ($Release -like '*.tgz')) {
            & tar -xzf $Release -C $Src
            if ($LASTEXITCODE -ne 0) { Fail 'could not unpack the archive (tar.exe is part of Windows 10 and 11)' }
        } else {
            Fail 'Release must be a .zip or .tar.gz file or a folder'
        }
    }
    # the package may have one folder around everything
    $Root = $null
    $candidates = @($Src) + @(Get-ChildItem -LiteralPath $Src -Directory | ForEach-Object { $_.FullName })
    foreach ($candidate in @($candidates)) {
        $candidates += @(Get-ChildItem -LiteralPath $candidate -Directory -ErrorAction SilentlyContinue | ForEach-Object { $_.FullName })
    }
    foreach ($candidate in $candidates) {
        if ((Test-Path -LiteralPath (Join-Path $candidate 'bin\cake.php')) -and (Test-Path -LiteralPath (Join-Path $candidate 'src\Application.php'))) {
            $Root = $candidate
            break
        }
    }
    if ($Root -eq $null) { Fail 'this does not look like an XLRstats release (bin\cake.php or src\Application.php missing)' }

    $OldVersion = Read-Version $App
    $NewVersion = Read-Version $Root
    Write-Host "Installed version : $OldVersion   ($App)"
    Write-Host "New version       : $NewVersion"
    if (($OldVersion -eq $NewVersion) -and ($NewVersion -ne 'unknown') -and (-not $Yes) -and (-not $DryRun)) {
        $answer = Read-Host 'The versions are the same. Continue anyway? [y/N]'
        if ($answer -ne 'y') { exit 0 }
    }

    # ---- 2. can this PHP run the new release? ----------------------------------------------------------------
    $platform = Join-Path $Root 'vendor\composer\platform_check.php'
    if (Test-Path -LiteralPath $platform) {
        $phpVersion = & $Php -r 'echo PHP_VERSION;'
        Write-Host "Checking PHP $phpVersion against the new release ..."
        $previous = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        $check = & $Php -r 'require $argv[1];' $platform 2>&1
        $code = $LASTEXITCODE
        $ErrorActionPreference = $previous
        if ($code -ne 0) {
            Write-Host ($check | Out-String)
            Fail 'this PHP cannot run the new release (see above). Nothing was changed.'
        }
        Write-Host '  OK (the web server may use a different PHP than the command line; phpinfo() shows which).'
    }

    # ---- 3. what is kept -------------------------------------------------------------------------------------
    # robocopy needs the folders to skip on both sides (new release and installed version)
    $skipDirs = @(
        (Join-Path $App 'config\games\local'), (Join-Path $Root 'config\games\local'),
        (Join-Path $App 'logs'), (Join-Path $Root 'logs'),
        (Join-Path $App 'tmp'), (Join-Path $Root 'tmp'),
        (Join-Path $App 'webroot\img\games'), (Join-Path $Root 'webroot\img\games'),
        (Join-Path $App 'webroot\img\branding'), (Join-Path $Root 'webroot\img\branding'),
        (Join-Path $App '.git'), (Join-Path $Root '.git')
    )
    $skipFiles = @('app_local.php', 'install.lock', 'image_sources.json', 'location.json')
    $mirrorBase = @($Root, $App, '/MIR', '/XD') + $skipDirs + @('/XF') + $skipFiles
    $mirror = $mirrorBase + @('/NFL', '/NDL', '/NJH', '/NJS', '/NP')

    if ($DryRun) {
        Write-Host ''
        Write-Host 'Dry run: these files would be copied or removed (nothing is touched):'
        & robocopy @($mirrorBase + @('/L', '/NDL', '/NJH', '/NJS', '/NP')) | Where-Object { $_ -match '\S' }
        exit 0
    }

    if (-not $Yes) {
        Write-Host ''
        $answer = Read-Host "Upgrade $App from $OldVersion to $NewVersion now? [y/N]"
        if ($answer -ne 'y') { Write-Host 'Cancelled.'; exit 0 }
    }

    # ---- 4. backup -------------------------------------------------------------------------------------------
    $BackupTarget = $null
    if (-not $NoBackup) {
        $BackupTarget = Join-Path $BackupDir ('xlrstats-' + $OldVersion + '-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
        Write-Host "Backing up the installed version to $BackupTarget ..."
        New-Item -ItemType Directory -Path $BackupTarget -Force | Out-Null
        Run-Robocopy @($App, $BackupTarget, '/E', '/NFL', '/NDL', '/NJH', '/NJS', '/NP', '/XD', (Join-Path $App 'tmp\cache'), (Join-Path $App 'tmp\sessions'), (Join-Path $App 'logs'))
    }

    # ---- 5. copy ---------------------------------------------------------------------------------------------
    Write-Host 'Copying the new files ...'
    Run-Robocopy $mirror
    foreach ($folder in @('config\games\local', 'webroot\img\games', 'tmp\cache', 'tmp\sessions', 'logs')) {
        New-Item -ItemType Directory -Path (Join-Path $App $folder) -Force | Out-Null
    }
    # pictures: only add what does not exist yet, never overwrite a picture of yours
    $newPictures = Join-Path $Root 'webroot\img\games'
    if (Test-Path -LiteralPath $newPictures) {
        Run-Robocopy @($newPictures, (Join-Path $App 'webroot\img\games'), '/E', '/XC', '/XN', '/XO', '/NFL', '/NDL', '/NJH', '/NJS', '/NP')
    }
    $readme = Join-Path $Root 'config\games\local\README.txt'
    $readmeTarget = Join-Path $App 'config\games\local\README.txt'
    if ((Test-Path -LiteralPath $readme) -and (-not (Test-Path -LiteralPath $readmeTarget))) {
        Copy-Item -LiteralPath $readme -Destination $readmeTarget
    }

    # ---- 6. cache --------------------------------------------------------------------------------------------
    $cache = Join-Path $App 'tmp\cache'
    if (Test-Path -LiteralPath $cache) {
        Get-ChildItem -LiteralPath $cache -Recurse -File -ErrorAction SilentlyContinue |
            Where-Object { -not $_.Name.StartsWith('.') } |
            Remove-Item -Force -ErrorAction SilentlyContinue
    }
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $Php (Join-Path $App 'bin\cake.php') cache clear_all *> $null
    $ErrorActionPreference = $previous

    # ---- 7. IP location data (free DB-IP database, no account and no key) ----------------------------------
    if (-not $NoGeoip) {
        Write-Host 'Checking the IP location database (about 100 MB when it has to be downloaded) ...'
        $previous = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        & $Php (Join-Path $App 'bin\cake.php') geoip update 2>&1 | ForEach-Object { Write-Host "  $_" }
        if ($LASTEXITCODE -ne 0) { Write-Host '  (not done: you can do it later in the Dashboard under Map & location data)' }
        $ErrorActionPreference = $previous
    }

    Write-Host ''
    Write-Host "Done: XLRstats is now at version $NewVersion." -ForegroundColor Green
    if ($BackupTarget) {
        Write-Host "The old version is saved in $BackupTarget"
        Write-Host "To go back:  robocopy `"$BackupTarget`" `"$App`" /E   (then empty tmp\cache)"
    }
    Write-Host 'Now open the site (and the dashboard) in the browser and press Ctrl+F5.'
}
finally {
    Remove-Item -LiteralPath $Work -Recurse -Force -ErrorAction SilentlyContinue
}
