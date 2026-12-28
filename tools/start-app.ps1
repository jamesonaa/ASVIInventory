# Starts XAMPP's MySQL and the app if they are not already running, then opens the app in Chrome.
# Used by the "Start ASVI Inventory" desktop shortcut. Safe to run again at any time.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$url = 'http://127.0.0.1:8000'

function Test-Port([int]$Port) {
    $client = New-Object Net.Sockets.TcpClient
    try { $client.Connect('127.0.0.1', $Port); return $true } catch { return $false } finally { $client.Close() }
}

function Wait-Port([int]$Port, [string]$Name) {
    foreach ($i in 1..60) {
        if (Test-Port $Port) { return }
        Start-Sleep -Milliseconds 500
    }
    throw "$Name did not start within 30 seconds."
}

try {
    if (-not (Test-Port 3306)) {
        Start-Process 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini', '--standalone' -WorkingDirectory 'C:\xampp' -WindowStyle Hidden
        Wait-Port 3306 'MySQL'
    }
    if (-not (Test-Port 8000)) {
        # XAMPP's Apache with our own settings: 'php artisan serve' cuts off large files on Windows.
        $env:APP_ROOT = $root -replace '\\', '/'
        $env:APP_PORT = '8000'
        # Keeps compiled PHP in memory, so pages open several times faster. XAMPP's own php.ini stays as it is.
        $env:PHP_INI_SCAN_DIR = "$env:APP_ROOT/tools/php"
        Start-Process 'C:\xampp\apache\bin\httpd.exe' -ArgumentList '-f', "`"$env:APP_ROOT/tools/apache.conf`"" -WorkingDirectory $root -WindowStyle Hidden
        Wait-Port 8000 'The app'
    }
    $chrome = "$env:ProgramFiles\Google\Chrome\Application\chrome.exe"
    if (Test-Path $chrome) { Start-Process $chrome $url } else { Start-Process $url }
} catch {
    Add-Type -AssemblyName System.Windows.Forms
    [void][Windows.Forms.MessageBox]::Show("ASVI Inventory could not start.`n`n$($_.Exception.Message)", 'ASVI Inventory')
    exit 1
}
