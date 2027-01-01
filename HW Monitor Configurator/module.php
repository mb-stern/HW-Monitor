<?php

require_once __DIR__.'/Inventory.php';

class HWMonitorConfigurator extends IPSModuleStrict
{
    use HWInventory;

    private const MODULE = '{67F415E2-C650-3C07-EEFD-CA67F8313B88}';
    private const LABELS = ['local'=>'Lokal', 'overview'=>'Übersicht', 'windows'=>'Windows SSH', 'linux'=>'Linux SSH', 'libre'=>'Libre'];

    public function Create(): void
    {
        parent::Create();
        $this->registerInventory();
        $dir = PHP_OS_FAMILY === 'Windows' ? 'C:/ProgramData/HWMonitor/' : '/var/lib/hwmonitor/';
        $this->RegisterPropertyString('KeyPath', $dir.'nas');
        $this->RegisterPropertyString('HostFile', $dir.'known_hosts');
        $this->RegisterPropertyString('Login', 'hwmonitor');
        $this->RegisterPropertyInteger('DefaultPort', 22);
        $this->RegisterPropertyString('Hosts', '[]');
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->ReloadForm();
    }

    public function GetConfigurationForm(): string
    {
        $text = ['type'=>'ValidationTextBox'];
        $fields = [
            ['label','Rechner','180px',$text],
            ['host','IP / DNS','190px',$text],
            ['os','System','130px',['type'=>'Select','options'=>[
                ['caption'=>'Windows','value'=>'windows'], ['caption'=>'Linux','value'=>'linux']
            ]]],
            ['keyfile','Abweichender Schlüssel','auto',$text]
        ];
        $columns = [];
        foreach ($fields as [$name,$caption,$width,$edit]) {
            $columns[] = compact('name','caption','width','edit') + ['save'=>true];
        }
        $rows = [];
        $errors = [];
        $map = $this->inventory($errors);
        $ignored = [];
        foreach (preg_split('/[,;\s]+/',trim($this->ReadPropertyString('Ignore')),-1,PREG_SPLIT_NO_EMPTY) as $part) {
            $ignored[strtolower($this->mac($part) ?: $part)] = true;
        }
        $match = $this->ReadPropertyBoolean('MatchMAC');
        $hide = function(string $ip,string $mac) use ($ignored,$match): bool {
            return !$this->ReadPropertyBoolean('ShowIgnored') && (isset($ignored[strtolower($ip)])
                || ($match && $mac !== '' && isset($ignored[strtolower($mac)])));
        };
        $defined = [];
        $handled = [];
        $port = $this->ReadPropertyInteger('DefaultPort');
        $ssh = function(string $host,string $mode,string $file='') use ($port): array {
            return ['Mode'=>$mode,'IPAddress'=>$host,'SSHPort'=>$port,'SSHUser'=>trim($this->ReadPropertyString('Login')),
                'SSHKey'=>$file ?: $this->ReadPropertyString('KeyPath'),'KnownHosts'=>$this->ReadPropertyString('HostFile')];
        };
        $create = static fn(string $name,array $config): array => [
            'moduleID'=>self::MODULE,'name'=>$name,'configuration'=>$config,'noDiscovery'=>true
        ];
        $row = function(string $name,string $mode,string $host,int $p,array $config,int $id=0) use (&$rows,$map,$hide,$create): void {
            $device = $map[$host] ?? [];
            $mac = $device['mac'] ?? '';
            if ($host !== '' && ($hide($host,$mac) || (($device['online'] ?? null) === false && !$this->ReadPropertyBoolean('ShowOffline')))) {
                return;
            }
            $rows[] = ['name'=>$name,'kind'=>self::LABELS[$mode] ?? $mode,'address'=>$host===''?'—':$host.':'.$p,
                'mac'=>$mac,'source'=>$id ? 'Eingerichtet' : 'Vorgabe','instanceID'=>$id,'create'=>$create($name,$config)];
        };
        $locations = [];
        foreach ($map as $ip=>$d) {
            if ($d['mac'] !== '' && $d['online'] !== false) { $locations[$d['mac']][] = $ip; }
        }
        foreach (IPS_GetInstanceListByModuleID(self::MODULE) as $id) {
            $mode = IPS_GetProperty($id,'Mode') ?: 'libre';
            $host = in_array($mode,['local','overview'],true) ? '' : trim(IPS_GetProperty($id,'IPAddress'));
            $prop = $mode==='libre' ? 'Port' : 'SSHPort';
            $p = $host === '' ? 0 : IPS_GetProperty($id,$prop);
            $group = $mode==='libre' ? 'libre' : ($host==='' ? $mode : 'ssh');
            $defined[strtolower($host)][$group] = true;
            $handled[$group.'|'.strtolower($host).':'.$p] = true;
            $cfg = ['Mode'=>$mode];
            if ($host !== '') { $cfg += ['IPAddress'=>$host,$prop=>$p]; }
            $mac = $match && $host !== '' ? $this->mac((string)IPS_GetProperty($id,'DeviceMAC')) : '';
            if ($mac !== '' && count($locations[$mac] ?? [])===1 && $locations[$mac][0] !== $host) {
                $new = $locations[$mac][0];
                $defined[$new][$group] = true;
                if (!$hide($host,$mac) && !$hide($new,$mac)) {
                    $errors[] = IPS_GetName($id).' – gleiche MAC jetzt bei '.$new.'. Adresse und SSH-Hostschlüssel prüfen.';
                }
            }
            if ($this->ReadPropertyBoolean('ShowExisting') && !$hide($host,$mac)) {
                $row(IPS_GetName($id),$mode,$host,$p,$cfg,$id);
            }
        }
        foreach (['local'=>'Symcon-Server','overview'=>'Alle Rechner'] as $mode=>$label) {
            if (!isset($defined[''][$mode])) { $row($label,$mode,'',0,['Mode'=>$mode]); }
        }
        foreach (json_decode($this->ReadPropertyString('Hosts'),true) ?: [] as $i=>$entry) {
            $host = trim($entry['host'] ?? '');
            $mode = $entry['os'] ?? '';
            if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD',$host) || !in_array($mode,['windows','linux'],true)) {
                $errors[] = 'Zeile '.($i+1).' – Host und System prüfen.';
                continue;
            }
            $key = 'ssh|'.strtolower($host).':'.$port;
            if (isset($handled[$key])) { continue; }
            $handled[$key] = true;
            $defined[strtolower($host)]['ssh'] = true;
            $config = $ssh($host,$mode,trim($entry['keyfile'] ?? ''));
            $config['DeviceMAC'] = $map[$host]['mac'] ?? '';
            $row(trim($entry['label'] ?? '') ?: $host,$mode,$host,$port,$config);
        }
        foreach ($map as $ip=>$d) {
            $mac = $d['mac'];
            if ($hide($ip,$mac) || ($d['online']===false && !$this->ReadPropertyBoolean('ShowOffline'))) { continue; }
            $services = $d['services'];
            if (!$services && (!$this->ReadPropertyBoolean('ShowUnknown') || isset($defined[$ip]))) { continue; }
            $name = $d['name'] ?: $ip;
            $options = [];
            if (!isset($defined[$ip]['ssh'])) {
                foreach (['windows','linux'] as $mode) {
                    if (!$services || isset($services['ssh']) || isset($services[$mode])) {
                        $options[self::LABELS[$mode]] = $create($name,$ssh($ip,$mode)+['DeviceMAC'=>$mac]);
                    }
                }
            }
            if (!isset($defined[$ip]['libre']) && (!$services || isset($services['libre']))) {
                $options['Libre'] = $create($name,['Mode'=>'libre','IPAddress'=>$ip,'Port'=>8085,'DeviceMAC'=>$mac]);
            }
            if (!$options) { continue; }
            $state = $d['online']===null ? '' : ($d['online'] ? ' · online' : ' · offline');
            $rows[] = ['name'=>$name,'address'=>$ip,'mac'=>$mac,'source'=>implode(', ',array_keys($d['sources'])).$state,
                'kind'=>!$services ? 'Quelle wählen' : implode(' / ',array_keys($options)), 'instanceID'=>0,
                'create'=>count($options)===1 ? reset($options) : $options];
        }
        return json_encode(['elements'=>[
            $this->inventoryFields(),
            ['type'=>'ExpansionPanel','caption'=>'Einrichtung und Installationsskripte','items'=>[
                ['type'=>'Label','caption'=>'1. Auf dem Symcon-Server im Ordner setup das Skript mit der Rolle Server ausführen.'],
                ['type'=>'Label','caption'=>'Windows als Administrator: .\\HWMonitor.ps1 -Rolle Server'],
                ['type'=>'Label','caption'=>'Linux: sudo bash hwmonitor.sh Server'],
                ['type'=>'Label','caption'=>'2. Auf jedem Ziel dasselbe Skript für dessen Betriebssystem mit Ziel starten. Server-IP und öffentlichen Schlüssel einfügen.'],
                ['type'=>'Label','caption'=>'3. Auf dem Server Verbinden starten. Ziel-IP und öffentlichen Hostschlüssel direkt vom Ziel einfügen.'],
                ['type'=>'Label','caption'=>'4. Aktualisieren. Nur fehlende Geräte unten manuell ergänzen. Für lokal und Gesamtübersicht sind keine SSH-Daten nötig.'],
                ['type'=>'Label','caption'=>'Bestehende Libre-Instanzen erscheinen automatisch unten. Keine Neuinstallation erforderlich.'],
                ['type'=>'Label','caption'=>'https://github.com/mb-stern/HW-Monitor/tree/development/setup']
            ]],
            ['type'=>'Label','caption'=>'Vorgaben für neue SSH-Instanzen. Bestehende Instanzen bleiben unverändert.'],
            $text + ['name'=>'KeyPath','caption'=>'Privater Schlüssel'],
            $text + ['name'=>'HostFile','caption'=>'known_hosts'],
            $text + ['name'=>'Login','caption'=>'Benutzer'],
            ['type'=>'NumberSpinner','name'=>'DefaultPort','caption'=>'SSH-Port','minimum'=>1,'maximum'=>65535],
            ['type'=>'List','name'=>'Hosts','caption'=>'Zusätzliche SSH-Rechner (manuell)','columns'=>$columns,'rowCount'=>5,'add'=>true,'delete'=>true],
            ['type'=>'Label','caption'=>implode(' ', $errors).' Einträge übernehmen, dann unten auswählen und erstellen. Pro Host und Port ein Vorschlag.']
        ],'actions'=>[
            ['type'=>'Configurator','name'=>'Devices','caption'=>'Rechner und Gesamtübersicht','rowCount'=>9,
             'columns'=>[['name'=>'name','caption'=>'Name','width'=>'auto'],['name'=>'kind','caption'=>'Typ','width'=>'155px'],
                         ['name'=>'address','caption'=>'Adresse','width'=>'165px'],
                         ['name'=>'mac','caption'=>'MAC','width'=>'150px'],['name'=>'source','caption'=>'Herkunft','width'=>'195px']], 'values'=>$rows]
        ]], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
