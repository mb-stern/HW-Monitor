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
$ErrorActionPreference='Stop'
[Console]::OutputEncoding=[Text.UTF8Encoding]::new($false)
$rows=[Collections.ArrayList]::new()
function Metric($id,$label,$unit,$v) {
    if ($null -ne $v -and "$v".Trim() -ne '') {
        [void]$rows.Add(@("$id","$label","$unit",$v))
    }
}
function query($class) {
    try { Get-CimInstance $class -OperationTimeoutSec 3 -ErrorAction Stop } catch {}
}
function space($id,$name,$total,$free) {
    if ($total -gt 0) {
        Metric "$id.size" "$name gesamt" GiB ($total/1GB)
        if ($null -ne $free) {
            Metric "$id.free" "$name frei" GiB ($free/1GB)
            Metric "$id.used" "$name belegt" GiB (($total-$free)/1GB)
            Metric "$id.pct" "$name Belegung" '%' (100*(1-$free/$total))
        }
    }
}
$o=query Win32_OperatingSystem
$cpu=query Win32_PerfFormattedData_PerfOS_Processor
$total=$cpu | Where-Object Name -eq '_Total'
$drives=query Win32_LogicalDisk
$root=$drives | Where-Object DeviceID -eq $o.SystemDrive
if (!$root.Size -or $null -eq $root.FreeSpace -or !$o.TotalVisibleMemorySize -or $null -eq $o.FreePhysicalMemory -or $null -eq $total.PercentProcessorTime) { throw 'CIM' }
Metric os Betriebssystem '' "$($o.Caption) $($o.Version) $($o.OSArchitecture)"
Metric host Rechnername '' $o.CSName
Metric tasks Prozesse '' $o.NumberOfProcesses
foreach ($pc in query Win32_ComputerSystem) {
    Metric model Modell '' "$($pc.Manufacturer) $($pc.Model)"
    Metric cores 'Logische Prozessoren' '' $pc.NumberOfLogicalProcessors
}
foreach ($p in query Win32_Processor) {
    $n=$p.DeviceID
    Metric "$n.model" "$n Modell" '' $p.Name
    Metric "$n.mhz" "$n Takt" MHz $p.CurrentClockSpeed
    Metric "$n.max" "$n Max. Takt" MHz $p.MaxClockSpeed
    Metric "$n.cores" "$n Kerne" '' $p.NumberOfCores
}
foreach ($c in $cpu) {
    if ($c.Name -ne '_Total') { Metric "core.$($c.Name)" "CPU $($c.Name) Last" '%' $c.PercentProcessorTime }
}
space ram RAM ($o.TotalVisibleMemorySize*1KB) ($o.FreePhysicalMemory*1KB)
space virt 'Virtueller Speicher' ($o.TotalVirtualMemorySize*1KB) ($o.FreeVirtualMemory*1KB)
foreach ($d in $drives) {
    if ($d.DriveType -in 2,3,6) {
        $n=$d.DeviceID
        space "vol.$n" "Laufwerk $n $($d.VolumeName)" $d.Size $d.FreeSpace
        Metric "vol.$n.fs" "$n Dateisystem" '' $d.FileSystem
    }
}
foreach ($d in query Win32_Volume) {
    if (!$d.DriveLetter -and $d.DriveType -in 2,3,6) {
        space $d.DeviceID "Volume $($d.Name) $($d.Label)" $d.Capacity $d.FreeSpace
    }
}
foreach ($d in query Win32_DiskDrive) {
    $n="Disk $($d.Index)"
    $id="disk.$($d.DeviceID)"
    Metric "$id.model" "$n Modell" '' $d.Model
    Metric "$id.state" "$n Status" '' $d.Status
    Metric "$id.parts" "$n Partitionen" '' $d.Partitions
    if ($d.Size) { Metric "$id.size" "$n Groesse" GiB ($d.Size/1GB) }
}
foreach ($d in query Win32_DiskPartition) {
    Metric "part.$($d.DeviceID)" "Partition $($d.DeviceID) $($d.Type)" GiB ($d.Size/1GB)
}
foreach ($d in query Win32_PerfFormattedData_PerfDisk_PhysicalDisk) {
    $n=$d.Name
    Metric "io.$n.r" "Disk $n Lesen" 'MiB/s' ($d.DiskReadBytesPersec/1MB)
    Metric "io.$n.w" "Disk $n Schreiben" 'MiB/s' ($d.DiskWriteBytesPersec/1MB)
    Metric "io.$n.q" "Disk $n Queue" '' $d.CurrentDiskQueueLength
}
foreach ($i in query Win32_PerfFormattedData_Tcpip_NetworkInterface) {
    $n=$i.Name
    Metric "net.$n.rx" "$n Empfang" 'Mbit/s' ($i.BytesReceivedPersec*8/1e6)
    Metric "net.$n.tx" "$n Senden" 'Mbit/s' ($i.BytesSentPersec*8/1e6)
    Metric "net.$n.link" "$n Bandbreite" 'Mbit/s' ($i.CurrentBandwidth/1e6)
}
foreach ($i in query Win32_VideoController) {
    Metric "gpu.$($i.DeviceID)" "$($i.DeviceID) Grafik" '' $i.Name
}
$gpu=@{}
foreach ($i in query Win32_PerfFormattedData_GPUPerformanceCounters_GPUEngine) {
    if ($i.Name -match 'phys_(\d+)_eng_(\d+)_engtype_(.+)$') {
        $engine=$Matches[1]+' '+$Matches[3]+' '+$Matches[2]
        $gpu[$engine]+=[double]$i.UtilizationPercentage
    }
}
foreach ($k in $gpu.Keys) { Metric "gpu.$k" "GPU $k" '%' ([math]::Min(100.0,[double]$gpu[$k])) }
foreach ($i in query Win32_Battery) {
    Metric "battery.$($i.DeviceID)" "$($i.DeviceID) Akku" '%' $i.EstimatedChargeRemaining
}
try {
    foreach ($i in Get-CimInstance -Namespace root/wmi -ClassName MSAcpi_ThermalZoneTemperature -OperationTimeoutSec 3) {
        if ($i.CurrentTemperature -gt 0) { Metric "zone.$($i.InstanceName)" "ACPI $($i.InstanceName)" 'C' ($i.CurrentTemperature/10-273.15) }
    }
} catch {}
try {
    foreach ($i in Get-PhysicalDisk -ErrorAction Stop) {
        $id="physical.$($i.DeviceId)"
        $n="Disk $($i.DeviceId) $($i.FriendlyName)"
        Metric "$id.health" "$n Zustand" '' "$($i.HealthStatus)"
        Metric "$id.size" "$n Groesse" GiB ($i.Size/1GB)
        try {
            $s=$i | Get-StorageReliabilityCounter -ErrorAction Stop
            Metric "$id.temp" "$n Temperatur" 'C' $s.Temperature
            Metric "$id.wear" "$n Verschleiss" '%' $s.Wear
            Metric "$id.hours" "$n Betriebsstunden" h $s.PowerOnHours
        } catch {}
    }
} catch {}
@{OS='windows';CPU=$total.PercentProcessorTime;RAM=100*(1-$o.FreePhysicalMemory/$o.TotalVisibleMemorySize)
Disk=100*(1-$root.FreeSpace/$root.Size);Uptime=[math]::Floor(($o.LocalDateTime-$o.LastBootUpTime).TotalSeconds)
Sensors=$rows} | ConvertTo-Json -Depth 5 -Compress
PS;
            $payload=base64_encode(gzencode(str_replace("\r",'',$script),9));
            $wrapper="&([scriptblock]::Create([IO.StreamReader]::new([IO.Compression.GZipStream]::new([IO.MemoryStream]::new([Convert]::FromBase64String('$payload')),[IO.Compression.CompressionMode]0)).ReadToEnd()))";
            $cmd='powershell.exe -NoProfile -NonInteractive -EncodedCommand '.base64_encode(implode("\0",str_split($wrapper))."\0");
        } else {
            $script = <<<'PY'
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
PY;
            $fallback = <<<'SH'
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
            $cmd='if test -x /usr/bin/python3 && command -v gzip >/dev/null; then printf %s '
                .base64_encode(gzencode(str_replace("\r",'',$script),9)).' | base64 -d | gzip -dc | /usr/bin/python3 -I -; else printf %s '
                .base64_encode(str_replace("\r",'',$fallback)).' | base64 -d | /bin/sh; fi';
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
            $end = microtime(true) + 22;
            while (($state = proc_get_status($proc))['running']) {
                if (microtime(true) > $end || fstat($out)['size'] + fstat($err)['size'] > 1048576) {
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
            $raw=stream_get_contents($out,1048577);
            if (strlen($raw)>1048576) { throw new RuntimeException('Zu viele Messwerte (über 1 MiB)'); }
            return $this->decodeProbe($raw);
        } finally {
            proc_close($proc);
            fclose($out);
            fclose($err);
        }
    }

    private function decodeProbe(string $raw): array
    {
        $data=json_decode(trim($raw),true,12,JSON_INVALID_UTF8_SUBSTITUTE);
        $result=[];
        foreach (self::SSH_LABELS as $id=>$label) {
            $v=$data[$id] ?? null;
            if (!is_numeric($v) || !is_finite((float)$v) || $v<0 || ($id!=='Uptime' && $v>100)) {
                throw new RuntimeException('Ungültige SSH-Basiswerte');
            }
            $result[$id]=['name'=>$label,'unit'=>$id==='Uptime'?'s':'%',
                'value'=>$id==='Uptime'?(int)$v:round((float)$v,1)];
        }
        foreach (is_array($data['Sensors'] ?? null) ? $data['Sensors'] : [] as $entry) {
            if (!is_array($entry) || !array_is_list($entry) || count($entry)!==4) { continue; }
            [$key,$name,$unit,$v]=$entry;
            if (!is_string($key) || $key==='' || !is_string($name) || $name==='' ||
                !in_array($unit,['','%','s','h','GiB','MiB/s','Mbit/s','MHz','C','W','RPM','A','V'],true)) { continue; }
            if (is_string($v) && $unit==='') {
                $v=trim(substr($v,0,512));
                if ($v==='') { continue; }
                $kind='text';
            } elseif ((is_float($v) || is_int($v)) && is_finite((float)$v)) {
                $v=round((float)$v,3);
                $kind='number';
            } else { continue; }
            $id='SSH_'.substr(hash('sha256',$key.'|'.$unit.'|'.$kind),0,24);
            $result[$id]=['name'=>trim(substr($name,0,300)),'unit'=>$unit==='C'?'°C':$unit,'value'=>$v];
        }
        return $result;
    }
}
