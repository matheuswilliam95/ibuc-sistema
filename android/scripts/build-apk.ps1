param(
    [switch]$Laboratorio,
    [string]$OrigemLaboratorio,
    [Parameter(Mandatory)][string]$Keystore,
    [Parameter(Mandatory)][string]$Alias,
    [Parameter(Mandatory)][string]$Destino,
    [string]$SdkRoot = $env:ANDROID_HOME,
    [string]$BuildDirectory = (Join-Path $env:LOCALAPPDATA 'IBUC/android-build'),
    [switch]$Offline
)

$ErrorActionPreference = 'Stop'
if (-not $SdkRoot) { $SdkRoot = Join-Path $env:LOCALAPPDATA 'Android/Sdk' }
if ($OrigemLaboratorio -and -not $Laboratorio) { throw 'A origem de laboratório exige -Laboratorio.' }
if (-not $env:IBUC_APK_STORE_PASSWORD -or -not $env:IBUC_APK_KEY_PASSWORD) {
    throw 'Disponibilize as senhas nas variáveis IBUC_APK_STORE_PASSWORD e IBUC_APK_KEY_PASSWORD da sessão.'
}

$taskSource = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).ProviderPath
$taskCheckout = (Split-Path $taskSource -Parent).TrimEnd('\') + '\'
$taskKey = (Resolve-Path -LiteralPath $Keystore).ProviderPath
if ($taskKey.StartsWith($taskCheckout, [StringComparison]::OrdinalIgnoreCase)) { throw 'Guarde a chave fora do checkout.' }
$taskOutput = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($Destino)
$taskSigner = Join-Path $SdkRoot 'build-tools/36.0.0/apksigner.bat'
if (-not (Test-Path -LiteralPath $taskSigner -PathType Leaf)) { throw 'Informe o SDK com Android Build Tools 36.0.0.' }

$taskRoot = (New-Item -ItemType Directory -Path $BuildDirectory -Force).FullName.TrimEnd('\') + '\'
# AGP on Windows requires an ASCII build path, even when the checkout contains accented names.
$taskStage = (New-Item -ItemType Directory -Path (Join-Path $taskRoot ('apk-' + [Guid]::NewGuid().ToString('N')))).FullName
$taskPriorSdk = $env:ANDROID_HOME
try {
    $env:ANDROID_HOME = (Resolve-Path -LiteralPath $SdkRoot).ProviderPath
    foreach ($taskName in @('settings.gradle', 'gradle.properties', 'gradlew.bat', 'gradle')) {
        Copy-Item -LiteralPath (Join-Path $taskSource $taskName) -Destination $taskStage -Recurse
    }
    $taskApp = (New-Item -ItemType Directory -Path (Join-Path $taskStage 'app')).FullName
    Copy-Item -LiteralPath (Join-Path $taskSource 'app/build.gradle') -Destination $taskApp
    Copy-Item -LiteralPath (Join-Path $taskSource 'app/src') -Destination $taskApp -Recurse

    $taskOptions = @('-p', $taskStage, '--no-daemon', ':app:assembleRelease')
    if ($Laboratorio) { $taskOptions += '-PibucLab=true' }
    if ($OrigemLaboratorio) { $taskOptions += "-PibucLabOrigin=$OrigemLaboratorio" }
    if ($Offline) { $taskOptions += '--offline' }
    & (Join-Path $taskStage 'gradlew.bat') @taskOptions
    if ($LASTEXITCODE -ne 0) { throw 'Falha na compilação do APK.' }

    New-Item -ItemType Directory -Path (Split-Path $taskOutput -Parent) -Force | Out-Null
    $taskUnsigned = Join-Path $taskStage 'app/build/outputs/apk/release/app-release-unsigned.apk'
    & $taskSigner sign --ks $taskKey --ks-key-alias $Alias --ks-pass 'env:IBUC_APK_STORE_PASSWORD' `
        --key-pass 'env:IBUC_APK_KEY_PASSWORD' --v4-signing-enabled false --out $taskOutput $taskUnsigned
    if ($LASTEXITCODE -ne 0) { throw 'Falha na assinatura do APK.' }
    & $taskSigner verify --print-certs $taskOutput
    if ($LASTEXITCODE -ne 0) { throw 'Falha na verificação da assinatura do APK.' }
    Write-Output $taskOutput
} finally {
    $env:ANDROID_HOME = $taskPriorSdk
    $taskResolvedStage = (Resolve-Path -LiteralPath $taskStage).ProviderPath
    if ($taskResolvedStage.StartsWith($taskRoot, [StringComparison]::OrdinalIgnoreCase)) {
        Remove-Item -LiteralPath $taskResolvedStage -Recurse -Force
    }
}
