#!/usr/bin/env bash
# HW Monitor: lokal mit sudo bash setup/hwmonitor.sh Server|Ziel|Verbinden
# Server [Dienstkonto], Ziel [Server-IPv4], Verbinden [Ziel-IPv4]
set -euo pipefail
umask 077
die() { echo "$*" >&2; exit 1; }
role=${1:-}
if [[ -z $role ]]; then
    role=Koppeln
    if [[ -f /home/hwmonitor/.ssh/authorized_keys ]]; then role=Aktualisieren; fi
fi
dir=/var/lib/hwmonitor
key=$dir/nas
known=$dir/known_hosts
user=hwmonitor
public_key() {
    local kind blob rest
    read -r kind blob rest <<< "$1"
    [[ $kind == ssh-ed25519 && $blob =~ ^AAAAC3NzaC1lZDI1NTE5AAAAI[A-Za-z0-9+/]{43}$ ]] || die 'ED25519-Key erwartet'
    printf '%s %s\n' "$kind" "$blob"
}
install_ssh() {
    if command -v apt-get >/dev/null; then
        apt-get update
        apt-get install -y "openssh-$1"
    elif command -v dnf >/dev/null; then
        if [[ $1 == client ]]; then dnf install -y openssh-clients; else dnf install -y openssh-server; fi
    else die "OpenSSH $1 manuell installieren"; fi
}
if [[ $role == Pruefen ]]; then
    for cmd in awk df base64 sleep; do command -v "$cmd"; done
    exit
fi
(( EUID == 0 )) || die 'Mit sudo bash starten'
if [[ $role == Server ]]; then
    service=${2:-$(systemctl show symcon.service --property=User --value 2>/dev/null || true)}
    [[ -n $service ]] || read -rp 'Symcon-Dienstbenutzer (z.B. root): ' service
    id "$service" >/dev/null
    [[ -x /usr/bin/ssh ]] && command -v ssh-keygen >/dev/null || install_ssh client
    for f in "$dir" "$key" "$key.pub" "$known"; do [[ ! -L $f ]] || die "Symlink: $f"; done
    install -d -o "$service" -m 700 "$dir"
    if [[ ! -e $key && ! -e $key.pub ]]; then
        runuser -u "$service" -- ssh-keygen -q -t ed25519 -N '' -f "$key"
    fi
    [[ -f $key && -f $key.pub ]] || die 'Schlüsselpaar unvollständig'
    touch "$known"
    chown "$service" "$key" "$key.pub" "$known"
    chmod 600 "$key" "$key.pub" "$known"
    echo "Dienst: $service | Schlüssel: $key | Hostdatei: $known"
    echo 'Diese öffentliche Zeile auf dem Ziel einfügen:'
    public_key "$(cat "$key.pub")"
    exit
