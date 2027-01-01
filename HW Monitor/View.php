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
        $this->RegisterPropertyBoolean('IncludeOverview', true);
        $this->RegisterPropertyString('DeviceMAC', '');
        $this->RegisterPropertyString('Mode', 'libre');
        $this->RegisterPropertyString('SSHUser', 'hwmonitor');
        $this->RegisterPropertyInteger('SSHPort', 22);
        $this->RegisterPropertyString('SSHKey', '');
        $this->RegisterPropertyString('KnownHosts', '');
        $this->RegisterVariableString('Dashboard', 'Hardware Monitor', '~HTMLBox', 0);
    }

    private function modeFields(): array
    {
        $options = [];
        foreach (self::MODES as $value => $caption) {
            $options[] = compact('value', 'caption');
        }
        return [
            ['type'=>'CheckBox','name'=>'IncludeOverview','caption'=>'In Gesamtübersicht anzeigen (nur Rechner)'],
            ['type'=>'ValidationTextBox','name'=>'DeviceMAC','caption'=>'MAC für Wiedererkennung (optional)'],
            ['type'=>'Select','name'=>'Mode','caption'=>'Betriebsart','options'=>$options],
            ['type'=>'Label','caption'=>'Für SSH den Host unten bei IP-Adresse eintragen. Lokal und Übersicht benötigen keine Verbindungsdaten.'],
            ['type'=>'ExpansionPanel','caption'=>'SSH-Zugang','items'=>[
                ['type'=>'ValidationTextBox','name'=>'SSHUser','caption'=>'Benutzer'],
                ['type'=>'NumberSpinner','name'=>'SSHPort','caption'=>'SSH-Port','minimum'=>1,'maximum'=>65535],
                ['type'=>'ValidationTextBox','name'=>'SSHKey','caption'=>'Privater Schlüssel (Dateipfad)'],
                ['type'=>'ValidationTextBox','name'=>'KnownHosts','caption'=>'known_hosts (Dateipfad)']
            ]]
        ];
    }

    public function Snapshot(): string
    {
        return $this->GetBuffer('Snapshot');
    }

    private function publish(array $metrics, string $error = ''): bool
    {
        $snap = ['at'=>time(), 'error'=>$error, 'metrics'=>$metrics];
        $this->SetBuffer('Snapshot', json_encode($snap, JSON_INVALID_UTF8_SUBSTITUTE));
        $this->SetValue('Dashboard', $this->renderHosts([$this->InstanceID => $snap]));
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
            $this->SetValue('Dashboard', $this->renderHosts($hosts));
            return true;
        }
        if ($mode==='local') { return $this->updateLocal(); }
        if (!in_array($mode, ['windows','linux'], true)) {
            return $this->publish([], 'Betriebsart prüfen');
        }
        foreach (['CPU'=>'CPU', 'RAM'=>'Arbeitsspeicher', 'Disk'=>'Systemlaufwerk'] as $id=>$name) {
            $this->RegisterVariableFloat($id, $name, 'HW.Percent', 0);
        }
        $this->RegisterVariableInteger('Uptime', 'Betriebszeit (s)', '', 0);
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
        $up = $values['Uptime'];
        return $this->publish([
            ['CPU', $values['CPU']], ['RAM', $values['RAM']], ['Systemlaufwerk', $values['Disk']],
            ['Betriebszeit', sprintf('%d T %02d h %02d min', intdiv($up,86400), intdiv($up,3600)%24, intdiv($up,60)%60)]
        ]);
    }

    private function renderHosts(array $hosts): string
    {
        $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $cards = '';
        $ok = 0;
        foreach ($hosts as $id=>$snap) {
            $mode = IPS_GetProperty($id, 'Mode');
            $interval = IPS_GetProperty($id, 'UpdateInterval');
            $stamp = $snap['at'] ?? 0;
            $status = $snap['error'] ?? 'Noch keine Messung';
            if ($stamp && $interval > 0 && time()-$stamp > max(45, 3*$interval)) {
                $status = 'Messung veraltet';
            }
            $good = $status === '';
            $ok += (int)$good;
            $tone = $good ? '#6ce6be' : '#ffb690';
            $title = $esc(IPS_GetName($id));
            $source = $esc(self::MODES[$mode] ?? $mode);
            $when = $stamp ? date('d.m. H:i:s', $stamp) : '—';
            $info = $esc($good ? ($interval ? 'OK' : 'Manuell') : $status);
            $cards .= "<section style='padding:16px;background:#172538;border:1px solid #30435b;border-radius:16px;overflow-wrap:anywhere'>
                <div style='color:$tone;font-size:12px'>● $info</div>
                <div style='font-size:19px;margin:6px 0'><b>$title</b></div>
                <div style='color:#aac0d5;font-size:12px'>$source · $when</div>";
            foreach ($snap['metrics'] ?? [] as $i=>$metric) {
                [$label, $value] = $metric;
                $percent = is_float($value) || is_int($value);
                $v = $percent ? number_format($value, 1, ',', '').' %' : $esc($value);
                $cards .= "<div style='display:flex;justify-content:space-between;gap:10px;margin-top:15px;color:#c2d4e5'><span>".$esc($label)."</span><b style='color:white'>$v</b></div>";
                if ($percent) {
                    $w = min(100, max(0, $value));
                    $color = $w >= 90 ? '#ffb690' : ['#66e8c9','#8eb6ff','#bfabff'][$i%3];
                    $cards .= "<div style='height:6px;border-radius:4px;background:#304057;margin-top:7px'><div style='border-radius:4px;height:100%;width:$w%;background:$color'></div></div>";
                }
                if (!empty($metric[2])) {
                    $cards .= '<small style="color:#aac0d5">'.$esc($metric[2]).'</small>';
                }
            }
            $cards .= '</section>';
        }
        $count = count($hosts);
        $cards = $cards ?: 'Zuerst eine Rechnerinstanz anlegen.';
        return "<div style='padding:16px;border-radius:20px;background:linear-gradient(130deg,#113442,#0d1626 65%);font:14px system-ui,sans-serif;color:#f1f7ff'>
            <div style='display:flex;align-items:center;justify-content:space-between;gap:8px;margin:2px 0 16px'>
            <b style='font-size:18px'>Hardware Monitor</b><span style='color:#88ead4'>$ok / $count OK</span></div>
            <div style='display:grid;grid-template-columns:repeat(auto-fit,minmax(min(245px,100%),1fr));gap:12px'>$cards</div></div>";
    }
}
