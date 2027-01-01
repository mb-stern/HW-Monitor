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
        $this->registerInventory();
        $dir = PHP_OS_FAMILY === 'Windows' ? 'C:/ProgramData/HWMonitor/' : '/var/lib/hwmonitor/';
        $this->RegisterPropertyString('KeyPath', $dir.'nas');
        $this->RegisterPropertyString('HostFile', $dir.'known_hosts');
        $this->RegisterPropertyString('Login', 'hwmonitor');
        $this->RegisterPropertyInteger('DefaultPort', 22);
        $this->RegisterPropertyString('SetupIP','');
        $this->RegisterPropertyString('Hosts', '[]');
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        // On library reload the configurator may start before the monitored instances.
        if ($this->GetBuffer('FormLoaded')==='1') { $this->ReloadForm(); }
    }

    private function status(int $id,int $interval): string
    {
        try {
            $snapshot = json_decode((string)@HW_Snapshot($id),true);
            $stamp = (int)($snapshot['at'] ?? 0);
            if (!$stamp) { return 'Noch keine Abfrage'; }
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
        'HWMonitor.ps1'=>'f6b545ee263a8bea6abea55842869c27d403a1031200361c92719537fdab581e',
        'hwmonitor.sh'=>'0e02ea908d92ef1bf301027bcc9c21067dfb9d10fb7a27a92e6c97a219a68ba8'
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
        $this->SetBuffer('FormLoaded','1');
        $incomplete = false;
        $computers = [];
        $overview = [];
        $local = false;
        $existing = [];
        $ignored = preg_split('/[,;\s]+/',strtolower($this->ReadPropertyString('Ignore')),-1,PREG_SPLIT_NO_EMPTY);
        $port = $this->ReadPropertyInteger('DefaultPort');
        $row = static function(string $name,array $cfg,int $id,string $status,string $custom=""): array {
            $address = $cfg['IPAddress'] ?? '';
            if ($address !== '') { $address .= ':'.($cfg['Port'] ?? $cfg['SSHPort']); }
            $version='';
            if ($id && $cfg['Mode']==='libre' && function_exists('HW_LibreVersion')) {
                try { $version=@HW_LibreVersion($id) ?: 'Unbekannt'; } catch (Throwable $e) { $version='Unbekannt'; }
            }
            return ['display'=>$custom!=='' ? $custom : $name,'version'=>$version,'name'=>$name, 'kind'=>self::LABELS[$cfg['Mode']], 'address'=>$address ?: '—',
                'pairToken'=>'','pendingIP'=>'','state'=>$status,'instanceID'=>$id,'create'=>[
                    'moduleID'=>self::MODULE,'name'=>$name,'configuration'=>$cfg,'noDiscovery'=>true
                ]];
        };
        foreach (IPS_GetInstanceListByModuleID(self::MODULE) as $id) {
            // Read a consistent configuration once. During a reload the kernel can warn
            // and return false instead of throwing. Never infer Libre from that result.
            $name=@IPS_GetName($id) ?: '#'.$id;
            try {
                $config=json_decode((string)@IPS_GetConfiguration($id),true);
            } catch (Throwable $e) {
                $config=null;
            }
            $mode=$config['Mode'] ?? null;
            if (!is_string($mode) || !isset(self::LABELS[$mode])) {
                $incomplete=true;
                $computers[]=['name'=>$name,'display'=>$name,'kind'=>'—','address'=>'—','version'=>'',
                    'pairToken'=>'','pendingIP'=>'','state'=>'Bitte aktualisieren','instanceID'=>$id];
                continue;
            }
            $custom=trim((string)($config['DisplayName'] ?? ''));
            $cfg = ['Mode'=>$mode];
            if ($mode==='overview') {
                $overview[] = $row($name,$cfg,$id,'Eingerichtet',$custom);
                continue;
            }
            if ($mode==='local') {
                $local = true;
            } else {
                $address = (string)($config['IPAddress'] ?? '');
                $host = strtolower(trim($address));
                $field = $mode==='libre' ? 'Port' : 'SSHPort';
                $cfg += ['IPAddress'=>$address,$field=>(int)($config[$field] ?? ($mode==='libre'?8085:22))];
                if ($mode!=='libre') { $existing[$host.':'.$cfg[$field]]=true; }
                $mac = strtolower((string)($config['DeviceMAC'] ?? ''));
                if (in_array($host,$ignored,true) || ($mac!=='' && in_array($mac,$ignored,true))) { continue; }
            }
            $computers[] = $row($name,$cfg,$id,$this->status($id,(int)($config['UpdateInterval'] ?? 0)),$custom);
        }
        if (!$local && !$incomplete) {
            array_unshift($computers,$row('Symcon-Server',['Mode'=>'local'],0,'Lokal verfügbar'));
        }
        if (!$overview && !$incomplete) {
            $overview[] = $row('Alle Rechner',['Mode'=>'overview'],0,'Erstellen');
        }
        $setup=$incomplete ? [['type'=>'Label','caption'=>'Rechnerinstanz noch nicht verfügbar. Bitte nach dem Laden aktualisieren.']] : $this->setupStatus();
        $pairActions=[];
        $pending=$incomplete ? [] : (json_decode($this->GetBuffer('Pending'),true) ?: []);
        $canPair=$canDiscard=false;
        if (!$incomplete && $this->publicKey()!=='') {
            foreach (json_decode($this->GetBuffer('Offers'),true) ?: [] as $nonce=>$pc) {
                $ip=$pc['ip'];
                if (isset($existing[$ip.':22']) || in_array($ip,$ignored,true)) { continue; }
                if (($pending[$ip]['nonce'] ?? '')===$nonce && ($pending[$ip]['pub'] ?? null)===$this->publicKey()) { continue; }
                // Unpaired rows have no create configuration, including for bulk creation.
                $computers[]=['name'=>$pc['name'],'display'=>$pc['name'],'kind'=>self::LABELS[$pc['mode']],
                    'address'=>$ip.':22','state'=>'Gefunden','version'=>'','instanceID'=>0,
                    'pairToken'=>$nonce,'pendingIP'=>''];
                $existing[$ip.':22']=true;
                $canPair=true;
            }
        }
        foreach ($pending as $ip=>$pc) {
            if (($pc['pub'] ?? null)!==$this->publicKey() || isset($existing[$ip.':22']) || in_array($ip,$ignored,true)) { continue; }
            $cfg = ['Mode'=>$pc['mode'],'IPAddress'=>$ip,'SSHPort'=>22,'SSHUser'=>'hwmonitor',
                'SSHKey'=>$this->ReadPropertyString('KeyPath'),'SSHHostKey'=>$pc['key']];
            $entry=$row($pc['name'],$cfg,0,'Nach Bestätigung erstellen');
            $entry['pendingIP']=$ip;
            if (isset($pc['code'])) { $entry['state']='Prüfcode '.$pc['code']; }
            $computers[]=$entry;
            $canDiscard=true;
            $existing[$ip.':22'] = true;
        }
        $saved = [];
        foreach (json_decode($this->ReadPropertyString('Hosts'),true) ?: [] as $entry) {
            if (!empty($entry['host'])) { $saved[trim($entry['host'])]=$entry; }
        }
        foreach (($incomplete ? [] : $this->preparedHosts()) as $ip=>$mode) {
            if (isset($existing[$ip.':'.$port]) || in_array($ip,$ignored,true)) { continue; }
            $entry = $saved[$ip] ?? [];
            $cfg = ['Mode'=>$mode,'IPAddress'=>$ip,'SSHPort'=>$port,
                'SSHUser'=>trim($this->ReadPropertyString('Login')),
                'SSHKey'=>trim($entry['keyfile'] ?? '') ?: $this->ReadPropertyString('KeyPath'),
                'KnownHosts'=>$this->ReadPropertyString('HostFile')];
            $computers[] = $row(trim($entry['label'] ?? '') ?: $ip,$cfg,0,'Vorbereitet');
        }
        if ($canPair) {
            $pairActions[]=['type'=>'Button','caption'=>'Verbinden',
                'onClick'=>'echo HWC_PairDevice($id, (string)($Devices["pairToken"] ?? ""));'];
        }
        if ($canDiscard) {
            $pairActions[]=['type'=>'Label','caption'=>'Prüfcode am Ziel vergleichen und mit J bestätigen. Nach der Erfolgsmeldung den Rechner auswählen und erstellen.'];
            $pairActions[]=['type'=>'Button','caption'=>'Kopplungsversuch verwerfen',
                'onClick'=>'if ($Devices["pendingIP"] ?? "") { HWC_DiscardPair($id, $Devices["pendingIP"]); } else { echo "Zeile mit Prüfcode auswählen."; }'];
        }
        $columns = [
            ['name'=>'display','caption'=>'Rechner','width'=>'auto'],
            ['name'=>'kind','caption'=>'Quelle','width'=>'135px'],
            ['name'=>'address','caption'=>'Adresse','width'=>'170px'],
            ['name'=>'state','caption'=>'Status','width'=>'215px'],
            ['name'=>'pairToken','visible'=>false],['name'=>'pendingIP','visible'=>false]
        ];
        if (array_filter(array_column($computers,'version'))) {
            $columns[]=['name'=>'version','caption'=>'Libre-Version','width'=>'210px'];
        }
        return json_encode(['elements'=>[
            ['type'=>'ExpansionPanel','caption'=>'Skripte und Installation','expanded'=>false,'items'=>[
                ...$this->setupInstructions(),
                ['type'=>'Button','caption'=>'Anleitung und Quellcode auf GitHub','link'=>true,
                 'onClick'=>'echo "https://github.com/mb-stern/HW-Monitor/tree/development/docs/setup";'],
            ]],
            ...$setup
        ],'actions'=>[
            ['type'=>'Configurator','name'=>'Devices','caption'=>'Rechner','rowCount'=>max(3,min(10,count($computers))),'columns'=>$columns,'values'=>$computers],
            ...$pairActions,
            ['type'=>'ExpansionPanel','caption'=>'Gemeinsame HTML-Kachel','expanded'=>false,'items'=>[
                ['type'=>'Configurator','name'=>'Overview','rowCount'=>2,'columns'=>[$columns[0]],'values'=>$overview]
            ]]
        ]],JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