fi
extended_payload() {
    python3 -I -c 'import base64,gzip,sys; print(base64.b64encode(gzip.compress(sys.stdin.buffer.read(),mtime=0)).decode())' <<'SENSORS'
import glob,json,os,platform,re,time

rows=[]
def add(key,name,unit,v):
    if v is not None and v!='':
        rows.append([key,name,unit,v])
def read(path):
    try:
        with open(path,errors='replace') as f: return f.read().strip()
    except OSError: return ''
def num(path,scale=1):
    try: return float(read(path))/scale
    except ValueError: return None
def space(key,name,size,free):
    if size>0:
        for suffix,label,val in [('size','gesamt',size),('free','frei',free),('used','belegt',size-free)]:
            add(key+'.'+suffix,name+' '+label,'GiB',val/2**30)
        add(key+'.pct',name+' Belegung','%',100*(1-free/size))
def filesystem(path):
    s=os.statvfs(path)
    return s.f_blocks*s.f_frsize,s.f_bavail*s.f_frsize
def snapshot():
    cpu,io,net={},{},{}
    for line in read('/proc/stat').splitlines():
        if line.startswith('cpu'):
            fields=line.split()
            vals=list(map(int,fields[1:9]))
            cpu[fields[0]]=(sum(vals),vals[3]+vals[4])
    for line in read('/proc/diskstats').splitlines():
        a=line.split()
        if len(a)>=10: io[a[2]]=(int(a[5]),int(a[9]))
    for line in read('/proc/net/dev').splitlines()[2:]:
        key,_,values=line.partition(':')
        a=values.split()
        if len(a)>=9: net[key.strip()]=(int(a[0]),int(a[8]))
    return cpu,io,net,time.monotonic()

before,oldio,oldnet,t=snapshot()
time.sleep(1)
after,io,net,now=snapshot()
dt=now-t
for k,(total,idle) in after.items():
    if k not in before or total<=before[k][0]: continue
    v=max(0,min(100,100*(1-(idle-before[k][1])/(total-before[k][0]))))
    if k=='cpu': cpu=v
    else:
        add(k+'.load',k.upper()+' Last','%',v)
        add(k+'.mhz',k.upper()+' Takt','MHz',num('/sys/devices/system/cpu/'+k+'/cpufreq/scaling_cur_freq',1000))
mem={a[0][:-1]:int(a[1])*1024 for a in map(str.split,read('/proc/meminfo').splitlines()) if len(a)>1}
free=mem.get('MemAvailable',mem['MemFree'])
space('ram','RAM',mem['MemTotal'],free)
space('swap','Swap',mem.get('SwapTotal',0),mem.get('SwapFree',0))
add('cache','Dateicache','GiB',mem.get('Cached',0)/2**30)
add('host','Rechnername','',platform.node())
add('os','Kernel','',platform.system()+' '+platform.release()+' '+platform.machine())
for line in read('/etc/os-release').splitlines():
    if line.startswith('PRETTY_NAME='): add('distro','Distribution','',line[12:].strip('"'))
add('model','Systemmodell','',read('/sys/class/dmi/id/product_name') or read('/proc/device-tree/model').strip('\0'))
add('vendor','Hersteller','',read('/sys/class/dmi/id/sys_vendor'))
add('cores','Logische Prozessoren','',len(after)-1)
for line in read('/proc/cpuinfo').splitlines():
    if line.startswith(('model name','Hardware')):
        add('processor','CPU Modell','',line.partition(':')[2].strip())
        break
add('tasks','Prozesse','',len(glob.glob('/proc/[0-9]*')))
for period,value in zip((1,5,15),os.getloadavg()):
    add('load.'+str(period),'Systemlast '+str(period)+' min','',value)
for path in sorted(glob.glob('/sys/class/block/*')):
    k=os.path.basename(path)
    if re.match(r'(loop|ram|zram)\d+$',k): continue
    name=('Partition ' if os.path.exists(path+'/partition') else 'Blockgerät ')+k
    size=num(path+'/size',2**21)
    add('dev.'+k+'.size',name+' Kapazität','GiB',size)
    add('dev.'+k+'.model',name+' Modell','',read(path+'/device/model'))
    add('dev.'+k+'.state',name+' Status','',read(path+'/device/state'))
    if k in io and k in oldio:
        for j,direction in enumerate(('Lesen','Schreiben')):
            add('io.'+k+'.'+str(j),name+' '+direction,'MiB/s',max(0,io[k][j]-oldio[k][j])/2048/dt)
root=filesystem('/')
seen=set()
for line in read('/proc/self/mountinfo').splitlines():
    fields,_,tail=line.partition(' - ')
    mount=fields.split()
    fs,src=tail.split()[:2]
    path=re.sub(r'\\([0-7]{3})',lambda m:chr(int(m[1],8)),mount[4])
    if path in seen or (path!='/' and (not src.startswith('/dev/') or src.startswith('/dev/loop') or fs in ('tmpfs','devtmpfs'))): continue
    seen.add(path)
    try: space('fs.'+path,path+' ('+src+', '+fs+')',*filesystem(path))
    except OSError: pass
for k in net.keys() & oldnet.keys():
    if k=='lo': continue
    for j,label in enumerate(('Empfang','Senden')):
        add('net.'+k+'.'+str(j),k+' '+label,'Mbit/s',max(0,net[k][j]-oldnet[k][j])*8e-6/dt)
    speed=num('/sys/class/net/'+k+'/speed')
    if speed and speed>0: add('net.'+k+'.link',k+' Bandbreite','Mbit/s',speed)
for base in sorted(glob.glob('/sys/class/hwmon/hwmon*')):
    chip=read(base+'/name') or os.path.basename(base)
    device=os.path.realpath(base).split('/hwmon/')[0]
    for kind,unit,scale in [('temp','C',1000),('fan','RPM',1),('power','W',1e6),('in','V',1000),('curr','A',1000)]:
        for item in sorted(glob.glob(base+'/'+kind+'[0-9]*_input')):
            stem=item[:-6]
            label=read(stem+'_label') or os.path.basename(stem)
            add(device+'.'+chip+'.'+os.path.basename(stem),chip+' '+label+' '+os.path.basename(device),unit,num(item,scale))
for base in glob.glob('/sys/class/thermal/thermal_zone*'):
    add(base,'Thermalzone '+read(base+'/type')+' '+os.path.basename(base),'C',num(base+'/temp',1000))
for base in glob.glob('/sys/class/drm/card[0-9]*/device'):
    add(base,base.split('/')[-2]+' GPU Last','%',num(base+'/gpu_busy_percent'))
for base in glob.glob('/sys/class/power_supply/*'):
    add(base,'Akku '+os.path.basename(base),'%',num(base+'/capacity'))
print(json.dumps(dict(OS='linux',CPU=cpu,RAM=100*(1-free/mem['MemTotal']),Disk=100*(1-root[1]/root[0]),Uptime=int(float(read('/proc/uptime').split()[0])),Sensors=rows),separators=(',',':')))
SENSORS
}
legacy_line() {
payload=$(base64 <<'MEASURE' | tr -d '\n'
set -eu
export LC_ALL=C
cpu() {
    awk '/^cpu /{printf "%.0f %.0f\n",$2+$3+$4+$5+$6+$7+$8+$9,$5+$6; exit}' /proc/stat
}
set -- $(cpu)
sleep 1
set -- "$1" "$2" $(cpu)
load=$(awk -v t="$3" -v p="$1" -v i="$4" -v j="$2" 'BEGIN{if(t<=p)exit 1;printf "%.2f",100*(1-(i-j)/(t-p))}')
ram=$(awk '/^MemTotal:/{t=$2} /^MemAvailable:/{a=$2} END{if(!t||a=="")exit 1;printf "%.2f",100*(1-a/t)}' /proc/meminfo)
disk=$(df -Pk / | awk 'NR==2 && $2>0 {printf "%.2f",100*$3/$2}')
up=$(awk '{print int($1)}' /proc/uptime)
printf '{"OS":"linux","CPU":%s,"RAM":%s,"Disk":%s,"Uptime":%s}\n' "$load" "$ram" "$disk" "$up"
MEASURE
)
legacy="from=\"$ip\",restrict,command=\"printf %s $payload | base64 -d | /bin/sh\" $pub"
}
measurement_line() {
    [[ -x /usr/bin/python3 ]] || die 'Für erweiterte Messwerte Python 3 installieren'
    local data
    data=$(extended_payload) || die 'Messprogramm konnte nicht erstellt werden'
    printf 'from="%s",restrict,command="printf %%s %s | base64 -d | gzip -dc | /usr/bin/python3 -I -" %s\n' "$ip" "$data" "$pub"
}
if [[ $role == Aktualisieren ]]; then
    [[ $(getent passwd "$user" | cut -d: -f5) == 'HW Monitor SSH 3.0' ]] || die 'Kein verwaltetes Konto'
    auth=/home/hwmonitor/.ssh/authorized_keys
    [[ ! -L /home/hwmonitor && ! -L /home/hwmonitor/.ssh && ! -L $auth && -f $auth ]] || die 'SSH-Datei prüfen'
    current=$(runuser -u "$user" -- cat "$auth")
    pattern='^from="([0-9.]+)",restrict,command="[^"]+" (ssh-ed25519 [a-zA-Z0-9+/]+)$'
    [[ $current =~ $pattern ]] || die 'Andere SSH-Einträge bleiben unverändert'
    ip=${BASH_REMATCH[1]}
    pub=$(public_key "${BASH_REMATCH[2]}")
    legacy_line
    line=$(measurement_line)
    [[ $current != "$line" ]] || { echo 'Bereits aktuell'; exit; }
    [[ $current == "$legacy" ]] || die 'Unbekannter Messbefehl bleibt unverändert'
    printf '%s\n' "$line" | runuser -u "$user" -- sh -ec 'umask 077; tmp=$(mktemp "$1.XXXXXX"); cat > "$tmp"; mv -f "$tmp" "$1"' sh "$auth"
    if command -v restorecon >/dev/null; then restorecon "$auth"; fi
    echo 'Aktualisiert. In Symcon Messung starten und Instanz neu öffnen.'
    exit
