<?php

trait HWLocal
{
    private const DEFAULT_LOCAL = ['CPU','RAM','Disk','Uptime'];

    private function nativeInfo(string $fn): array
    {
        if (!function_exists($fn)) { return []; }
        try {
            $data = @$fn();
            return is_array($data) ? $data : [];
        } catch (Throwable $e) {
            $this->SendDebug('Lokal', $fn.' nicht verfügbar', 0);
            return [];
        }
    }

    private static function driveLabel(string $path): string
    {
        $label=rtrim($path,'\\/');
        if (preg_match('/^[a-z]:/i',$label)) { $label=ucfirst($label); }
        return $label==='' ? '/' : $label;
    }

    private function localMetrics(bool $sample, ?string $systemRoot=null): array
    {
        $out = [];
        $add = static function(string $id,string $name,$value,string $unit='') use (&$out): void {
            if ($value === null || $value === '' || (is_float($value) && !is_finite($value))) { return; }
            if (is_numeric($value) && ($value < 0 || ($unit==='%' && $value>100))) { return; }
            if (is_float($value)) { $value=round($value,2); }
            $out[$id]=['name'=>$name,'value'=>$value,'unit'=>$unit];
        };
        $capacity = static function($id,$name,$total,$free) use ($add): void {
            if (!is_numeric($total) || $total<=0 || !is_numeric($free) || $free<0 || $free>$total) { return; }
            $add($id,$name,100.0*($total-$free)/$total,'%');
            foreach (['Total'=>['gesamt',$total],'Free'=>['frei',$free],'Used'=>['belegt',$total-$free]] as $suffix=>[$label,$bytes]) {
                $add($id.$suffix,$name.' · '.$label,(float)($bytes/1073741824),'GiB');
            }
        };
        $cpu=$this->nativeInfo('Sys_GetCPUInfo');
        $cores=[];
        foreach ($cpu as $key=>$load) {
            if (preg_match('/^CPU_(\d+)$/D',(string)$key,$m) && is_numeric($load) && $load>=0 && $load<=100) {
                $cores[$m[1]]=(float)$load;
            }
        }
        if ($cores) {
            $add('CPU','CPU',(float)(array_sum($cores)/count($cores)),'%');
            $add('CoreCount','CPU · logische Prozessoren',count($cores));
        }
        if (is_numeric($cpu['CPU_AVG'] ?? null)) {
            $add('CpuAverage','CPU · Mittelwert 60 s',(float)$cpu['CPU_AVG'],'%');
        }
        foreach ($cores as $n=>$load) { $add('Core'.$n,'CPU · Kern '.$n,$load,'%'); }
        $mem=$this->nativeInfo('Sys_GetMemoryInfo');
        foreach (['PHYSICAL'=>['RAM','Arbeitsspeicher'],'PAGEFILE'=>['PageFile','Auslagerung'],'VIRTUAL'=>['Virtual','Virtueller Speicher']] as $key=>[$id,$label]) {
            $capacity($id,$label,$mem['TOTAL'.$key] ?? null,$mem['AVAIL'.$key] ?? null);
        }

        $root = $systemRoot ?? (PHP_OS_FAMILY==='Windows' ? (getenv('SystemDrive') ?: 'C:').'/' : '/');
        foreach ($this->nativeInfo('Sys_GetHardDiskInfo') as $disk) {
            if (!is_array($disk) || empty($disk['LETTER'])) { continue; }
            $path=str_replace('\\','/',trim($disk['LETTER']));
            $system = strcasecmp(rtrim($path,'/'),rtrim($root,'/'))===0;
            $id=$system ? 'Disk' : 'Volume'.substr(hash('sha256',$path),0,16);
            $name=($system ? 'Systemlaufwerk ' : 'Laufwerk ').self::driveLabel($path);
            $capacity($id,$name,$disk['TOTAL'] ?? null,$disk['FREE'] ?? null);
        }
        if (!isset($out['Disk']) && function_exists('disk_total_space') && function_exists('disk_free_space')) {
            $capacity('Disk','Systemlaufwerk '.self::driveLabel($root),@disk_total_space($root),@disk_free_space($root));
        }
        $space=$this->nativeInfo('IPS_GetKernelDirSpace');
        $capacity('KernelDisk','Symcon-Datenlaufwerk',$space['Total'] ?? null,$space['Free'] ?? null);
        if (isset($space['Available'])) { $add('KernelAvailable','Symcon · verfügbar',(float)($space['Available']/1073741824),'GiB'); }

        $last=json_decode($this->GetBuffer('NetCounters'),true) ?: [];
        $now=microtime(true);
        $current=['time'=>$now];
        $elapsed=$now-($last['time'] ?? $now);
        foreach ($this->nativeInfo('Sys_GetNetworkInfo') as $nic) {
            if (!is_array($nic)) { continue; }
            $tag=trim((string)($nic['MAC'] ?? ''));
            if ($tag==='' || preg_match('/^[0:-]+$/',$tag)) { $tag=(string)($nic['InterfaceIndex'] ?? $nic['IP'] ?? ''); }
            if ($tag==='') { continue; }
            $prefix='Net'.substr(hash('sha256',$tag),0,16);
            $label=($nic['Description'] ?? $nic['IP'] ?? $tag).' · ';
            foreach (['IP'=>'IP','MAC'=>'MAC','Description'=>'Adapter'] as $k=>$title) {
                $add($prefix.$k,$label.$title,(string)($nic[$k] ?? ''));
            }
            if (is_numeric($nic['Speed'] ?? null)) { $add($prefix.'Speed',$label.'Link',(float)($nic['Speed']/1000000),'Mbit/s'); }
            foreach (['InTotal'=>'Empfang','OutTotal'=>'Versand'] as $k=>$title) {
                if (!is_numeric($nic[$k] ?? null) || $nic[$k]<0) { continue; }
                $bytes=(float)$nic[$k];
                $id=$prefix.$k;
                $current[$id]=$bytes;
                $add($id,$label.$title.' gesamt',(float)($bytes/1073741824),'GiB');
                $rate=$elapsed>0 && isset($last[$id]) && $bytes>=$last[$id] ? ($bytes-$last[$id])*8/$elapsed/1000000 : null;
                $out[$id.'Rate']=['name'=>$label.$title,'value'=>$rate===null ? null : round($rate,3),'unit'=>'Mbit/s'];
            }
        }
        if ($sample) { $this->SetBuffer('NetCounters',json_encode($current)); }

        $process=$this->nativeInfo('Sys_GetProcessInfo');
        foreach (['IPS_HANDLECOUNT'=>'Symcon · Handles','IPS_NUMTHREADS'=>'Symcon · Threads','PROCESSCOUNT'=>'System · Prozesse',
                  'IPS_VIRTUALSIZE'=>'Symcon · virtueller Speicher','IPS_WORKINGSETSIZE'=>'Symcon · Arbeitsspeicher','IPS_PAGEFILE'=>'Symcon · Auslagerung'] as $k=>$title) {
            if (!is_numeric($process[$k] ?? null)) { continue; }
            $size=in_array($k,['IPS_VIRTUALSIZE','IPS_WORKINGSETSIZE','IPS_PAGEFILE'],true);
            $add('Process'.str_replace('_','',$k),$title,$size ? (float)($process[$k]/1048576) : (int)$process[$k],$size ? 'MiB' : '');
        }
        $bat=$this->nativeInfo('Sys_GetBattery');
        if (!empty($bat['HasBattery'])) {
            foreach (['BatteryLevel'=>'Ladung','BatteryRemainingTime'=>'Restlaufzeit','BatteryMaxTime'=>'Maximale Laufzeit',
                      'OnBattery'=>'Akkubetrieb','IsCharging'=>'Lädt'] as $key=>$name) {
                if (!isset($bat[$key])) { continue; }
                if ($key==='OnBattery' || $key==='IsCharging') {
                    $add($key,'Akku · '.$name,$bat[$key] ? 'Ja' : 'Nein');
                } else {
                    $add($key,'Akku · '.$name,(float)$bat[$key],$key==='BatteryLevel' ? '%' : 's');
                }
            }
        }
        $start=IPS_GetKernelStartTime();
        if ($start>0 && $start<=time()) {
            $add('Uptime','Symcon-Laufzeit',time()-$start,'s');
            $add('KernelStart','Symcon · Start',date('d.m.Y H:i:s',$start));
        }
        $add('System','Betriebssystem',PHP_OS_FAMILY);
        $add('HostName','Rechnername',(string)gethostname());
        $add('KernelVersion','Symcon · Version',(string)IPS_GetKernelVersion());
        $add('PhpVersion','PHP · Version',PHP_VERSION);
        if (function_exists('php_uname')) {
            $add('Architecture','Systemarchitektur',php_uname('m'));
            $add('OSRelease','Betriebssystem · Kernel',php_uname('r'));
        }
        foreach ($out as $id=>$metric) {
            $out[$id]['group']=self::localGroup($id,$metric['name']);
        }
        return $out;
    }

