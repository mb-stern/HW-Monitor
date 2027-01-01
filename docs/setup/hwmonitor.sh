#!/usr/bin/env bash
# HW Monitor: lokal mit sudo bash setup/hwmonitor.sh Server|Ziel|Verbinden
# Server [Dienstkonto], Ziel [Server-IPv4], Verbinden [Ziel-IPv4]
set -euo pipefail
umask 077
die() { echo "$*" >&2; exit 1; }
role=${1:-}
if [[ -z $role ]]; then read -rp 'Server, Ziel, Verbinden oder Pruefen: ' role; fi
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
[[ $role == Ziel || $role == Verbinden ]] || die 'Unbekannte Rolle'
ip=${2:-}
[[ -n $ip ]] || read -rp 'Ziel: IPv4 des Symcon-Servers | Verbinden: IPv4 des Zielrechners: ' ip
[[ $ip =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || die 'IPv4 prüfen'
for octet in ${ip//./ }; do (( 10#$octet <= 255 )) || die 'IPv4 prüfen'; done
read -rp 'Öffentliche Zeile ssh-ed25519 ... einfügen: ' input
pub=$(public_key "$input")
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
line="from=\"$ip\",restrict,command=\"printf %s $payload | base64 -d | /bin/sh\" $pub"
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
echo 'Firewall prüfen: TCP 22 nur für den Symcon-Server. Hostkey für Verbinden:'
public_key "$(cat /etc/ssh/ssh_host_ed25519_key.pub)"
