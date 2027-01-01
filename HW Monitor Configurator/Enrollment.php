<?php

trait HWEnrollment
{
    private function lanAddress(string $ip): bool
    {
        return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
            && preg_match('/^(?:10|192\.168|172\.(?:1[6-9]|2[0-9]|3[01]))\./',$ip);
    }

    private function serverIPs(): array
    {
        $ips = [];
        if (function_exists('Sys_GetNetworkInfo')) {
            foreach (Sys_GetNetworkInfo() as $adapter) {
                $ip = $adapter['IP'] ?? '';
                if (is_string($ip) && $this->lanAddress($ip)) { $ips[] = $ip; }
            }
        }
        return array_unique($ips);
    }

    private function publicKey(): string
    {
        $path = str_replace('\\','/',trim($this->ReadPropertyString('KeyPath')));
        if (!preg_match('~^(?:[a-zA-Z]:/|/(?!/))[a-zA-Z0-9_./-]+$~D',$path)
            || !is_file($path) || !is_file($path.'.pub')) { return ''; }
        $line = trim((string)@file_get_contents($path.'.pub',false,null,0,1024));
        return preg_match('~^(ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][a-zA-Z0-9+/]{42})(?:[ \t].*)?$~D',$line,$m) ? $m[1] : '';
    }

    private function windowsButtons(): array
    {
        if ($this->publicKey()==='' || !$this->serverIPs()) {
            return [['type'=>'Label','caption'=>'Windows-Schnellstart benötigt eine private Server-IPv4 und einen lesbaren SSH-Schlüssel mit .pub-Datei. Siehe Anleitung – Schritt 1.']];
        }
        $items = [['type'=>'Label','caption'=>'Persönliche Datei auf dem neuen Windows-PC als Administrator in PowerShell ISE mit F5 starten. Danach hier aktualisieren und den PC erstellen. Nur der letzte Download gilt, einmalig für 15 Minuten.']];
        foreach ($this->serverIPs() as $ip) {
            $items[] = ['type'=>'Button','caption'=>'Windows-PC hinzufügen · '.$ip,'download'=>'HWMonitor-PC.ps1',
                'onClick'=>'echo HWC_WindowsSetup($id, "'.$ip.'");'];
        }
        return $items;
    }

    public function WindowsSetup(string $ip): string
    {
        $key = $this->publicKey();
        if (!$this->GetBuffer('HookReady') || $key==='' || !in_array($ip,$this->serverIPs(),true)) {
            return 'Webhook, Serveradresse und SSH-Schlüsselpaar prüfen.';
        }
        $data = $this->SetupDownload('HWMonitor.ps1');
        $prefix = 'data:text/plain;base64,';
        if (!str_starts_with($data,$prefix)) { return $data; }
        $body = base64_decode(substr($data,strlen($prefix)),true);
        $secret = bin2hex(random_bytes(32));
        $url = 'http://'.$ip.':3777/hook/hwmonitor-'.$this->InstanceID;
        $settings = "\$Rolle = 'Ziel'\n\$Adresse = '$ip'\n\$PublicKey = '$key'\n\$callback = '$url'\n\$pairSecret = '$secret'";
        $body = str_replace('# HW_PAIR',$settings,$body,$count);
        if ($count!==1) { return 'Bitte Modul aktualisieren.'; }
        $this->SetBuffer('Invite',json_encode(['secret'=>$secret,'expires'=>time()+900,'server'=>$ip]));
        return $prefix.base64_encode($body);
    }

    protected function ProcessHookData(): void
    {
        header('Content-Type: application/json');
        $proof = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
            $data = json_decode((string)file_get_contents('php://input',false,null,0,2049),true);
            if (is_array($data)) {
                $proof = $this->enroll($data,preg_replace('/^::ffff:/i','',$_SERVER['REMOTE_ADDR'] ?? ''));
            }
        }
        if ($proof==='') { http_response_code(403); }
        echo json_encode(['proof'=>$proof]);
    }

    private function enroll(array $data,string $peer): string
    {
        foreach (['ip','name','hostkey','mac'] as $field) {
            if (!is_string($data[$field] ?? null)) { return ''; }
        }
        $ip = $data['ip'];
        $name = $data['name'];
        $key = $data['hostkey'];
        if (!$this->lanAddress($ip) || ($peer!=='' && $ip!==$peer)
            || !preg_match('/^[A-Za-z0-9_][A-Za-z0-9._-]{0,62}$/D',$name)
            || !preg_match('~^ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][a-zA-Z0-9+/]{42}$~D',$key)) { return ''; }
        $invite = json_decode($this->GetBuffer('Invite'),true);
        if (($invite['expires'] ?? 0)<=time() || $ip===$invite['server']) { return ''; }
        $message = $ip.'|'.$name.'|'.$key;
        $sign = static fn(string $text): string => base64_encode(hash_hmac('sha256',$text,$invite['secret'],true));
        if (!hash_equals($sign($message),$data['mac'])) { return ''; }
        $this->SetBuffer('Invite','');
        $pending = json_decode($this->GetBuffer('Pending'),true) ?: [];
        $pending[$ip] = ['name'=>$name,'key'=>$key,'expires'=>time()+3600];
        $this->SetBuffer('Pending',json_encode(array_slice($pending,-32,null,true)));
        return $sign('ok|'.$message);
    }
}
