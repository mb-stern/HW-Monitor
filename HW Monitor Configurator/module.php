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

    private function status(int $id): string
    {
        try {
            $snapshot = json_decode(HW_Snapshot($id),true);
            $stamp = (int)($snapshot['at'] ?? 0);
            if (!$stamp) { return 'Noch keine Abfrage'; }
            $interval = (int)IPS_GetProperty($id,'UpdateInterval');
            $state = !empty($snapshot['error']) ? 'Fehler' : 'OK';
            if ($interval > 0 && time()-$stamp > max(45,3*$interval)) { $state='Veraltet'; }
            return $state.' · '.date('d.m. H:i:s',$stamp);
        } catch (Throwable $e) {
            return 'Eingerichtet';
        }
    }

    public function GetConfigurationForm(): string
    {
        $computers = [];
        $overview = [];
        $local = false;
        $existing = [];
        $ignored = preg_split('/[,;\s]+/',strtolower($this->ReadPropertyString('Ignore')),-1,PREG_SPLIT_NO_EMPTY);
        $port = $this->ReadPropertyInteger('DefaultPort');
        $row = static function(string $name,array $cfg,int $id,string $status): array {
            $address = $cfg['IPAddress'] ?? '';
            if ($address !== '') { $address .= ':'.($cfg['Port'] ?? $cfg['SSHPort']); }
            return ['name'=>$name, 'kind'=>self::LABELS[$cfg['Mode']], 'address'=>$address ?: '—',
                'state'=>$status,'instanceID'=>$id,'create'=>[
                    'moduleID'=>self::MODULE,'name'=>$name,'configuration'=>$cfg,'noDiscovery'=>true
                ]];
        };
        foreach (IPS_GetInstanceListByModuleID(self::MODULE) as $id) {
            $mode = IPS_GetProperty($id,'Mode') ?: 'libre';
            if (!isset(self::LABELS[$mode])) { continue; }
            $cfg = ['Mode'=>$mode];
            if ($mode==='overview') {
                $overview[] = $row(IPS_GetName($id),$cfg,$id,'Eingerichtet');
                continue;
            }
            if ($mode==='local') {
                $local = true;
            } else {
                $host = strtolower(trim(IPS_GetProperty($id,'IPAddress')));
                $field = $mode==='libre' ? 'Port' : 'SSHPort';
                $cfg += ['IPAddress'=>IPS_GetProperty($id,'IPAddress'),$field=>IPS_GetProperty($id,$field)];
                if ($mode!=='libre') { $existing[$host.':'.$cfg[$field]]=true; }
                $mac = strtolower((string)IPS_GetProperty($id,'DeviceMAC'));
                if (in_array($host,$ignored,true) || ($mac!=='' && in_array($mac,$ignored,true))) { continue; }
            }
            $computers[] = $row(IPS_GetName($id),$cfg,$id,$this->status($id));
        }
        if (!$local) {
            array_unshift($computers,$row('Symcon-Server',['Mode'=>'local'],0,'Lokal verfügbar'));
        }
        if (!$overview) {
            $overview[] = $row('Alle Rechner',['Mode'=>'overview'],0,'Erstellen');
        }
        $saved = [];
        foreach (json_decode($this->ReadPropertyString('Hosts'),true) ?: [] as $entry) {
            if (!empty($entry['host'])) { $saved[trim($entry['host'])]=$entry; }
        }
        foreach ($this->preparedHosts() as $ip=>$mode) {
            if (isset($existing[$ip.':'.$port]) || in_array($ip,$ignored,true)) { continue; }
            $entry = $saved[$ip] ?? [];
            $cfg = ['Mode'=>$mode,'IPAddress'=>$ip,'SSHPort'=>$port,
                'SSHUser'=>trim($this->ReadPropertyString('Login')),
                'SSHKey'=>trim($entry['keyfile'] ?? '') ?: $this->ReadPropertyString('KeyPath'),
                'KnownHosts'=>$this->ReadPropertyString('HostFile')];
            $computers[] = $row(trim($entry['label'] ?? '') ?: $ip,$cfg,0,'Vorbereitet');
        }
        $columns = [
            ['name'=>'name','caption'=>'Rechner','width'=>'auto'],
            ['name'=>'kind','caption'=>'Quelle','width'=>'135px'],
            ['name'=>'address','caption'=>'Adresse','width'=>'170px'],
            ['name'=>'state','caption'=>'Letzte Abfrage','width'=>'190px']
        ];
        $setup = dirname(__DIR__).DIRECTORY_SEPARATOR.'setup';
        return json_encode(['elements'=>[
            ['type'=>'Label','caption'=>'Dieser Server und bestehende Instanzen sind bereits in der Liste. Für weitere Rechner einmalig SSH einrichten.'],
            ['type'=>'ExpansionPanel','caption'=>'Rechner vorbereiten – Anleitung','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>'Die Skripte liegen auf dem Symcon-Server in '.$setup],
                ['type'=>'Label','caption'=>'Windows: HWMonitor.ps1 in der PowerShell ISE als Administrator öffnen und F5 drücken.'],
                ['type'=>'Label','caption'=>'Linux: im Skriptordner sudo bash hwmonitor.sh ausführen.'],
                ['type'=>'Label','caption'=>'1. Auf dem Symcon-Server „Server“ wählen. Die öffentliche Schlüsselzeile kopieren.'],
                ['type'=>'Label','caption'=>'2. Auf dem Ziel „Ziel“ wählen. Server-IP und öffentliche Zeile einfügen. Den ausgegebenen Hostschlüssel kopieren.'],
                ['type'=>'Label','caption'=>'3. Auf dem Server „Verbinden“ wählen. Ziel-IP und Hostschlüssel eingeben. Nach erfolgreicher Messung hier aktualisieren.'],
                ['type'=>'Label','caption'=>'4. Rechner auswählen und erstellen. Symcon fragt ihn automatisch alle 30 Sekunden ab. Das Intervall ist in der Instanz einstellbar.'],
                ['type'=>'Label','caption'=>'Für eine sofortige Abfrage in der Rechnerinstanz „Jetzt aktualisieren“ drücken.']
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Erweitert – nur bei abweichender Einrichtung','expanded'=>false,'items'=>[
                ['type'=>'ValidationTextBox','name'=>'Ignore','caption'=>'Ausblenden (IP oder DNS-Name, kommagetrennt)'],
                ['type'=>'ValidationTextBox','name'=>'KeyPath','caption'=>'Privater Schlüssel'],
                ['type'=>'ValidationTextBox','name'=>'HostFile','caption'=>'known_hosts'],
                ['type'=>'ValidationTextBox','name'=>'Login','caption'=>'Benutzer'],
                ['type'=>'NumberSpinner','name'=>'DefaultPort','caption'=>'SSH-Port','minimum'=>1,'maximum'=>65535]
            ]]
        ],'actions'=>[
            ['type'=>'Configurator','name'=>'Devices','caption'=>'Rechner','rowCount'=>7,'columns'=>$columns,'values'=>$computers],
            ['type'=>'ExpansionPanel','caption'=>'Gemeinsame HTML-Kachel','expanded'=>false,'items'=>[
                ['type'=>'Configurator','name'=>'Overview','rowCount'=>2,'columns'=>[$columns[0]],'values'=>$overview]
            ]]
        ]],JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
