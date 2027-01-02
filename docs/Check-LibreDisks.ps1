#requires -Version 5.1
# Lokal auf dem Rechner mit Libre starten. Liest nur Daten, versendet keinen Bericht.
param([ValidateRange(1,65535)][int]$Port=8085)
$ErrorActionPreference='Continue'
Write-Host 'Libre-Version und Startzeit'
$apps=@(Get-Process -Name LibreHardwareMonitor -ErrorAction SilentlyContinue)
$apps | Select-Object Id,SessionId,Path,@{N='Version';E={$_.MainModule.FileVersionInfo.ProductVersion}},StartTime | Format-List
Write-Host "Listener auf TCP $Port (PID 4 kann HTTP.sys sein)"
$listeners=@(Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue)
$listeners | Select-Object LocalAddress,OwningProcess,@{N='Prozess';E={(Get-Process -Id $_.OwningProcess -ErrorAction SilentlyContinue).ProcessName}} | Format-Table -AutoSize
if ($listeners.OwningProcess -contains 4) {
    $queues=netsh.exe http show servicestate view=requestq verbose=yes
    foreach ($app in $apps) {
        if ($queues -match ("(?<![0-9])"+$app.Id+"(?![0-9])")) { Write-Host "Libre PID $($app.Id) in HTTP.sys registriert (Portzuordnung separat pruefen)." }
    }
}
Write-Host '1. Laufwerksbuchstaben und Windows-Datentraegernummern'
Get-Partition | Where-Object DriveLetter | Sort-Object DriveLetter | Select-Object DriveLetter,DiskNumber,PartitionNumber,@{N='GiB';E={[math]::Round($_.Size/1GB,1)}} | Format-Table -AutoSize
Write-Host 'Zweite Zuordnung ueber WMI, auch fuer nicht in Get-Partition gelistete Laufwerke'
foreach ($drive in Get-CimInstance Win32_LogicalDisk) {
    $parts=@(Get-CimAssociatedInstance -InputObject $drive -Association Win32_LogicalDiskToPartition -ErrorAction SilentlyContinue)
    $mapped=if ($parts.Count) {($parts.DeviceID -join ', ')} else {'keine Zuordnung'}
    Write-Host "$($drive.DeviceID) $($drive.FileSystem) $([math]::Round($drive.Size/1GB,1)) GiB - $mapped"
}
Write-Host '2. Windows-Datentraeger'
Get-Disk | Select-Object Number,FriendlyName,BusType,OperationalStatus,@{N='GiB';E={[math]::Round($_.Size/1GB,1)}} | Format-Table -AutoSize
Write-Host '3. Physische Geraete laut Windows (DeviceId kann von DiskNumber abweichen)'
Get-PhysicalDisk | Select-Object DeviceId,FriendlyName,BusType,MediaType,HealthStatus,@{N='GiB';E={[math]::Round($_.Size/1GB,1)}} | Format-List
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
$local=@('127.0.0.1') + @(Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
    Where-Object { $_.AddressState -eq 'Preferred' -and $_.IPAddress -match '^(10|192\.168|172\.(1[6-9]|2[0-9]|3[01]))\.' } |
    Select-Object -ExpandProperty IPAddress -Unique)
foreach ($ip in $local) {
    $url="http://$($ip):$Port/data.json"
    try {
        $data=Invoke-RestMethod -Uri $url -MaximumRedirection 0 -TimeoutSec 6 -ErrorAction Stop
        if (!$data.Children) { Write-Warning "Keine Libre-Daten unter $url"; continue }
        Write-Host "Antwort von $url"
        Show-LibreDisks $data.Children | Format-Table -AutoSize
    } catch { Write-Warning "$url - $($_.Exception.Message)" }
}
