<?php

require_once __DIR__.'/GlancesApi.php';

trait HWGlances
{
    use HWGlancesApi;

    private function updateGlances(): bool
    {
        try {
            [$api,$data]=$this->glancesData(trim($this->ReadPropertyString('IPAddress')),
                $this->ReadPropertyInteger('GlancesPort'),5,(int)$this->GetBuffer('GlancesAPI'));
            $metrics=$this->glancesMetrics($data,$api);
            $this->SetBuffer('GlancesAPI',(string)$api);
            $this->SetBuffer('GlancesReadings',json_encode($metrics,JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        } catch (Throwable $e) {
            $this->SetBuffer('GlancesReadings','');
            $this->updateExistingAvailability(false);
            return $this->publish([],$e instanceof RuntimeException ? $e->getMessage() : 'Glances-Daten ungültig');
        }
        return $this->publishSelection($metrics,$this->localSelection($metrics,'GlancesSensors'),'glances');
    }

    private static function glancesGroup(string $key,string $name,string $unit): array
    {
        $kind=explode('/',$key,2)[0];
        $pos=strrpos($name,' · ');
        $title=$pos===false ? '' : substr($name,0,$pos);
        $short=$pos===false ? $name : substr($name,$pos+strlen(' · '));
        return match ($kind) {
            'CPU','cpu'=>['cpu','CPU',$short],
            'core'=>['cores','CPU-Kerne',$short],
            'RAM','mem'=>['memory','Arbeitsspeicher',$key==='RAM' ? 'Belegung' : $short],
            'swap'=>['memory','Swap',$unit==='%' ? 'Belegung' : $short],
            'Disk','fs'=>['volume',$title,$short],
            'diskio'=>['io','Datenträger · '.$title,$short],
            'network'=>['network','Netzwerk · '.$title,$short],
            'load'=>['load','Systemlast',$short],
            'sensor'=>['sensor',match ($unit) {
                '°C','°F'=>'Temperaturen','RPM','rpm'=>'Lüfter',default=>'Sensoren'
            },$name],
            default=>['system','System',$short]
        };
    }

    private function glancesMetrics(array $data,int $api): array
    {
        $out=[];
        $add=static function(string $key,string $name,mixed $raw,string $unit='',float $divisor=1,bool $defaultTile=true) use (&$out): void {
            if (!is_numeric($raw) || !is_finite((float)$raw) || $divisor<=0) { return; }
            $id=in_array($key,self::DEFAULT_LOCAL,true) ? $key : 'GL_'.substr(hash('sha256',$key),0,24);
            $value=$key==='Uptime' ? (int)$raw : round((float)$raw/$divisor,3);
            $out[$id]=compact('name','value','unit','defaultTile')+['group'=>self::glancesGroup($key,$name,$unit)];
        };
        // API 4 returns lists directly, API 5 wraps them in a data object.
        $items=static function(string $plugin) use ($data): array {
            $rows=$data[$plugin]['data'] ?? $data[$plugin] ?? [];
            return is_array($rows) ? array_filter($rows,'is_array') : [];
        };
        // Detect the monitored host, independent of the OS running Symcon.
        $os=($data['system']['os_name'] ?? '').' '.($data['system']['hr_name'] ?? '');
        $linux=stripos($os,'linux')!==false || !empty($data['system']['linux_distro']);
        $disks=$items('diskio');
        foreach ($disks as $disk) {
            if (preg_match('~^(?:/dev/)?(?:loop\d+|mmcblk\d+(?:p\d+)?|zram\d+)$~D',$disk['disk_name'] ?? '')) {
                $linux=true;
            }
        }
        if (preg_match('/Windows|Darwin|macOS/i',$os)) { $linux=false; }
        $add('CPU','CPU · Auslastung',$data['cpu']['total'],'%');
        $add('RAM','RAM · Belegt',$data['mem']['percent'],'%');
        $up=$data['uptime']['seconds'] ?? $data['uptime'] ?? null;
        if (is_string($up) && preg_match('/^(?:(\d+) days?,\s*)?(\d+):(\d+):(\d+)$/D',trim($up),$m)) {
            $up=(int)$m[1]*86400+(int)$m[2]*3600+(int)$m[3]*60+(int)$m[4];
        }
        $add('Uptime','System · Laufzeit',$up,'s');
        foreach (['hostname'=>'Rechnername','hr_name'=>'Betriebssystem'] as $key=>$name) {
            $value=$data['system'][$key] ?? '';
            if (is_string($value) && $value!=='') { $out['GL_'.$key]=compact('name','value')+['unit'=>'','group'=>['system','System',$name]]; }
        }
        foreach (['user'=>'Benutzer','system'=>'System','iowait'=>'I/O-Wartezeit','idle'=>'Leerlauf'] as $k=>$label) {
            $add('cpu/'.$k,'CPU · '.$label,$data['cpu'][$k] ?? null,'%',1,!$linux || $k!=='iowait');
        }
        foreach ($items('percpu') as $i=>$core) {
            $id=$core['cpu_number'] ?? $i;
            $add('core/'.$id,'CPU · Kern '.$id,$core['total'] ?? null,'%');
        }
        foreach (['min1'=>1,'min5'=>5,'min15'=>15] as $k=>$min) {
            $add('load/'.$k,'Last · '.$min.' min',$data['load'][$k] ?? null);
        }
        $add('processcount','Prozesse',$data['processcount']['total'] ?? null);
        $space=static function(string $id,string $label,array $values,bool $defaultTile=true) use ($add,$linux): void {
            foreach (['total'=>'Gesamt','size'=>'Gesamt','used'=>'Belegt','available'=>'Verfügbar','free'=>'Frei','cached'=>'Cache'] as $k=>$name) {
                $hidden=$linux && $id==='mem' && ($k==='cached' || ($k==='free' && is_numeric($values['available'] ?? null)));
                $add($id.'/'.$k,$label.' · '.$name,$values[$k] ?? null,'GiB',1073741824,$defaultTile && !$hidden);
            }
        };
        $space('mem','RAM',$data['mem']);
        if (is_array($data['memswap'] ?? null)) {
            $space('swap','Swap',$data['memswap']);
            $add('swap/percent','Swap · Belegt',$data['memswap']['percent'] ?? null,'%');
        }
        foreach ($items('fs') as $fs) {
            $mount=$fs['mnt_point'] ?? $fs['device_name'] ?? '';
            if (!is_string($mount) || $mount==='') { continue; }
            $id='fs/'.$mount;
            $label='Laufwerk '.self::driveLabel($mount);
            $system=$mount==='/' || strtoupper(rtrim($mount,'\\/'))==='C:';
            $path=rtrim($mount,'/');
            $loop=preg_match('~^(?:/dev/)?loop\d+(?:p\d+)?$~D',$fs['device_name'] ?? '')
                || preg_match('~^(?:/dev/)?loop\d+(?:p\d+)?$~D',$path);
            $internal=$linux && (in_array($path,['/boot','/boot/firmware','/boot/efi','/var/tmp',
                '/var/lib/private/hwmonitor-glances','/var/lib/hwmonitor-glances'],true)
                || str_starts_with($path,'/snap/') || str_starts_with($path,'/var/lib/snapd/snap/'));
            $visible=$mount==='/' || (!$loop && !$internal);
            $add($system ? 'Disk' : $id.'/percent',$label.' · Belegung',$fs['percent'] ?? null,'%',1,$visible);
            $space($id,$label,$fs,$visible);
        }
        foreach (['diskio'=>'disk_name','network'=>'interface_name'] as $plugin=>$key) {
            foreach (($plugin==='diskio' ? $disks : $items($plugin)) as $row) {
                $name=$row[$key] ?? '';
                if (!is_string($name) || $name==='') { continue; }
                $seconds=$api===5 ? 1 : (float)($row['time_since_update'] ?? 0);
                $disk=$plugin==='diskio';
                $visible=!$linux || (!$disk && $name!=='lo' && ($row['is_up'] ?? true));
                $keys=$disk ? ['read_bytes','write_bytes'] : ($api===5 ? ['bytes_recv','bytes_sent'] : ['rx','tx']);
                $labels=$disk ? ['Lesen','Schreiben'] : ['Empfang','Senden'];
                foreach ($keys as $i=>$field) {
                    $add("$plugin/$name/$i",$name.' · '.$labels[$i],$row[$field] ?? null,'KiB/s',1024*$seconds,$visible);
                }
            }
        }
        $seen=[];
        foreach ($items('sensors') as $sensor) {
            $label=$sensor['label'] ?? '';
            if (!is_string($label) || $label==='') { continue; }
            $unit=(string)($sensor['unit'] ?? '');
            $key='sensor/'.($sensor['type'] ?? '').'/'.$label;
            $seen[$key]=($seen[$key] ?? 0)+1;
            $add($key.'/'.$seen[$key],$label.($seen[$key]>1 ? ' #'.$seen[$key] : ''),$sensor['value'] ?? null,$unit==='C' ? '°C' : $unit);
        }
        return $out;
    }
}
