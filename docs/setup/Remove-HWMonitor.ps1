#requires -Version 5.1
# Run on the monitored Windows PC. No changes without explicit confirmation.
[CmdletBinding(SupportsShouldProcess)]
param([switch]$Pruefen)
$ErrorActionPreference = 'Stop'

function Test-HWManagedRecord([string]$Record) {
    if ($Record -cnotmatch '^from="[0-9.]+",restrict,command="(powershell\.exe -NoProfile -NonInteractive -EncodedCommand [A-Za-z0-9+/=]+)" ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][A-Za-z0-9+/]{42}\z') { return $false }
    $sha = [Security.Cryptography.SHA256]::Create()
    try { $hash = [BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::ASCII.GetBytes($Matches[1]))).Replace('-','') }
    finally { $sha.Dispose() }
    return $hash -in @(
        '538D48861CF8C3A6FDBF2AADECD4883051334A49B1E9DF683BBAD2CD407BB566',
        '646A5DA1370C7FA0742DECC4FCD83EFDB8E67E69996BC5ED99521E80B2CA8E03',
        '7EAA450A1DBB7C534BE099FA8CF0B00AF142B3B01EB51976FB86E7CB7FF3D08B',
        '2DEAFBE4B221D84AC8A020E2809C024A443DEFF7C677BD124B51E785572452B9'
    )
}
function Get-HWRemovalPlan {
    $user = Get-LocalUser -Name hwmonitor -ErrorAction SilentlyContinue
    if (!$user -or $user.Description -cne 'HW Monitor SSH 3.0') { throw 'Kein vom HW Monitor eingerichtetes Konto gefunden. Nichts geaendert.' }
    $base = Join-Path $env:SystemDrive 'Users\hwmonitor'
    $ssh = Join-Path $base '.ssh'
    $file = Join-Path $ssh 'authorized_keys'
    foreach ($path in @($base,$ssh,$file)) {
        $item = Get-Item -LiteralPath $path -Force
        if ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) { throw "Verknuepfung: $path. Abbruch." }
    }
    if (!(Test-HWManagedRecord ((Get-Content -LiteralPath $file -Raw).Trim()))) { throw 'Unbekannter oder zusaetzlicher SSH-Eintrag. Nichts geaendert.' }
    if (Get-LocalGroupMember -SID 'S-1-5-32-544' | Where-Object { $_.SID.Value -eq $user.SID.Value }) { throw 'Administratorkonto wird nicht entfernt.' }
    $rule = Get-NetFirewallRule -Name HWMonitorSSH -ErrorAction SilentlyContinue
    if ($rule -and $rule.DisplayName -cne 'HW Monitor SSH') { throw 'Abweichende Firewallregel. Abbruch.' }
    return @{SID=$user.SID; File=$file; Rule=$rule}
}
if (!([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Bitte 64-Bit Windows PowerShell als Administrator auf dem Ziel-PC starten.'
}
$plan=Get-HWRemovalPlan
Write-Host "Ziel: $env:COMPUTERNAME. Entfernt das Konto hwmonitor, dessen Zugangsschluessel und ggf. die Regel HWMonitorSSH."
Write-Host 'Andere Konten, Profildateien, SSH-Client und Hostschluessel bleiben erhalten.'
if ($Pruefen -or $WhatIfPreference) { Write-Host 'Nur Pruefung. Keine Aenderungen.'; return }
Write-Host '1 = Nur HW Monitor entfernen. OpenSSH-Server behalten.'
Write-Host '2 = Zusaetzlich den Windows-OpenSSH-Server fuer ALLE Benutzer entfernen. Nur lokal und wenn niemand ihn sonst nutzt!'
$choice = Read-Host '1 oder 2 eingeben, Enter bricht ab'
if ($choice -notin '1','2') { Write-Host 'Abgebrochen.'; return }
if ($choice -eq '2') {
    $cap = Get-WindowsCapability -Online -Name 'OpenSSH.Server~~~~0.0.1.0'
    if ($cap.State -ne 'Installed') { throw 'Kein Windows-OpenSSH-Server als optionales Feature erkannt.' }
    $service = Get-CimInstance Win32_Service -Filter "Name='sshd'"
    if (!$service -or $service.PathName.Trim('"') -ine "$env:WINDIR\System32\OpenSSH\sshd.exe") { throw 'Abweichender SSH-Dienst. Abbruch.' }
    if ($env:SSH_CONNECTION -or @(Get-Process -Name sshd -ErrorAction SilentlyContinue).Count -gt 1) { throw 'SSH-Sitzung moeglicherweise aktiv. Bitte lokal nach Sitzungsende erneut starten.' }
    if ((Read-Host 'Zum Entfernen des SSH-Servers ENTFERNEN eingeben') -cne 'ENTFERNEN') { return }
}
$check=Get-HWRemovalPlan
if ($check.SID.Value -ne $plan.SID.Value) { throw 'Konto wurde zwischenzeitlich geaendert.' }
if (!$PSCmdlet.ShouldProcess($env:COMPUTERNAME,"HW Monitor entfernen, Auswahl $choice")) { return }
Disable-LocalUser -SID $check.SID
Remove-Item -LiteralPath $check.File -Force
Remove-LocalUser -SID $check.SID
if ($check.Rule) { Remove-NetFirewallRule -Name HWMonitorSSH }
Write-Host 'HW-Monitor-Zugang entfernt.'
if ($choice -eq '2') {
    if ($service.State -eq 'Running') { Stop-Service -Name sshd -ErrorAction Stop }
    $result=Remove-WindowsCapability -Online -Name $cap.Name
    if ($result.RestartNeeded) { Write-Host 'Windows bitte neu starten.' }
    else { Write-Host 'Windows-OpenSSH-Server entfernt.' }
}
