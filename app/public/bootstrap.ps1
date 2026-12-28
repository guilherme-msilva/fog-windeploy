# FOGWinDeploy - Generic Client Bootstrap Script
# Placed inside the Windows image at C:\scripts\bootstrap.ps1

[CmdletBinding()]
param(
    [string]$BaseUrl = "__PUBLIC_BASE_URL__",
    [string]$WorkDir = "C:\scripts\runtime",
    [string]$LogDir  = "C:\ProgramData\FOGWinDeploy\logs",
    [int]$MaxWaitMinutes = 15
)

$ErrorActionPreference = "Stop"
New-Item -Path $WorkDir -ItemType Directory -Force | Out-Null
New-Item -Path $LogDir  -ItemType Directory -Force | Out-Null
Start-Transcript -Path (Join-Path $LogDir ("bootstrap-" + (Get-Date -Format "yyyyMMdd-HHmmss") + ".log")) -Append | Out-Null

try {
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $configUrl = "$BaseUrl/files/config.json"
    $scriptUrl = "$BaseUrl/post-deploy.ps1"

    $deadline = (Get-Date).AddMinutes($MaxWaitMinutes)
    $ready = $false
    while (-not $ready -and (Get-Date) -lt $deadline) {
        try {
            $resp = Invoke-WebRequest -Uri $configUrl -Method Head -UseBasicParsing -TimeoutSec 10
            if ($resp.StatusCode -ge 200 -and $resp.StatusCode -lt 400) { $ready = $true; break }
        } catch {
            Start-Sleep -Seconds 5
        }
    }
    if (-not $ready) { throw "Timeout waiting for $configUrl" }

    $localConfig = Join-Path $WorkDir "config.json"
    $localScript = Join-Path $WorkDir "post-deploy.ps1"
    Invoke-WebRequest -Uri $configUrl -OutFile $localConfig -UseBasicParsing -TimeoutSec 60
    Invoke-WebRequest -Uri $scriptUrl -OutFile $localScript -UseBasicParsing -TimeoutSec 60
    & $localScript -ConfigPath $localConfig -WorkDir $WorkDir -LogDir $LogDir
} finally {
    Stop-Transcript | Out-Null
}
