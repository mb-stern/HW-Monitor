<?php

require_once __DIR__.'/../HW Monitor/GlancesApi.php';

trait HWInventory
{
    use HWGlancesApi;
    // Keep previous property names so upgrades do not invalidate saved configurations.
    // Legacy discovery options never trigger network or router access.
    private function registerInventory(): void
    {
        foreach (['Neighbours','ShowExisting','ShowOffline','ShowUnknown','ShowIgnored','MatchMAC','Fritz'] as $key) {
            $this->RegisterPropertyBoolean($key,false);
        }
        $this->RegisterPropertyInteger('InventoryVariable',0);
        foreach (['Ignore','FritzAddress','FritzUser','FritzPassword'] as $key) {
            $this->RegisterPropertyString($key,'');
        }
    }

    protected function localAddresses(): array
    {
        $ips=[];
        if (function_exists('Sys_GetNetworkInfo')) {
            try {
                foreach (Sys_GetNetworkInfo() as $adapter) {
                    $ip=$adapter['IP'] ?? '';
                    if (is_string($ip) && $this->privateIPv4($ip)) { $ips[]=$ip; }
                }
            } catch (Throwable $e) { $this->SendDebug('Netzwerk',$e->getMessage(),0); }
        }
        return array_unique($ips);
    }

    private function privateIPv4(string $ip): bool
    {
        return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
            && preg_match('/^(?:10|192\.168|172\.(?:1[6-9]|2[0-9]|3[01]))\./D',$ip);
    }

    protected function fetchLibre(string $ip,int $port,float $timeout): string
    {
        $context=stream_context_create(['http'=>['timeout'=>$timeout,'follow_location'=>0,'max_redirects'=>0,
            'header'=>"Accept: application/json\r\nConnection: close\r\n"]]);
        $body=@file_get_contents("http://".$ip.':'.$port.'/data.json',false,$context,0,4194305);
        if ($body===false || strlen($body)>4194304 || !preg_match('~^HTTP/\S+ 200 ~',$http_response_header[0] ?? '')) { return ''; }
        return $body;
    }

    private function hasSensor(array $node): bool
    {
        if (is_string($node['Text'] ?? null) && array_key_exists('Value',$node)
            && (!empty($node['SensorId']) || (isset($node['Min'],$node['Max']) && empty($node['Children']) && is_numeric($node['Value'])))) {
            return true;
        }
        foreach (is_array($node['Children'] ?? null) ? $node['Children'] : [] as $child) {
            if (is_array($child) && $this->hasSensor($child)) { return true; }
        }
        return false;
    }

    private function findServers(string $source,array $existing,array $ignored,string &$message): array
    {
        $glances=$source==='Glances';
        $default=$glances ? 61208 : 8085;
        $locals=array_unique(array_merge($this->localAddresses(),array_keys($this->discoveryNetworks())));
        $found=$targets=$failed=$seenLocal=[];
        foreach (array_keys($existing) as $address) {
            [$host,$port]=array_pad(explode(':',$address,2),2,'');
            if ($host==='localhost' || in_array($host,$locals,true)) { $seenLocal[$port]=true; }
        }
        foreach ($locals as $ip) { $targets[$ip.':'.$default]=[$ip,$default,false]; }
        $input=trim($this->ReadPropertyString($source.'Hosts'));
        foreach (preg_split('/[,;\s]+/',$input,-1,PREG_SPLIT_NO_EMPTY) as $target) {
            if (!preg_match('/^([0-9.]+)(?::([0-9]{1,5}))?$/D',$target,$parts)
                || (!$this->privateIPv4($parts[1]) && $parts[1]!=='127.0.0.1')
                || (int)($parts[2] ?? $default)<1 || (int)($parts[2] ?? $default)>65535) {
                $message='Bitte eine private IPv4-Adresse mit optionalem Port eingeben.';
                continue;
            }
            $port=(int)($parts[2] ?? $default);
            $targets[$parts[1].':'.$port]=[$parts[1],$port,true];
        }
        $end=microtime(true)+3;
        foreach ($targets as $key=>[$ip,$port,$manual]) {
            $local=in_array($ip,$locals,true);
            if (isset($existing[$key]) || ($local && isset($seenLocal[$port])) || in_array($ip,$ignored,true)) { continue; }
            $remaining=$end-microtime(true);
            if ($remaining<=0) { $message='Zeitlimit der '.$source.'-Suche erreicht. Adressen prüfen.'; break; }
            try {
                if ($glances) {
                    [, $data]=$this->glancesData($ip,$port,min(2.0,$remaining));
                    $name=$data['system']['hostname'] ?? '';
                    $found[]=['host'=>$ip,'port'=>$port,'name'=>self::computerName(is_string($name) && trim($name)!=='' ? $name : $ip,'glances'),'version'=>''];
                    continue;
                }
                $body=$this->fetchLibre($ip,$port,min($remaining,$local?0.7:1.2));
                $data=json_decode($body,true,48,JSON_INVALID_UTF8_SUBSTITUTE);
                $pc=$data['Children'][0] ?? null;
                if (!is_array($pc) || !$this->hasSensor($pc)) {
                    if ($manual) { $failed[]=$key; }
                    continue;
                }
                $name=is_string($pc['Text'] ?? null) ? trim($pc['Text']) : '';
                $version=$data['Version'] ?? '';
                $found[]=['host'=>$ip,'port'=>$port,'name'=>self::computerName($name!=='' ? $name : $ip,'libre'),
                    'version'=>is_string($version) && preg_match('/^v?\d+\.\d+\.\d+(?:\.\d+)?$/iD',$version)?$version:''];
                if ($local) { $seenLocal[$port]=true; }
            } catch (Throwable $e) {
                if ($manual) { $failed[]=$key; }
            }
        }
        if ($failed && $message==='') { $message='Keine '.$source.'-Sensordaten von '.implode(', ',$failed); }
        return $found;
    }
}
