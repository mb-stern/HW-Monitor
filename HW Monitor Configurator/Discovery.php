<?php

trait HWDiscovery
{
    // Limit discovery to directly attached private IPv4 networks, at most a /24 per interface.
    protected function discoveryNetworks(): array
    {
        $nets=[];
        if (function_exists('net_get_interfaces')) {
            foreach (@net_get_interfaces() ?: [] as $nic) {
                if (empty($nic['up'])) { continue; }
                foreach ($nic['unicast'] ?? [] as $addr) {
                    $ip=$addr['address'] ?? '';
                    if (!$this->privateIPv4($ip)) { continue; }
                    $mask=ip2long($addr['netmask'] ?? '') ?: ip2long('255.255.255.0');
                    $nets[$ip]=$mask | ip2long('255.255.255.0');
                }
            }
        }
        if (!$nets) {
            foreach ($this->localAddresses() as $ip) {
                if ($this->privateIPv4($ip)) { $nets[$ip]=ip2long('255.255.255.0'); }
            }
        }
        return $nets;
    }

    private function startSearch(array $ignored): void
    {
        if (!function_exists('curl_multi_init') || time()-(int)$this->GetBuffer('SearchStarted')<15) { return; }
        $nets=$this->discoveryNetworks();
        $targets=[];
        foreach ($nets as $ip=>$mask) {
            $base=ip2long($ip) & $mask;
            $last=$base+(~$mask & 255);
            for ($i=$base+1;$i<$last;$i++) {
                $host=long2ip($i);
                if (!isset($nets[$host]) && !in_array($host,$ignored,true)) { $targets[$host]=true; }
            }
        }
        if (!$targets) { return; }
        $this->SetBuffer('SearchStarted',(string)time());
        $this->SetBuffer('SearchQueue',json_encode(array_keys($targets)));
        $this->SetBuffer('PendingServers','[]');
        $this->SetTimerInterval('Discover',500);
    }

    // Request only the two monitoring services. A TCP listener alone is never a match.
    protected function queryBatch(array $requests): array
    {
        $multi=curl_multi_init();
        $handles=$bodies=[];
        foreach ($requests as $i=>[$ip,$source,$api]) {
            $url=$source==='libre' ? "http://$ip:8085/data.json" : "http://$ip:61208/api/$api/all";
            $ch=curl_init($url);
            $bodies[$i]='';
            curl_setopt_array($ch,[
                CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT_MS=>450,
                CURLOPT_TIMEOUT_MS=>1800,CURLOPT_HTTPHEADER=>['Accept: application/json'],
                CURLOPT_WRITEFUNCTION=>static function($ch,$chunk) use (&$bodies,$i) {
                    if (strlen($bodies[$i])+strlen($chunk)>4194304) { return 0; }
                    $bodies[$i].=$chunk;
                    return strlen($chunk);
                }
            ]);
            curl_multi_add_handle($multi,$ch);
            $handles[$i]=$ch;
        }
        do {
            $status=curl_multi_exec($multi,$running);
            if ($running && curl_multi_select($multi,0.1)===-1) { usleep(10000); }
        } while ($running && $status===CURLM_OK);
        $answers=[];
        foreach ($handles as $i=>$ch) {
            $code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            if ($code===200 || $code===404) { $answers[$i]=[$code,$bodies[$i]]; }
            curl_multi_remove_handle($multi,$ch);
        }
        return $answers;
    }

    private function searchBatch(array $requests,array &$found): void
    {
        $retry=[];
        foreach ($this->queryBatch($requests) as $i=>[$code,$body]) {
            [$ip,$source,$api]=$requests[$i];
            if ($code===404 && $api===5) { $retry[]=[$ip,$source,4]; continue; }
            if ($code!==200) { continue; }
            $data=json_decode($body,true,48,JSON_INVALID_UTF8_SUBSTITUTE);
            if ($source==='libre') {
                $pc=$data['Children'][0] ?? null;
                if (!is_array($pc) || !$this->hasSensor($pc)) { continue; }
                $name=$pc['Text'] ?? '';
                $version=$data['Version'] ?? '';
                $port=8085;
            } else {
                if (!is_numeric($data['cpu']['total'] ?? null) || !is_numeric($data['mem']['percent'] ?? null)) { continue; }
                $name=$data['system']['hostname'] ?? '';
                $version='';
                $port=61208;
            }
            $found[$source][$ip.':'.$port]=['host'=>$ip,'port'=>$port,
                'name'=>(is_string($name) && trim($name)!=='' ? trim($name) : $ip).' · '.self::LABELS[$source],
                'version'=>is_string($version) && preg_match('/^v?\d+\.\d+\.\d+(?:\.\d+)?$/iD',$version) ? $version : ''];
        }
        if ($retry) { $this->searchBatch($retry,$found); }
    }

    public function RequestAction(string $Ident,mixed $Value): void
    {
        if ($Ident!=='Discover') { throw new Exception('Invalid Ident'); }
        $this->SetTimerInterval('Discover',0);
        $queue=json_decode($this->GetBuffer('SearchQueue'),true) ?: [];
        if (!$queue) { return; }
        $found=json_decode($this->GetBuffer('PendingServers'),true) ?: [];
        $requests=[];
        foreach (array_splice($queue,0,32) as $host) {
            $requests[]=[$host,'libre',0];
            $requests[]=[$host,'glances',5];
        }
        $this->searchBatch($requests,$found);
        $this->SetBuffer('SearchQueue',json_encode($queue));
        if ($queue) {
            $this->SetBuffer('PendingServers',json_encode($found));
            $this->SetTimerInterval('Discover',250);
            return;
        }
        $this->SetBuffer('Servers',json_encode($found));
        $this->SetBuffer('SearchStarted',(string)time());
        $form=json_decode($this->buildForm(false),true);
        foreach (['columns','values','rowCount'] as $key) {
            $value=$form['actions'][0][$key];
            $this->UpdateFormField('Devices',$key,is_array($value) ? json_encode($value) : $value);
        }
    }
}
