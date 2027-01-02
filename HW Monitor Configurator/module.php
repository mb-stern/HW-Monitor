<?php

require_once __DIR__.'/Inventory.php';
require_once __DIR__.'/Discovery.php';



class HWMonitorConfigurator extends IPSModuleStrict
{
    use HWInventory, HWDiscovery;

    private const MODULE = '{67F415E2-C650-3C07-EEFD-CA67F8313B88}';
    private const LABELS = ['local'=>'Lokal', 'overview'=>'Übersicht', 'libre'=>'Libre', 'glances'=>'Glances'];

    private static function computerName(string $host,string $mode): string
    {
        $host=trim($host);
        if (strtoupper($host)===$host || strtolower($host)===$host) {
            $host=ucfirst(strtolower($host));
        }
        return $host.' · '.self::LABELS[$mode];
    }

    public function Create(): void
    {
        parent::Create();
        $this->registerInventory();
        $this->RegisterTimer('Discover',0,'IPS_RequestAction('.$this->InstanceID.', "Discover", 0);');
        $this->RegisterPropertyString('LibreHosts','');
        $this->RegisterPropertyString('GlancesHosts','');
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        // On library reload the configurator may start before the monitored instances.
        if ($this->GetBuffer('FormLoaded')==='1') { $this->ReloadForm(); }
    }

