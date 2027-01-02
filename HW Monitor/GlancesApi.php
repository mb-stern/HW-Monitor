<?php

trait HWGlancesApi
{
    protected function fetchGlances(string $url,float $timeout): string
    {
        $ctx=stream_context_create(['http'=>['timeout'=>$timeout,'follow_location'=>0,
            'header'=>"Accept: application/json\r\nConnection: close\r\n"]]);
        $raw=@file_get_contents($url,false,$ctx,0,4194305);
        return is_string($raw) && strlen($raw)<=4194304 && preg_match('~^HTTP/\S+ 200 ~',$http_response_header[0] ?? '') ? $raw : '';
    }

    private function glancesData(string $host,int $port,float $timeout,int $preferred=5): array
    {
        if (!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) || $host==='0.0.0.0' || $port<1 || $port>65535) {
            throw new RuntimeException('Glances-Adresse oder Port prüfen');
        }
        $end=microtime(true)+$timeout;
        foreach ($preferred===4 ? [4,5] : [5,4] as $api) {
            $remaining=$end-microtime(true);
            if ($remaining<=0) { break; }
            $raw=$this->fetchGlances("http://$host:$port/api/$api/all",$remaining);
            $data=json_decode($raw,true,48,JSON_INVALID_UTF8_SUBSTITUTE);
            if (is_numeric($data['cpu']['total'] ?? null) && is_numeric($data['mem']['percent'] ?? null)) {
                return [$api,$data];
            }
        }
        throw new RuntimeException('Glances nicht erreichbar oder API 4/5 ohne CPU und RAM');
    }
}
