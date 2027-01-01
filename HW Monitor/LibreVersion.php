<?php

trait HWLibreVersion
{
    private function rememberLibre(array $data): void
    {
        $version=trim((string)($data['Version'] ?? ''));
        $this->SetBuffer('InstalledLibre',preg_match('/^v?\d+\.\d+\.\d+(?:\.\d+)?$/iD',$version) ? ltrim($version,'vV') : '');
    }

    private function checkRelease(): void
    {
        $cache=json_decode($this->GetBuffer('ReleaseInfo'),true) ?: [];
        $age=time()-($cache['at'] ?? 0);
        if ($age<(!empty($cache['failed']) ? 3600 : 86400)) { return; }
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
}
