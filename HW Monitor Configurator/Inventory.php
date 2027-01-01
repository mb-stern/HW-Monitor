<?php

/** Read existing inventories. No network probes or automatic logins to candidates. */
trait HWInventory
{
    private function registerInventory(): void
    {
        foreach (['Neighbours'=>true,'ShowExisting'=>true,'ShowOffline'=>true,'ShowUnknown'=>true,
                  'ShowIgnored'=>false,'MatchMAC'=>true,'Fritz'=>false] as $key=>$default) {
            $this->RegisterPropertyBoolean($key, $default);
        }
        $this->RegisterPropertyInteger('InventoryVariable', 0);
        foreach (['Ignore'=>'','FritzAddress'=>'192.168.178.1','FritzUser'=>'','FritzPassword'=>''] as $key=>$value) {
            $this->RegisterPropertyString($key, $value);
        }
    }

    private function inventoryFields(): array
    {
        $items = [];
        foreach (['Neighbours'=>'Lokale Nachbartabelle verwenden', 'ShowExisting'=>'Eingerichtete Instanzen anzeigen',
                  'ShowOffline'=>'Offline gemeldete Geräte anzeigen','ShowUnknown'=>'Geräte ohne bekannte Quelle anzeigen',
                  'ShowIgnored'=>'Ausgeblendete Geräte wieder anzeigen','MatchMAC'=>'MAC-Adressen vergleichen'] as $name=>$caption) {
            $items[] = ['type'=>'CheckBox','name'=>$name,'caption'=>$caption];
        }
        $items[] = ['type'=>'ValidationTextBox','name'=>'Ignore','caption'=>'Ausblenden (IP, DNS oder MAC, durch Komma getrennt)'];
        $items[] = ['type'=>'SelectVariable','name'=>'InventoryVariable','caption'=>'Optionale Geräteliste (String, JSON oder XML)'];
        $items[] = ['type'=>'Label','caption'=>'Die Liste zeigt bekannte Geräte. Eine Quellenauswahl bestätigt keinen laufenden Dienst.'];
        $items[] = ['type'=>'ExpansionPanel','caption'=>'Optionaler Import über FRITZ!Box TR-064','items'=>[
            ['type'=>'CheckBox','name'=>'Fritz','caption'=>'Heimnetzliste zusätzlich lesen'],
            ['type'=>'ValidationTextBox','name'=>'FritzAddress','caption'=>'Lokale IPv4-Adresse'],
            ['type'=>'ValidationTextBox','name'=>'FritzUser','caption'=>'Benutzer'],
            ['type'=>'PasswordTextBox','name'=>'FritzPassword','caption'=>'Kennwort'],
            ['type'=>'Label','caption'=>'Nur im vertrauenswürdigen LAN. HTTP Digest auf Port 49000. Zugangsdaten werden in Symcon gespeichert.']
        ]];
        return ['type'=>'ExpansionPanel','caption'=>'Geräteerkennung und Filter','items'=>$items];
    }

    private function mac(string $value): string
    {
        $value = strtoupper(str_replace('-', ':', trim($value)));
        return preg_match('/^(?:[0-9A-F]{2}:){5}[0-9A-F]{2}$/D', $value)
            && !(hexdec(substr($value,0,2)) & 1) && $value !== '00:00:00:00:00:00' ? $value : '';
    }

