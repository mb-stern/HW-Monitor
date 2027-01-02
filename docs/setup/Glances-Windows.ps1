#Requires -RunAsAdministrator
#Requires -Version 5.1
param([string]$SymconIP)
$ErrorActionPreference = 'Stop'
if (!$SymconIP) { $SymconIP = Read-Host 'IPv4 des Symcon-Servers' }
$address = $null
if ($SymconIP -notmatch '^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)' -or
    ![ipaddress]::TryParse($SymconIP,[ref]$address) -or $address.ToString() -ne $SymconIP) {
    throw 'Bitte eine private IPv4-Adresse eingeben.'
}
$name = 'HWMonitor-Glances'
$dir = Join-Path $env:ProgramFiles $name
$python = Join-Path $dir 'Scripts\python.exe'
$runner = Join-Path $dir 'metrics.py'
function Find-GlancesPython {
    foreach ($version in '3.14','3.13','3.12','3.11') {
        $key = "HKLM:\SOFTWARE\Python\PythonCore\$version\InstallPath"
        $registered = (Get-ItemProperty -LiteralPath $key -ErrorAction SilentlyContinue).ExecutablePath
        $standard = Join-Path $env:ProgramFiles ('Python' + $version.Replace('.','') + '\python.exe')
        foreach ($path in @($standard,$registered)) {
            if (!$path -or !(Test-Path -LiteralPath $path -PathType Leaf)) { continue }
            if (!$path.StartsWith($env:ProgramFiles + '\',[StringComparison]::OrdinalIgnoreCase)) { continue }
            & $path -I -c 'import sys,venv,ensurepip; sys.exit(not ((3,11)<=sys.version_info<(3,15) and sys.maxsize>2**32))' 2>$null
            if ($LASTEXITCODE -eq 0) { return $path }
        }
    }
}

function Install-GlancesPython {
    $answer = Read-Host 'Python fehlt. Python 3.14.11 von python.org fuer alle Benutzer installieren? [j/N]'
    if ("$answer".Trim() -notmatch '^(j|ja|y|yes)$') { return }
    $file = Join-Path $env:ProgramFiles ("HWMonitor-Python-" + [guid]::NewGuid() + '.exe')
    $protocol = [Net.ServicePointManager]::SecurityProtocol
    try {
        [Net.ServicePointManager]::SecurityProtocol = $protocol -bor [Net.SecurityProtocolType]::Tls12
        Write-Host 'Lade Python von python.org und pruefe die Signatur ...'
        $ProgressPreference = 'SilentlyContinue'
        Invoke-WebRequest -UseBasicParsing -Uri 'https://www.python.org/ftp/python/3.14.11/python-3.14.11-amd64.exe' -OutFile $file -TimeoutSec 300
        $hash = (Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash
        if ($hash -ne '6151191BC5710E215E92EDD214056313415330105E563C8028B78054539DABAE') {
            throw 'Python-Download: Pruefsumme stimmt nicht.'
        }
        $signature = Get-AuthenticodeSignature -LiteralPath $file
        if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notmatch '^CN=Python Software Foundation,') {
            throw 'Die Signatur der Python Software Foundation konnte nicht bestaetigt werden.'
        }
        Write-Host 'Installiere Python ...'
        $result = Start-Process -FilePath $file -ArgumentList '/quiet InstallAllUsers=1 Include_pip=1 Include_test=0 Include_launcher=0 PrependPath=0' -WindowStyle Hidden -PassThru -Wait
        if ($result.ExitCode -eq 3010) { throw 'Windows neu starten und das Skript erneut ausfuehren.' }
        if ($result.ExitCode -ne 0) { throw "Python-Installation fehlgeschlagen (Code $($result.ExitCode))." }
        $installed = Find-GlancesPython
        if (!$installed) { throw 'Python wurde nach der Installation nicht gefunden.' }
        return $installed
    } finally {
        [Net.ServicePointManager]::SecurityProtocol = $protocol
        if (Test-Path -LiteralPath $file) { Remove-Item -LiteralPath $file -Force }
    }
}
$task = Get-ScheduledTask -TaskName $name -TaskPath '\' -ErrorAction SilentlyContinue
if (!$task -and (Get-NetTCPConnection -LocalPort 61208,61218 -State Listen -ErrorAction SilentlyContinue)) {
    throw 'Port 61208 oder 61218 belegt. Bei laufendem Glances den Konfigurator aktualisieren.'
}
Write-Host 'Glances wird eingerichtet. Das kann mehrere Minuten dauern.'
if (!(Test-Path -LiteralPath $python)) {
    if (![Environment]::Is64BitProcess) { throw 'Bitte die 64-Bit-PowerShell verwenden.' }
    $base = Find-GlancesPython
    if (!$base) { $base = Install-GlancesPython }
    if (!$base) { Write-Host 'Abgebrochen. Keine Installation.'; return }
    & $base -I -m venv $dir
    if ($LASTEXITCODE) { throw 'Python-Umgebung konnte nicht angelegt werden.' }
}
& $python -I -m pip install --disable-pip-version-check 'glances[web]==5.0.1'
if ($LASTEXITCODE) { throw 'Glances-Installation fehlgeschlagen.' }
if ($task) { Stop-ScheduledTask -InputObject $task }
@'
# The Glances REST server stays on loopback. Only expose selected statistics.
import http.client
import ipaddress
import json
import runpy
import sys
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

peer = str(ipaddress.IPv4Address(sys.argv[1]))
allowed = ('system', 'uptime', 'cpu', 'percpu', 'mem', 'memswap', 'load',
           'processcount', 'fs', 'diskio', 'network', 'sensors')

class Endpoint(ThreadingHTTPServer):
    def verify_request(self, request, client_address):
        request.settimeout(6)
        return client_address[0] in (peer, '127.0.0.1')

class Metrics(BaseHTTPRequestHandler):
    def do_GET(self):
        if self.path != '/api/5/all':
            self.send_error(404)
            return
        conn = http.client.HTTPConnection('127.0.0.1', 61218, timeout=4)
        try:
            conn.request('GET', self.path)
            res = conn.getresponse()
            if res.status != 200:
                self.send_error(502)
                return
            data = json.load(res)
            body = json.dumps({k: data[k] for k in allowed if k in data}).encode()
        except (OSError, ValueError, http.client.HTTPException):
            self.send_error(503)
            return
        finally:
            conn.close()
        self.send_response(200)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

with Endpoint(('0.0.0.0', 61208), Metrics) as server:
    threading.Thread(target=server.serve_forever, daemon=True).start()
    sys.argv = ['glances', '-w', '-B', '127.0.0.1', '-p', '61218',
                '--disable-webui', '--disable-plugin', 'processlist']
    runpy.run_module('glances', run_name='__main__')
'@ | Set-Content -LiteralPath $runner -Encoding ASCII
$action = New-ScheduledTaskAction -Execute $python -Argument ('-I "' + $runner + '" ' + $SymconIP) -WorkingDirectory $dir
$principal = New-ScheduledTaskPrincipal -UserId 'S-1-5-19' -LogonType ServiceAccount
$settings = New-ScheduledTaskSettingsSet -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 5 -RestartInterval (New-TimeSpan -Minutes 1) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
Register-ScheduledTask -TaskName $name -Action $action -Trigger (New-ScheduledTaskTrigger -AtStartup) -Principal $principal -Settings $settings -Force | Out-Null
if (Get-NetFirewallRule -Name $name -ErrorAction SilentlyContinue) {
    Remove-NetFirewallRule -Name $name
}
New-NetFirewallRule -Name $name -DisplayName $name -Direction Inbound -Action Allow -Protocol TCP -LocalPort 61208 -RemoteAddress $SymconIP -Profile Private,Domain | Out-Null
Start-ScheduledTask -TaskName $name
for ($i=0; $i -lt 30; $i++) {
    Start-Sleep -Seconds 2
    try {
        $data = Invoke-RestMethod 'http://127.0.0.1:61208/api/5/all' -TimeoutSec 4
        if ($null -ne $data.cpu.total -and $null -ne $data.mem.percent) {
            Write-Host 'Glances laeuft. Konfigurator aktualisieren. Ziel-IP:'
            Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway } | ForEach-Object { $_.IPv4Address.IPAddress }
            return
        }
    } catch { continue }
}
throw 'Keine CPU/RAM-Daten. Aufgabenplanung > HWMonitor-Glances und Ports 61208/61218 pruefen.'
