$ErrorActionPreference = 'Stop'
if ($env:BLAPOS_RUN_SCALE -ne '1') { throw 'Set BLAPOS_RUN_SCALE=1 explicitly.' }
$taskRoot = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$taskDirectory = Join-Path $taskRoot 'storage/app/customers-scale-qa'
$taskPhp = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $taskPhp) { $taskPhp = 'C:/laragon/bin/php/php-8.1.10-Win32-vs16-x64/php.exe' }
$taskStartAt = ([DateTimeOffset]::UtcNow.ToUnixTimeMilliseconds() / 1000.0 + 6).ToString('F3', [Globalization.CultureInfo]::InvariantCulture)
$taskStarted = Get-Date
$taskWorkers = @()
foreach ($taskNumber in 1..5) {
    $taskKind = if ($taskNumber -eq 5) { 'concurrency-export' } else { 'concurrency-reader' }
    $taskArguments = @('-d', 'memory_limit=128M', 'tests/Performance/customer_scale.php', $taskKind, "$taskNumber", $taskStartAt)
    $taskProcess = Start-Process -FilePath $taskPhp -ArgumentList $taskArguments -WorkingDirectory $taskRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $taskDirectory "$taskKind-$taskNumber.out") -RedirectStandardError (Join-Path $taskDirectory "$taskKind-$taskNumber.log") -PassThru
    $taskWorkers += @{ process = $taskProcess; kind = $taskKind; worker = $taskNumber; peak_rss_bytes = 0L }
}
$taskPeakConcurrentRss = 0L
while ($taskWorkers.Where({ -not $_.process.HasExited }).Count -gt 0) {
    $taskCurrentRss = 0L
    foreach ($taskWorker in $taskWorkers) {
        if (-not $taskWorker.process.HasExited) {
            $taskWorker.process.Refresh()
            $taskCurrentRss += $taskWorker.process.WorkingSet64
            $taskWorker.peak_rss_bytes = [Math]::Max($taskWorker.peak_rss_bytes, $taskWorker.process.PeakWorkingSet64)
        }
    }
    $taskPeakConcurrentRss = [Math]::Max($taskPeakConcurrentRss, $taskCurrentRss)
    if (((Get-Date) - $taskStarted).TotalSeconds -gt 120) {
        foreach ($taskWorker in $taskWorkers) { if (-not $taskWorker.process.HasExited) { Stop-Process -Id $taskWorker.process.Id } }
        throw 'Owned concurrent workers exceeded the 120-second test budget.'
    }
    Start-Sleep -Milliseconds 200
}
$taskResults = foreach ($taskWorker in $taskWorkers) {
    $taskWorker.process.WaitForExit()
    if ($taskWorker.process.ExitCode -ne 0) { throw "Worker $($taskWorker.worker) failed; inspect its local log." }
    $taskProof = Join-Path $taskDirectory "$($taskWorker.kind)-$($taskWorker.worker).json"
    if (-not (Test-Path -LiteralPath $taskProof)) { throw 'Worker evidence was not generated.' }
    @{ kind = $taskWorker.kind; worker = $taskWorker.worker; peak_rss_bytes = $taskWorker.peak_rss_bytes; exit_code = $taskWorker.process.ExitCode }
}
@{ readers = 4; export_workers = 1; source_customers = 2000000; read_requests = 360; exported_rows_before_cancel = 100000; seconds = ((Get-Date) - $taskStarted).TotalSeconds; peak_concurrent_php_rss_bytes = $taskPeakConcurrentRss; workers = @($taskResults) } | ConvertTo-Json -Depth 5 | Set-Content -LiteralPath (Join-Path $taskDirectory 'concurrency-result.json')
