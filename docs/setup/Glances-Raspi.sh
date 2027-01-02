#!/bin/bash
set -euo pipefail
# Raspberry Pi OS (Bookworm or newer)
[ "$(id -u)" = 0 ] || { echo 'Mit sudo bash starten.'; exit 1; }
dir=/opt/hwmonitor-glances
python=/usr/bin/python3
unit=/etc/systemd/system/hwmonitor-glances.service
if [ ! -f "$unit" ] && ss -ltnH | grep -E ':(61208|61218) ' >/dev/null; then
    echo 'Port belegt. Bei laufendem Glances den Konfigurator aktualisieren.'
    exit 1
fi
read -r -p "IPv4 des Symcon-Servers: " peer
echo 'Einrichtung kann mehrere Minuten dauern.'
confirm_python() {
    local answer
    read -r -p "$1 [j/N] " answer || answer=''
    case "$answer" in
        [jJ]|[jJ][aA]|[yY]|[yY][eE][sS]) return 0 ;;
        *) echo 'Abgebrochen. Keine Installation.'; exit 0 ;;
    esac
}
if ! "$python" -I -c 'import sys, venv, ensurepip; sys.exit(sys.version_info < (3,11))' 2>/dev/null; then
    confirm_python 'Python oder venv fehlt. Python 3 samt venv und Build-Paketen per APT installieren?'
    # Keep unrelated PPAs out of both APT calls. Preserve their cached indexes.
    glances_apt() {
        local sources=''
        if grep -qx 'ID=ubuntu' /etc/os-release; then
            if [ -s /etc/apt/sources.list.d/ubuntu.sources ]; then
                sources=/etc/apt/sources.list.d/ubuntu.sources
            elif grep -Eq '^[[:space:]]*deb[[:space:]].*[/ .]archive\.ubuntu\.com/ubuntu' /etc/apt/sources.list 2>/dev/null; then
                sources=/etc/apt/sources.list
            fi
        fi
        if [ -n "$sources" ]; then
            apt-get -o "Dir::Etc::sourcelist=$sources" -o Dir::Etc::sourceparts=- \
                -o APT::Get::List-Cleanup=false "$@"
        else
            apt-get "$@"
        fi
    }
    glances_apt update
    glances_apt install --no-remove -y python3 python3-venv python3-dev build-essential
fi
"$python" - "$peer" <<'PY'
import ipaddress, sys
ip = ipaddress.IPv4Address(sys.argv[1])
if not any(ip in ipaddress.ip_network(n) for n in ('10.0.0.0/8','192.168.0.0/16','172.16.0.0/12')):
    sys.exit('Private IPv4-Adresse erforderlich.')
if sys.version_info < (3, 11):
    sys.exit('Python ab 3.11 erforderlich.')
PY
"$python" -m venv "$dir"
"$dir/bin/python" -I -m pip install --disable-pip-version-check 'glances[web]==5.0.1'
if [ -f "$unit" ]; then systemctl stop hwmonitor-glances.service; fi
cat > "$dir/metrics.py" <<'PY'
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
PY
cat > "$unit" <<EOF
[Unit]
Description=HW Monitor Glances
After=network.target
[Service]
DynamicUser=yes
StateDirectory=hwmonitor-glances
Environment=HOME=/var/lib/hwmonitor-glances
ExecStart=$dir/bin/python -I $dir/metrics.py $peer
Restart=on-failure
RestartSec=10
NoNewPrivileges=yes
PrivateTmp=yes
[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable --now hwmonitor-glances.service
"$dir/bin/python" - "$peer" <<'PY'
import json, socket, sys, time, urllib.request
for _ in range(40):
    time.sleep(2)
    try:
        with urllib.request.urlopen('http://127.0.0.1:61208/api/5/all', timeout=3) as response:
            data = json.load(response)
        if data['cpu']['total'] is not None and data['mem']['percent'] is not None:
            with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
                s.connect((sys.argv[1], 61208))
                print('Glances laeuft. Konfigurator aktualisieren. Ziel-IP:', s.getsockname()[0])
            break
    except (OSError, ValueError, KeyError, TypeError):
        pass
else:
    sys.exit('Glances antwortet nicht. Dienst und Ports 61208/61218 pruefen.')
PY
