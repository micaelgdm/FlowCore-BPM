$ErrorActionPreference = 'Stop'

$projectRoot = $PSScriptRoot
$phpCandidates = @('C:\xamp85\php\php.exe', 'C:\xampp\php\php.exe')
$php = $phpCandidates | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1

if (-not $php) {
    throw 'PHP não encontrado em C:\xamp85\php ou C:\xampp\php.'
}

function Test-DatabasePort {
    $client = [System.Net.Sockets.TcpClient]::new()
    try {
        $pending = $client.BeginConnect('127.0.0.1', 3306, $null, $null)
        if (-not $pending.AsyncWaitHandle.WaitOne(2500)) { return $false }
        $client.EndConnect($pending)
        return $true
    }
    catch { return $false }
    finally { $client.Close() }
}

$shortRuns = 0
while ($true) {
    while (-not (Test-DatabasePort)) {
        Write-Output "$(Get-Date -Format s) MariaDB indisponível em 127.0.0.1:3306; nova verificação em 30 segundos."
        Start-Sleep -Seconds 30
    }

    $startedAt = Get-Date
    Write-Output "$(Get-Date -Format s) MariaDB disponível; iniciando o worker da fila."
    & $php 'artisan' 'queue:work' '--tries=3' '--sleep=3' '--backoff=10' '--timeout=60' '--memory=256' '--max-time=3600' '--max-jobs=1000' '--no-interaction'
    $exitCode = $LASTEXITCODE
    $runtime = ((Get-Date) - $startedAt).TotalSeconds

    if ($runtime -ge 300) { $shortRuns = 0 } else { $shortRuns = [Math]::Min($shortRuns + 1, 4) }
    $delay = [Math]::Min(60, 5 * [Math]::Pow(2, $shortRuns))
    Write-Output "$(Get-Date -Format s) Worker saiu com código $exitCode após $([Math]::Round($runtime))s; nova tentativa em $delay segundos."
    Start-Sleep -Seconds $delay
}