fi
if [[ $role == Koppeln ]]; then
    command -v python3 >/dev/null || die 'Bitte Python 3.7 oder neuer installieren und erneut starten.'
    [[ -x /usr/sbin/sshd ]] || install_ssh server
    [[ -f /etc/ssh/ssh_host_ed25519_key.pub ]] || ssh-keygen -A
    hostkey=$(public_key "$(cat /etc/ssh/ssh_host_ed25519_key.pub)")
    result=$(python3 -I - "$hostkey" <<'PYTHON'
import hashlib, ipaddress, os, re, secrets, select, socket, struct, sys

def lan(ip):
    return any(ipaddress.ip_address(ip) in ipaddress.ip_network(net)
               for net in ('10.0.0.0/8','172.16.0.0/12','192.168.0.0/16'))

def answer(query, nonce, txt):
    prefix = query[:2] + struct.pack('!5H',0x8400,1,1,0,2) + query[12:]
    owner = struct.pack('!H',0xc000+len(prefix)+12)
    def rr(label, kind, data):
        return label + struct.pack('!HHIH',kind,1,5,len(data)) + data
    inst = b'\x20'+nonce
    return (prefix + rr(b'\xc0\x0c',12,inst+b'\xc0\x0c')
            + rr(owner,33,struct.pack('!3H',0,0,49737)+inst+b'\x05local\0')
            + rr(owner,16,bytes([len(txt)])+txt))

def wait(hostkey):
    nonce = secrets.token_hex(16)
    name = re.sub('[^a-zA-Z0-9_.-]','_',socket.gethostname())[:63].lstrip('.-') or 'Linux'
    txt = f'HWM1|linux|{name}|{nonce}|{hostkey.split()[1]}'.encode()
    question = struct.pack('!5H',0,1,0,0,0)+b'\x0a_hwmonitor\x04_udp\x05local\0\0\x0c\0\x01'
    with socket.socket(socket.AF_INET,socket.SOCK_DGRAM) as mdns, socket.socket(socket.AF_INET,socket.SOCK_DGRAM) as pair:
        mdns.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1)
        mdns.bind(('',5353))
        mdns.setsockopt(socket.IPPROTO_IP,socket.IP_ADD_MEMBERSHIP,socket.inet_aton('224.0.0.251')+bytes(4))
        pair.bind(('',49737))
        print('Im HW Monitor Konfigurator aktualisieren und Verbinden wählen. Abbruch mit Strg+C.',file=sys.stderr)
        while True:
            for sock in select.select([pair,mdns],[],[])[0]:
                data,peer = sock.recvfrom(1024)
                if not lan(peer[0]): continue
                if sock is mdns or data[2:]==question:
                    if data[2:]==question:
                        sock.sendto(answer(data,nonce.encode(),txt),peer)
                        print("Suchanfrage von",peer[0],"beantwortet.",file=sys.stderr)
                    continue
                match = re.fullmatch(rb'HWM1\|([a-f0-9]{32})\|([0-9.]+)\|(ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][a-zA-Z0-9+/]{42})',data)
                if not match or match[1].decode()!=nonce or match[2].decode()!=peer[0]: continue
                code = hashlib.sha256(data+b'|'+hostkey.encode()).hexdigest()[:12].upper()
                with open('/dev/tty') as tty:
                    print(f'Symcon {peer[0]} · Prüfcode {code} · Nur wenn der Code im Konfigurator übereinstimmt, mit J bestätigen: ',end='',file=sys.stderr,flush=True)
                    if tty.readline().strip().lower()!='j': sys.exit('Abgebrochen')
                print(peer[0],match[3].decode())
                return

