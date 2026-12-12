$ErrorActionPreference = 'Stop'

$outputPath = Join-Path $PSScriptRoot 'public-schema.sql'
$temporaryDirectory = [System.IO.Path]::GetTempPath()
$temporaryPath = Join-Path $temporaryDirectory (
    'public-schema-' + [Guid]::NewGuid().ToString('N') + '.sql.tmp'
)
$pgDump = Get-Command -Name 'pg_dump' -ErrorAction SilentlyContinue

if ($null -eq $pgDump) {
    throw 'pg_dump was not found. Install PostgreSQL command-line tools first.'
}

if (Test-Path -LiteralPath $outputPath) {
    throw 'The schema export already exists; move it aside before creating another.'
}

$requiredConnectionVariables = @('PGHOST', 'PGDATABASE', 'PGUSER')
$missingConnectionVariables = @(
    $requiredConnectionVariables | Where-Object {
        [string]::IsNullOrWhiteSpace([Environment]::GetEnvironmentVariable($_))
    }
)

if ($missingConnectionVariables.Count -gt 0) {
    $missingVariableList = $missingConnectionVariables -join ', '
    $missingVariableMessage = 'Set required PostgreSQL connection variables outside the project: ' +
        $missingVariableList + '. Do not put credentials in this repository.'
    throw $missingVariableMessage
}

$pgPassFile = [Environment]::GetEnvironmentVariable('PGPASSFILE')
$sslMode = [Environment]::GetEnvironmentVariable('PGSSLMODE')
$defaultPgPassFile = Join-Path $env:APPDATA 'postgresql\pgpass.conf'

if ($sslMode -notin @('require', 'verify-ca', 'verify-full')) {
    throw 'Set PGSSLMODE to require, verify-ca, or verify-full before exporting.'
}

if (
    -not [string]::IsNullOrWhiteSpace($pgPassFile) -and
    -not (Test-Path -LiteralPath $pgPassFile)
) {
    throw 'PGPASSFILE does not point to an existing file.'
}

if (
    [string]::IsNullOrWhiteSpace($pgPassFile) -and
    -not (Test-Path -LiteralPath $defaultPgPassFile)
) {
    throw 'Configure PostgreSQL authentication outside the project using PGPASSFILE or the standard pgpass.conf location.'
}

try {
    $dumpArguments = @(
        '--schema-only',
        '--schema=public',
        '--no-owner',
        '--no-password',
        '--file=' + $temporaryPath
    )

    & $pgDump.Source @dumpArguments

    if ($LASTEXITCODE -ne 0) {
        throw 'pg_dump failed; no schema export was saved.'
    }

    if (
        -not (Test-Path -LiteralPath $temporaryPath) -or
        (Get-Item -LiteralPath $temporaryPath).Length -eq 0
    ) {
        throw 'pg_dump produced no schema output.'
    }

    $rowDataPattern = '^\s*COPY\s+.+\s+FROM\s+stdin;\s*$'
    if (Select-String -LiteralPath $temporaryPath -Pattern $rowDataPattern -Quiet) {
        throw 'The dump contains a COPY data section and was rejected.'
    }

    $credentialPatterns = @(
        '(?i)\bsb_(?:secret|publishable)_[a-z0-9_-]{8,}\b',
        '(?i)\bpostgres(?:ql)?://[^\s''"]+:[^\s''"]+@',
        '(?i)\bbearer\s+[a-z0-9._~-]{20,}',
        '(?i)\b(?:service_role|api[_-]?key)\s*[:=]\s*[''"]?[a-z0-9._~-]{12,}',
        '(?i)\bpassword\s*[:=]\s*[''"][^''"]{6,}[''"]'
    )

    if (
        Select-String -LiteralPath $temporaryPath `
            -Pattern $credentialPatterns `
            -Quiet
    ) {
        throw 'A credential-like value was detected; the dump was rejected without displaying matching text.'
    }

    Copy-Item -LiteralPath $temporaryPath -Destination $outputPath
    Write-Output 'Schema-only export saved to database/schema-export/public-schema.sql.'
    Write-Output 'The export contains no COPY data sections and passed credential-pattern scanning.'
} finally {
    if (Test-Path -LiteralPath $temporaryPath) {
        Remove-Item -LiteralPath $temporaryPath
    }
}
