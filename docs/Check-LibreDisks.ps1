#requires -Version 5.1
# Lokal auf dem Rechner mit Libre starten. Liest nur Daten, versendet keinen Bericht.
param([ValidateRange(1,65535)][int]$Port=8085)
$ErrorActionPreference='Continue'
Write-Host 'Libre-Version und Startzeit'
Get-Process -Name LibreHardwareMonitor -ErrorAction SilentlyContinue | Select-Object @{N='Version';E={$_.MainModule.FileVersionInfo.ProductVersion}},StartTime | Format-List
Write-Host '1. Laufwerksbuchstaben und Windows-Datentraegernummern'
Get-Partition | Where-Object DriveLetter | Sort-Object DriveLetter | Select-Object DriveLetter,DiskNumber,PartitionNumber,@{N='GiB';E={[math]::Round($_.Size/1GB,1)}} | Format-Table -AutoSize
Write-Host '2. Windows-Datentraeger'
Get-Disk | Select-Object Number,FriendlyName,BusType,OperationalStatus,@{N='GiB';E={[math]::Round($_.Size/1GB,1)}} | Format-Table -AutoSize
Write-Host '3. Physische Geraete laut Windows (DeviceId kann von DiskNumber abweichen)'
Get-PhysicalDisk | Select-Object DeviceId,FriendlyName,BusType,MediaType,HealthStatus,@{N='GiB';E={[math]::Round($_.Size/1GB,1)}} | Format-Table -AutoSize
Write-Host '4. Speichercontroller'
Get-CimInstance Win32_SCSIController | Select-Object Name,Manufacturer,Status | Format-Table -AutoSize
Get-CimInstance Win32_DiskDrive | Select-Object Index,Model,InterfaceType,Partitions,Status | Format-Table -AutoSize
Write-Host '5. Laufwerke aus Libre'
function Show-LibreDisks($nodes) {
    foreach ($n in $nodes) {
        if ($n.HardwareId -match '^/(hdd|ssd|nvme|storage|disk|drive)/' -or $n.ImageURL -match '/(hdd|ssd|nvme)\.png$') {
            [pscustomobject]@{Modell=$n.Text; LibreID=$n.HardwareId}
        }
        if ($n.Children) { Show-LibreDisks $n.Children }
    }
}
try {
    $data=Invoke-RestMethod -Uri "http://127.0.0.1:$Port/data.json" -MaximumRedirection 0 -TimeoutSec 5 -ErrorAction Stop
    Show-LibreDisks $data.Children | Format-Table -AutoSize
} catch { Write-Warning "Libre lokal auf Port $Port nicht erreichbar. Webserver und Port pruefen." }
