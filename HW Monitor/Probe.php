<?php

trait HWProbe
{
    private function probeCommand(string $mode, string $pinFile = ''): array
    {
        $windows = PHP_OS_FAMILY === 'Windows';
        if (!in_array($mode,['windows','linux'],true)) {
            throw new RuntimeException('SSH nur für entfernte Rechner');
        }
        if ($mode==='windows') {
            $script = <<<'PS'
$ErrorActionPreference = 'Stop'
$m = Get-CimInstance Win32_OperatingSystem -OperationTimeoutSec 5
$d = Get-CimInstance Win32_LogicalDisk -Filter "DeviceID='$($m.SystemDrive)'" -OperationTimeoutSec 5
$c = Get-CimInstance Win32_PerfFormattedData_PerfOS_Processor -Filter "Name='_Total'" -OperationTimeoutSec 5
if ($null -eq $c.PercentProcessorTime -or !$d.Size -or $null -eq $d.FreeSpace -or !$m.TotalVisibleMemorySize -or $null -eq $m.FreePhysicalMemory) { throw 'CIM' }
@{
    CPU = $c.PercentProcessorTime
    RAM = 100 * (1 - $m.FreePhysicalMemory / $m.TotalVisibleMemorySize)
    Disk = 100 * (1 - $d.FreeSpace / $d.Size)
    Uptime = [math]::Floor(($m.LocalDateTime - $m.LastBootUpTime).TotalSeconds)
} | ConvertTo-Json -Compress
PS;
            // ASCII script encoded as UTF-16LE for Windows PowerShell.
            $args = ['-NoLogo', '-NoProfile', '-NonInteractive', '-EncodedCommand',
                base64_encode(implode("\0", str_split($script)) . "\0")];
            $cmd = 'powershell.exe ' . implode(' ', $args);
        } else {
            $script = <<<'SH'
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
printf '{"CPU":%s,"RAM":%s,"Disk":%s,"Uptime":%s}\n' "$load" "$ram" "$disk" "$up"
SH;
            $script = str_replace("\r", '', $script);
            $cmd = 'printf %s ' . base64_encode($script) . ' | base64 -d | /bin/sh';
        }
        $host = trim($this->ReadPropertyString('IPAddress'));
        $user = trim($this->ReadPropertyString('SSHUser'));
        $port = $this->ReadPropertyInteger('SSHPort');
        $key = trim($this->ReadPropertyString('SSHKey'));
        $known = trim($this->ReadPropertyString('KnownHosts'));
        if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD', $host)
            || !preg_match('/^[a-z0-9_][a-z0-9_.-]*$/iD', $user) || $port < 1 || $port > 65535) {
            throw new RuntimeException('Host, Benutzer oder Port prüfen');
        }
        foreach (($pinFile==='' ? [$key,$known] : [$key]) as $path) {
            if (!preg_match('~^(?:[a-zA-Z]:[\\\\/]|/)[a-zA-Z0-9_.\\\\/-]+$~D', $path)
                || !is_file($path)) {
                throw new RuntimeException('SSH-Dateipfade und Leserechte prüfen');
            }
        }
        return [$windows ? 'C:/Windows/System32/OpenSSH/ssh.exe' : '/usr/bin/ssh',
            '-F', 'none', '-T', '-n', '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes',
            '-o', 'StrictHostKeyChecking=yes', '-o', 'ConnectTimeout=5',
            ...($pinFile!=='' ? ['-o','GlobalKnownHostsFile=none','-o','HostKeyAlgorithms=ssh-ed25519'] : []),
            '-o', 'UserKnownHostsFile="' . str_replace('\\', '/', $pinFile ?: $known) . '"',
            '-p', (string)$port, '-i', $key, $user . '@' . $host, $cmd];
    }

    private function readProbe(string $mode): array
    {
        $pin = $this->ReadPropertyString('SSHHostKey');
        if ($pin==='') { return $this->runProbe($this->probeCommand($mode)); }
        $ip = trim($this->ReadPropertyString('IPAddress'));
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) || $this->ReadPropertyInteger('SSHPort')!==22
            || !preg_match('~^ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][a-zA-Z0-9+/]{42}$~D',$pin)) {
            throw new RuntimeException('SSH-Anmeldung prüfen');
        }
        $file = tempnam(sys_get_temp_dir(),'hwm');
        if (!$file) { throw new RuntimeException('Temporäres Verzeichnis prüfen'); }
        try {
            $line = $ip.' '.$pin."\n";
            if (file_put_contents($file,$line)!==strlen($line)) { throw new RuntimeException('Hostschlüssel nicht verfügbar'); }
            return $this->runProbe($this->probeCommand($mode,$file));
        } finally {
            unlink($file);
        }
    }

    private function runProbe(array $args): array
    {
        if (!function_exists('proc_open') || !is_file($args[0])) {
            throw new RuntimeException('proc_open oder Programm fehlt');
        }
        $out = tmpfile();
        $err = tmpfile();
        if (!$out || !$err) {
            throw new RuntimeException('Temporäres Verzeichnis prüfen');
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $proc = @proc_open($args, [['file', $null, 'r'], $out, $err], $pipes, null, null, ['bypass_shell'=>true]);
        if (!is_resource($proc)) {
            throw new RuntimeException('Prozessstart fehlgeschlagen');
        }
        try {
            $end = microtime(true) + 12;
            while (($state = proc_get_status($proc))['running']) {
                if (microtime(true) > $end || fstat($out)['size'] + fstat($err)['size'] > 65536) {
                    proc_terminate($proc, 9);
                    throw new RuntimeException('Zeit- oder Ausgabelimit erreicht');
                }
                usleep(50000);
            }
            if ($state['exitcode'] !== 0) {
                rewind($err);
                $this->SendDebug('Probe', substr(strip_tags(stream_get_contents($err, 2048)), 0, 500), 0);
                throw new RuntimeException('Abfrage fehlgeschlagen · Debug prüfen');
            }
            rewind($out);
            $data = json_decode(trim(stream_get_contents($out, 4096)), true);
            $result = [];
            foreach (['CPU', 'RAM', 'Disk', 'Uptime'] as $id) {
                $n = $data[$id] ?? null;
                if (!is_numeric($n) || !is_finite((float)$n) || $n < 0 || ($id !== 'Uptime' && $n > 100)) {
                    throw new RuntimeException('Ungültige Messwerte');
                }
                $result[$id] = $id === 'Uptime' ? (int)$n : round((float)$n, 1);
            }
            return $result;
        } finally {
            proc_close($proc);
            fclose($out);
            fclose($err);
        }
    }
}