    private static function localGroup(string $id,string $name): array
    {
        $pos=strrpos($name,' · ');
        $title=$pos===false ? $name : substr($name,0,$pos);
        $short=$pos===false ? $name : ucfirst(substr($name,$pos+strlen(' · ')));
        if (preg_match('/^Net[0-9a-f]{16}/',$id,$adapter)) {
            return [$adapter[0],'Netzwerk · '.$title,str_replace('Versand','Senden',$short)];
        }
        if (preg_match('/^Core[0-9]+$/',$id)) { return ['cores','CPU-Kerne',$short]; }
        if (preg_match('/^(RAM|PageFile|Virtual|Disk|Volume|KernelDisk)/',$id)) {
            return ['capacity',$title,$pos===false ? 'Belegung' : $short];
        }
        return match ($id) {
            'CPU'=>['cpu','CPU','Auslastung'],
            'CpuAverage','CoreCount'=>['cpu','CPU',$short],
            'KernelAvailable'=>['capacity','Symcon-Datenlaufwerk','Verfügbar'],
            'Uptime'=>['symcon','Symcon','Laufzeit'],
            'KernelStart','KernelVersion'=>['symcon','Symcon',$short],
            'PhpVersion'=>['symcon','Symcon','PHP-Version'],
            'OSRelease'=>['system','System','Kernel'],
            default=>match ($title) {
                'Akku'=>['battery','Akku',$short],
                'Symcon'=>['process','Symcon-Prozess',$short],
                default=>['system','System',$short]
            }
        };
    }

