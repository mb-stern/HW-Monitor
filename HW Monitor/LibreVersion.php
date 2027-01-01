<?php

trait HWLibreVersion
{
    private function rememberLibre(array $data): void
    {
        $version=trim((string)($data['Version'] ?? ''));
        $this->SetBuffer('InstalledLibre',preg_match('/^v?\d+\.\d+\.\d+(?:\.\d+)?$/iD',$version) ? ltrim($version,'vV') : '');
    }

    private function checkRelease(bool $manual=false): void
    {
        $cache=json_decode($this->GetBuffer('ReleaseInfo'),true) ?: [];
        $age=time()-($cache['at'] ?? 0);
        if ($age<($manual ? 60 : 86400)) { return; }
        $cache['at']=time();
        $cache['failed']=true;
        try {
            $ctx=stream_context_create(['http'=>['timeout'=>4,'follow_location'=>0,
                'header'=>"User-Agent: Symcon-HW-Monitor/3.0\r\nAccept: application/vnd.github+json\r\n"]]);
            $raw=@file_get_contents('https://api.github.com/repos/LibreHardwareMonitor/LibreHardwareMonitor/releases/latest',
                false,$ctx,0,524288);
            $release=json_decode((string)$raw,true);
            if (empty($release['draft']) && empty($release['prerelease'])
                && preg_match('/^v?(\d+\.\d+\.\d+)$/iD',(string)($release['tag_name'] ?? ''),$m)) {
                $cache['latest']=$m[1];
                $cache['failed']=false;
            }
        } catch (Throwable $e) {
            $this->SendDebug('Libre','Versionsabfrage nicht verfügbar',0);
        }
        $this->SetBuffer('ReleaseInfo',json_encode($cache));
    }

    public function LibreVersion(): string
    {
        if ($this->ReadPropertyString('Mode')!=='libre') { return ''; }
        $v=$this->GetBuffer('InstalledLibre');
        $cache=json_decode($this->GetBuffer('ReleaseInfo'),true) ?: [];
        $latest=$cache['latest'] ?? '';
        $text=$v ?: 'Unbekannt';
        if (!empty($cache['failed'])) { return $text.' · Prüfung fehlgeschlagen'; }
        if (!$latest) { return $text.' · ungeprüft'; }
        if (!$v) { return $text.' · GitHub '.$latest; }
        if (version_compare($v,$latest,'<')) { return $text.' → Update '.$latest; }
        return $text.' · aktuell';
    }

    private function versionFields(): array
    {
        if ($this->ReadPropertyString('Mode')!=='libre') { return []; }
        return [
            ['type'=>'Label','caption'=>'Libre Hardware Monitor · '.$this->LibreVersion()],
            ['type'=>'CheckBox','name'=>'CheckLibre','caption'=>'Stabile Libre-Version täglich auf GitHub prüfen'],
            ['type'=>'Button','caption'=>'Version jetzt prüfen','onClick'=>'IPS_RequestAction($id, "CheckRelease", 0);'],
            ['type'=>'Button','caption'=>'Libre-Releases auf GitHub','link'=>true,
                'onClick'=>'echo "https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases/latest";']
        ];
    }
}
