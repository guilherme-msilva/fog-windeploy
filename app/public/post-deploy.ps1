# FOGWinDeploy - Generic Post-Deploy Script (served via HTTPS from Provisioning Hub)

[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$ConfigPath,
    [string]$WorkDir = "C:\scripts\runtime",
    [string]$LogDir  = "C:\ProgramData\FOGWinDeploy\logs"
)

$ErrorActionPreference = "Stop"
New-Item -Path $LogDir -ItemType Directory -Force | Out-Null
Start-Transcript -Path (Join-Path $LogDir ("post-deploy-" + (Get-Date -Format "yyyyMMdd-HHmmss") + ".log")) -Append | Out-Null

try {
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $config = Get-Content -Path $ConfigPath -Raw -Encoding UTF8 | ConvertFrom-Json

    if ($config.entraId.enabled -and $config.entraId.zipUrl) {
        $aadDir = Join-Path $WorkDir "EntraID"
        New-Item -Path $aadDir -ItemType Directory -Force | Out-Null
        $zipPath = Join-Path $aadDir "package.zip"
        Invoke-WebRequest -Uri $config.entraId.zipUrl -OutFile $zipPath -UseBasicParsing -TimeoutSec 120
        Expand-Archive -Path $zipPath -DestinationPath $aadDir -Force

        $ppkg = $null
        if ($config.entraId.preferredPpkgName) {
            $ppkg = Get-ChildItem -Path $aadDir -Filter $config.entraId.preferredPpkgName -Recurse | Select-Object -First 1
        }
        if (-not $ppkg) { $ppkg = Get-ChildItem -Path $aadDir -Filter "*.ppkg" -Recurse | Select-Object -First 1 }
        if ($ppkg) {
            Install-ProvisioningPackage -Path $ppkg.FullName -ForceInstall -QuietInstall
        }
    }

    if ($config.printers.enabled -and $config.printers.driverZipUrl) {
        $drvDir = Join-Path $WorkDir "drivers"
        New-Item -Path $drvDir -ItemType Directory -Force | Out-Null
        $drvZip = Join-Path $drvDir "drivers.zip"
        Invoke-WebRequest -Uri $config.printers.driverZipUrl -OutFile $drvZip -UseBasicParsing -TimeoutSec 180
        Expand-Archive -Path $drvZip -DestinationPath $drvDir -Force

        $inf = Get-ChildItem -Path $drvDir -Filter $config.printers.driverInfName -Recurse | Select-Object -First 1
        if ($inf) {
            & pnputil.exe /add-driver "$($inf.FullName)" /install | Out-Host
            Add-PrinterDriver -Name $config.printers.driverName
            foreach ($ip in $config.printers.ports) {
                if (-not (Get-PrinterPort -Name $ip -ErrorAction SilentlyContinue)) {
                    Add-PrinterPort -Name $ip -PrinterHostAddress $ip
                }
            }
        }
    }

    if ($config.cleanup.removeScriptsFolder -and (Test-Path $config.cleanup.scriptsFolderPath)) {
        $target = $config.cleanup.scriptsFolderPath
        Start-Process -FilePath "cmd.exe" -ArgumentList "/c ping 127.0.0.1 -n 6 >nul & rmdir /s /q `"$target`"" -WindowStyle Hidden
    }
} finally {
    Stop-Transcript | Out-Null
}
