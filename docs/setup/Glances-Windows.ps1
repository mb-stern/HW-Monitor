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
$base = Join-Path $env:ProgramFiles 'Python312\python.exe'
$task = Get-ScheduledTask -TaskName $name -TaskPath '\' -ErrorAction SilentlyContinue
if (!$task -and (Get-NetTCPConnection -LocalPort 61208,61218 -State Listen -ErrorAction SilentlyContinue)) {
    throw 'Port 61208 oder 61218 belegt. Laufendes Glances direkt in Symcon eintragen.'
}
Write-Host 'Glances wird eingerichtet. Das kann mehrere Minuten dauern.'
if (!(Test-Path -LiteralPath $python)) {
    if (!(Test-Path -LiteralPath $base)) {
        if (!(Get-Command winget.exe -ErrorAction SilentlyContinue)) {
            throw 'Bitte Python 3.12 fuer alle Benutzer im Standardordner installieren und erneut starten.'
        }
        & winget.exe install --id Python.Python.3.12 --exact --source winget --scope machine
        if (!(Test-Path -LiteralPath $base)) { throw 'Python 3.12 fuer alle Benutzer fehlt.' }
    }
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
            Write-Host 'Glances laeuft. Im Konfigurator unter Glances die passende Ziel-IP eintragen:'
            Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway } | ForEach-Object { $_.IPv4Address.IPAddress }
            return
        }
    } catch { continue }
}
throw 'Keine CPU/RAM-Daten. Aufgabenplanung > HWMonitor-Glances und Ports 61208/61218 pruefen.'
