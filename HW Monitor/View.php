<?php

trait HWView
{
    private const MODES = [
        'libre' => 'Libre Hardware Monitor',
        'local' => 'Dieser Symcon-Server',
        'windows' => 'Windows über SSH',
        'linux' => 'Linux über SSH',
        'overview' => 'Gesamtübersicht'
    ];

    private function initView(): void
    {
        $this->RegisterPropertyString('DisplayName','');
        $this->RegisterPropertyBoolean('IncludeOverview', true);
        $this->RegisterPropertyString('DeviceMAC', '');
        $this->RegisterPropertyString('Mode', 'libre');
        $this->RegisterPropertyString('SSHUser', 'hwmonitor');
        $this->RegisterPropertyInteger('SSHPort', 22);
        $this->RegisterPropertyString('SSHKey', '');
        $this->RegisterPropertyString('SSHHostKey', '');
        $this->RegisterPropertyString('KnownHosts', '');
        $this->RegisterPropertyInteger('ChartMinutes',60);
        $this->RegisterPropertyString('SSHCharts','[]');
        $this->configureTile();
    }

    public function GetVisualizationTile(): string
    {
        $body = $this->GetBuffer('TileContent');
        if ($body === '') { $body = '<p>Warte auf die erste Messung …</p>'; }
        return str_replace('<!--HOSTS-->', $body, file_get_contents(__DIR__.'/module.html'));
    }

    private function showTile(array $hosts): void
    {
        $html = $this->renderHosts($hosts);
        $this->SetBuffer('TileContent', $html);
        $this->UpdateVisualizationValue($html);
        // Keep existing linked HTMLBoxes from older builds working, without creating new ones.
        if (@IPS_GetObjectIDByIdent('Dashboard', $this->InstanceID) > 0) {
            $template=file_get_contents(__DIR__.'/module.html');
            preg_match('~<style>.*?</style>~s',$template,$css);
            $this->SetValue('Dashboard',($css[0] ?? '').'<div id="hosts">'.$html.'</div>');
        }
    }

    public function Snapshot(): string
    {
        return $this->GetBuffer('Snapshot');
    }

    private function publish(array $metrics, string $error = ''): bool
    {
        $now=time();
        $snap = ['at'=>$now, 'error'=>$error, 'metrics'=>$this->attachTrends($metrics,$now)];
        $this->SetBuffer('Snapshot', json_encode($snap, JSON_INVALID_UTF8_SUBSTITUTE));
        $this->showTile([$this->InstanceID => $snap]);
        return $error === '';
    }

    private function updateSystem(string $mode): bool
    {
        if ($mode === 'overview') {
            $hosts = [];
            foreach (IPS_GetInstanceListByModuleID('{67F415E2-C650-3C07-EEFD-CA67F8313B88}') as $id) {
                if ($id === $this->InstanceID || IPS_GetProperty($id, 'Mode') === 'overview' || IPS_GetProperty($id, 'IncludeOverview') === false) {
                    continue;
                }
                try {
                    $hosts[$id] = json_decode(HW_Snapshot($id), true) ?: [];
                } catch (Throwable $e) {
                    $hosts[$id] = [];
                }
            }
            $this->showTile($hosts);
            return true;
        }
        if ($mode==='local') { return $this->updateLocal(); }
        if (!in_array($mode, ['windows','linux'], true)) {
            return $this->publish([], 'Betriebsart prüfen');
        }
        foreach ($this->sshRows() as $sensor) {
            $id=$sensor['ident'];
            $name=$this->sensorName($sensor,$sensor['label']);
            if ($id==='Uptime') {
                $this->RegisterVariableInteger($id,$name.' (s)','',0);
            } else {
                $this->RegisterVariableFloat($id,$name,'HW.Percent',0);
            }
        }
        $this->RegisterVariableBoolean('Available', 'Messung erfolgreich', '', 0);
        try {
            $values = $this->readProbe($mode);
        } catch (Throwable $e) {
            $this->SetValue('Available', false);
            return $this->publish([], $e instanceof RuntimeException ? $e->getMessage() : 'Abfrage fehlgeschlagen');
        }
        foreach ($values as $id=>$value) {
            $this->SetValue($id, $value);
        }
        $this->SetValue('Available', true);
        return $this->publish($this->sshMetrics($values));
    }

    private function renderHosts(array $hosts): string
    {
        $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $cards='';
        $ok=0;
        foreach ($hosts as $id=>$snap) {
            $mode=IPS_GetProperty($id,'Mode');
            $interval=IPS_GetProperty($id,'UpdateInterval');
            $stamp=$snap['at'] ?? 0;
            $status=$snap['error'] ?? 'Noch keine Messung';
            if ($stamp && $interval>0 && time()-$stamp>max(45,3*$interval)) { $status='Messung veraltet'; }
            $good=$status==='';
            $ok+=(int)$good;
            $custom=trim($id===$this->InstanceID ? $this->ReadPropertyString('DisplayName') : (string)IPS_GetProperty($id,'DisplayName'));
            $title=$esc($custom!=='' ? $custom : IPS_GetName($id));
            $source=$esc(self::MODES[$mode] ?? $mode);
            $when=$stamp ? date('H:i:s',$stamp) : '—';
            $info=$esc($good ? ($interval ? 'Aktuell' : 'Manuell') : $status);
            $state=$good ? 'status' : 'status warning';
            $cards.='<section><header><div class="identity"><svg class="chip" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">'
                .'<rect x="2" y="3" width="20" height="15" rx="3"/><path d="M8 21h8M12 18v3M5 11h3l2-4 3 7 2-4h4"/></svg>'
                .'<div><div class="name">'.$title.'</div><span class="source">'.$source.'</span></div></div>'
                .'<div class="state"><span class="'.$state.'">'.$info.'</span><time>'.$when.'</time></div></header><div class="readings">';
            foreach ($snap['metrics'] ?? [] as $metric) { $cards.=$this->sensorHTML($metric); }
            if ($good && empty($snap['metrics'])) { $cards.='<span class="wait">Keine Werte für die Kachel ausgewählt.</span>'; }
            $cards.='</div></section>';
        }
        $count=count($hosts);
        $multi=$this->ReadPropertyString('Mode')==='overview';
        $summary=$multi ? '<div class="summary">Alle Rechner<span>'.$ok.' / '.$count.' OK</span></div>' : '';
        return $summary.'<div class="machines '.($multi?'multiple':'single').'">'.($cards ?: 'Zuerst eine Rechnerinstanz anlegen.').'</div>';
    }
}