    private function privateIP(string $ip): bool
    {
        return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) !== false
            && preg_match('/^(?:10\.|192\.168\.|172\.(?:1[6-9]|2[0-9]|3[01])\.)/', $ip) === 1;
    }

    private function addDevice(array &$map, array $row, string $source): void
    {
        $ip = trim((string)($row['ip'] ?? $row['IPAddress'] ?? ''));
        if (!$this->privateIP($ip)) {
            return;
        }
        $mac = $this->mac((string)($row['mac'] ?? $row['MACAddress'] ?? ''));
        $name = trim((string)($row['name'] ?? $row['HostName'] ?? ''));
        $active = $row['online'] ?? $row['Active'] ?? null;
        $d = $map[$ip] ?? ['name'=>'','mac'=>'','online'=>null,'services'=>[],'sources'=>[]];
        if ($name !== '') { $d['name'] = substr($name,0,100); }
        if ($mac !== '') { $d['mac'] = $mac; }
        if ($active !== null && $active !== '') {
            $d['online'] = filter_var($active, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }
        foreach ((array)($row['services'] ?? []) as $service) {
            if (in_array($service,['windows','linux','ssh','libre'],true)) { $d['services'][$service] = true; }
        }
        $d['sources'][$source] = true;
        $map[$ip] = $d;
    }

    private function parseNeighbours(array &$map, string $data): void
    {
        foreach (explode("\n",$data) as $line) {
            if (preg_match('/^\s*([0-9.]+)\s+(?:0x\w+\s+0x\w+\s+)?([0-9a-f:-]{17})\s/i',$line,$m)
                && $this->mac($m[2]) !== '') {
                $this->addDevice($map,['ip'=>$m[1],'mac'=>$m[2]],'Nachbartabelle');
            }
        }
    }

    private function neighbours(): string
    {
        if (PHP_OS_FAMILY === 'Linux') {
            $data = @file_get_contents('/proc/net/arp',false,null,0,1048576);
            if ($data !== false) { return $data; }
        } elseif (PHP_OS_FAMILY === 'Windows' && function_exists('proc_open')) {
            $p = @proc_open(['C:/Windows/System32/arp.exe','-a'],
                [['file','NUL','r'],['pipe','w'],['file','NUL','w']],$pipes);
            if (is_resource($p)) {
                $data = stream_get_contents($pipes[1],1048576);
                fclose($pipes[1]);
                if (proc_close($p) === 0 && $data !== false) { return $data; }
            }
        }
        throw new RuntimeException('Lokale Nachbartabelle nicht verfügbar.');
    }

    private function xml(string $raw): DOMXPath
    {
        if (!class_exists('DOMDocument') || stripos($raw,'<!DOCTYPE') !== false) {
            throw new RuntimeException('XML nicht unterstützt.');
        }
        $doc = new DOMDocument();
        if ($raw === '' || !@$doc->loadXML($raw, LIBXML_NONET) || $doc->doctype) {
            throw new RuntimeException('Ungültiges XML.');
        }
        return new DOMXPath($doc);
    }

    private function importDevices(array &$map, string $raw, string $source): void
    {
        if (strlen($raw)>2097152) { throw new RuntimeException('Geräteliste größer als 2 MiB.'); }
        if (str_starts_with(ltrim($raw,"\xEF\xBB\xBF \t\r\n"),'<')) {
            $xml = $this->xml($raw);
            $list = [];
            foreach ($xml->query('//*[local-name()="Item" or local-name()="Host"]') as $item) {
                $row = [];
                foreach ($item->childNodes as $child) { $row[$child->localName] = $child->textContent; }
                $list[] = $row;
            }
        } else {
            $list = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($list)) { throw new RuntimeException('JSON-Liste erwartet.'); }
            $list = $list['devices'] ?? $list;
        }
        if (!is_array($list)) { throw new RuntimeException('Geräteliste erwartet.'); }
        foreach ($list as $row) {
            if (is_array($row)) { $this->addDevice($map,$row,$source); }
        }
    }

    private function inventory(array &$errors): array
    {
        $map = [];
        if ($this->ReadPropertyBoolean('Neighbours')) {
            try { $this->parseNeighbours($map,$this->neighbours()); }
            catch (Throwable $e) { $errors[] = 'Lokale Nachbartabelle nicht verfügbar.'; }
        }
        $file = $this->ReadPropertyString('HostFile');
        if (preg_match('~^(?:[a-zA-Z]:/|/(?!/))~',str_replace('\\','/',$file)) && @is_file($file)) {
            $lines = explode("\n",(string)@file_get_contents($file,false,null,0,1048576));
            $tags = [];
            foreach ($lines as $line) {
                if (preg_match('/^# HWMonitor ([0-9.]+) (windows|linux) (\S+)\s*$/',$line,$tag)) {
                    $tags[$tag[1].' '.$tag[3]] = $tag[2];
                }
            }
            foreach ($lines as $line) {
                if (preg_match('/^([0-9.]+)\s+(?:ssh-|ecdsa-)/',$line,$m)) {
                    $parts = preg_split('/\s+/',trim($line));
                    $os = $tags[$m[1].' '.($parts[2] ?? '')] ?? 'ssh';
                    $this->addDevice($map,['ip'=>$m[1],'services'=>[$os]],'known_hosts');
                }
            }
        }
        if ($this->ReadPropertyBoolean('Fritz')) {
            try { $this->importDevices($map,$this->fritzList(),'FRITZ!Box'); }
            catch (Throwable $e) { $errors[] = 'FRITZ!Box nicht lesbar. TR-064, Rechte, Adresse und PHP-cURL prüfen.'; }
        }
        $id = $this->ReadPropertyInteger('InventoryVariable');
        if ($id > 0) {
            try {
                if (!IPS_VariableExists($id)) { throw new RuntimeException(); }
                $this->importDevices($map,GetValueString($id),'Geräteliste');
            } catch (Throwable $e) { $errors[] = 'Importvariable oder Listenformat prüfen.'; }
        }
        uksort($map,'strnatcmp');
        return $map;
    }

    private function fritzList(): string
    {
        $ip = trim($this->ReadPropertyString('FritzAddress'));
        $user = $this->ReadPropertyString('FritzUser');
        $pass = $this->ReadPropertyString('FritzPassword');
        if (!$this->privateIP($ip) || $user === '' || $pass === '' || !function_exists('curl_init')) {
            throw new RuntimeException();
        }
        $svc = 'urn:dslforum-org:service:Hosts:1';
        $action = 'X_AVM-DE_GetHostListPath';
        $request = static function(string $path,bool $soap) use ($ip,$user,$pass,$svc,$action): string {
            $curl = curl_init('http://'.$ip.':49000'.$path);
            $data = '';
            curl_setopt_array($curl,[CURLOPT_PROXY=>'', CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_TIMEOUT=>4, CURLOPT_FAILONERROR=>true,
                CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$data) {
                    if (strlen($data)+strlen($part)>2097152) { return 0; }
                    $data .= $part;
                    return strlen($part);
                }]);
            if ($soap) {
                curl_setopt_array($curl,[
                    CURLOPT_HTTPAUTH=>CURLAUTH_DIGEST, CURLOPT_USERPWD=>$user.':'.$pass,
                    CURLOPT_HTTPHEADER=>['Content-Type: text/xml; charset=utf-8','SOAPAction: "'.$svc.'#'.$action.'"'],
                    CURLOPT_POSTFIELDS=>'<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><u:'.$action.' xmlns:u="'.$svc.'"/></s:Body></s:Envelope>'
                ]);
            }
            if (!curl_exec($curl) || curl_getinfo($curl,CURLINFO_HTTP_CODE)!==200) { throw new RuntimeException(); }
            return $data;
        };
        $xml = $this->xml($request('/upnp/control/hosts',true));
        $path = trim($xml->evaluate('string(//*[local-name()="NewX_AVM-DE_HostListPath"])'));
        if (!preg_match('~^/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.lua\?[a-zA-Z0-9&=%_.-]+$~D',$path)) {
            throw new RuntimeException();
        }
        return $request($path,false);
    }
}
