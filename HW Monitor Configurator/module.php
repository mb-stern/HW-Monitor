<?php

require_once __DIR__.'/Inventory.php';



class HWMonitorConfigurator extends IPSModuleStrict
{
    use HWInventory;

    private const MODULE = '{67F415E2-C650-3C07-EEFD-CA67F8313B88}';
    private const LABELS = ['local'=>'Lokal', 'overview'=>'Übersicht', 'libre'=>'Libre'];

    public function Create(): void
    {
        parent::Create();
        $this->registerInventory();
        $this->RegisterPropertyString('LibreHosts','');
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

    public function GetConfigurationForm(): string
    {
        $this->SetBuffer('FormLoaded','1');
        $incomplete = false;
        $computers = [];
        $overview = [];
        $local = false;
        $existing = [];
        $ignored = preg_split('/[,;\s]+/',strtolower($this->ReadPropertyString('Ignore')),-1,PREG_SPLIT_NO_EMPTY);

        $row = static function(string $name,array $cfg,int $id,string $status,string $custom=""): array {
            $address = $cfg['IPAddress'] ?? '';
            if ($address !== '') { $address .= ':'.$cfg['Port']; }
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
                $cfg += ['IPAddress'=>$address,'Port'=>(int)($config['Port'] ?? 8085)];
                $existing[$host.':'.$cfg['Port']]=true;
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
        $message='';
        if ($incomplete) {
            $message='Rechnerinstanz noch nicht verfügbar. Bitte nach dem Laden aktualisieren.';
        } else {
            foreach ($this->findLibre($existing,$ignored,$message) as $server) {
                $cfg=['Mode'=>'libre','IPAddress'=>$server['host'],'Port'=>$server['port']];
                $entry=$row($server['name'],$cfg,0,'Gefunden · Erstellen');
                $entry['version']=$server['version'];
                $computers[]=$entry;
            }
        }
        $columns = [
            ['name'=>'display','caption'=>'Rechner','width'=>'auto'],
            ['name'=>'kind','caption'=>'Quelle','width'=>'135px'],
            ['name'=>'address','caption'=>'Adresse','width'=>'170px'],
            ['name'=>'state','caption'=>'Status','width'=>'215px'],
        ];
        if (array_filter(array_column($computers,'version'))) {
            $columns[]=['name'=>'version','caption'=>'Libre-Version','width'=>'210px'];
        }
        return json_encode(['elements'=>[
            ['type'=>'ExpansionPanel','caption'=>'Libre Hardware Monitor','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>'Auf dem Ziel unter Options → Remote Web Server den Webserver starten. Dann hier die IP eintragen und übernehmen.'],
                ['type'=>'ValidationTextBox','name'=>'LibreHosts','caption'=>'Weitere Rechner (IP oder IP:Port, mit Komma trennen)','width'=>'100%'],
                ['type'=>'Label','caption'=>'Der Symcon-Server wird automatisch auf Port 8085 geprüft.']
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
