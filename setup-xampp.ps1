param(
    [ValidateRange(1,65535)][int]$Port = 3306,
    [string]$Admin = 'root',
    [string]$PhpPath,
    [ValidateRange(1,65535)][int]$WebPort = 8000,
    [switch]$BlankAdminPassword,
    [switch]$ImportAccounts,
    [switch]$Start
)
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

function Invoke-CheckedCommand {
    param($Program, [string[]]$Arguments)
    & $Program @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Program failed ($LASTEXITCODE)." }
}

if (!$PhpPath) {
    $candidates = @((Get-Command php.exe -All -ErrorAction SilentlyContinue).Source) +
        @(Get-ChildItem "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.*\php.exe" -ErrorAction SilentlyContinue | ForEach-Object FullName)
    foreach ($candidate in $candidates) {
        if (!$candidate) { continue }
        & $candidate -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'
        if ($LASTEXITCODE -eq 0) { $PhpPath = $candidate; break }
    }
}
if (!$PhpPath) { throw 'Install PHP 8.3+ or specify -PhpPath.' }
$env:Path = (Split-Path (Resolve-Path $PhpPath).Path) + ';' + $env:Path
Invoke-CheckedCommand php.exe @('-r',"exit(PHP_VERSION_ID >= 80300 && extension_loaded('pdo_mysql') ? 0 : 1);")
if ($Start) {
    # Cache compiled PHP only in this server. Check source edits on every request.
    $options = @()
    & php.exe -r "exit(extension_loaded('Zend OPcache') ? 0 : 1);"
    if ($LASTEXITCODE -ne 0) {
        $dll = & php.exe -r "echo ini_get('extension_dir'), DIRECTORY_SEPARATOR, 'php_opcache.dll';"
        if (Test-Path -LiteralPath $dll) { $options += @('-d','zend_extension=opcache') }
    }
    $options += @('-d','opcache.enable_cli=1','-d','opcache.validate_timestamps=1','-d','opcache.revalidate_freq=0')
    Push-Location public
    try {
        Invoke-CheckedCommand php.exe ($options + @('-S',"127.0.0.1:$WebPort",'../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'))
    } finally {
        Pop-Location
    }
    return
}
foreach ($name in 'DB_URL','DB_SOCKET','DB_HOST','DB_PORT','DB_DATABASE','DB_CONNECTION','DB_USERNAME','DB_PASSWORD','APP_ENV','APP_KEY') {
    if (Test-Path "Env:$name") { throw "Remove the $name environment override before setup." }
}
Invoke-CheckedCommand composer @('--version')
Invoke-CheckedCommand node.exe @('-e',"if (Number(process.versions.node.split('.')[0]) < 22 || (process.versions.node.startsWith('22.') && Number(process.versions.node.split('.')[1]) < 12)) process.exit(1)")
Invoke-CheckedCommand npm.cmd @('--version')
$client = New-Object System.Net.Sockets.TcpClient
try { $client.Connect('127.0.0.1',$Port) } catch { throw "Start XAMPP MySQL on port $Port." } finally { $client.Dispose() }
Invoke-CheckedCommand composer @('install','--no-interaction','--prefer-dist')
Invoke-CheckedCommand php.exe @('artisan','config:clear')
$credential = if ($BlankAdminPassword) { [Security.SecureString]::new() } else {
    Read-Host "Local MySQL password for $Admin (Enter if blank)" -AsSecureString
}
$plain = [System.Net.NetworkCredential]::new('', $credential).Password
[Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($plain)) | & php.exe scripts/setup-xampp.php $Port $Admin
$plain = $null
$credential.Dispose()
if ($LASTEXITCODE -ne 0) { throw 'Database configuration failed.' }
Invoke-CheckedCommand php.exe @('artisan','migrate','--force')
Invoke-CheckedCommand npm.cmd @('ci')
Invoke-CheckedCommand npm.cmd @('run','build')
if ($ImportAccounts) { Invoke-CheckedCommand php.exe @('artisan','accounts:import') }
Write-Host 'Ready. Run .\setup-xampp.ps1 -Start to launch the app.'
