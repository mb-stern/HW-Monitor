<?php

trait HWEnrollment
{
    private function lanAddress(string $ip): bool
    {
        return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
            && preg_match('/^(?:10|192\.168|172\.(?:1[6-9]|2[0-9]|3[01]))\./',$ip);
    }

    private function publicKey(): string
    {
        $path = str_replace('\\','/',trim($this->ReadPropertyString('KeyPath')));
        if (!preg_match('~^(?:[a-zA-Z]:/|/(?!/))[a-zA-Z0-9_./-]+$~D',$path)
            || !is_file($path) || !is_file($path.'.pub')) { return ''; }
        $line = trim((string)@file_get_contents($path.'.pub',false,null,0,1024));
        return preg_match('~^(ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][a-zA-Z0-9+/]{42})(?:[ \t].*)?$~D',$line,$m) ? $m[1] : '';
    }

    // Legacy unicast mDNS query. Only accept the fixed DNS-SD record layout of our setup scripts.
    private const QUESTION = "\x0a_hwmonitor\x04_udp\x05local\0\0\x0c\0\x01";
    private function readOffer(string $packet,string $id,string $peer): ?array
    {
        if (!str_ends_with($peer,':5353')) { return null; }
        $ip = explode(':',$peer)[0];
        $prefix = $id.pack('n*',0x8400,1,1,0,2).self::QUESTION;
        if (!$this->lanAddress($ip) || !str_starts_with($packet,$prefix)) { return null; }
        $txt = substr($packet,strrpos($packet,"\0")+2);
        if (!preg_match('~^.HWM1\|(windows|linux)\|([a-zA-Z0-9_][a-zA-Z0-9_.-]{0,62})\|([a-f0-9]{32})\|(AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][a-zA-Z0-9+/]{42})$~sD',$txt,$m)) {
            return null;
        }
        $instance = "\x20".$m[3]."\xc0\x0c";
        $owner = pack('n',0xc000+strlen($prefix)+12);
        $target = "\x20".$m[3]."\x05local\0";
        $srv = pack('n*',0,0,49737).$target;
        $record = static fn($label,$type,$value) => $label.pack('nnNn',$type,1,5,strlen($value)).$value;
        $expected = $prefix.$record("\xc0\x0c",12,$instance).$record($owner,33,$srv).$record($owner,16,$txt);
        if ($expected!==$packet || ord($txt)!==strlen($txt)-1) { return null; }
        return ['ip'=>$ip,'mode'=>$m[1],'name'=>$m[2],'nonce'=>$m[3],'key'=>'ssh-ed25519 '.$m[4]];
    }

    public function Discover(): void
    {
        $this->SetBuffer('Offers','[]');
        $sock = @stream_socket_client('udp://224.0.0.251:5353',$errno,$error,1);
        if (!$sock) { echo 'mDNS nicht verfügbar. Netzwerk prüfen.'; return; }
        $id = random_bytes(2);
        $query = $id.pack('n*',0,1,0,0,0).self::QUESTION;
        $offers = [];
        try {
            // A connected UDP socket filters out answers from individual hosts.
            $local = explode(':',stream_socket_get_name($sock,false))[0];
        } finally { fclose($sock); }
        if (!$this->lanAddress($local)) { echo 'Keine private IPv4 für mDNS.'; return; }
        $sock = @stream_socket_server('udp://'.$local.':0',$errno,$error,STREAM_SERVER_BIND);
        if (!$sock) { echo 'UDP nicht verfügbar.'; return; }
        try {
            stream_set_blocking($sock,false);
            if (@stream_socket_sendto($sock,$query,0,'224.0.0.251:5353')!==strlen($query)) {
                echo 'mDNS-Anfrage fehlgeschlagen.'; return;
            }
            $end=microtime(true)+1.2;
            while (microtime(true)<$end && count($offers)<32) {
                $packet=@stream_socket_recvfrom($sock,512,0,$peer);
                if ($packet===false || $packet==='') { usleep(15000); continue; }
                $pc=$this->readOffer($packet,$id,(string)$peer);
                if ($pc && $pc['ip']!==$local) { $offers[$pc['nonce']]=$pc+['server'=>$local]; }
            }
        } finally { fclose($sock); }
        $this->SetBuffer('Offers',json_encode($offers));
        $this->ReloadForm();
        if (!$offers) { echo 'Kein offenes Setup gefunden. Skript starten, gleiches LAN und Firewall prüfen.'; }
    }