    public function SetupDownload(string $filename): string
    {
        if (!in_array($filename,['Glances-Windows.ps1','Glances-Linux.sh','Glances-Raspi.sh','Glances-macOS.sh'],true)) {
            return 'Unbekannte Datei';
        }
        $local=@file_get_contents(__DIR__.'/../docs/setup/'.$filename);
        if (!$local) { return 'Datei fehlt. Modul aktualisieren.'; }
        $local=str_replace("\r\n","\n",$local);
        $url='https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/'.$filename;
        $ctx=stream_context_create(['http'=>['timeout'=>5,'follow_location'=>0]]);
        $remote=@file_get_contents($url,false,$ctx,0,65536);
        // Keep downloads in sync with the installed build, even offline or after a branch change.
        return 'data:text/plain;base64,'.base64_encode($remote===$local ? $remote : $local);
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

    public function GetConfigurationForm(): string
    {
        return $this->buildForm(true);
    }

    private function buildForm(bool $search): string
    {
        $this->SetBuffer('FormLoaded','1');
        $incomplete = false;
        $computers = [];
        $overview = [];
        $local = false;
        $existing = [];
        $ignored = preg_split('/[,;\s]+/',strtolower($this->ReadPropertyString('Ignore')),-1,PREG_SPLIT_NO_EMPTY);

        $ignored[]='127.0.0.1';

        $row = static function(string $name,array $cfg,int $id,string $status,string $custom=""): array {
            $address = $cfg['IPAddress'] ?? '';
            if ($address !== '') { $address .= ':'.($cfg['GlancesPort'] ?? $cfg['Port']); }
            $version='';
            if ($id && $cfg['Mode']==='libre' && function_exists('HW_LibreVersion')) {
                try { $version=@HW_LibreVersion($id) ?: 'Unbekannt'; } catch (Throwable $e) { $version='Unbekannt'; }
            }
            return ['display'=>$custom!=='' ? $custom : $name,'version'=>$version,'name'=>$name, 'kind'=>self::LABELS[$cfg['Mode']], 'address'=>$address ?: '—',
                'state'=>$status,'instanceID'=>$id,'create'=>[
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
            if (in_array($mode,['windows','linux'],true)) { continue; } // Existing instances remain independent.
            if (!is_string($mode) || !isset(self::LABELS[$mode])) {
                $incomplete=true;
                $computers[]=['name'=>$name,'display'=>$name,'kind'=>'—','address'=>'—','version'=>'',
                    'state'=>'Bitte aktualisieren','instanceID'=>$id];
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
                $field=$mode==='glances' ? 'GlancesPort' : 'Port';
                $cfg += ['IPAddress'=>$address,$field=>(int)($config[$field] ?? ($mode==='glances' ? 61208 : 8085))];
                $existing[$mode][$host.':'.$cfg[$field]]=true;
                $mac = strtolower((string)($config['DeviceMAC'] ?? ''));
                if (in_array($host,$ignored,true) || ($mac!=='' && in_array($mac,$ignored,true))) { continue; }
            }
            $computers[] = $row($name,$cfg,$id,$this->status($id,(int)($config['UpdateInterval'] ?? 0)),$custom);
        }
        if (!$local && !$incomplete) {
            array_unshift($computers,$row(self::computerName(gethostname() ?: 'Symcon-Server','local'),['Mode'=>'local'],0,'Lokal verfügbar'));
        }
        if (!$overview && !$incomplete) {
            $overview[] = $row('Alle Rechner',['Mode'=>'overview'],0,'Erstellen');
        }
        $message='';
        if ($incomplete) {
            $message='Rechnerinstanz noch nicht verfügbar. Bitte nach dem Laden aktualisieren.';
        } else {
            if ($search) { $this->startSearch($ignored); }
            $servers=json_decode($this->GetBuffer('Servers'),true) ?: [];
            foreach (['libre'=>'Port','glances'=>'GlancesPort'] as $mode=>$field) {
                $notice='';
                $matches=$servers[$mode] ?? [];
                foreach ($this->findServers(self::LABELS[$mode],$existing[$mode] ?? [],$ignored,$notice) as $server) {
                    $matches[$server['host'].':'.$server['port']]=$server;
                }
                foreach ($matches as $key=>$server) {
                    if (isset($existing[$mode][$key]) || in_array($server['host'],$ignored,true)) { continue; }
                    $cfg=['Mode'=>$mode,'IPAddress'=>$server['host'],$field=>$server['port']];
                    $entry=$row($server['name'],$cfg,0,'Gefunden · Erstellen');
                    $entry['version']=$server['version'];
                    $computers[]=$entry;
                }
                if ($notice!=='') { $message=trim($message.' '.$notice); }
            }
        }
        $columns = [
            ['name'=>'display','caption'=>'Rechner','width'=>'auto'],
            ['name'=>'kind','caption'=>'Quelle','width'=>'135px'],
            ['name'=>'address','caption'=>'Adresse','width'=>'170px'],
            ['name'=>'state','caption'=>'Status','width'=>'215px'],
        ];
        // Keep the table schema stable when Libre appears during background discovery.
        foreach ($computers as $index=>$computer) {
            $version=$computer['version'] ?? '';
            if ($version!=='' && $version!=='Unbekannt') {
                $computers[$index]['kind'].=' '.$version;
            }
            unset($computers[$index]['version']);
        }
        return json_encode(['elements'=>[
            ['type'=>'ExpansionPanel','caption'=>'Installation und Downloads','expanded'=>false,'items'=>[
                ['type'=>'Button','caption'=>'Libre Hardware Monitor · Releases','link'=>true,'onClick'=>'echo "https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases";'],
                ['type'=>'Label','caption'=>'Glances · Auf dem Ziel starten, Symcon-IP eingeben. Dauert einige Minuten.'],
                ['type'=>'Button','caption'=>'Windows · PowerShell','download'=>'Glances-Windows.ps1','onClick'=>'echo HWC_SetupDownload($id, "Glances-Windows.ps1");'],
                ['type'=>'Label','caption'=>'Ggf. nach Prüfung unter Eigenschaften zulassen. PowerShell ISE als Admin → F5.'],
                ['type'=>'Button','caption'=>'Linux · Debian / Ubuntu','download'=>'Glances-Linux.sh','onClick'=>'echo HWC_SetupDownload($id, "Glances-Linux.sh");'],
                ['type'=>'Button','caption'=>'Raspberry Pi OS','download'=>'Glances-Raspi.sh','onClick'=>'echo HWC_SetupDownload($id, "Glances-Raspi.sh");'],
                ['type'=>'Label','caption'=>'Im Downloadordner: sudo bash Glances-Linux.sh oder sudo bash Glances-Raspi.sh'],
                ['type'=>'Button','caption'=>'macOS','download'=>'Glances-macOS.sh','onClick'=>'echo HWC_SetupDownload($id, "Glances-macOS.sh");'],
                ['type'=>'Label','caption'=>'Im Terminal: bash Glances-macOS.sh · Start bei Anmeldung.']
            ]],
            ...($message!=='' ? [['type'=>'Label','caption'=>$message]] : [])
        ],'actions'=>[
            ['type'=>'Configurator','name'=>'Devices','caption'=>'Rechner','rowCount'=>max(3,min(10,count($computers))),'columns'=>$columns,'values'=>$computers],
            ['type'=>'ExpansionPanel','caption'=>'Gemeinsame HTML-Kachel','expanded'=>false,'items'=>[
                ['type'=>'Configurator','name'=>'Overview','rowCount'=>2,'columns'=>[$columns[0]],'values'=>$overview]
            ]]
        ]],JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
