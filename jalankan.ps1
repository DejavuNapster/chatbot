# Menjalankan Chatbot tanpa aplikasi Herd. Klik dua kali jalankan.bat untuk memakainya.
# Program PHP dan nginx diambil dari Herd yang sudah terpasang, tetapi Herd tidak perlu dibuka.

$ErrorActionPreference = 'Stop'

$url = 'http://localhost:8000'
$webPort = 8000
$phpPort = 9100
$php = Join-Path $HOME '.config\herd\bin\php84\php-cgi.exe'
$nginx = 'C:\Program Files\Herd\resources\app.asar.unpacked\resources\bin\nginx\nginx.exe'
$runtime = Join-Path $PSScriptRoot 'storage\app\server'

function Test-PortInUse([int] $port) {
    [bool](Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction Ignore)
}

function Test-Chatbot {
    try {
        (Invoke-WebRequest $url -UseBasicParsing -TimeoutSec 20).Content -match '<title[^>]*>Chatbot</title>'
    } catch {
        $false
    }
}

foreach ($program in $php, $nginx) {
    if (-not (Test-Path $program)) {
        throw "Program tidak ditemukan: $program"
    }
}

if (Test-PortInUse $webPort) {
    if (Test-Chatbot) {
        Write-Host 'Chatbot sudah berjalan. Membuka browser...'
        Start-Process $url
        return
    }

    throw "Port $webPort sedang dipakai program lain. Tutup program itu, lalu coba lagi."
}

if (Test-PortInUse $phpPort) {
    throw "Port $phpPort sedang dipakai program lain. Tutup program itu, lalu coba lagi."
}

New-Item -ItemType Directory -Force "$runtime\logs", "$runtime\temp" | Out-Null

# Hanya 127.0.0.1 yang didengarkan, jadi perangkat lain di jaringan tidak bisa membuka aplikasi ini.
$config = @'
worker_processes 1;
master_process off;
daemon off;
pid 'RUNTIME/nginx.pid';
error_log 'RUNTIME/logs/error.log';
events { worker_connections 1024; }

http {
    default_type application/octet-stream;
    types {
        text/html html; text/css css; application/javascript js; application/json json; font/woff2 woff2;
        image/png png; image/jpeg jpg jpeg; image/svg+xml svg; image/x-icon ico; text/plain txt;
    }
    access_log off;
    sendfile on;
    client_max_body_size 512m;
    fastcgi_buffer_size 512k;
    fastcgi_buffers 16 512k;

    server {
        listen 127.0.0.1:WEB_PORT;
        server_name localhost 127.0.0.1;
        root 'PUBLIC';

        location / { try_files $uri /index.php?$query_string; }

        location = /index.php {
            fastcgi_pass 127.0.0.1:PHP_PORT;
            fastcgi_read_timeout 660s; # Sedikit di atas batas menunggu model di config/chat.php.
            fastcgi_param QUERY_STRING $query_string;
            fastcgi_param REQUEST_METHOD $request_method;
            fastcgi_param CONTENT_TYPE $content_type;
            fastcgi_param CONTENT_LENGTH $content_length;
            fastcgi_param SCRIPT_FILENAME $document_root/index.php;
            fastcgi_param SCRIPT_NAME /index.php;
            fastcgi_param REQUEST_URI $request_uri;
            fastcgi_param DOCUMENT_ROOT $document_root;
            fastcgi_param SERVER_PROTOCOL $server_protocol;
            fastcgi_param REMOTE_ADDR $remote_addr;
            fastcgi_param REMOTE_PORT $remote_port;
            fastcgi_param SERVER_ADDR $server_addr;
            fastcgi_param SERVER_PORT $server_port;
            fastcgi_param SERVER_NAME $server_name;
            fastcgi_param REDIRECT_STATUS 200;
            fastcgi_param HTTP_PROXY "";
        }

        location ~ \.php$ { return 404; }
    }
}
'@

$config = $config.Replace('RUNTIME', $runtime.Replace('\', '/')).Replace('PUBLIC', "$PSScriptRoot\public".Replace('\', '/'))
$config = $config.Replace('WEB_PORT', $webPort).Replace('PHP_PORT', $phpPort)
[IO.File]::WriteAllText("$runtime\nginx.conf", $config)

# Beberapa proses PHP sekaligus, supaya tombol Stop tetap dilayani selama jawaban sedang dikirim.
$env:PHP_FCGI_CHILDREN = '4'
$env:PHP_FCGI_MAX_REQUESTS = '0'

$servers = @()

try {
    $servers += Start-Process $php -ArgumentList '-b', "127.0.0.1:$phpPort" -WorkingDirectory $PSScriptRoot -NoNewWindow -PassThru
    $servers += Start-Process $nginx -ArgumentList '-p', "`"$($runtime.Replace('\', '/'))/`"", '-c', 'nginx.conf' -WorkingDirectory $runtime -NoNewWindow -PassThru

    $deadline = (Get-Date).AddSeconds(30)

    while (-not (Test-Chatbot)) {
        if ((Get-Date) -gt $deadline -or ($servers | Where-Object HasExited)) {
            throw "Chatbot gagal dijalankan. Lihat catatan di $runtime\logs\error.log dan storage\logs\laravel.log."
        }

        Start-Sleep -Milliseconds 300
    }

    Write-Host ''
    Write-Host "Chatbot berjalan di $url"
    Write-Host 'Biarkan jendela ini terbuka selama dipakai. Tutup jendela ini untuk menghentikannya.'
    Start-Process $url

    while (-not ($servers | Where-Object HasExited)) {
        Start-Sleep -Seconds 1
    }

    throw 'Salah satu server berhenti sendiri. Jalankan lagi jalankan.bat.'
} finally {
    foreach ($server in $servers | Where-Object { -not $_.HasExited }) {
        taskkill.exe /PID $server.Id /T /F | Out-Null
    }
}