if __name__ == '__main__':
    wait(sys.argv[1])
PYTHON
    )
    read -r ip pub <<< "$result"
    pub=$(public_key "$pub")
else
[[ $role == Ziel || $role == Verbinden ]] || die 'Unbekannte Rolle'
ip=${2:-}
[[ -n $ip ]] || read -rp 'Ziel: IPv4 des Symcon-Servers | Verbinden: IPv4 des Zielrechners: ' ip
[[ $ip =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || die 'IPv4 prüfen'
for octet in ${ip//./ }; do (( 10#$octet <= 255 )) || die 'IPv4 prüfen'; done
read -rp 'Öffentliche Zeile ssh-ed25519 ... einfügen: ' input
pub=$(public_key "$input")
fi
if [[ $role == Verbinden ]]; then
    [[ -f $key && -f $known && ! -L $known && ! -L $key && ! -L $dir ]] || die 'Zuerst Server ausführen'
    service=$(stat -c %U "$key")
    old=$(awk -v ip="$ip" '$1==ip{print $1,$2,$3}' "$known")
    if [[ -z $old ]]; then
        printf '%s %s\n' "$ip" "$pub" >> "$known"
    elif [[ $old != "$ip $pub" ]]; then die 'Hostkey geändert. Direkt am Ziel prüfen.'; fi
    result=$(runuser -u "$service" -- /usr/bin/ssh -F none -T -n -o StrictHostKeyChecking=yes -o BatchMode=yes -o IdentitiesOnly=yes -o ConnectTimeout=5 -o "UserKnownHostsFile=$known" -i "$key" "hwmonitor@$ip" hw-monitor)
    printf '%s\n' "$result"
    if [[ $result =~ \"OS\"[[:space:]]*:[[:space:]]*\"(windows|linux)\" ]]; then
        marker="# HWMonitor $ip ${BASH_REMATCH[1]} ${pub#* }"
        grep -Fxq "$marker" "$known" || printf '%s\n' "$marker" >> "$known"
    fi
    exit
fi
tag='HW Monitor SSH 3.0'
if getent passwd "$user" >/dev/null; then
    [[ $(getent passwd "$user" | cut -d: -f5) == "$tag" ]] || die 'Konto hwmonitor vorhanden. Manuelle Anleitung verwenden.'
else
    [[ ! -e /home/hwmonitor ]] || die 'Home-Verzeichnis vorhanden'
    useradd -m -d /home/hwmonitor -s /bin/sh -c "$tag" "$user"
fi
[[ -x /usr/sbin/sshd ]] || install_ssh server
[[ -d /home/hwmonitor && ! -L /home/hwmonitor ]] || die 'Home prüfen'
sshdir=/home/hwmonitor/.ssh
auth=$sshdir/authorized_keys
[[ ! -L $sshdir && ! -L $auth ]] || die 'Symlinks nicht unterstützt'
install -d -o "$user" -g "$(id -gn "$user")" -m 700 "$sshdir"
# Festes Messprogramm. Der Schlüssel kann keinen anderen Befehl ausführen.
line=$(measurement_line)
if [[ -e $auth ]]; then
    [[ $(cat "$auth") == "$line" ]] || die 'Abweichende authorized_keys. Manuell prüfen.'
else
    printf '%s\n' "$line" | runuser -u "$user" -- sh -c 'umask 077; set -C; cat > "$1"' sh "$auth"
fi
if command -v restorecon >/dev/null; then restorecon -R "$sshdir"; fi
if systemctl list-unit-files ssh.service --no-legend | grep -q '^ssh.service'; then
    systemctl enable --now ssh.service
else
    systemctl enable --now sshd.service
fi
if [[ $role == Koppeln ]]; then
    echo 'Fertig. Im Konfigurator aktualisieren und Rechner erstellen. TCP 22 nur vom Symcon-Server erlauben.'
    exit
fi
echo 'Firewall prüfen: TCP 22 nur für den Symcon-Server. Hostkey für Verbinden:'
public_key "$(cat /etc/ssh/ssh_host_ed25519_key.pub)"