    private function localSelection(array $metrics,string $property='LocalSensors'): array
    {
        $rows=json_decode($this->ReadPropertyString($property),true) ?: [];
        $saved=[];
        foreach ($rows as $r) {
            if (isset($r['ident'])) { $saved[$r['ident']]=$r; }
        }
        $grouped=in_array($property,['LocalSensors','GlancesSensors'],true);
        $defaults=self::DEFAULT_LOCAL;
        if ($grouped) {
            $buckets=[];
            foreach ($metrics as $id=>$metric) {
                [$kind,$title]=$metric['group'];
                $rank=match (true) {
                    $kind==='cpu'=>0,
                    $title==='Arbeitsspeicher'=>1,
                    $title==='System'=>2,
                    in_array($kind,['volume','capacity'],true)=>3,
                    $kind==='io'=>4,
                    $kind==='network' || str_starts_with($kind,'Net')=>5,
                    $kind==='cores'=>9,
                    default=>6
                };
                $buckets[$rank][$kind.':'.$title][]=$id;
            }
            ksort($buckets);
            $defaults=[];
            foreach ($buckets as $groups) {
                foreach ($groups as $ids) { array_push($defaults,...$ids); }
            }
        }
        $ids=array_unique(array_merge(array_keys($saved),$defaults,array_keys($metrics)));
        $list=[];
        foreach ($ids as $id) {
            $default=in_array($id,self::DEFAULT_LOCAL,true);
            $r=$saved[$id] ?? [];
            $m=$metrics[$id] ?? null;
            $list[]=['ident'=>$id,'variable'=>(bool)($r['variable'] ?? (!$grouped && $default)),'tile'=>(bool)($r['tile'] ?? $m['defaultTile'] ?? ($grouped || $default)),
                'alias'=>(string)($r['alias'] ?? ''),
                'style'=>$r['style'] ?? (($m['unit'] ?? '')==='%' ? 'bar' : 'value'),
                'label'=>$m['name'] ?? $r['label'] ?? $id,
                'reading'=>$m!==null && $m['value']!==null ? $this->localText($m) : '—'];
        }
        return $list;
    }

    private function localText(array $m): string
    {
        $v=$m['value'];
        if ($m['unit']==='s') {
            return sprintf('%d T %02d:%02d:%02d',intdiv((int)$v,86400),intdiv((int)$v,3600)%24,intdiv((int)$v,60)%60,(int)$v%60);
        }
        return trim((is_float($v) ? str_replace('.',',',(string)$v) : (string)$v).' '.$m['unit']);
    }

    private function metricColumns(): array
    {
        return [
                    ['name'=>'variable','caption'=>'Variable','width'=>'90px','edit'=>['type'=>'CheckBox'],'save'=>true],
                    ['name'=>'tile','caption'=>'Kachel','width'=>'80px','edit'=>['type'=>'CheckBox'],'save'=>true],
                    ['name'=>'label','caption'=>'Messwert','width'=>'auto','save'=>true],
                    ['name'=>'reading','caption'=>'Wert','width'=>'200px','save'=>false],
                    $this->aliasColumn(), $this->styleColumn(),
                    ['name'=>'ident','caption'=>'ID','width'=>'1px','visible'=>false,'save'=>true]
                ];
    }

