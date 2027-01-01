<?php

require_once __DIR__.'/Inventory.php';

require_once __DIR__.'/Enrollment.php';

class HWMonitorConfigurator extends IPSModuleStrict
{
    use HWInventory, HWEnrollment;

    private const MODULE = '{67F415E2-C650-3C07-EEFD-CA67F8313B88}';
    private const LABELS = ['local'=>'Lokal', 'overview'=>'Übersicht', 'windows'=>'Windows SSH', 'linux'=>'Linux SSH', 'libre'=>'Libre'];

    public function Create(): void
    {
        parent::Create();
        $this->SetBuffer('HookReady',(string)$this->RegisterHook('hwmonitor-'.$this->InstanceID));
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
            $error = $snapshot['error'] ?? '';
            if (in_array($error,['Keine Sensoren gewählt','Sensoren auswählen'],true)) { return 'Sensoren auswählen'; }
            if ($error!=='') { return $error; }
            $state = 'OK';
            if ($interval > 0 && time()-$stamp > max(45,3*$interval)) { $state='Veraltet'; }
            return $state.' · '.date('d.m. H:i:s',$stamp);
        } catch (Throwable $e) {
            return 'Eingerichtet';
        }
    }

    private const SETUP_HASHES = [
        'HWMonitor.ps1'=>'00dce33f8935d8e7599b8461dcb11576e215b3c54b01b31fefb58eb6a02692d4',
        'hwmonitor.sh'=>'16578b4143287bf04fee881c05d09f65185aa4ea2c37675c26e7d1b8ce317207'
    ];

    public function SetupDownload(string $filename): string
    {
        if (!isset(self::SETUP_HASHES[$filename])) {
            return 'Unbekannte Datei.';
        }
        $url = 'https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/'.$filename;
        $context = stream_context_create(['http'=>['timeout'=>8, 'follow_location'=>0]]);
        $body = @file_get_contents($url,false,$context,0,131072);
        if ($body === false || !hash_equals(self::SETUP_HASHES[$filename],hash('sha256',$body))) {
            return 'Download fehlgeschlagen oder Datei geändert. Bitte Modul aktualisieren oder die GitHub-Anleitung öffnen.';
        }
        return 'data:text/plain;base64,'.base64_encode($body);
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
            $version='';
            if ($id && $cfg['Mode']==='libre' && function_exists('HW_LibreVersion')) {
                try { $version=HW_LibreVersion($id); } catch (Throwable $e) { $version='Unbekannt'; }
            }
            $custom=$id ? trim((string)IPS_GetProperty($id,'DisplayName')) : '';
            return ['display'=>$custom!=='' ? $custom : $name,'version'=>$version,'name'=>$name, 'kind'=>self::LABELS[$cfg['Mode']], 'address'=>$address ?: '—',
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
        foreach (json_decode($this->GetBuffer('Pending'),true) ?: [] as $ip=>$pc) {
            if ($pc['expires']<=time() || isset($existing[$ip.':22']) || in_array($ip,$ignored,true)) { continue; }
            $cfg = ['Mode'=>'windows','IPAddress'=>$ip,'SSHPort'=>22,'SSHUser'=>'hwmonitor',
                'SSHKey'=>$this->ReadPropertyString('KeyPath'),'SSHHostKey'=>$pc['key']];
            $computers[] = $row($pc['name'],$cfg,0,'Angemeldet · Erstellen');
            $existing[$ip.':22'] = true;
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
            ['name'=>'display','caption'=>'Rechner','width'=>'auto'],
            ['name'=>'kind','caption'=>'Quelle','width'=>'135px'],
            ['name'=>'address','caption'=>'Adresse','width'=>'170px'],
            ['name'=>'state','caption'=>'Letzte Abfrage','width'=>'190px']
        ];
        if (array_filter(array_column($computers,'version'))) {
            $columns[]=['name'=>'version','caption'=>'Libre-Version','width'=>'210px'];
        }
        return json_encode(['elements'=>[
            ['type'=>'Label','caption'=>'Dieser Server und bestehende Instanzen sind bereits in der Liste. Für weitere Rechner einmalig SSH einrichten.'],
            ...$this->windowsButtons(),
            ['type'=>'ExpansionPanel','caption'=>'Rechner vorbereiten – Anleitung (manuell)','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>'Passendes Skript von GitHub herunterladen, prüfen und auf dem jeweiligen Rechner ausführen.'],
                ['type'=>'Button','caption'=>'Windows herunterladen (.ps1)','download'=>'HWMonitor.ps1',
                 'onClick'=>'echo HWC_SetupDownload($id, "HWMonitor.ps1");'],
                ['type'=>'Button','caption'=>'Linux herunterladen (.sh)','download'=>'hwmonitor.sh',
                 'onClick'=>'echo HWC_SetupDownload($id, "hwmonitor.sh");'],
                ['type'=>'Button','caption'=>'Anleitung und Quellcode auf GitHub','link'=>true,
                 'onClick'=>'echo "https://github.com/mb-stern/HW-Monitor/tree/development/docs/setup";'],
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
