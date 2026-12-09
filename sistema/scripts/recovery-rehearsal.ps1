#Requires -Version 7.4
param(
    [string]$PostgresBin = "$env:LOCALAPPDATA/IBUC/postgresql-17.12/pgsql/bin",
    [ValidateRange(1024, 65535)][int]$Port = 55433
)

$ErrorActionPreference = 'Stop'
$taskRun = [guid]::NewGuid().ToString('N')
$taskRoot = [IO.Path]::GetFullPath((Join-Path $env:LOCALAPPDATA 'IBUC/recovery-rehearsals'))
$taskRuntime = Join-Path $taskRoot $taskRun
$taskData = Join-Path $taskRuntime 'data'
$taskApp = Split-Path $PSScriptRoot -Parent
$taskSource = 'ibuc_structure_demo'
$taskTarget = 'ibuc_structure_test'
$taskAdmin = 'ibuc_recovery_admin'
$taskSecrets = @{}
foreach ($role in @($taskAdmin, $taskSource, $taskTarget)) {
    $taskSecrets[$role] = [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
}
$taskEnvironment = @{
    IBUC_RECOVERY_RUN = $taskRun
    IBUC_STRUCTURE_DEMO = 'true'
    IBUC_ACCOUNTS_DEMO = 'true'
    APP_ENV = 'local'
    APP_DEBUG = 'false'
    APP_KEY = 'base64:' + [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
    APP_PREVIOUS_KEYS = ''
    APP_CONFIG_CACHE = (Join-Path $taskRuntime 'unused-config.php')
    APP_URL = 'http://127.0.0.1'
    DB_CONNECTION = 'pgsql'
    DB_URL = ''
    DB_HOST = '127.0.0.1'
    DB_PORT = "$Port"
    DB_SSLMODE = 'disable'
    DB_DATABASE = ''
    DB_USERNAME = ''
    DB_PASSWORD = ''
    SESSION_CONNECTION = 'pgsql'
    SESSION_DRIVER = 'database'
    SESSION_TABLE = 'sessions'
    SESSION_ENCRYPT = 'true'
    CACHE_STORE = 'array'
    QUEUE_CONNECTION = 'sync'
    MAIL_MAILER = 'array'
    PGPASSWORD = ''
    PGOPTIONS = ''
    PGSSLMODE = 'disable'
}

foreach ($name in @('pg_ctl', 'initdb', 'psql', 'createdb', 'pg_dump', 'pg_restore')) {
    if (-not (Test-Path -LiteralPath (Join-Path $PostgresBin "$name.exe") -PathType Leaf)) {
        throw "Binário PostgreSQL ausente: $name. Informe -PostgresBin."
    }
}
if (-not (Test-Path -LiteralPath (Join-Path $taskApp 'vendor/autoload.php') -PathType Leaf)) {
    throw 'Instale as dependências da aplicação antes do ensaio.'
}

function Invoke-Pg([string]$Name, [string[]]$Arguments) {
    & (Join-Path $PostgresBin "$Name.exe") @Arguments
    if ($LASTEXITCODE -ne 0) { throw "Falha do PostgreSQL durante o ensaio: $Name." }
}

function Use-Database([string]$Database) {
    $env:DB_DATABASE = $Database
    $env:DB_USERNAME = $Database
    $env:DB_PASSWORD = $taskSecrets[$Database]
    $env:PGPASSWORD = $taskSecrets[$Database]
}

function Invoke-Scenario([string]$Phase, [string]$InputJson = '{}') {
    $result = $InputJson | & php scripts/recovery-scenario.php $Phase
    if ($LASTEXITCODE -ne 0) { throw "O cenário falhou na etapa $Phase." }
    $result
}

function Seal-Artifact([byte[]]$Bytes, [string]$Purpose, [string]$Path) {
    $nonce = [Security.Cryptography.RandomNumberGenerator]::GetBytes(12)
    $tag = [byte[]]::new(16)
    $ciphertext = [byte[]]::new($Bytes.Length)
    $taskCipher.Encrypt($nonce, $Bytes, $ciphertext, $tag, [Text.Encoding]::UTF8.GetBytes("$taskRun/$Purpose"))
    [IO.File]::WriteAllBytes($Path, ($nonce + $tag + $ciphertext))
}

function Open-Artifact([byte[]]$Sealed, [string]$Purpose) {
    if ($Sealed.Length -lt 29) { throw 'Artefato de ensaio truncado.' }
    $plaintext = [byte[]]::new($Sealed.Length - 28)
    $taskCipher.Decrypt(
        [byte[]]$Sealed[0..11],
        [byte[]]$Sealed[28..($Sealed.Length - 1)],
        [byte[]]$Sealed[12..27],
        $plaintext,
        [Text.Encoding]::UTF8.GetBytes("$taskRun/$Purpose")
    )
    return , $plaintext
}

$taskTotal = [Diagnostics.Stopwatch]::StartNew()
$taskPrevious = @{}
$taskCipher = $null
$taskReport = $null
Push-Location -LiteralPath $taskApp
try {
    New-Item -ItemType Directory -Path $taskRuntime | Out-Null
    $taskIdentity = [Security.Principal.WindowsIdentity]::GetCurrent().Name
    & icacls.exe $taskRuntime '/inheritance:r' '/grant:r' "${taskIdentity}:(OI)(CI)F" | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Não foi possível restringir os arquivos do ensaio.' }
    foreach ($name in $taskEnvironment.Keys) {
        $taskPrevious[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
        [Environment]::SetEnvironmentVariable($name, $taskEnvironment[$name], 'Process')
    }

    $adminPasswordFile = Join-Path $taskRuntime 'init-password.tmp'
    try {
        [IO.File]::WriteAllText($adminPasswordFile, $taskSecrets[$taskAdmin])
        Invoke-Pg initdb @('-D', $taskData, '-U', $taskAdmin, '--auth=scram-sha-256', '--encoding=UTF8', '--locale=C', "--pwfile=$adminPasswordFile") | Out-Null
    } finally {
        if (Test-Path -LiteralPath $adminPasswordFile) { Remove-Item -LiteralPath $adminPasswordFile }
    }
    Invoke-Pg pg_ctl @('-D', $taskData, '-l', (Join-Path $taskRuntime 'postgres.log'), '-o', "-h 127.0.0.1 -p $Port", 'start', '-w')
    $env:PGPASSWORD = $taskSecrets[$taskAdmin]
    $taskPg = @('-h', '127.0.0.1', '-p', "$Port", '-w')
    $taskSql = $taskPg + @('-X', '-q', '-U', $taskAdmin, '-d', 'postgres', '-v', 'ON_ERROR_STOP=1')
    $serverData = Invoke-Pg psql ($taskSql + @('-tAc', 'SHOW data_directory'))
    if ([IO.Path]::GetFullPath($serverData) -ne [IO.Path]::GetFullPath($taskData)) {
        throw 'A conexão não corresponde ao diretório temporário do ensaio.'
    }
    foreach ($role in @($taskSource, $taskTarget)) {
        $rolePassword = $taskSecrets[$role]
        "CREATE ROLE $role LOGIN PASSWORD '$rolePassword'; GRANT pg_read_all_settings TO $role;" | & (Join-Path $PostgresBin 'psql.exe') @taskSql *> $null
        if ($LASTEXITCODE -ne 0) { throw 'Não foi possível preparar o papel de uma base temporária.' }
        Invoke-Pg createdb ($taskPg + @('-U', $taskAdmin, '-O', $role, $role))
        Invoke-Pg psql ($taskSql + @('-c', "REVOKE CONNECT ON DATABASE $role FROM PUBLIC; GRANT CONNECT ON DATABASE $role TO $role;"))
    }

    Use-Database $taskSource
    & php artisan migrate --force --no-interaction *> (Join-Path $taskRuntime 'migration.log')
    if ($LASTEXITCODE -ne 0) { throw 'Falha ao migrar a origem temporária.' }
    & php artisan db:seed --class=StaffDemoSeeder --force --no-interaction *> (Join-Path $taskRuntime 'seed.log')
    if ($LASTEXITCODE -ne 0) { throw 'Falha ao preparar os dados fictícios.' }
    $snapshot = Invoke-Scenario snapshot | ConvertFrom-Json -AsHashtable
    $taskKey = [Security.Cryptography.RandomNumberGenerator]::GetBytes(32)
    try {
        $taskCipher = [Security.Cryptography.AesGcm]::new($taskKey, 16)
    } finally {
        [Array]::Clear($taskKey)
    }
    $taskTime = [Diagnostics.Stopwatch]::StartNew()
    $rawArchive = Join-Path $taskRuntime 'raw.dump'
    $sealedArchive = Join-Path $taskRuntime 'archive.gcm'
    $sealedManifest = Join-Path $taskRuntime 'manifest.gcm'
    $sealedJournal = Join-Path $taskRuntime 'journal.gcm'
    Invoke-Pg pg_dump ($taskPg + @('-U', $taskSource, '-d', $taskSource, '--format=custom', "--file=$rawArchive"))
    $snapshot['archive_sha256'] = (Get-FileHash -LiteralPath $rawArchive -Algorithm SHA256).Hash
    Seal-Artifact ([IO.File]::ReadAllBytes($rawArchive)) 'archive' $sealedArchive
    Seal-Artifact ([Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -InputObject $snapshot -Depth 8 -Compress))) 'manifest' $sealedManifest
    Remove-Item -LiteralPath $rawArchive
    $copyMs = $taskTime.ElapsedMilliseconds

    # The newer custody record is created from real changes in the origin after the dump.
    $revocations = Invoke-Scenario revoke (ConvertTo-Json -InputObject @{ watermark = $snapshot['watermark'] } -Compress)
    Seal-Artifact ([Text.Encoding]::UTF8.GetBytes($revocations)) 'journal' $sealedJournal

    $taskTime.Restart()
    Use-Database $taskTarget
    $manifestJson = [Text.Encoding]::UTF8.GetString((Open-Artifact ([IO.File]::ReadAllBytes($sealedManifest)) 'manifest'))
    $manifest = $manifestJson | ConvertFrom-Json -AsHashtable
    $altered = [IO.File]::ReadAllBytes($sealedArchive)
    $altered[28] = $altered[28] -bxor 1
    try {
        $null = Open-Artifact $altered 'archive'
        throw 'Uma cópia adulterada foi aceita.'
    } catch [Security.Cryptography.AuthenticationTagMismatchException] {
        $alterationRejected = $true
    }
    $restoredArchive = Join-Path $taskRuntime 'restore.dump'
    [IO.File]::WriteAllBytes($restoredArchive, (Open-Artifact ([IO.File]::ReadAllBytes($sealedArchive)) 'archive'))
    if ((Get-FileHash -LiteralPath $restoredArchive -Algorithm SHA256).Hash -cne $manifest['archive_sha256']) {
        throw 'O checksum restaurado diverge do manifesto.'
    }
    Invoke-Pg pg_restore ($taskPg + @('-U', $taskTarget, '-d', $taskTarget, '--single-transaction', '--exit-on-error', '--no-owner', '--no-privileges', $restoredArchive))
    Remove-Item -LiteralPath $restoredArchive
    $restoreMs = $taskTime.ElapsedMilliseconds

    $taskTime.Restart()
    $withoutJournal = ConvertTo-Json -InputObject @{ inventory = $manifest; journal = @() } -Depth 8 -Compress
    $negativeResult = $withoutJournal | & php scripts/recovery-scenario.php reconcile 2>&1
    if ($LASTEXITCODE -ne 1 -or ([string]$negativeResult -notlike '*Registro posterior à cópia incompleto*')) {
        throw 'O ensaio não confirmou o bloqueio por registro de revogação incompleto.'
    }
    $journalJson = [Text.Encoding]::UTF8.GetString((Open-Artifact ([IO.File]::ReadAllBytes($sealedJournal)) 'journal'))
    $taskReport = Invoke-Scenario reconcile ('{"inventory":' + $manifestJson + ',"journal":' + $journalJson + '}') | ConvertFrom-Json -AsHashtable
    $taskReport['snapshot_at_utc'] = [DateTimeOffset]::FromUnixTimeSeconds($manifest['snapshot_epoch']).ToString('yyyy-MM-ddTHH:mm:ssZ')
    $taskReport['postgres'] = $manifest['server']
    $taskReport['framework'] = $manifest['framework']
    $taskReport['altered_copy_rejected'] = $alterationRejected
    $taskReport['missing_revocations_rejected'] = $true
    $taskReport['copy_encrypt_ms'] = $copyMs
    $taskReport['restore_ms'] = $restoreMs
    $taskReport['reconcile_verify_ms'] = $taskTime.ElapsedMilliseconds
} finally {
    try {
        if (Test-Path -LiteralPath (Join-Path $taskData 'PG_VERSION')) {
            & (Join-Path $PostgresBin 'pg_ctl.exe') '-D' $taskData 'status' *> $null
            if ($LASTEXITCODE -eq 0) {
                Invoke-Pg pg_ctl @('-D', $taskData, 'stop', '-m', 'fast', '-w') | Out-Null
            }
        }
        if (Test-Path -LiteralPath $taskRuntime) {
            $resolved = Get-Item -LiteralPath (Resolve-Path -LiteralPath $taskRuntime).ProviderPath
            if ($resolved.FullName -ne (Join-Path $taskRoot $taskRun) -or ($resolved.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
                throw 'O diretório temporário não passou pela verificação de limpeza.'
            }
            Remove-Item -LiteralPath $resolved.FullName -Recurse -Force
        }
    } finally {
        if ($null -ne $taskCipher) { $taskCipher.Dispose() }
        foreach ($name in $taskPrevious.Keys) {
            [Environment]::SetEnvironmentVariable($name, $taskPrevious[$name], 'Process')
        }
        Pop-Location
    }
}
$taskReport['total_ms'] = $taskTotal.ElapsedMilliseconds
$taskReport | ConvertTo-Json -Depth 8
