# Paquete para el hosting compartido con cPanel (Colombia Hosting), sin terminal en el servidor.
#
# Genera en deploy\cpanel\output:
#   - cocoo-nova.zip : la aplicacion lista (vendor sin dependencias de desarrollo, recursos compilados y
#                      archivos publicos en public\storage). SIN .env: el del servidor se conserva. Con
#                      -IncludeEnv (solo instalacion nueva) agrega un .env de produccion con APP_KEY nueva.
#   - cocoo-nova.sql : la base completa (equivale a migrate:fresh --seed con database\DB.xlsx) para
#                      importarla en phpMyAdmin.
#
# La base se genera en una base LOCAL APARTE (cocoo_cpanel); la base de desarrollo no se toca.
# Uso:  powershell -ExecutionPolicy Bypass -File deploy\cpanel\build.ps1 [-SkipDatabase] [-SkipPackage] [-IncludeEnv]

param(
    [switch]$SkipDatabase,
    [switch]$SkipPackage,
    [switch]$IncludeEnv,
    [string]$DeployDatabase = 'cocoo_cpanel',
    [string]$MysqlBin = 'C:\wamp64\bin\mysql\mysql9.1.0\bin'
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$out = Join-Path $PSScriptRoot 'output'
$stage = Join-Path $out 'cocoo-nova'
$utf8 = New-Object Text.UTF8Encoding $false

New-Item -ItemType Directory -Force $out | Out-Null

# Lee una variable del .env local (sin mostrarla).
function Get-EnvValue([string]$name) {
    $line = Get-Content (Join-Path $root '.env') | Where-Object { $_ -match "^$name=" } | Select-Object -First 1
    if (-not $line) { return '' }
    return ($line -replace "^$name=", '').Trim().Trim('"')
}

# ---------------------------------------------------------------- 1. Base de datos
if (-not $SkipDatabase) {
    Write-Host '== Generando la base de datos de pruebas en la base local' $DeployDatabase

    # Credenciales en un archivo temporal (no se pasan por la linea de comandos).
    $cnf = Join-Path $env:TEMP 'cocoo-cpanel-mysql.cnf'
    $cnfText = "[client]`nuser=$(Get-EnvValue 'DB_USERNAME')`npassword=$(Get-EnvValue 'DB_PASSWORD')`nhost=$(Get-EnvValue 'DB_HOST')`nport=$(Get-EnvValue 'DB_PORT')`n"
    [IO.File]::WriteAllText($cnf, $cnfText, $utf8)

    try {
        & "$MysqlBin\mysql.exe" "--defaults-extra-file=$cnf" -e "DROP DATABASE IF EXISTS ``$DeployDatabase``; CREATE DATABASE ``$DeployDatabase`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo crear la base local de pruebas.' }

        # Las variables del proceso tienen prioridad sobre el .env: se confirma antes de borrar nada.
        $env:DB_DATABASE = $DeployDatabase
        Push-Location $root
        $active = (php artisan tinker --execute="echo config('database.connections.mysql.database');" | Select-Object -Last 1).Trim()
        if ($active -ne $DeployDatabase) { throw "La conexion apunta a '$active' y no a '$DeployDatabase'. Se detiene para no borrar la base de desarrollo." }

        php artisan migrate:fresh --seed --force
        if ($LASTEXITCODE -ne 0) { throw 'Fallo migrate:fresh --seed en la base de pruebas.' }
        Pop-Location

        $sql = Join-Path $out 'cocoo-nova.sql'
        & "$MysqlBin\mysqldump.exe" "--defaults-extra-file=$cnf" --single-transaction --no-tablespaces --skip-triggers --set-gtid-purged=OFF `
            --default-character-set=utf8mb4 --hex-blob "--result-file=$sql" $DeployDatabase
        if ($LASTEXITCODE -ne 0) { throw 'Fallo mysqldump.' }

        # Compatibilidad con MySQL 8 / MariaDB del hosting: sin cifrado por tabla ni colaciones 0900 de MySQL 9.
        $dump = [IO.File]::ReadAllText($sql)
        $dump = $dump -replace "/\*!80016 DEFAULT ENCRYPTION='N' \*/", ''
        $dump = $dump -replace 'utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci'
        $dump = $dump -replace 'DEFINER=`[^`]+`@`[^`]+`', ''
        $header = "-- Cocoo Nova: base de datos de pruebas para cPanel ($(Get-Date -Format 'yyyy-MM-dd HH:mm')).`n" +
                  "-- Importar en phpMyAdmin dentro de la base creada en cPanel (seleccionarla primero).`n" +
                  "-- Usuarios iniciales: clave 'password', se cambia en el primer ingreso.`n" +
                  "SET FOREIGN_KEY_CHECKS=0;`n`n"
        [IO.File]::WriteAllText($sql, $header + $dump + "`nSET FOREIGN_KEY_CHECKS=1;`n", $utf8)
        Write-Host '   SQL generado:' $sql
    }
    finally {
        Remove-Item $cnf -ErrorAction SilentlyContinue
        Remove-Item Env:\DB_DATABASE -ErrorAction SilentlyContinue
    }
}

# ---------------------------------------------------------------- 2. Paquete de la aplicacion
if (-not $SkipPackage) {
    Write-Host '== Compilando recursos (Vite)'
    Push-Location $root
    npm run build
    if ($LASTEXITCODE -ne 0) { throw 'Fallo npm run build.' }
    Pop-Location

    Write-Host '== Copiando la aplicacion'
    if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
    $excludeDirs = @('.git', '.github', '.idea', '.vscode', '.claude', 'node_modules', 'vendor', 'tests', 'doc', 'deploy', 'storage',
                     'public\storage', 'database\data', 'Modules\Administrative\tests', 'Modules\HumanResources\tests',
                     'Modules\Pharmacy\tests', 'Modules\Shopping\tests') | ForEach-Object { Join-Path $root $_ }
    $excludeFiles = @('.env', '.env.*', 'hot', 'DB.xlsx', '*.sqlite', 'phpunit.xml', '.phpunit.result.cache', 'opencode.json', 'boost.json', 'AGENTS.md', 'CLAUDE.md')
    robocopy $root $stage /E /NFL /NDL /NJH /NJS /NP /XD $excludeDirs /XF $excludeFiles | Out-Null
    if ($LASTEXITCODE -ge 8) { throw 'Fallo la copia con robocopy.' }

    # public/hot lo crea el servidor de Vite (npm run dev): si viaja, el servidor pide los estilos a http://[::1]:5173.
    Remove-Item (Join-Path $stage 'public\hot') -Force -ErrorAction SilentlyContinue
    # Raiz protegida por si la aplicacion queda dentro de public_html (ver root.htaccess).
    Copy-Item (Join-Path $PSScriptRoot 'root.htaccess') (Join-Path $stage '.htaccess') -Force
    if (-not (Test-Path (Join-Path $stage 'public\build\manifest.json'))) { throw 'Falta public\build\manifest.json: npm run build no genero los recursos.' }

    # Paginas SFC sin el prefijo de rayo (U+26A1): el extractor de cPanel no respeta los nombres UTF-8 del zip y los
    # deja ilegibles ("Unable to find component"). Livewire resuelve igual "pages::x" con o sin el prefijo.
    $zap = [string][char]0x26A1
    Get-ChildItem $stage -Recurse -Force | Where-Object { $_.Name.Contains($zap) } | Sort-Object { $_.FullName.Length } -Descending | ForEach-Object {
        $clean = $_.Name.Replace($zap + [char]0xFE0F, '').Replace($zap + [char]0xFE0E, '').Replace($zap, '')
        $target = Join-Path $_.DirectoryName $clean
        if (Test-Path -LiteralPath $target) { throw "Ya existe ${target}: no se puede quitar el prefijo de $($_.FullName)" }
        Rename-Item -LiteralPath $_.FullName -NewName $clean
    }
    $left = Get-ChildItem $stage -Recurse -Force | Where-Object { $_.Name -match '[^\x00-\x7F]' } | Where-Object { $_.FullName -notmatch '\\(vendor|public\\storage|storage\\app)\\' }
    if ($left) { throw "Quedan nombres con caracteres no ASCII: $($left[0].FullName)" }

    # Caches locales: se regeneran en el servidor (no deben llevar rutas de Windows).
    Get-ChildItem (Join-Path $stage 'bootstrap\cache') -Filter *.php | Remove-Item -Force

    # storage debe existir antes de composer: package:discover arranca la aplicacion.
    Write-Host '== Estructura de storage y archivos publicos'
    foreach ($dir in 'storage\app\private', 'storage\app\public', 'storage\framework\cache\data', 'storage\framework\sessions',
                     'storage\framework\views', 'storage\framework\testing', 'storage\logs', 'public\storage') {
        New-Item -ItemType Directory -Force (Join-Path $stage $dir) | Out-Null
    }

    Write-Host '== Instalando dependencias de produccion (composer --no-dev)'
    Push-Location $stage
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress
    if ($LASTEXITCODE -ne 0) { throw 'Fallo composer install.' }
    Pop-Location

    # Sin storage:link en el servidor: los archivos publicos van directo en public\storage (PUBLIC_STORAGE_IN_PUBLIC=true).
    robocopy (Join-Path $root 'storage\app\public') (Join-Path $stage 'public\storage') /E /NFL /NDL /NJH /NJS /NP /XF .gitignore | Out-Null
    robocopy (Join-Path $root 'storage\app\private') (Join-Path $stage 'storage\app\private') /E /NFL /NDL /NJH /NJS /NP /XD livewire-tmp /XF .gitignore | Out-Null

    if ($IncludeEnv) {
        Write-Host '== .env de produccion (instalacion nueva)'
        $bytes = New-Object byte[] 32
        [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
        $envText = [IO.File]::ReadAllText((Join-Path $PSScriptRoot 'env.cpanel.example'))
        $envText = $envText.Replace('APP_KEY=', 'APP_KEY=base64:' + [Convert]::ToBase64String($bytes))
        [IO.File]::WriteAllText((Join-Path $stage '.env'), $envText.Replace("`r`n", "`n"), $utf8)
    } else {
        # Actualizacion: el .env del servidor no se toca (conserva APP_KEY, base de datos y correo).
        Write-Host '== Sin .env (se conserva el del servidor; use -IncludeEnv en una instalacion nueva)'
        $stageEnv = Join-Path $stage '.env'
        if (Test-Path $stageEnv) { Remove-Item $stageEnv -Force }
    }

    Write-Host '== Comprimiendo'
    $zip = Join-Path $out 'cocoo-nova.zip'
    if (Test-Path $zip) { Remove-Item $zip -Force }
    # Entrada por entrada con "/" como separador: el servidor es Linux. CreateFromDirectory de Windows
    # PowerShell 5.1 escribe "\" y tar.exe de Windows falla con tantos archivos.
    Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::Open($zip, [IO.Compression.ZipArchiveMode]::Create)
    try {
        Get-ChildItem $stage -Recurse -Force | ForEach-Object {
            $relative = $_.FullName.Substring($stage.Length + 1).Replace('\', '/')
            if ($_.PSIsContainer) {
                if (-not (Get-ChildItem $_.FullName -Force | Select-Object -First 1)) { $archive.CreateEntry("$relative/") | Out-Null }
            } else {
                [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $_.FullName, $relative, [IO.Compression.CompressionLevel]::Optimal) | Out-Null
            }
        }
    }
    finally { $archive.Dispose() }
    Write-Host '   Paquete generado:' $zip
}

Write-Host '== Listo. Siga las instrucciones de deploy\cpanel\LEEME.md'
