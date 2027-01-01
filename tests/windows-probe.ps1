$ErrorActionPreference='Stop'
function Get-CimInstance($ClassName,$OperationTimeoutSec,$Namespace,$ErrorAction) {
    switch ($ClassName) {
        Win32_OperatingSystem { [pscustomobject]@{SystemDrive='C:';TotalVisibleMemorySize=8000000;FreePhysicalMemory=1000000;LocalDateTime=(Get-Date);LastBootUpTime=(Get-Date).AddHours(-3); Caption='Windows';NumberOfProcesses=80} }
        Win32_PerfFormattedData_PerfOS_Processor { [pscustomobject]@{Name='_Total';PercentProcessorTime=33};[pscustomobject]@{Name='0';PercentProcessorTime=25} }
        Win32_LogicalDisk {foreach ($n in 'C:','D:','E:','F:') {[pscustomobject]@{DeviceID=$n;DriveType=3;Size=100GB;FreeSpace=25GB;VolumeName='SSD'}}}
        Win32_DiskDrive {foreach ($n in 0..3) {[pscustomobject]@{DeviceID="disk$n";Size=100GB;Index=$n;Model='SSD'}}}
    }
}
function Get-PhysicalDisk { throw 'no access' }
$installer=Get-Content -Raw (Join-Path $PSScriptRoot '../docs/setup/HWMonitor.ps1')
$src=$installer.Substring($installer.IndexOf('function Get-HWMeasurement'),$installer.IndexOf('function New-HWAnswer')-$installer.IndexOf('function Get-HWMeasurement'))
. ([scriptblock]::Create($src))
$cmd=Get-HWMeasurement
$decoded=[Text.Encoding]::Unicode.GetString([Convert]::FromBase64String($cmd.Split(' ')[-1]))
$data=(& ([scriptblock]::Create($decoded))) | ConvertFrom-Json
if ($data.Disk -ne 75 -or $data.CPU -ne 33 -or @($data.Sensors | Where-Object {$_[0] -like 'disk.*.model'}).Count -ne 4 -or @($data.Sensors | Where-Object {$_[0] -like 'vol.*.pct'}).Count -ne 4) { throw 'Disk test failed' }
"PowerShell mock OK $($data.Sensors.Count)"
