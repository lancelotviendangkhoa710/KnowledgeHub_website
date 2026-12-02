param(
    [string]$SourceEnvFile = '.env.supabase.local',
    [string]$BackupDirectory = '.local-db-backups'
)

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)

function Read-Env([string]$Path) {
    if (-not (Test-Path -LiteralPath $Path)) { throw "Missing environment file: $Path" }
    $values = @{}
    foreach ($line in Get-Content -LiteralPath $Path) {
        if ($line -match '^([A-Z_]+)=(.*)$') { $values[$Matches[1]] = $Matches[2].Trim('"', "'") }
    }
    return $values
}

function Run([string]$Description, [string]$Executable, [string[]]$Arguments) {
    Write-Host $Description
    & $Executable @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Description failed (exit $LASTEXITCODE)." }
}

$source = Read-Env $SourceEnvFile
$local = Read-Env '.env.local-db'
foreach ($key in @('DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD')) {
    if (-not $source[$key]) { throw "Source environment is missing $key" }
}
if (-not $local['LOCAL_DB_PASSWORD']) { throw 'Local database password is missing.' }
if ($source['DB_HOST'] -notmatch '(^|\.)supabase\.com$') { throw 'Source host must be Supabase.' }

$root = (Get-Location).Path
$backups = [IO.Path]::GetFullPath((Join-Path $root $BackupDirectory))
New-Item -ItemType Directory -Force -Path $backups | Out-Null
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$localBackup = Join-Path $backups "local-before-refresh-$stamp.dump"
$sourceDump = Join-Path $backups "supabase-$stamp.dump"
$compose = @('--env-file','.env.local-db','-f','docker-compose.yml','-f','compose.local-db.yml')
$dbId = (& docker compose @compose ps -q db).Trim()
if ($LASTEXITCODE -ne 0 -or -not $dbId) { throw 'Local Docker database is not running.' }

Run 'Backing up local PostgreSQL' docker @('exec','-e',"PGPASSWORD=$($local['LOCAL_DB_PASSWORD'])",$dbId,
    'pg_dump','-U','knowledgehub_local','-d','knowledgehub_local','-Fc','-f','/tmp/local-before-refresh.dump')
Run 'Copying local backup' docker @('cp',"${dbId}:/tmp/local-before-refresh.dump",$localBackup)

$tempEnv = Join-Path $backups "source-$stamp.tmp.env"
try {
    @(
        "PGPASSWORD=$($source['DB_PASSWORD'])",
        "PGSSLMODE=$($source['DB_SSLMODE'] ?? 'require')"
    ) | Set-Content -LiteralPath $tempEnv -Encoding ascii
    Run 'Exporting Supabase public schema and data' docker @('run','--rm','--env-file',$tempEnv,
        '-v',"${backups}:/out",'pgvector/pgvector:pg17','pg_dump',
        '-h',$source['DB_HOST'],'-p',$source['DB_PORT'],'-U',$source['DB_USERNAME'],
        '-d',$source['DB_DATABASE'],'--schema=public','-Fc','-f',"/out/$(Split-Path $sourceDump -Leaf)")
} finally {
    Remove-Item -LiteralPath $tempEnv -ErrorAction SilentlyContinue
}
if ((Get-Item -LiteralPath $sourceDump).Length -lt 1024) { throw 'Supabase dump is unexpectedly small.' }

Run 'Pausing local web services' docker (@('compose') + $compose + @('stop','worker','app','nginx','frontend'))
try {
    Run 'Recreating local database' docker @('exec','-e',"PGPASSWORD=$($local['LOCAL_DB_PASSWORD'])",$dbId,
        'sh','-ec','dropdb -U knowledgehub_local --if-exists --force knowledgehub_local && createdb -U knowledgehub_local knowledgehub_local')
    Run 'Preparing pgvector' docker @('exec','-e',"PGPASSWORD=$($local['LOCAL_DB_PASSWORD'])",$dbId,
        'psql','-v','ON_ERROR_STOP=1','-U','knowledgehub_local','-d','knowledgehub_local',
        '-c','CREATE SCHEMA IF NOT EXISTS extensions;','-c','CREATE EXTENSION IF NOT EXISTS vector SCHEMA extensions;')
    Run 'Copying Supabase dump to local container' docker @('cp',$sourceDump,"${dbId}:/tmp/supabase-refresh.dump")
    Run 'Preparing restore list' docker @('exec',$dbId,'sh','-ec',
        "pg_restore -l /tmp/supabase-refresh.dump | sed '/ SCHEMA - public /s/^/;/' > /tmp/supabase-refresh.list")
    Run 'Restoring local database' docker @('exec','-e',"PGPASSWORD=$($local['LOCAL_DB_PASSWORD'])",$dbId,
        'pg_restore','-U','knowledgehub_local','-d','knowledgehub_local','--no-owner','--no-acl',
        '--single-transaction','--exit-on-error','-L','/tmp/supabase-refresh.list','/tmp/supabase-refresh.dump')
    Run 'Clearing only local notebook test data' docker @('exec','-e',"PGPASSWORD=$($local['LOCAL_DB_PASSWORD'])",$dbId,
        'psql','-v','ON_ERROR_STOP=1','-U','knowledgehub_local','-d','knowledgehub_local',
        '-c',"DELETE FROM public.conversations WHERE mode = 'notebook' AND id IS NOT NULL;")
    Run 'Checking restored counts' docker @('exec','-e',"PGPASSWORD=$($local['LOCAL_DB_PASSWORD'])",$dbId,
        'psql','-U','knowledgehub_local','-d','knowledgehub_local','-c',
        "SELECT (SELECT count(*) FROM pg_tables WHERE schemaname='public') AS tables, (SELECT count(*) FROM public.users) AS users, (SELECT count(*) FROM public.migrations) AS migrations;")
} finally {
    Run 'Applying local migrations' docker (@('compose') + $compose + @('run','--rm','--no-deps','app','php','artisan','migrate','--force'))
    Run 'Starting local web services' docker (@('compose') + $compose + @('up','-d','app','worker','nginx','frontend'))
}
Write-Host "Refresh complete. Local backup: $localBackup"
Write-Host "Supabase snapshot: $sourceDump"
