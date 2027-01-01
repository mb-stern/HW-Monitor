# Exercise the retry path without changing accounts, SSH files, ACLs or services.
$ErrorActionPreference='Stop'
$src=Get-Content -Raw (Join-Path $PSScriptRoot '../docs/setup/HWMonitor.ps1')
$functions=$src.Substring($src.IndexOf('function Read-HWKey'),$src.IndexOf('if ($Rolle -eq ''Pruefen'')')-$src.IndexOf('function Read-HWKey'))
. ([scriptblock]::Create($functions))
$retry=$src.Substring($src.IndexOf('if (!$Rolle)'),$src.IndexOf('if ($Rolle -eq ''Server'')')-$src.IndexOf('if (!$Rolle)'))
function Test-Path { return $true }
function Test-HWPath {}
function Get-LocalUser { return @{Description='HW Monitor SSH 3.0'} }
function Get-Content { return $script:record }
function Set-Content { throw 'Unexpected write' }
function Start-HWServer { $script:starts++ }
$script:starts=0
$script:record='from="192.168.1.1",restrict,command="' + (Get-HWMeasurement) + '" ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI' + ('A'*43)
& ([scriptblock]::Create($retry))
if ($script:starts -ne 1) { throw 'Service retry missing' }
$script:record='unmanaged'
try { & ([scriptblock]::Create($retry)); throw 'Unmanaged entry accepted' }
catch { if ($_.Exception.Message -notlike 'Fremder SSH-Eintrag*') { throw } }
if ($script:starts -ne 1) { throw 'Unexpected retry' }
'Windows retry OK'
