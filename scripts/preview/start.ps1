$ErrorActionPreference = 'Stop'
$root = (Resolve-Path "$PSScriptRoot\..\..").Path
$dir = Join-Path $env:LOCALAPPDATA 'RedeLivrePreview'
$mysql = (Get-Command mysqld.exe).Source
$php = (Get-Command php.exe).Source
$phpArgs = @('-d','opcache.enable_cli=1','-d','opcache.revalidate_freq=0','-d','upload_max_filesize=30M','-d','post_max_size=32M')
$enabled = & $php -m
foreach ($module in 'openssl','gd','intl','fileinfo') {
    if ($enabled -notcontains $module) { $phpArgs += '-d',"extension=$module" }
}
if (!(Test-Path "$root\vendor\autoload.php")) { throw 'Run composer install in the project directory first.' }
New-Item $dir -ItemType Directory -Force | Out-Null
if (!(Test-Path "$dir\keys.json")) {
    if (Test-Path "$dir\data") { throw 'Preview data exists without its configuration.' }
    $keys = @{}
    foreach ($name in 'root','database','api','federation') {
        $keys[$name] = & $php -r "echo bin2hex(random_bytes(32));"
        if ($keys[$name].Length -ne 64) { throw 'Unable to create preview keys.' }
    }
    $keys | ConvertTo-Json | Set-Content "$dir\keys.json" -Encoding ASCII
}
if (!(Test-Path "$dir\data")) {
    & $mysql --no-defaults --initialize-insecure "--datadir=$dir\data" --console
    if ($LASTEXITCODE) { throw 'Unable to prepare the preview database.' }
}
$env:REDE_LIVRE_PREVIEW = '1'
if (!(Get-NetTCPConnection -LocalPort 3308 -State Listen -ErrorAction SilentlyContinue)) {
    $dbArgs = @('--no-defaults',('--datadir="' + $dir + '\data"'),'--bind-address=127.0.0.1','--port=3308','--mysqlx=OFF','--innodb-buffer-pool-size=32M','--console')
    if (!(Test-Path "$dir\initialized")) {
        $keys = Get-Content "$dir\keys.json" -Raw | ConvertFrom-Json
        @"
ALTER USER 'root'@'localhost' IDENTIFIED BY '$($keys.root)';
CREATE DATABASE IF NOT EXISTS redelivre_preview CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'preview'@'127.0.0.1' IDENTIFIED BY '$($keys.database)';
GRANT ALL ON redelivre_preview.* TO 'preview'@'127.0.0.1';
"@ | Set-Content "$dir\setup.sql" -Encoding ASCII
        $dbArgs += '--init-file="' + $dir + '\setup.sql"'
    }
    $db = Start-Process $mysql -ArgumentList $dbArgs -PassThru -WindowStyle Hidden -RedirectStandardError "$dir\mysql.log"
    for ($i=0; $i -lt 60; $i++) {
        if ($db.HasExited) { throw "See $dir\mysql.log" }
        if (Select-String -Path "$dir\mysql.log" -Pattern 'ready for connections' -Quiet) { break }
        Start-Sleep -Milliseconds 500
    }
    if (Test-Path "$dir\setup.sql") { Remove-Item -LiteralPath "$dir\setup.sql" }
}
& $php @phpArgs "$PSScriptRoot\seed.php"
if ($LASTEXITCODE) { throw 'Cannot load preview data. Check port 3308 and the MySQL log.' }
New-Item "$dir\initialized" -ItemType File -Force | Out-Null
if (!(Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue)) {
    $site = Start-Process $php -ArgumentList ($phpArgs + @('-S','localhost:8000','-t','public')) -WorkingDirectory $root -WindowStyle Hidden -RedirectStandardError "$dir\php.log" -PassThru
    $site.Id | Set-Content "$dir\http.pid" -Encoding ASCII
}
if (!(Get-NetTCPConnection -LocalPort 8001 -State Listen -ErrorAction SilentlyContinue)) {
    $relay = Start-Process $php -ArgumentList ($phpArgs + @('scripts/live.php','start')) -WorkingDirectory $root -WindowStyle Hidden -RedirectStandardError "$dir\live-error.log" -RedirectStandardOutput "$dir\live-out.log" -PassThru
    $relay.Id | Set-Content "$dir\relay.pid" -Encoding ASCII
}
Write-Output 'Rede Livre preview at http://localhost:8000/'
