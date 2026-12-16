[CmdletBinding()]
param(
    [Parameter(Mandatory)][ValidateSet('Start', 'Stop', 'Health', 'Backup', 'Restore')][string]$Action,
    [Parameter(Mandatory)][string]$DemoRoot,
    [ValidatePattern('^stockmind_graduation_demo_[a-f0-9]{12}$')][string]$Schema,
    [ValidatePattern('^[a-f0-9]{32}$')][string]$BackupId,
    [ValidateRange(3307, 65535)][int]$DbPort = 13490,
    [ValidateRange(1024, 65535)][int]$ApiPort = 18218,
    [ValidateRange(1024, 65535)][int]$FrontendPort = 18219,
    [switch]$Showcase,
    [string]$Xampp = 'C:\xampp'
)

$ErrorActionPreference = 'Stop'
$rootItem = Get-Item -LiteralPath $DemoRoot
$tempPath = (Resolve-Path -LiteralPath ([IO.Path]::GetTempPath())).Path.TrimEnd('\')
if (!$rootItem.PSIsContainer -or $rootItem.Parent.FullName -ne $tempPath -or
    $rootItem.Name -notmatch '^stockmind-graduation-[a-z0-9-]+$' -or $rootItem.Attributes.HasFlag([IO.FileAttributes]::ReparsePoint)) {
    throw 'Select a dedicated stockmind-graduation-* directory directly inside the Windows temporary directory.'
}
$root = $rootItem.FullName
$data = Join-Path $root 'data'
$dataItem = Get-Item -LiteralPath $data
if (!$dataItem.PSIsContainer -or $dataItem.Attributes.HasFlag([IO.FileAttributes]::ReparsePoint) -or
    !(Test-Path -LiteralPath (Join-Path $data 'mysql') -PathType Container)) {
    throw 'Initialize the dedicated MariaDB data directory first.'
}
$backend = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$frontend = (Resolve-Path -LiteralPath (Join-Path $backend '../frontend')).Path
$php = (Resolve-Path -LiteralPath (Join-Path $Xampp 'php/php.exe')).Path
$mysql = (Resolve-Path -LiteralPath (Join-Path $Xampp 'mysql/bin/mysql.exe')).Path
$server = Join-Path $Xampp 'mysql/bin/mysqld.exe'
$mysqlAdmin = Join-Path $Xampp 'mysql/bin/mysqladmin.exe'
$dump = Join-Path $Xampp 'mysql/bin/mysqldump.exe'
$stateFile = Join-Path $root 'local-state.json'
$stateLock = [IO.File]::Open((Join-Path $root 'local-state.lock'), 'OpenOrCreate', 'ReadWrite', 'None')
$state = $null
$prior = @{}
$dbUser = $env:DB_USERNAME

function Use-DemoEnvironment([string]$Database) {
    if (!$env:APP_KEY -or !$dbUser) { throw 'Load the private demo APP_KEY and DB_USERNAME first.' }
    $api = "http://127.0.0.1:$($state.ApiPort)"
    $front = "127.0.0.1:$($state.FrontendPort)"
    $values = @{
        APP_ENV = 'local'; APP_DEBUG = 'false'; APP_URL = $api; FRONTEND_URL = "http://$front"
        SANCTUM_STATEFUL_DOMAINS = $front; APP_CONFIG_CACHE = (Join-Path $state.RunDirectory 'unused-config.php')
        DB_USERNAME = $dbUser; DB_PASSWORD = $(if ($dbPassword) { $dbPassword } else { 'null' })
        DB_CONNECTION = 'mariadb'; DB_URL = 'null'; DB_HOST = '127.0.0.1'; DB_PORT = [string]$state.DbPort
        DB_SOCKET = 'null'; DB_DATABASE = $Database; STOCKMIND_DEMO_DATADIR = $data
        SESSION_DRIVER = 'database'; SESSION_CONNECTION = 'null'; SESSION_DOMAIN = 'null'; SESSION_SECURE_COOKIE = 'false'
        SESSION_HTTP_ONLY = 'true'; SESSION_SAME_SITE = 'lax'; SESSION_PATH = '/'; SESSION_COOKIE = $Database
        CACHE_STORE = 'database'; DB_CACHE_CONNECTION = 'null'; DB_CACHE_LOCK_CONNECTION = 'null'; CACHE_PREFIX = $Database
        SESSION_TABLE = 'sessions'; DB_CACHE_TABLE = 'cache'; DB_CACHE_LOCK_TABLE = 'cache_locks'
        LOG_CHANNEL = 'null'; VITE_API_URL = $api; MAIL_MAILER = 'array'; FILESYSTEM_DISK = 'local'
        BROADCAST_CONNECTION = 'log'; QUEUE_CONNECTION = 'database'; APP_PREVIOUS_KEYS = 'null'
        STRIPE_CHECKOUT_ENABLED = 'false'; STRIPE_SECRET_KEY = 'null'; STRIPE_WEBHOOK_SECRET = 'null'
        STRIPE_ACCOUNT_ID = 'null'; STRIPE_PUBLISHABLE_KEY = 'null'
        AI_PROVIDER = 'ollama'; OLLAMA_BASE_URL = 'http://127.0.0.1:11434'; OLLAMA_MODEL = 'qwen3.5:4b'
    }
    foreach ($key in $values.Keys) {
        if (!$prior.ContainsKey($key)) { $prior[$key] = [Environment]::GetEnvironmentVariable($key, 'Process') }
        [Environment]::SetEnvironmentVariable($key, $values[$key], 'Process')
    }
}

function Save-State { $state | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath $stateFile -Encoding UTF8 }

function Owned-Process([string]$Name) {
    $entry = $state.$Name
    if (!$entry) { return }
    $process = Get-Process -Id $entry.Pid -ErrorAction SilentlyContinue
    if ($process -and $process.Path -eq $entry.Path -and [string]$process.StartTime.ToFileTimeUtc() -eq $entry.Started) {
        return $process
    }
}

function Start-Owned([string]$Name, [string]$File, [string[]]$Arguments, [string]$WorkingDirectory) {
    $options = @{
        FilePath = $File; ArgumentList = $Arguments; WorkingDirectory = $WorkingDirectory; WindowStyle = 'Hidden'
        RedirectStandardOutput = (Join-Path $state.RunDirectory "$Name.out")
        RedirectStandardError = (Join-Path $state.RunDirectory "$Name.err")
    }
    $process = Start-Process @options -PassThru
    $state.$Name = @{ Pid = $process.Id; Path = $File; Started = [string]$process.StartTime.ToFileTimeUtc() }
    Save-State
}

function New-Run {
    if (@($DbPort, $ApiPort, $FrontendPort, 11434) | Group-Object | Where-Object Count -gt 1) {
        throw 'Use distinct ports for MariaDB, Laravel, React and Ollama.'
    }
    $run = Join-Path $root ('run-' + [guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $run | Out-Null
    $script:state = [pscustomobject]@{
        Root = $root; Schema = $Schema; RunDirectory = $run
        DbPort = $DbPort; ApiPort = $ApiPort; FrontendPort = $FrontendPort
        database = $null; api = $null; frontend = $null; scheduler = $null
    }
    Save-State
}

function Wait-Ready([scriptblock]$Probe, [string]$Service) {
    for ($attempt = 0; $attempt -lt 35; $attempt++) {
        try { if (& $Probe) { return } } catch {}
        Start-Sleep -Milliseconds 200
    }
    throw "$Service did not become ready. Check the private run directory."
}

function Assert-Listener([string]$Name, [int]$Port) {
    $process = Owned-Process $Name
    $listeners = @(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
    if (!$process -or $listeners.Count -ne 1 -or $listeners[0].LocalAddress -ne '127.0.0.1' -or $listeners[0].OwningProcess -ne $process.Id) {
        throw "$Name listener does not match the recorded loopback process."
    }
}

function Invoke-Db([string]$File, [string[]]$Arguments, [string]$InputFile) {
    if (!$dbUser -or $dbUser -notmatch '^[a-zA-Z0-9_.-]+$') { throw 'Load a valid private demo DB_USERNAME.' }
    $old = [Environment]::GetEnvironmentVariable('MYSQL_PWD', 'Process')
    try {
        [Environment]::SetEnvironmentVariable('MYSQL_PWD', $dbPassword, 'Process')
        $connection = @('--no-defaults', '--protocol=tcp', '--host=127.0.0.1', "--port=$($state.DbPort)", "--user=$dbUser")
        if ($InputFile) {
            $options = @{
                FilePath = $File; ArgumentList = ($connection + $Arguments); WindowStyle = 'Hidden'
                RedirectStandardInput = $InputFile; RedirectStandardOutput = (Join-Path $state.RunDirectory 'restore.out')
                RedirectStandardError = (Join-Path $state.RunDirectory 'restore.err')
            }
            $process = Start-Process @options -Wait -PassThru
            if ($process.ExitCode -ne 0) { throw 'Database import failed. Leave the incomplete schema isolated.' }
        } else {
            $result = & $File @connection @Arguments 2>$null
            if ($LASTEXITCODE -ne 0) { throw 'Database command failed on the dedicated endpoint.' }
            return $result
        }
    } finally { [Environment]::SetEnvironmentVariable('MYSQL_PWD', $old, 'Process') }
}

function Assert-Database {
    Assert-Listener 'database' $state.DbPort
    $row = (Invoke-Db $mysql @('-N', '-B', '-r', '-e', 'SELECT @@port,@@datadir,VERSION()')) -split [char]9
    if ($row.Count -ne 3 -or [int]$row[0] -ne $state.DbPort -or $row[2] -notmatch 'MariaDB' -or
        (Resolve-Path -LiteralPath $row[1]).Path.TrimEnd('\') -ne $data) {
        throw 'MariaDB identity or data directory mismatch.'
    }
}

function Start-Database {
    if (Get-NetTCPConnection -LocalPort $state.DbPort -State Listen -ErrorAction SilentlyContinue) { throw 'The requested DB port is already in use.' }
    $resolvedServer = (Resolve-Path -LiteralPath $server).Path
    Start-Owned 'database' $resolvedServer @('--no-defaults', ('--datadir="{0}"' -f $data), '--bind-address=127.0.0.1', "--port=$($state.DbPort)", '--console') $root
    Wait-Ready { Assert-Database; $true } 'MariaDB'
}

function Verify-Schema([string]$Database) {
    Use-DemoEnvironment $Database
    $mode = if ($Showcase) { 'showcase-verify' } else { 'verify' }
    $report = & $php (Join-Path $PSScriptRoot 'stockmind-graduation-demo.php') $mode 2>$null
    if ($LASTEXITCODE -ne 0) { throw 'Demo schema or Laravel credential verification failed.' }
    return ($report | Out-String | ConvertFrom-Json)
}

function Stop-Run {
    foreach ($name in 'frontend', 'api') {
        $process = Owned-Process $name
        if ($process) {
            $process.Kill()
            if (!$process.WaitForExit(10000)) { throw "$name did not stop." }
        }
    }
    $worker = Owned-Process 'scheduler'
    if ($worker) {
        New-Item -ItemType File -Path (Join-Path $state.RunDirectory 'scheduler.stop') -Force | Out-Null
        if (!$worker.WaitForExit(30000)) { throw 'Scheduler is finishing a tick. Run Stop again after it drains.' }
    }
    $database = Owned-Process 'database'
    if ($database) {
        Assert-Database
        Invoke-Db $mysqlAdmin @('shutdown') | Out-Null
        if (!$database.WaitForExit(10000)) { throw 'Owned MariaDB process is still stopping.' }
    }
}

function Test-Stack {
    Assert-Database
    Assert-Listener 'api' $state.ApiPort
    Assert-Listener 'frontend' $state.FrontendPort
    if (!(Owned-Process 'scheduler')) { throw 'The owned scheduler is not running.' }
    $api = "http://127.0.0.1:$($state.ApiPort)"
    $front = "http://127.0.0.1:$($state.FrontendPort)"
    $health = Invoke-RestMethod "$api/api/health" -TimeoutSec 3
    $page = Invoke-WebRequest "$front/company/dashboard" -UseBasicParsing -TimeoutSec 3
    $csrf = Invoke-WebRequest "$api/sanctum/csrf-cookie" -Headers @{ Origin = $front } -UseBasicParsing -TimeoutSec 3
    $cookies = ($csrf.Headers['Set-Cookie'] -join ';')
    if ($health.database -ne 'connected' -or $page.Content -notmatch 'id="root"' -or $csrf.StatusCode -ne 204 -or
        $csrf.Headers['Access-Control-Allow-Origin'] -ne $front -or $csrf.Headers['Access-Control-Allow-Credentials'] -ne 'true' -or
        $cookies -notmatch 'XSRF-TOKEN=' -or $cookies -notmatch ($state.Schema + '=') -or $cookies -notmatch 'httponly') {
        throw 'Laravel, React or Sanctum readiness failed.'
    }
    $tick = Get-Content -LiteralPath (Join-Path $state.RunDirectory 'scheduler.json') -Raw | ConvertFrom-Json
    if ($tick.exit -ne 0 -or ([DateTimeOffset]::UtcNow - [DateTimeOffset]::Parse($tick.utc)).TotalSeconds -gt 125) {
        throw 'Scheduler heartbeat is stale or a tick failed.'
    }
    $ai = 'unavailable'
    try {
        $models = Invoke-RestMethod 'http://127.0.0.1:11434/api/tags' -TimeoutSec 3
        $listeners = @(Get-NetTCPConnection -LocalPort 11434 -State Listen)
        if (!$listeners.Count -or ($listeners | Where-Object { $_.LocalAddress -notin '127.0.0.1', '::1' }) -or
            !($models.models.name -contains 'qwen3.5:4b')) {
            $ai = 'model or loopback binding requires review'
        } else { $ai = 'qwen3.5:4b ready' }
    } catch {}
    [pscustomobject]@{ Schema = $state.Schema; MariaDB = 'ready'; Laravel = $api; React = $front; Sanctum = 'ready'
        SchedulerUtc = $tick.utc; Ollama = $ai; Stripe = 'disabled' }
}

$dbPassword = $env:DB_PASSWORD
try {
    if (Test-Path -LiteralPath $stateFile) {
        $state = Get-Content -LiteralPath $stateFile -Raw | ConvertFrom-Json
        if ($state.Root -ne $root -or (Split-Path $state.RunDirectory -Parent) -ne $root -or
            (Split-Path $state.RunDirectory -Leaf) -notmatch '^run-[a-f0-9]{32}$') { throw 'Unexpected deployment state.' }
    }
    Push-Location $backend
    try {
        switch ($Action) {
            'Start' {
                if (!$Schema) { throw 'Provide the prepared demo Schema.' }
                if ($state -and (@('database', 'api', 'frontend', 'scheduler') | Where-Object { Owned-Process $_ })) {
                    throw 'Stop the existing owned run before starting another.'
                }
                foreach ($port in @($DbPort, $ApiPort, $FrontendPort)) {
                    if (Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue) { throw "Port $port is already in use." }
                }
                New-Run
                Use-DemoEnvironment $Schema
                try {
                    Start-Database
                    Verify-Schema $Schema | Out-Null
                    $schedule = & $php artisan schedule:list --no-ansi 2>$null
                    if ($LASTEXITCODE -ne 0 -or ($schedule -join ' ') -notmatch 'inventory-intelligence:alerts') { throw 'Intelligence schedule is missing.' }
                    $node = (Get-Command node.exe -ErrorAction Stop).Source
                    $vite = Join-Path $frontend 'node_modules/vite/bin/vite.js'
                    $build = Join-Path $state.RunDirectory 'web'
                    Push-Location $frontend
                    try {
                        & $node $vite build --outDir $build --emptyOutDir *> (Join-Path $state.RunDirectory 'build.log')
                        if ($LASTEXITCODE -ne 0) { throw 'React build failed with the installed dependencies.' }
                    } finally { Pop-Location }
                    Start-Owned 'api' $php @('-S', "127.0.0.1:$ApiPort", '-t', 'public', 'public/index.php') $backend
                    Start-Owned 'frontend' $node @(('"{0}"' -f $vite), 'preview', '--host', '127.0.0.1', '--port', "$FrontendPort",
                        '--strictPort', '--outDir', ('"{0}"' -f $build)) $frontend
                    $shell = (Get-Command powershell.exe -ErrorAction Stop).Source
                    $verifyMode = if ($Showcase) { 'showcase-verify' } else { 'verify' }
                    Start-Owned 'scheduler' $shell @('-NoProfile', '-File', ('"{0}"' -f (Join-Path $PSScriptRoot 'stockmind-local-scheduler.ps1')),
                        '-Php', ('"{0}"' -f $php), '-RunDirectory', ('"{0}"' -f $state.RunDirectory), '-VerifyMode', $verifyMode) $backend
                    Wait-Ready { Test-Stack | Out-Null; $true } 'Demo stack'
                    Test-Stack
                } catch {
                    $failure = $_
                    try { Stop-Run } catch { Write-Warning 'Some owned processes still need Stop after inspecting readiness.' }
                    throw $failure
                }
            }
            'Stop' {
                if ($state) { Stop-Run }
                'Owned local services stopped. Demo data and backups retained.'
            }
            'Health' {
                if (!$state) { throw 'Start a demo run first.' }
                Test-Stack
            }
            'Backup' {
                if (!$state -or $state.Schema -notmatch '^stockmind_graduation_demo_[a-f0-9]{12}$') { throw 'Start an isolated demo before backing up.' }
                Assert-Database
                Verify-Schema $state.Schema | Out-Null
                $id = [guid]::NewGuid().ToString('N')
                $file = Join-Path $root "backup-$id.sql"
                Invoke-Db $dump @('--single-transaction', '--quick', '--skip-lock-tables', '--skip-add-locks',
                    '--skip-add-drop-table', '--hex-blob', '--no-tablespaces', "--result-file=$file", $state.Schema) | Out-Null
                if ((Get-Item -LiteralPath $file).Length -eq 0) { throw 'No backup data was written.' }
                @{ schema = $state.Schema; sha256 = (Get-FileHash -LiteralPath $file).Hash } |
                    ConvertTo-Json | Set-Content -LiteralPath (Join-Path $root "backup-$id.json") -Encoding UTF8
                "Backup $id created in the private demo directory."
            }
            'Restore' {
                if (!$Schema -or !$BackupId) { throw 'Provide BackupId and a new demo Schema name.' }
                $file = Join-Path $root "backup-$BackupId.sql"
                $manifest = Get-Content -LiteralPath (Join-Path $root "backup-$BackupId.json") -Raw | ConvertFrom-Json
                if ($manifest.schema -notmatch '^stockmind_graduation_demo_[a-f0-9]{12}$' -or
                    $manifest.sha256 -ne (Get-FileHash -LiteralPath $file).Hash) { throw 'Backup integrity check failed.' }
                $temporary = !$state -or !(Owned-Process 'database')
                if ($temporary) {
                    if ($state -and (@('api', 'frontend', 'scheduler') | Where-Object { Owned-Process $_ })) {
                        throw 'Stop the surviving owned services before restoring.'
                    }
                    New-Run
                }
                Use-DemoEnvironment $Schema
                try {
                    if ($temporary) { Start-Database }
                    Assert-Database
                    $exists = Invoke-Db $mysql @('-N', '-B', '-e', "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '$Schema'")
                    if ($exists -ne '0') { throw 'Restore requires a new schema name. Existing schemas are preserved.' }
                    Invoke-Db $mysql @('-e', "CREATE DATABASE $Schema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci") | Out-Null
                    Invoke-Db $mysql @($Schema) $file
                    $report = Verify-Schema $Schema
                    [pscustomobject]@{ Schema = $report.database; Movements = $report.counts.stock_movements; Units = $report.ledger.total_units
                        ConfirmedAllocations = $report.ledger.confirmed_allocations }
                } finally { if ($temporary) { Stop-Run } }
            }
        }
    } finally { Pop-Location }
} finally {
    foreach ($key in $prior.Keys) { [Environment]::SetEnvironmentVariable($key, $prior[$key], 'Process') }
    $stateLock.Dispose()
}