    public function PairDevice(string $nonce): string
    {
        $offers=json_decode($this->GetBuffer('Offers'),true) ?: [];
        $pc=$offers[$nonce] ?? null;
        $pub=$this->publicKey();
        if (!$pc || !$pub) { return 'Server-Schlüssel prüfen und erneut suchen.'; }
        $ip=$pc['ip'];
        $msg='HWM1|'.$nonce.'|'.$pc['server'].'|'.$pub;
        $sock=@stream_socket_client('udp://'.$ip.':49737',$errno,$error,1);
        if (!$sock) { return 'Verbindung fehlgeschlagen.'; }
        try {
            if (explode(':',stream_socket_get_name($sock,false))[0]!==$pc['server']
                || @fwrite($sock,$msg)!==strlen($msg)) { return 'Verbindung fehlgeschlagen. Erneut suchen.'; }
        } finally { fclose($sock); }
        $code=strtoupper(substr(hash('sha256',$msg.'|'.$pc['key']),0,12));
        $pending=json_decode($this->GetBuffer('Pending'),true) ?: [];
        $pending[$ip]=$pc+['code'=>$code,'pub'=>$pub];
        $this->SetBuffer('Pending',json_encode(array_slice($pending,-32,null,true)));
        return 'Prüfcode '.$code.' für '.$pc['name'].' ('.$ip.'). Nur bei Übereinstimmung am Ziel J bestätigen. Nach Erfolg hier aktualisieren und erstellen.';
    }

    public function DiscardPair(string $ip): void
    {
        $pending=json_decode($this->GetBuffer('Pending'),true) ?: [];
        unset($pending[$ip]);
        $this->SetBuffer('Pending',json_encode($pending));
        $this->ReloadForm();
    }

    private function setupButtons(array $ignored,array $existing): array
    {
        $items=[
            ['type'=>'Label','caption'=>'Windows meldet „nicht digital signiert“? Erst Quelle und Datei prüfen. Dann im Download-Ordner Rechtsklick auf HWMonitor.ps1 → Eigenschaften → Allgemein.'],
            ['type'=>'Label','caption'=>'Unter Sicherheit „Zulassen“ anhaken → Übernehmen → OK. Die PowerShell-Richtlinie bleibt unverändert.'],
            ['type'=>'Label','caption'=>'Windows PowerShell ISE als Administrator öffnen, Skript laden und F5 drücken. Linux: sudo bash hwmonitor.sh.'],
            ['type'=>'Label','caption'=>'Die erste Installation von OpenSSH unter Windows kann mehrere Minuten dauern, auch ohne sichtbaren Fortschritt. Das Fenster offen lassen und das Skript nicht erneut starten.']
        ];
        foreach (['HWMonitor.ps1'=>'Windows','hwmonitor.sh'=>'Linux'] as $file=>$label) {
            $items[]=['type'=>'Button','caption'=>$label.' herunterladen','download'=>$file,
                'onClick'=>'echo HWC_SetupDownload($id, "'.$file.'");'];
        }
        if (!$this->publicKey()) {
            $items[]=['type'=>'Label','caption'=>'Zum Koppeln einmalig das SSH-Schlüsselpaar am Symcon-Server vorbereiten. Siehe Anleitung.'];
            return $items;
        }
        $items[]=['type'=>'Label','caption'=>'Skript am Ziel starten und offen lassen. Nach dem Verbinden Prüfcode am Ziel vergleichen und bestätigen. Erst nach Erfolg aktualisieren und erstellen.'];
        $items[]=['type'=>'Button','caption'=>'Rechner suchen (mDNS)','onClick'=>'HWC_Discover($id);'];
        $pending=json_decode($this->GetBuffer('Pending'),true) ?: [];
        foreach ($pending as $ip=>$entry) {
            if (!isset($entry['code']) || in_array($ip,$ignored,true) || isset($existing[$ip.':22'])) { continue; }
            $items[]=['type'=>'Label','caption'=>$entry['name'].' · '.$ip.' · Prüfcode '.$entry['code']];
            $items[]=['type'=>'Button','caption'=>'Kopplungsversuch verwerfen · '.$ip,
                'onClick'=>'HWC_DiscardPair($id, "'.$ip.'");'];
        }
        foreach (json_decode($this->GetBuffer('Offers'),true) ?: [] as $nonce=>$pc) {
            if (($pending[$pc['ip']]['nonce'] ?? '')===$nonce) { continue; }
            if (in_array($pc['ip'],$ignored,true) || isset($existing[$pc['ip'].':22'])) { continue; }
            $items[]=['type'=>'Button','caption'=>'Verbinden · '.$pc['name'].' · '.self::LABELS[$pc['mode']].' · '.$pc['ip'],
                'onClick'=>'echo HWC_PairDevice($id, "'.$nonce.'");'];
        }
        return $items;
    }
}
