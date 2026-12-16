param(
    [Parameter(Mandatory)][string]$Php,
    [Parameter(Mandatory)][string]$RunDirectory,
    [ValidateSet('verify', 'showcase-verify')][string]$VerifyMode = 'verify'
)

$ErrorActionPreference = 'Stop'
$run = Get-Item -LiteralPath $RunDirectory
if ($run.Name -notmatch '^run-[a-f0-9]{32}$' -or $run.Parent.FullName -ne (Split-Path $env:STOCKMIND_DEMO_DATADIR -Parent)) {
    throw 'Start the scheduler through the isolated demo launcher.'
}
& $Php (Join-Path $PSScriptRoot 'stockmind-graduation-demo.php') $VerifyMode *> $null
if ($LASTEXITCODE -ne 0) { throw 'Scheduler demo database verification failed.' }

$lastMinute = ''
$stop = Join-Path $RunDirectory 'scheduler.stop'
$heartbeat = Join-Path $RunDirectory 'scheduler.json'

while (!(Test-Path -LiteralPath $stop)) {
    $minute = [DateTime]::UtcNow.ToString('yyyyMMddHHmm')
    if ($minute -ne $lastMinute) {
        $lastMinute = $minute
        & $Php artisan schedule:run --no-interaction *> $null
        @{ utc = [DateTime]::UtcNow.ToString('o'); exit = $LASTEXITCODE } |
            ConvertTo-Json -Compress | Set-Content -LiteralPath $heartbeat -Encoding ASCII
    }
    Start-Sleep -Seconds 1
}