    private function localForm(): string
    {
        $metrics=$this->localMetrics(false);
        return json_encode(['elements'=>[
            $this->endpointField(),
            ['type'=>'CheckBox','name'=>'IncludeOverview','caption'=>'In Gesamtübersicht anzeigen'],
            ['type'=>'NumberSpinner','name'=>'UpdateInterval','caption'=>'Updateintervall (Sek.)','minimum'=>0],
            $this->periodField(),
            ['type'=>'Label','caption'=>'Lokale PHP-Messung · Variablen nur nach Auswahl.'],
            ['type'=>'Label','caption'=>'Zeilen ziehen und übernehmen. Die erste sichtbare Zeile jeder Gruppe bestimmt deren Position.'],
            ['type'=>'List','name'=>'LocalSensors','caption'=>'Lokale Sensoren','rowCount'=>16,
                'add'=>false,'delete'=>false,'changeOrder'=>true,'loadValuesFromConfiguration'=>false,'values'=>$this->localSelection($metrics),
                'columns'=>$this->metricColumns()],
            ['type'=>'Label','caption'=>'Abgewählte Variablen behalten ihren letzten Wert. Die Laufzeit bezieht sich auf den Symcon-Dienst.']
        ],'actions'=>[['type'=>'Button','caption'=>'Jetzt aktualisieren','onClick'=>'IPS_RequestAction($id, "ManualUpdate", 0);']]],
        JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private function updateExistingAvailability(bool $available): void
    {
        // Keep the status variable of older installations up to date.
        if (@IPS_GetObjectIDByIdent('Available',$this->InstanceID)>0) {
            $this->SetValue('Available',$available);
        }
    }

    private function updateLocal(): bool
    {
        try { $metrics=$this->localMetrics(true); }
        catch (Throwable $e) {
            $this->updateExistingAvailability(false);
            $this->SendDebug('Lokal',$e->getMessage(),0);
            return $this->publish([],'Lokale Systemabfrage fehlgeschlagen');
        }
        return $this->publishSelection($metrics,$this->localSelection($metrics),'local');
    }

    private function publishSelection(array $metrics,array $rows,string $source): bool
    {
        $cards=[];
        $missing=[];
        $count=0;
        foreach ($rows as $row) {
            if (!$row['tile'] && !$row['variable']) { continue; }
            $id=$row['ident'];
            $m=$metrics[$id] ?? null;
            $label=$this->sensorName($row,$row['label']);
            if ($m===null || $m['value']===null) {
                if ($m===null) { $missing[]=$row['label']; }
                if ($row['tile']) {
                    $card=[$label,'—'];
                    if (isset($m['group'])) {
                        $card[10]=$m['group'];
                        $card[10][2]=$this->sensorName($row,$m['group'][2]);
                    }
                    $cards[]=$card;
                }
                continue;
            }
            $count++;
            $v=$m['value'];
            if ($row['variable']) {
                $name=$label.($m['unit']!=='' && $m['unit']!=='%' ? ' ('.$m['unit'].')' : '');
                if (is_float($v)) {
                    $this->RegisterVariableFloat($id,$name,$m['unit']==='%' ? 'HW.Percent' : '',0);
                } elseif (is_int($v)) {
                    $this->RegisterVariableInteger($id,$name,'',0);
                } else {
                    $this->RegisterVariableString($id,$name,'',0);
                }
                $this->SetValue($id,$v);
            }
            if ($row['tile']) {
                $card=[$label,$m['unit']==='%' ? $v : $this->localText($m),'',$row['style'],
                    is_string($v) ? null : $v,$m['unit'],$id,$source.':'.$id,null,null];
                if (isset($m['group'])) {
                    $card[10]=$m['group'];
                    $card[10][2]=$this->sensorName($row,$m['group'][2]);
                }
                $cards[]=$card;
            }
        }
        $error=$missing ? 'Nicht verfügbar: '.implode(', ',array_slice($missing,0,3)) : '';
        if (!$count && !$error) { $error=$cards ? 'Warte auf zweite Messung' : 'Keine Sensoren gewählt'; }
        if ($source==='ssh') { $this->SetValue('Available',$error===''); }
        else { $this->updateExistingAvailability($error===''); }
        return $this->publish($cards,$error);
    }
}
