<?php

trait HWLibreVersion
{
    private function rememberLibre(array $data): void
    {
        $version=trim((string)($data['Version'] ?? ''));
        $this->SetBuffer('InstalledLibre',preg_match('/^v?\d+\.\d+\.\d+(?:\.\d+)?$/iD',$version) ? ltrim($version,'vV') : '');
    }

    public function LibreVersion(): string
    {
        if ($this->ReadPropertyString('Mode')!=='libre') { return ''; }
        return $this->GetBuffer('InstalledLibre') ?: 'Unbekannt';
    }
}
