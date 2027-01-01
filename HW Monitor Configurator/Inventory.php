<?php

trait HWInventory
{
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

    private function preparedHosts(): array
    {
        $file = str_replace('\\','/',trim($this->ReadPropertyString('HostFile')));
        if (!preg_match('~^(?:[a-zA-Z]:/|/(?!/))[a-zA-Z0-9_./-]+$~D',$file) || !@is_file($file)) {
            return [];
        }
        $keys = [];
        $tags = [];
        foreach (explode("\n",(string)@file_get_contents($file,false,null,0,1048576)) as $line) {
            $line = trim($line);
            if (preg_match('/^# HWMonitor ([0-9.]+) (windows|linux) ([a-zA-Z0-9+\/=]+)$/D',$line,$m)) {
                $tags[$m[1]][$m[3]] = $m[2];
            } elseif (preg_match('/^([0-9.]+)\s+ssh-ed25519\s+([a-zA-Z0-9+\/=]+)(?:\s|$)/',$line,$m)) {
                $keys[$m[1]][$m[2]] = true;
            }
        }
        $hosts = [];
        foreach ($keys as $ip=>$entries) {
            if (count($entries)!==1 || !filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) {
                continue;
            }
            $mode = $tags[$ip][array_key_first($entries)] ?? '';
            if ($mode !== '') { $hosts[$ip]=$mode; }
        }
        uksort($hosts,'strnatcmp');
        return $hosts;
    }
}
