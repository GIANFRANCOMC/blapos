$ErrorActionPreference = 'Stop'
if ($env:BLAPOS_RUN_SCALE -ne '1') { throw 'Set BLAPOS_RUN_SCALE=1 explicitly.' }
$taskProject = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$taskDirectory = Join-Path $taskProject 'storage/app/customers-scale-qa'
$taskArtifact = Get-Content -LiteralPath (Join-Path $taskDirectory 'export-result.json') -Raw | ConvertFrom-Json
if ($taskArtifact.rows -ne 2000000 -or $taskArtifact.task_id -notmatch '^[a-f0-9-]{36}$') { throw 'Expected the owned two-million-row artifact.' }
$taskBase = 'http://127.0.0.1:57752'
$taskHandler = [System.Net.Http.HttpClientHandler]::new()
$taskHandler.AllowAutoRedirect = $false
$taskHandler.CookieContainer = [System.Net.CookieContainer]::new()
$taskClient = [System.Net.Http.HttpClient]::new($taskHandler, $true)
$taskClient.Timeout = [TimeSpan]::FromSeconds(60)
$taskClient.DefaultRequestHeaders.Host = 'alpha.localhost:57752'
$taskLogin = $taskClient.GetAsync("$taskBase/login").GetAwaiter().GetResult()
$taskHtml = $taskLogin.Content.ReadAsStringAsync().GetAwaiter().GetResult()
$taskToken = [regex]::Match($taskHtml, 'name="_token"\s+value="([^"]+)"').Groups[1].Value
$taskLogin.Dispose()
if (-not $taskToken) { throw 'Login CSRF token not found.' }
$taskForm = [System.Collections.Generic.Dictionary[string,string]]::new()
$taskForm.Add('_token', $taskToken)
$taskForm.Add('email', 'admin@example.test')
$taskForm.Add('password', 'password')
$taskFormContent = [System.Net.Http.FormUrlEncodedContent]::new($taskForm)
$taskSignedIn = $taskClient.PostAsync("$taskBase/login", $taskFormContent).GetAwaiter().GetResult()
if ([int]$taskSignedIn.StatusCode -ne 302) { throw "Login returned $($taskSignedIn.StatusCode)." }
$taskSignedIn.Dispose()
$taskFormContent.Dispose()
$taskOutput = Join-Path $taskDirectory 'export.http-download.xlsx'
$taskStart = Get-Date
$taskResponse = $taskClient.GetAsync("$taskBase/customers/exports/$($taskArtifact.task_id)/download", [System.Net.Http.HttpCompletionOption]::ResponseHeadersRead).GetAwaiter().GetResult()
$taskStream = $taskResponse.Content.ReadAsStreamAsync().GetAwaiter().GetResult()
$taskDestination = [System.IO.File]::Create($taskOutput)
try { $taskStream.CopyTo($taskDestination, 131072) } finally { $taskDestination.Dispose(); $taskStream.Dispose(); $taskResponse.Dispose(); $taskClient.Dispose() }
$taskSeconds = ((Get-Date) - $taskStart).TotalSeconds
$taskFile = Get-Item -LiteralPath $taskOutput
$taskDigest = (Get-FileHash -LiteralPath $taskOutput -Algorithm SHA256).Hash.ToLowerInvariant()
if ([int]$taskResponse.StatusCode -ne 200 -or $taskFile.Length -ne $taskArtifact.bytes -or $taskDigest -ne $taskArtifact.sha256) { throw 'The HTTP download differs from the verified workbook.' }
@{ status = 200; bytes = $taskFile.Length; sha256 = $taskDigest; seconds = $taskSeconds; real_http = $true; real_authentication = $true; csrf = $true; streaming_to_file = $true; browser_mass_transfer = $false } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskDirectory 'http-download-result.json')
