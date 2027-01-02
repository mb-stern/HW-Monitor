<?php

require_once __DIR__.'/Probe.php';
require_once __DIR__.'/View.php';
require_once __DIR__.'/Charts.php';

require_once __DIR__.'/Local.php';
require_once __DIR__.'/Glances.php';
require_once __DIR__.'/LibreVersion.php';

class HWMonitor extends IPSModuleStrict
{
    use HWGlances, HWProbe, HWView, HWLocal, HWLibreVersion, HWCharts;

    public function Create(): void
    {
        parent::Create();
        $this->initView();
        $this->RegisterPropertyString('LocalSensors','[]');
        $this->RegisterPropertyBoolean('CheckLibre',false); // retained for existing instances
        $this->RegisterPropertyString('GlancesSensors','[]');
        $this->RegisterPropertyInteger('GlancesPort',61208);

        // Eigenschaften
        $this->RegisterPropertyString('IPAddress', '0.0.0.0');
        $this->RegisterPropertyInteger('Port', 8085);
        $this->RegisterPropertyInteger('UpdateInterval', 30);
        $this->RegisterPropertyString('SelectedSensors', '[]');

        $this->RegisterTimer('UpdateTimer', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "DoUpdate", 0);');

        $this->createVariableProfiles();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->configureTile();

        $this->SendDebug('ApplyChanges', 'Start', 0);

        $intervalMs = max(0, $this->ReadPropertyInteger('UpdateInterval')) * 1000;
        $this->SetTimerInterval('UpdateTimer', $intervalMs);
        $this->SendDebug('ApplyChanges', 'Timer gesetzt: ' . $intervalMs . ' ms', 0);

        $this->SetBuffer('Snapshot', '');
        $this->SetBuffer('InstalledLibre','');
        if ($this->ReadPropertyString('Mode') !== 'libre') {
            $this->Update();
            return;
        }
        $ip = $this->ReadPropertyString('IPAddress');
        if ($ip === '' || $ip === '0.0.0.0') {
            $this->publish([], 'IP-Adresse fehlt');
            $this->SendDebug('ApplyChanges', 'Abbruch: IP nicht gesetzt', 0);
            return;
        }

        $ok = $this->Update();
        $this->SendDebug('ApplyChanges', 'Update() -> ' . ($ok ? 'OK' : 'FEHLER'), 0);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'DoUpdate':       // Timer
            case 'ManualUpdate':   // Button
                $this->SendDebug('RequestAction', $Ident . ' -> Update()', 0);
                $this->Update();
                return;

            default:
                throw new Exception('Invalid Ident: ' . $Ident);
        }
    }

    private function connectionFields(string $mode): array
    {
        $fields = [];
        $host = trim($this->ReadPropertyString('IPAddress'));
        if ($mode==='libre' && ($host==='' || $host==='0.0.0.0')) {
            $options=[];
            foreach (self::MODES as $value=>$caption) { if (in_array($value,['windows','linux'],true)) { continue; } $options[]=compact('value','caption'); }
            $fields[]=['type'=>'Select','name'=>'Mode','caption'=>'Quelle bei Ersteinrichtung','options'=>$options];
        }
        if ($mode!=='overview') {
            $fields[]=['type'=>'ValidationTextBox','name'=>'IPAddress','caption'=>'IP-Adresse oder Hostname'];
            if ($mode==='libre') {
                $fields[]=['type'=>'NumberSpinner','name'=>'Port','caption'=>'HTTP-Port','minimum'=>1,'maximum'=>65535];
            } elseif ($mode==='glances') {
                $fields[]=['type'=>'NumberSpinner','name'=>'GlancesPort','caption'=>'Glances HTTP-Port','minimum'=>1,'maximum'=>65535];
            } else {
                $fields[]=['type'=>'NumberSpinner','name'=>'SSHPort','caption'=>'SSH-Port','minimum'=>1,'maximum'=>65535];
                $access=['SSHUser'=>'Benutzer','SSHKey'=>'Privater Schlüssel'];
                if ($this->ReadPropertyString('SSHHostKey')==='') {
                    $access['KnownHosts']='known_hosts';
                } else {
                    $fields[]=['type'=>'Label','caption'=>'SSH-Hostschlüssel bei der Anmeldung gespeichert'];
                }
                foreach ($access as $name=>$caption) {
                    $fields[]=['type'=>'ValidationTextBox','name'=>$name,'caption'=>$caption];
                }
            }
            $fields[]=$this->periodField();
            if ($mode==='glances') {
                $metrics=json_decode($this->GetBuffer('GlancesReadings'),true) ?: [];
                $fields[]=['type'=>'Label','caption'=>$metrics ? count($metrics).' Glances-Sensoren · API '.$this->GetBuffer('GlancesAPI').' · Variablen nur nach Auswahl.'
                    : 'Keine Glances-Daten. Adresse und Port prüfen, übernehmen und Formular erneut öffnen.'];
                $fields[]=['type'=>'List','name'=>'GlancesSensors','caption'=>'Glances-Sensoren',
                    'rowCount'=>16,'changeOrder'=>true,'loadValuesFromConfiguration'=>false,'add'=>false,'delete'=>false,
                    'columns'=>$this->metricColumns(),'values'=>$this->localSelection($metrics,'GlancesSensors')];
            } elseif ($mode!=='libre') {
                $metrics=json_decode($this->GetBuffer('SSHReadings'),true) ?: [];
                $info=!$metrics ? 'Noch keine Messwerte. Verbindung prüfen und nach der ersten Abfrage erneut öffnen.'
                    : (count($metrics)===4 ? 'Nur Basiswerte. Für weitere Sensoren das neue Zielskript mit Aktualisieren ausführen.' :
                        count($metrics).' SSH-Sensoren · Werte der letzten Abfrage. Variable und Kachel getrennt wählen.');
                $fields[]=['type'=>'Label','caption'=>$info];
                $fields[]=['type'=>'List','name'=>'SSHCharts','caption'=>'SSH-Sensoren',
                    'rowCount'=>16,'changeOrder'=>true,'loadValuesFromConfiguration'=>false,'add'=>false,'delete'=>false,
                    'columns'=>$this->metricColumns(),'values'=>$this->sshRows($metrics)];
            }
            $fields[]=['type'=>'CheckBox','name'=>'IncludeOverview','caption'=>'In Gesamtübersicht anzeigen'];
        }
        $fields[]=['type'=>'NumberSpinner','name'=>'UpdateInterval','caption'=>'Aktualisierung (s)','minimum'=>0];
        return $fields;
    }

    private function libreDisplay(string $uid,array $parts,string $type,string $reading): array
    {
        $name=(string)array_pop($parts);
        // Standard path: Sensor > computer > hardware > category > sensor.
        $device=count($parts)>=3 ? $parts[2] : (end($parts) ?: 'Libre');
        $key=strtolower($uid);
        $label=strtolower(trim($name));
        $short=match ($label) {
            'cpu total','gpu core','network utilization'=>'Auslastung',
            'memory','virtual memory','used space'=>'Belegung',
            'memory used','virtual memory used'=>'Belegt',
            'memory available','virtual memory available'=>'Verfügbar',
            'read rate'=>'Lesen','write rate'=>'Schreiben',
            'download speed'=>'Empfang','upload speed'=>'Senden',
            'temperature','cpu package','gpu temperature'=>'Temperatur',
            default=>$name
        };
        $show=false;
        $rank=8;
        $kind='hardware';
        if (preg_match('~^sensor:/(hdd|ssd|nvme)/(\d+)/~',$key,$drive)) {
            $rank=3;
            $device='Laufwerk '.strtoupper($drive[1]).' '.$drive[2].' · '.$device;
            $show=in_array($label,['used space','temperature','read rate','write rate'],true);
        } elseif (preg_match('~^sensor:/[^/]*cpu/~',$key)) {
            $rank=0;
            $device='CPU · '.$device;
            $show=in_array($label,['cpu total','cpu package','core (tctl/tdie)','cpu (tctl/tdie)'],true)
                && in_array(strtolower($type),['load','temperature'],true);
            if ($label==='cpu package' && strtolower($type)!=='temperature') { $short=$name; }
            if (str_starts_with($label,'cpu core #') && strtolower($type)==='load') {
                $kind='cores';
                $device.=' · Kerne';
            }
        } elseif (preg_match('~^sensor:/(ram|memory)/~',$key)) {
            $rank=1;
            $device=str_starts_with($label,'virtual ') ? 'Virtueller Speicher' : 'Arbeitsspeicher';
            $show=in_array($label,['memory','memory used','memory available'],true);
        } elseif (str_starts_with($key,'sensor:/nic/')) {
            $rank=2;
            $device='Netzwerk · '.$device;
            $show=in_array($label,['network utilization','download speed','upload speed'],true);
        } elseif (preg_match('~^sensor:/[^/]*gpu~',$key)) {
            $rank=4;
            $device='GPU · '.$device;
            $show=in_array($label,['gpu core','gpu temperature'],true)
                && in_array(strtolower($type),['load','temperature'],true);
            if ($label==='gpu core') {
                $short=match (strtolower($type)) {'load'=>'Auslastung','temperature'=>'Temperatur',default=>$name};
            }
        } else {
            $show=in_array($label,['cpu total','memory','used space','temperature','download speed','upload speed'],true);
        }
        $priority=match ($short) {
            'Belegung','Auslastung'=>0,'Gesamt','Belegt','Empfang','Temperatur'=>1,default=>2
        };
        $default=$show && $this->parseNumberWithUnit($reading)!==null;
        return ['group'=>[$kind,$device,$short],'defaultTile'=>$default,'rank'=>[$rank,$device,$priority]];
    }

    private function libreRows(array $options,bool $form=false): array
    {
        $rows=[];
        $next=1;
        $saved=$this->loadSelectedRows();
        $legacySelection=(bool)array_filter($saved,static fn($row)=>$row['active'] && $row['tile']===null);
        foreach ($saved as $row) {
            $row['tile'] ??= $legacySelection ? $row['active'] : null;
            if ($row['uid']==='') { continue; }
            $next=max($next,$row['pos']+1);
            $row['reading']='Nicht verfügbar';
            $rows[$this->normalizeUid($row['uid'])]=$row;
        }
        foreach ($options as $opt) {
            $key=$this->normalizeUid($opt['uid']);
            $previous=$rows[$key] ?? [];
            $rows[$key]=[
                'style'=>($previous['style'] ?? '') ?: (str_contains($opt['reading'],'%') ? 'bar' : 'value'),
                'alias'=>(string)($previous['alias'] ?? ''),
                'active'=>(bool)($previous['active'] ?? false),
                'tile'=>$previous['tile'] ?? (!$legacySelection && $opt['defaultTile']),
                'pos'=>($previous['pos'] ?? 0)>0 ? $previous['pos'] : $next++
            ] + $opt;
        }
        foreach ($rows as &$entry) {
            $entry['tile'] ??= false;
            if ($form) { unset($entry['group'],$entry['defaultTile'],$entry['rank']); }
        }
        unset($entry);
        return array_values($rows);
    }

    public function GetConfigurationForm(): string
    {
        $mode=$this->ReadPropertyString('Mode');
        if ($mode==='local') { return $this->localForm(); }
        $fields=$this->connectionFields($mode);
        $actions=[];
        if ($mode==='libre') {
            $options=[];
            $error='';
            try {
                $options=$this->buildOptions($this->getData());
                if (!$options) { $error='Libre meldet keine Sensoren. Webserver und Datenquelle prüfen.'; }
            } catch (Throwable $e) { $error=$e->getMessage(); }
            $withValues=count(array_filter($options,fn($opt)=>$this->parseNumberWithUnit($opt['reading'])!==null));
            $fields=[
                ['type'=>'Label','caption'=>'Libre Hardware Monitor · '.$this->LibreVersion()],
                ['type'=>'ExpansionPanel','caption'=>'Verbindung, Intervall und Verlauf','expanded'=>$error!=='','items'=>$fields],
                ['type'=>'Label','caption'=>$error ?: $withValues.' von '.count($options).' Sensoren mit Messwert · Variable und Kachel getrennt wählen.'],
                ['type'=>'Label','caption'=>'Zeilen ziehen und übernehmen. Die erste sichtbare Zeile jeder Gruppe bestimmt deren Position.'],
                ['type'=>'List','name'=>'SelectedSensors','caption'=>'Sensoren','rowCount'=>16,
                 'changeOrder'=>true,'loadValuesFromConfiguration'=>false,'add'=>false,'delete'=>false,
                 'columns'=>[
                    ['name'=>'active','caption'=>'Variable','width'=>'90px','edit'=>['type'=>'CheckBox'],'save'=>true],
                    ['name'=>'tile','caption'=>'Kachel','width'=>'80px','edit'=>['type'=>'CheckBox'],'save'=>true],
                    ['name'=>'caption','caption'=>'Sensor','width'=>'auto','save'=>true],
                    ['name'=>'reading','caption'=>'Messwert','width'=>'155px','save'=>false],
                    $this->aliasColumn(), $this->styleColumn(),
                    ['name'=>'type','caption'=>'Typ','width'=>'1px','visible'=>false,'save'=>true],
                    ['name'=>'pos','caption'=>'Position','width'=>'1px','visible'=>false,'save'=>true],
                    ['name'=>'uid','caption'=>'ID','width'=>'1px','visible'=>false,'save'=>true]
                 ],'values'=>$this->libreRows($options,true)]
            ];
        } else {
            $actions[]=['type'=>'Button','caption'=>'Jetzt aktualisieren','onClick'=>'IPS_RequestAction($id, "ManualUpdate", 0);'];
        }
        if ($mode!=='overview') { array_unshift($fields,$this->endpointField()); }
        return json_encode(['elements'=>$fields,'actions'=>$actions],JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function Update(): bool
    {
        $mode=$this->ReadPropertyString('Mode');
        if ($mode!=='libre') { return $this->updateSystem($mode); }
        try {
            $data=$this->getData();
        } catch (Throwable $e) {
            $this->SendDebug('Libre',$e->getMessage(),0);
            return $this->publish([],$e->getMessage());
        }
        $selected=array_filter($this->libreRows($this->buildOptions($data)),static fn($row)=>$row['active'] || $row['tile']);
        if (!$selected) { return $this->publish([], 'Sensoren auswählen'); }
        $points=[];
        $this->collectSensors($data,[],$points);
        $cards=[];
        $used=[];
        $next=1;
        foreach ($selected as $row) { $next=max($next,$row['pos']+1); }
        foreach ($selected as $row) {
            $pos=$row['pos'];
            if ($pos<=0 || isset($used[$pos])) { $pos=$next++; }
            $used[$pos]=true;
            $uid=$this->normalizeUid($row['uid']);
            $point=$points[$uid] ?? null;
            $label=trim(preg_replace('/\s*\[[^\]]*\]\s*$/u','',$row['caption'])) ?: ($point['Text'] ?? $uid);
            $label=preg_replace('/^Sensor\s*›\s*/u','',$label);
            $path=$label;
            $label=$this->sensorName($row,$label);
            $raw=$point['Value'] ?? null;
            $unit=null;
            $number=$this->parseNumberWithUnit($raw,$unit);
            $current=$unit==='%' && $number!==null ? $number : (string)($raw ?? '—');
            $style=$row['style'] ?: ($unit==='%' ? 'bar' : 'value');
            $upper=$this->parseNumberWithUnit($point['Max'] ?? null);
            if ($row['tile']) {
                $detail=isset($point['Min'],$point['Max']) ? 'Min '.$point['Min'].' · Max '.$point['Max'] : '';
                $card=[$label,$current,$detail,$style,$number,$unit ?? '',$this->identFor($pos,'Value'),'libre:'.$uid,null,$upper];
                if (isset($row['group'])) {
                    $card[10]=$row['group'];
                    $card[10][2]=$this->sensorName($row,$row['group'][2]);
                }
                $cards[]=$card;
            }
            if (!$row['active'] || $point===null) { continue; }

            $ident=$this->identFor($pos,'Value');
            if (!@IPS_GetObjectIDByIdent($ident,$this->InstanceID)) {
                $profile=$this->getVariableProfileByType($point['Type'] ?: $row['type']);
                $this->RegisterVariableFloat($ident,$label,$profile,$pos*10+2);
            }
            if ($number!==null) { $this->SetValue($ident,$number); }
            // Keep old IDs and links from previous releases, without creating additional variables.
            foreach (['Text','Min','Max'] as $field) {
                $old=$this->identFor($pos,$field);
                if (@IPS_GetObjectIDByIdent($old,$this->InstanceID)) {
                    $value=$field==='Text' ? $path : $this->parseNumberWithUnit($point[$field]);
                    if ($value!==null) { $this->SetValue($old,$value); }
                }
            }
        }
        return $this->publish($cards);
    }

    private function getData(): array
    {
        $ip   = trim($this->ReadPropertyString('IPAddress'));
        $port = $this->ReadPropertyInteger('Port');
        if ($ip === '' || $ip === '0.0.0.0') {
            throw new Exception('IP-Adresse ist nicht gesetzt.');
        }
        if (filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6)) { $ip='['.$ip.']'; }
        elseif (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD',$ip) || $port<1 || $port>65535) {
            throw new RuntimeException('Adresse oder Port prüfen.');
        }
        $url = "http://{$ip}:{$port}/data.json";

        $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => false, 'follow_location'=>0]]);
        $content = @file_get_contents($url, false, $ctx);
        if ($content === false) {
            throw new Exception("HTTP-Fehler beim Abruf von {$url}");
        }
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new Exception("Ungültiges JSON von {$url}");
        }
        $this->rememberLibre($data);
        return $data;
    }

    // nur echte Sensor-Blätter sammeln: uid => payload
    private function collectSensors(array $node, array $ancestors, array &$map): void
    {
        $currentAnc = array_merge($ancestors, [$node]);

        if ($this->isSensorLeaf($node)) {
            // UID in Roh- und Normalform
            $uidRaw = $this->buildUID($node, $ancestors);
            $uidNor = $this->normalizeUid($uidRaw);

            $payload = [
                'Text'     => $node['Text']     ?? '',
                'Type'     => $node['Type']     ?? '',
                'Min'      => $node['Min']      ?? null,
                'Value'    => $node['Value']    ?? null,
                'Max'      => $node['Max']      ?? null,
                'SensorId' => $node['SensorId'] ?? ''
            ];
            if (!isset($map[$uidRaw])) $map[$uidRaw] = $payload;
            if (!isset($map[$uidNor])) $map[$uidNor] = $payload;
        }

        if (!empty($node['Children']) && is_array($node['Children'])) {
            foreach ($node['Children'] as $child) {
                if (is_array($child)) {
                    $this->collectSensors($child, $currentAnc, $map);
                }
            }
        }
    }

    private function isSensorLeaf(array $node): bool
    {
        if (!empty($node['SensorId'])) {
            return true;
        }
        $hasChildren = !empty($node['Children']) && is_array($node['Children']);
        if ($hasChildren) {
            return false;
        }

        foreach (['Min','Value','Max'] as $k) {
            $u = null;
            if ($this->parseNumberWithUnit($node[$k] ?? null, $u) !== null) {
                return true;
            }
        }
        return false;
    }

    private function buildUID(array $node, array $ancestors): string
    {
        if (!empty($node['SensorId'])) {
            // Roh behalten (kann %7B ... %7D usw. enthalten)
            return 'sensor:' . (string)$node['SensorId'];
        }
        $parts = [];
        foreach ($ancestors as $a) {
            if (!empty($a['Text'])) { $parts[] = (string)$a['Text']; }
        }
        if (!empty($node['Text'])) { $parts[] = (string)$node['Text']; }
        $type = (string)($node['Type'] ?? '');
        return 'path:' . implode('/', $parts) . ($type !== '' ? '|' . $type : '');
    }

    private function normalizeUid(string $uid): string
    {
        // sowohl 'sensor:' als auch 'path:' belassen, nur den sensor-Teil rawurldecoden
        if (strpos($uid, 'sensor:') === 0) {
            $sid = substr($uid, 7); // hinter 'sensor:'
            // doppelt kodierte Anteile ebenfalls entschärfen
            $dec1 = rawurldecode($sid);
            $dec2 = rawurldecode($dec1);
            return 'sensor:' . $dec2;
        }
        return $uid;
    }

    // ------------------------ Helfer ------------------------
    private function loadSelectedRows(): array
    {
        $raw = json_decode($this->ReadPropertyString('SelectedSensors'), true);
        if (!is_array($raw)) { return []; }
        $rows = [];
        foreach ($raw as $r) {
            $rows[] = [
                'alias'   => (string)($r['alias'] ?? ''),
                'style'   => (string)($r['style'] ?? ''),
                'active'  => (bool)($r['active'] ?? false),
                'tile'    => isset($r['tile']) ? (bool)$r['tile'] : null,
                'pos'     => (int)($r['pos'] ?? 0),
                'uid'     => (string)($r['uid'] ?? ''),
                'caption' => (string)($r['caption'] ?? ''),
                'type'    => (string)($r['type'] ?? ''),
                'icon'    => (string)($r['icon'] ?? '')
            ];
        }
        return $rows;
    }

    private function identFor(int $pos, string $field): string
    {
        return 'Variable_' . $pos . '_' . $field; // Pos*10 wird über Positionsparameter gesetzt
    }

    private function parseNumberWithUnit($raw, ?string &$unitOut = null): ?float
    {
        if ($raw === null) { return null; }
        if (is_numeric($raw)) { $unitOut = ''; return (float)$raw; }
        if (!is_string($raw)) { return null; }
        $raw = str_replace(',', '.', $raw);
        if (preg_match('/([-+]?\d+(?:\.\d+)?)\s*([%°A-Za-z\/\.]+)?/u', $raw, $m)) {
            $unitOut = isset($m[2]) ? trim($m[2]) : '';
            return (float)$m[1];
        }
        return null;
    }

    // ------------------------ Profile ------------------------
    private function createVariableProfiles(): void
    {
        $profiles = [
            'HW.Percent' => [2, 0, 100, 0.1, 1, ' %'],
            'HW.Clock' => [2, 0, 6000, 1, 0, ' MHz'],
            'HW.Data'  => [2, 0, 4096, 1, 1, ' GB'],
            'HW.Temp'  => [2, -40, 125, 1, 0, ' °C'],
            'HW.Fan'   => [2, 0, 6000, 1, 0, ' RPM'],
            'HW.Rate'  => [2, 0, 100000, 1, 0, ' KB/s'],
        ];
        foreach ($profiles as $name => [$type, $min, $max, $step, $digits, $suffix]) {
            if (!IPS_VariableProfileExists($name)) {
                IPS_CreateVariableProfile($name, $type);
            }
            IPS_SetVariableProfileValues($name, $min, $max, $step);
            IPS_SetVariableProfileDigits($name, $digits);
            IPS_SetVariableProfileText($name, '', $suffix);
        }
    }

    protected function getVariableProfileByType($type): string
    {
        $type = is_string($type) ? ucfirst(strtolower($type)) : '';
        $map = [
            'Clock'       => 'HW.Clock',
            'Load'        => 'HW.Percent',
            'Temperature' => 'HW.Temp',
            'Fan'         => 'HW.Fan',
            'Voltage'     => '~Volt',
            'Power'       => '~Watt',
            'Data'        => 'HW.Data',
            'Level'       => 'HW.Percent',
            'Throughput'  => 'HW.Rate',
            'Frequency'   => 'HW.Clock',
            'Usage'       => 'HW.Percent',
            'Memory'      => 'HW.Data',
            'Bandwidth'   => 'HW.Rate',
            ''            => ''
        ];
        $profile = $map[$type] ?? '';
        if ($profile !== '' && (!IPS_VariableProfileExists($profile) || IPS_GetVariableProfile($profile)['ProfileType'] !== 2)) {
            return '';
        }
        return $profile;
    }

    // ------------------------ Options (Form) ------------------------
    private function buildOptions(array $data): array
    {
        $out = [];
        $this->walkForOptions($data, [], $out);
        if ($out && !array_filter($out,static fn($item)=>$item['defaultTile'])) {
            // Unknown hardware: show the first reading with a value.
            foreach ($out as $i=>$item) {
                if ($this->parseNumberWithUnit($item['reading'])!==null) { $out[$i]['defaultTile']=true; break; }
            }
        }
        usort($out,static fn($a,$b)=>($a['rank']<=>$b['rank']) ?: strnatcasecmp($a['caption'],$b['caption']));
        return $out;
    }

    private function walkForOptions(array $node, array $ancestors, array &$out): void
    {
        $currentAnc = array_merge($ancestors, [$node]);

        if ($this->isSensorLeaf($node)) {
            $uid = $this->buildUID($node, $ancestors);

            $parts = [];
            foreach ($ancestors as $a) {
                if (!empty($a['Text'])) { $parts[] = (string)$a['Text']; }
            }
            if (!empty($node['Text'])) { $parts[] = (string)$node['Text']; }
            $type = (string)($node['Type'] ?? '');
            $caption = implode(' › ', $parts) . ($type ? '  [' . $type . ']' : '');

            if (preg_match('~^sensor:/(hdd|nvme)/(\d+)/~i',$uid,$drive)) {
                $caption.=' · '.strtoupper($drive[1]).' '.$drive[2];
            }
            $out[] = [
                'uid'     => $uid,
                'caption' => $caption,
                'type'    => $type,
                'reading' => (string)($node['Value'] ?? '—')
            ] + $this->libreDisplay($uid,$parts,$type,(string)($node['Value'] ?? '—'));
        }

        if (!empty($node['Children']) && is_array($node['Children'])) {
            foreach ($node['Children'] as $child) {
                if (is_array($child)) {
                    $this->walkForOptions($child, $currentAnc, $out);
                }
            }
        }
    }
}