<?php

class HWMonitorConfigurator extends IPSModuleStrict
{
    private const MODULE = '{67F415E2-C650-3C07-EEFD-CA67F8313B88}';
    private const LABELS = ['local'=>'Lokal', 'overview'=>'Übersicht', 'windows'=>'Windows SSH', 'linux'=>'Linux SSH', 'libre'=>'Libre'];

    public function Create(): void
    {
        parent::Create();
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

    private function identity(string $mode, string $host, int $port): string
    {
        return in_array($mode, ['local','overview'], true) ? $mode : strtolower(trim($host)).':'.$port;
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
        $seen = [];
        foreach (IPS_GetInstanceListByModuleID(self::MODULE) as $id) {
            $mode = IPS_GetProperty($id, 'Mode');
            $host = IPS_GetProperty($id, 'IPAddress');
            $port = IPS_GetProperty($id, $mode === 'libre' ? 'Port' : 'SSHPort');
            $key = $this->identity($mode, $host, $port);
            if ($mode !== 'libre') {
                $seen[$key] = true;
            }
            $rows[] = ['name'=>IPS_GetName($id), 'address'=>in_array($mode,['local','overview'],true) ? '—' : $key,
                'kind'=>self::LABELS[$mode] ?? $mode, 'instanceID'=>$id];
        }
        $add = function (string $name, string $key, array $config) use (&$rows, &$seen): void {
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $rows[] = ['name'=>$name, 'address'=>isset($config['IPAddress']) ? $key : '—',
                'kind'=>self::LABELS[$config['Mode']], 'instanceID'=>0,
                'create'=>['moduleID'=>self::MODULE,'name'=>$name,'configuration'=>$config,'noDiscovery'=>true]];
        };
        $add('Symcon-Server', 'local', ['Mode'=>'local']);
        $add('Alle Rechner', 'overview', ['Mode'=>'overview']);
        $port = $this->ReadPropertyInteger('DefaultPort');
        $errors = [];
        foreach (json_decode($this->ReadPropertyString('Hosts'), true) ?: [] as $i=>$entry) {
            $host = trim($entry['host'] ?? '');
            $mode = $entry['os'] ?? '';
            if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD', $host) || !in_array($mode, ['windows','linux'], true)) {
                $errors[] = 'Zeile '.($i+1).' – Host und System prüfen.';
                continue;
            }
            $add(trim($entry['label'] ?? '') ?: $host, $this->identity($mode,$host,$port), [
                'Mode'=>$mode, 'IPAddress'=>$host, 'SSHPort'=>$port, 'SSHUser'=>trim($this->ReadPropertyString('Login')),
                'SSHKey'=>trim($entry['keyfile'] ?? '') ?: $this->ReadPropertyString('KeyPath'),
                'KnownHosts'=>$this->ReadPropertyString('HostFile')
            ]);
        }
        return json_encode(['elements'=>[
            ['type'=>'ExpansionPanel','caption'=>'Einrichtung und Installationsskripte','items'=>[
                ['type'=>'Label','caption'=>'1. Auf dem Symcon-Server im Ordner setup das Skript mit der Rolle Server ausführen.'],
                ['type'=>'Label','caption'=>'Windows als Administrator: .\\HWMonitor.ps1 -Rolle Server'],
                ['type'=>'Label','caption'=>'Linux: sudo bash hwmonitor.sh Server'],
                ['type'=>'Label','caption'=>'2. Auf jedem Ziel dasselbe Skript für dessen Betriebssystem mit Ziel starten. Server-IP und öffentlichen Schlüssel einfügen.'],
                ['type'=>'Label','caption'=>'3. Auf dem Server Verbinden starten. Ziel-IP und öffentlichen Hostschlüssel direkt vom Ziel einfügen.'],
                ['type'=>'Label','caption'=>'4. Ziel-IP unten eintragen und System wählen. Für lokal und Gesamtübersicht sind keine SSH-Daten nötig.'],
                ['type'=>'Label','caption'=>'Bestehende Libre-Instanzen erscheinen automatisch unten. Keine Neuinstallation erforderlich.'],
                ['type'=>'Label','caption'=>'https://github.com/mb-stern/HW-Monitor/tree/development/setup']
            ]],
            ['type'=>'Label','caption'=>'Vorgaben für neue SSH-Instanzen. Bestehende Instanzen bleiben unverändert.'],
            $text + ['name'=>'KeyPath','caption'=>'Privater Schlüssel'],
            $text + ['name'=>'HostFile','caption'=>'known_hosts'],
            $text + ['name'=>'Login','caption'=>'Benutzer'],
            ['type'=>'NumberSpinner','name'=>'DefaultPort','caption'=>'SSH-Port','minimum'=>1,'maximum'=>65535],
            ['type'=>'List','name'=>'Hosts','caption'=>'SSH-Rechner','columns'=>$columns,'rowCount'=>5,'add'=>true,'delete'=>true],
            ['type'=>'Label','caption'=>implode(' ', $errors).' Einträge übernehmen, dann unten auswählen und erstellen. Pro Host und Port ein Vorschlag.']
        ],'actions'=>[
            ['type'=>'Configurator','name'=>'Devices','caption'=>'Rechner und Gesamtübersicht','rowCount'=>9,
             'columns'=>[['name'=>'name','caption'=>'Name','width'=>'auto'],['name'=>'kind','caption'=>'Typ','width'=>'155px'],
                         ['name'=>'address','caption'=>'Adresse','width'=>'220px']], 'values'=>$rows]
        ]], JSON_THROW_ON_ERROR);
    }
}
