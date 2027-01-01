#requires -Version 5.1
# HW Monitor: als Administrator lokal ausfuehren. Keine privaten Schluessel kopieren!
# Server erstellt/verwendet nas. Ziel akzeptiert nur die Messung. Verbinden pinnt den Hostkey.
param([ValidateSet('Server','Ziel','Verbinden','Pruefen','Koppeln','Aktualisieren')][string]$Rolle,
      [string]$Adresse, [string]$PublicKey, [string]$Dienstkonto)
$ErrorActionPreference = 'Stop'
$dir = 'C:\ProgramData\HWMonitor'
$key = "$dir\nas"
$known = "$dir\known_hosts"
$bin = "$env:WINDIR\System32\OpenSSH"
function Read-HWKey([string]$Value) {
    if (!$Value) { $Value = Read-Host 'Oeffentliche Zeile ssh-ed25519 ... einfuegen' }
    if ($Value.Trim() -notmatch '^ssh-ed25519 (AAAA[A-Za-z0-9+/]{64})(?:\s.*)?$') { throw 'ED25519 Public Key erwartet' }
    $blob = $Matches[1]
    if (!$blob.StartsWith('AAAAC3NzaC1lZDI1NTE5AAAAI')) { throw 'Kein ED25519-Key' }
    return "ssh-ed25519 $blob"
}
function Enable-HWSSH([string]$Part) {
    Write-Host "Pruefe, ob OpenSSH $Part installiert ist ..."
    $feature = Get-WindowsCapability -Online -Name "OpenSSH.$Part~~~~0.0.1.0"
    if ($feature.State -ne 'Installed') {
        Write-Host "Windows installiert OpenSSH $Part. Das kann mehrere Minuten dauern, auch ohne sichtbaren Fortschritt."
        Write-Host 'Bitte das Fenster offen lassen und das Skript nicht erneut starten.'
        $result = Add-WindowsCapability -Online -Name $feature.Name
        if ($result.RestartNeeded) { throw 'Neu starten und Setup wiederholen' }
    }
}
function Set-HWAccess([string]$Path, [string]$Sid, [bool]$Folder) {
    $acl = Get-Acl -LiteralPath $Path
    $acl.SetAccessRuleProtection($true,$false)
    foreach ($rule in @($acl.Access)) { $acl.RemoveAccessRuleSpecific($rule) }
    $flags = if ($Folder) { 'ContainerInherit,ObjectInherit' } else { 'None' }
    foreach ($id in @('S-1-5-18','S-1-5-32-544',$Sid) | Select-Object -Unique) {
        $acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new(
            [Security.Principal.SecurityIdentifier]::new($id),'FullControl',$flags,'None','Allow'))
    }
    $acl.SetOwner([Security.Principal.SecurityIdentifier]::new('S-1-5-32-544'))
    Set-Acl -LiteralPath $Path -AclObject $acl
}
function Test-HWPath([string]$Path) {
    if ((Test-Path -LiteralPath $Path) -and ((Get-Item -Force -LiteralPath $Path).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw "Verknuepfung verweigert: $Path"
    }
}
function Repair-HWHostKeys {
    $root = Join-Path $env:ProgramData 'ssh'
    Test-HWPath $root
    $me = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    $trusted = @('S-1-5-18','S-1-5-32-544')
    foreach ($type in 'ed25519','ecdsa','rsa') {
        $path = Join-Path $root "ssh_host_${type}_key"
        if (!(Test-Path -LiteralPath $path -PathType Leaf)) { continue }
        Test-HWPath $path
        $acl = Get-Acl -LiteralPath $path
        $owner = $acl.GetOwner([Security.Principal.SecurityIdentifier]).Value
        $rules = $acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])
        # Only fix the interactive ssh-keygen -A pattern. Preserve custom security policies.
        if ($owner -ne $me -or $owner -in $trusted) { continue }
        $custom = @($rules | Where-Object {
            $_.IsInherited -or $_.AccessControlType -ne 'Allow' -or
            ($_.IdentityReference.Value -notin $trusted -and $_.IdentityReference.Value -ne $me)
        })
        if ($custom.Count) { Write-Warning "Eigene Berechtigungen bleiben erhalten: $path"; continue }
        Set-HWAccess $path 'S-1-5-18' $false
        Write-Host "Hostschluessel geschuetzt: $type"
    }
}
function Start-HWServer {
    $service = Get-Service -Name sshd -ErrorAction Stop
    if ($service.Status -ne 'Running') {
        Repair-HWHostKeys
        $exe = Join-Path $bin 'sshd.exe'
        & $exe -t
        if ($LASTEXITCODE -ne 0) { throw "OpenSSH-Konfiguration pruefen: sshd -t meldet Fehler $LASTEXITCODE" }
        try {
            Set-Service -Name sshd -StartupType Automatic
            Start-Service -Name sshd -ErrorAction Stop
            $service.WaitForStatus('Running',[TimeSpan]::FromSeconds(10))
        } catch {
            $reason = $_.Exception.GetBaseException().Message
            $events = @(Get-WinEvent -FilterHashtable @{LogName='OpenSSH/Operational'; StartTime=(Get-Date).AddMinutes(-2); Level=1,2,3} -MaxEvents 3 -ErrorAction SilentlyContinue)
            foreach ($event in $events) { Write-Warning $event.Message }
            $listener = Get-NetTCPConnection -LocalPort 22 -State Listen -ErrorAction SilentlyContinue
            if ($listener) { Write-Warning "TCP 22 bereits belegt, PID: $($listener.OwningProcess)" }
            throw "OpenSSH-Start fehlgeschlagen: $reason. Ereignisanzeige: OpenSSH/Operational und System pruefen."
        }
    }
    $service.Refresh()
    if ($service.Status -ne 'Running') { throw 'OpenSSH wurde wieder beendet. Ereignisanzeige pruefen.' }
    Write-Host 'OpenSSH (sshd) laeuft. In Symcon aktualisieren und Rechner erstellen oder Messung starten.'
}
function Get-HWLegacyMeasurement {
    $script = @'
$ErrorActionPreference = 'Stop'
$m = Get-CimInstance Win32_OperatingSystem -OperationTimeoutSec 5
$d = Get-CimInstance Win32_LogicalDisk -Filter "DeviceID='$($m.SystemDrive)'" -OperationTimeoutSec 5
$c = Get-CimInstance Win32_PerfFormattedData_PerfOS_Processor -Filter "Name='_Total'" -OperationTimeoutSec 5
if ($null -eq $c.PercentProcessorTime -or !$d.Size -or $null -eq $d.FreeSpace -or !$m.TotalVisibleMemorySize -or $null -eq $m.FreePhysicalMemory) { throw 'CIM' }
@{
    OS = 'windows'
    CPU = $c.PercentProcessorTime
    RAM = 100 * (1 - $m.FreePhysicalMemory / $m.TotalVisibleMemorySize)
    Disk = 100 * (1 - $d.FreeSpace / $d.Size)
    Uptime = [math]::Floor(($m.LocalDateTime - $m.LastBootUpTime).TotalSeconds)
} | ConvertTo-Json -Compress
'@
    return 'powershell.exe -NoProfile -NonInteractive -EncodedCommand ' + [Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($script))
}
function Get-HWMeasurement {
    $script = @'
$ErrorActionPreference='Stop'
[Console]::OutputEncoding=[Text.UTF8Encoding]::new($false)
$rows=[Collections.ArrayList]::new()
function Metric($id,$label,$unit,$v) {
    if ($null -ne $v -and "$v".Trim() -ne '') {
        [void]$rows.Add(@("$id","$label","$unit",$v))
    }
}
function query($class) {
    try { Get-CimInstance $class -OperationTimeoutSec 3 -ErrorAction Stop } catch {}
}
function space($id,$name,$total,$free) {
    if ($total -gt 0) {
        Metric "$id.size" "$name gesamt" GiB ($total/1GB)
        if ($null -ne $free) {
            Metric "$id.free" "$name frei" GiB ($free/1GB)
            Metric "$id.used" "$name belegt" GiB (($total-$free)/1GB)
            Metric "$id.pct" "$name Belegung" '%' (100*(1-$free/$total))
        }
    }
}
$o=query Win32_OperatingSystem
$cpu=query Win32_PerfFormattedData_PerfOS_Processor
$total=$cpu | Where-Object Name -eq '_Total'
$drives=query Win32_LogicalDisk
$root=$drives | Where-Object DeviceID -eq $o.SystemDrive
if (!$root.Size -or $null -eq $root.FreeSpace -or !$o.TotalVisibleMemorySize -or $null -eq $o.FreePhysicalMemory -or $null -eq $total.PercentProcessorTime) { throw 'CIM' }
Metric os Betriebssystem '' "$($o.Caption) $($o.Version) $($o.OSArchitecture)"
Metric host Rechnername '' $o.CSName
Metric tasks Prozesse '' $o.NumberOfProcesses
foreach ($pc in query Win32_ComputerSystem) {
    Metric model Modell '' "$($pc.Manufacturer) $($pc.Model)"
    Metric cores 'Logische Prozessoren' '' $pc.NumberOfLogicalProcessors
}
foreach ($p in query Win32_Processor) {
    $n=$p.DeviceID
    Metric "$n.model" "$n Modell" '' $p.Name
    Metric "$n.mhz" "$n Takt" MHz $p.CurrentClockSpeed
    Metric "$n.max" "$n Max. Takt" MHz $p.MaxClockSpeed
    Metric "$n.cores" "$n Kerne" '' $p.NumberOfCores
}
foreach ($c in $cpu) {
    if ($c.Name -ne '_Total') { Metric "core.$($c.Name)" "CPU $($c.Name) Last" '%' $c.PercentProcessorTime }
}
space ram RAM ($o.TotalVisibleMemorySize*1KB) ($o.FreePhysicalMemory*1KB)
space virt 'Virtueller Speicher' ($o.TotalVirtualMemorySize*1KB) ($o.FreeVirtualMemory*1KB)
foreach ($d in $drives) {
    if ($d.DriveType -in 2,3,6) {
        $n=$d.DeviceID
        space "vol.$n" "Laufwerk $n $($d.VolumeName)" $d.Size $d.FreeSpace
        Metric "vol.$n.fs" "$n Dateisystem" '' $d.FileSystem
    }
}
foreach ($d in query Win32_Volume) {
    if (!$d.DriveLetter -and $d.DriveType -in 2,3,6) {
        space $d.DeviceID "Volume $($d.Name) $($d.Label)" $d.Capacity $d.FreeSpace
    }
}
foreach ($d in query Win32_DiskDrive) {
    $n="Disk $($d.Index)"
    $id="disk.$($d.DeviceID)"
    Metric "$id.model" "$n Modell" '' $d.Model
    Metric "$id.state" "$n Status" '' $d.Status
    Metric "$id.parts" "$n Partitionen" '' $d.Partitions
    if ($d.Size) { Metric "$id.size" "$n Groesse" GiB ($d.Size/1GB) }
}
foreach ($d in query Win32_DiskPartition) {
    Metric "part.$($d.DeviceID)" "Partition $($d.DeviceID) $($d.Type)" GiB ($d.Size/1GB)
}
foreach ($d in query Win32_PerfFormattedData_PerfDisk_PhysicalDisk) {
    $n=$d.Name
    Metric "io.$n.r" "Disk $n Lesen" 'MiB/s' ($d.DiskReadBytesPersec/1MB)
    Metric "io.$n.w" "Disk $n Schreiben" 'MiB/s' ($d.DiskWriteBytesPersec/1MB)
    Metric "io.$n.q" "Disk $n Queue" '' $d.CurrentDiskQueueLength
}
foreach ($i in query Win32_PerfFormattedData_Tcpip_NetworkInterface) {
    $n=$i.Name
    Metric "net.$n.rx" "$n Empfang" 'Mbit/s' ($i.BytesReceivedPersec*8/1e6)
    Metric "net.$n.tx" "$n Senden" 'Mbit/s' ($i.BytesSentPersec*8/1e6)
    Metric "net.$n.link" "$n Bandbreite" 'Mbit/s' ($i.CurrentBandwidth/1e6)
}
foreach ($i in query Win32_VideoController) {
    Metric "gpu.$($i.DeviceID)" "$($i.DeviceID) Grafik" '' $i.Name
}
$gpu=@{}
foreach ($i in query Win32_PerfFormattedData_GPUPerformanceCounters_GPUEngine) {
    if ($i.Name -match 'phys_(\d+)_eng_(\d+)_engtype_(.+)$') {
        $engine=$Matches[1]+' '+$Matches[3]+' '+$Matches[2]
        $gpu[$engine]+=[double]$i.UtilizationPercentage
    }
}
foreach ($k in $gpu.Keys) { Metric "gpu.$k" "GPU $k" '%' ([math]::Min(100.0,[double]$gpu[$k])) }
foreach ($i in query Win32_Battery) {
    Metric "battery.$($i.DeviceID)" "$($i.DeviceID) Akku" '%' $i.EstimatedChargeRemaining
}
try {
    foreach ($i in Get-CimInstance -Namespace root/wmi -ClassName MSAcpi_ThermalZoneTemperature -OperationTimeoutSec 3) {
        if ($i.CurrentTemperature -gt 0) { Metric "zone.$($i.InstanceName)" "ACPI $($i.InstanceName)" 'C' ($i.CurrentTemperature/10-273.15) }
    }
} catch {}
try {
    foreach ($i in Get-PhysicalDisk -ErrorAction Stop) {
        $id="physical.$($i.DeviceId)"
        $n="Disk $($i.DeviceId) $($i.FriendlyName)"
        Metric "$id.health" "$n Zustand" '' "$($i.HealthStatus)"
        Metric "$id.size" "$n Groesse" GiB ($i.Size/1GB)
        try {
            $s=$i | Get-StorageReliabilityCounter -ErrorAction Stop
            Metric "$id.temp" "$n Temperatur" 'C' $s.Temperature
            Metric "$id.wear" "$n Verschleiss" '%' $s.Wear
            Metric "$id.hours" "$n Betriebsstunden" h $s.PowerOnHours
        } catch {}
    }
} catch {}
@{OS='windows';CPU=$total.PercentProcessorTime;RAM=100*(1-$o.FreePhysicalMemory/$o.TotalVisibleMemorySize)
Disk=100*(1-$root.FreeSpace/$root.Size);Uptime=[math]::Floor(($o.LocalDateTime-$o.LastBootUpTime).TotalSeconds)
Sensors=$rows} | ConvertTo-Json -Depth 5 -Compress
'@
    $bytes = [Text.Encoding]::UTF8.GetBytes($script.Replace("`r",''))
    $memory = [IO.MemoryStream]::new()
    $gzip = [IO.Compression.GZipStream]::new($memory,[IO.Compression.CompressionMode]::Compress)
    $gzip.Write($bytes,0,$bytes.Length)
    $gzip.Dispose()
    $payload = [Convert]::ToBase64String($memory.ToArray())
    $memory.Dispose()
    $wrapper = "&([scriptblock]::Create([IO.StreamReader]::new([IO.Compression.GZipStream]::new([IO.MemoryStream]::new([Convert]::FromBase64String('$payload')),[IO.Compression.CompressionMode]0)).ReadToEnd()))"
    $command = 'powershell.exe -NoProfile -NonInteractive -EncodedCommand ' + [Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($wrapper))
    if ($command.Length -gt 7980) { throw 'Messbefehl zu lang' }
    return $command
}
function New-HWAnswer([byte[]]$Query,[string]$Nonce,[string]$Text) {
    $ascii = [Text.Encoding]::ASCII
    [byte[]]$prefix = $Query[0,1] + @(132,0,0,1,0,1,0,0,0,2) + $Query[12..($Query.Length-1)]
    [byte[]]$owner = 192,($prefix.Length+12)
    [byte[]]$inst = @(32) + $ascii.GetBytes($Nonce)
    [byte[]]$ptr = @(192,12,0,12,0,1,0,0,0,5,0,35) + $inst + @(192,12)
    [byte[]]$srv = $owner + @(0,33,0,1,0,0,0,5,0,46,0,0,0,0,194,73) + $inst + @(5) + $ascii.GetBytes('local') + @(0)
    [byte[]]$txt = $owner + @(0,16,0,1,0,0,0,5,0,($Text.Length+1),$Text.Length) + $ascii.GetBytes($Text)
    return ,([byte[]]($prefix + $ptr + $srv + $txt))
}
function Wait-HWPair([string]$HostKey) {
    $nonce = [Guid]::NewGuid().ToString('N')
    $ascii = [Text.Encoding]::ASCII
    $txt = "HWM1|windows|$env:COMPUTERNAME|$nonce|" + $HostKey.Split(' ')[1]
    [byte[]]$question = @(0,0,0,1,0,0,0,0,0,0,10) + $ascii.GetBytes('_hwmonitor') + @(4) + $ascii.GetBytes('_udp') + @(5) + $ascii.GetBytes('local') + @(0,0,12,0,1)
    $suffix = [Convert]::ToBase64String($question)
    $dns = [Net.Sockets.UdpClient]::new()
    $pair = [Net.Sockets.UdpClient]::new()
    $rule = "HWMonitor-Setup-$nonce"
    try {
        $dns.ExclusiveAddressUse = $false
        $dns.Client.SetSocketOption([Net.Sockets.SocketOptionLevel]::Socket,[Net.Sockets.SocketOptionName]::ReuseAddress,$true)
        $dns.Client.Bind([Net.IPEndPoint]::new([Net.IPAddress]::Any,5353))
        $dns.JoinMulticastGroup([ipaddress]'224.0.0.251')
        foreach ($adapter in [Net.NetworkInformation.NetworkInterface]::GetAllNetworkInterfaces()) {
            if ($adapter.OperationalStatus -ne 'Up' -or !$adapter.SupportsMulticast) { continue }
            foreach ($addr in $adapter.GetIPProperties().UnicastAddresses) {
                if ($addr.Address.AddressFamily -ne 'InterNetwork') { continue }
                try { $dns.JoinMulticastGroup([ipaddress]'224.0.0.251',$addr.Address) } catch [Net.Sockets.SocketException] {}
            }
        }
        $pair.Client.Bind([Net.IPEndPoint]::new([Net.IPAddress]::Any,49737))
        New-NetFirewallRule -Name $rule -DisplayName 'HW Monitor Setup' -Direction Inbound -Protocol UDP -LocalPort 5353,49737 -RemoteAddress LocalSubnet -Profile Private,Domain -Program (Get-Process -Id $PID).Path -Action Allow | Out-Null
        Write-Host 'Im HW Monitor Konfigurator aktualisieren und Verbinden waehlen. Abbruch mit Strg+C.'
        $peer = [Net.IPEndPoint]::new([Net.IPAddress]::Any,0)
        while ($true) {
            foreach ($socket in @($pair,$dns)) {
                if (!$socket.Client.Poll(30000,[Net.Sockets.SelectMode]::SelectRead)) { continue }
                $data = $socket.Receive([ref]$peer)
                $ip = $peer.Address.ToString()
                if ($ip -notmatch '^(10|192\.168|172\.(1[6-9]|2[0-9]|3[01]))\.') { continue }
                if ($socket -eq $dns -or ($data.Length -eq ($question.Length+2))) {
                    if ($data.Length -eq ($question.Length+2) -and [Convert]::ToBase64String($data,2,$question.Length) -ceq $suffix) {
                        $answer = New-HWAnswer $data $nonce $txt
                        [void]$socket.Send($answer,$answer.Length,$peer)
                        Write-Host "Suchanfrage von $ip beantwortet."
                    }
                    continue
                }
                $msg = $ascii.GetString($data)
                if ($msg -cnotmatch '^HWM1\|([a-f0-9]{32})\|([0-9.]+)\|(ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-P][a-zA-Z0-9+/]{42})\z') { continue }
                if ($Matches[1] -cne $nonce -or $Matches[2] -ne $ip) { continue }
                $public = $Matches[3]
                $sha = [Security.Cryptography.SHA256]::Create()
                try { $code = ([BitConverter]::ToString($sha.ComputeHash($ascii.GetBytes("$msg|$HostKey")))).Replace('-','').Substring(0,12) }
                finally { $sha.Dispose() }
                if ((Read-Host "Symcon $ip | Pruefcode $code | Nur bei gleichem Code im Konfigurator mit J bestaetigen") -ne 'J') { throw 'Abgebrochen' }
                return @{Address=$ip;Public=$public}
            }
        }
    } finally {
        $pair.Dispose()
        $dns.Dispose()
        Remove-NetFirewallRule -Name $rule -ErrorAction SilentlyContinue
    }
}
if ($Rolle -eq 'Pruefen') {
    if ($PublicKey) { Read-HWKey $PublicKey }
    Write-Host 'Messbefehl geprueft, Zeichen:' (Get-HWMeasurement).Length
    Get-Command ssh.exe,ssh-keygen.exe -ErrorAction SilentlyContinue
    return
}
if (!([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw '64-Bit Windows PowerShell als Administrator starten'
}
if (!$Rolle) {
    $Rolle = 'Koppeln'
    if (Test-Path -LiteralPath "$env:SystemDrive\Users\hwmonitor\.ssh\authorized_keys" -PathType Leaf) {
        $Rolle = 'Aktualisieren'
    }
}
if ($Rolle -eq 'Aktualisieren') {
    $account = Get-LocalUser -Name hwmonitor
    if ($account.Description -ne 'HW Monitor SSH 3.0') { throw 'Kein verwaltetes HW Monitor Konto' }
    $profilePath = "$env:SystemDrive\Users\hwmonitor"
    $auth = "$profilePath\.ssh\authorized_keys"
    foreach ($p in @($profilePath,"$profilePath\.ssh",$auth)) { Test-HWPath $p }
    $old = (Get-Content -LiteralPath $auth -Raw).Trim()
    if ($old -cnotmatch '^from="([0-9.]+)",restrict,command="([^"]+)" (ssh-ed25519 [A-Za-z0-9+/]+)$') { throw 'Fremder SSH-Eintrag bleibt erhalten' }
    $address = $Matches[1]
    $cmd = $Matches[2]
    $pub = Read-HWKey $Matches[3]
    $next = Get-HWMeasurement
    if ($cmd -ceq $next) { Write-Host 'Messbefehl bereits aktuell.'; Start-HWServer; return }
    $legacy=Get-HWLegacyMeasurement
    $source=[Text.Encoding]::Unicode.GetString([Convert]::FromBase64String($legacy.Split(' ')[-1])).Replace("`r",'')
    $oldPrefix='powershell.exe -NoProfile -NonInteractive -EncodedCommand '
    $known=@($source,$source.Replace("`n","`r`n")) | ForEach-Object { $oldPrefix+[Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($_)) }
    if ($cmd -cnotin $known) { throw 'Unbekannter Messbefehl bleibt erhalten' }
    $record = 'from="' + $address + '",restrict,command="' + $next + '" ' + $pub
    Set-Content -LiteralPath $auth -Encoding ascii -Value $record
    Start-HWServer
    Write-Host 'Messbefehl aktualisiert. In Symcon Jetzt aktualisieren und Instanz neu oeffnen.'
    return
}
if ($Rolle -eq 'Server') {
    Enable-HWSSH Client
    if (!$Dienstkonto) {
        $services = @(Get-CimInstance Win32_Service | Where-Object { $_.Name -match 'symcon' -or $_.DisplayName -match 'symcon' })
        if ($services.Count -ne 1) { throw 'Dienstkonto mit -Dienstkonto angeben, z.B. LocalSystem' }
        $Dienstkonto = $services[0].StartName
    }
    $sid = if ($Dienstkonto -eq 'LocalSystem') { 'S-1-5-18' } else {
        [Security.Principal.NTAccount]::new(($Dienstkonto -replace '^\.\\',"$env:COMPUTERNAME\")).Translate([Security.Principal.SecurityIdentifier]).Value
    }
    foreach ($p in @($dir,$key,"$key.pub",$known)) { Test-HWPath $p }
    if (!(Test-Path $dir)) { New-Item -ItemType Directory -Path $dir | Out-Null }
    Set-HWAccess $dir $sid $true
    if (!(Test-Path $key) -and !(Test-Path "$key.pub")) {
        $job = Start-Process "$bin\ssh-keygen.exe" -ArgumentList ('-q -t ed25519 -N "" -f "' + $key + '"') -WindowStyle Hidden -PassThru -Wait
        if ($job.ExitCode) { throw 'Schluesselerstellung fehlgeschlagen' }
    }
    if (!(Test-Path $key) -or !(Test-Path "$key.pub")) { throw 'Schluesselpaar unvollstaendig. Keine Datei ersetzt.' }
    if (!(Test-Path $known)) { New-Item -ItemType File -Path $known | Out-Null }
    foreach ($p in @($key,"$key.pub",$known)) { Set-HWAccess $p $sid $false }
    Write-Host "Dienst: $Dienstkonto | Schluessel: $key | Hostdatei: $known"
    Write-Host 'Diese Zeile auf dem Ziel eingeben:'
    Read-HWKey (Get-Content "$key.pub" -Raw)
    return
}
$autoPair = $Rolle -eq 'Koppeln'
if ($autoPair) {
    $previous = Get-NetFirewallRule -Name OpenSSH-Server-In-TCP -ErrorAction SilentlyContinue
    Enable-HWSSH Server
    $hostFile = "$env:ProgramData\ssh\ssh_host_ed25519_key.pub"
    if (!(Test-Path $hostFile)) { & "$bin\ssh-keygen.exe" -A }
    Repair-HWHostKeys
    $session = Wait-HWPair (Read-HWKey (Get-Content $hostFile -Raw))
    $Adresse = $session.Address
    $PublicKey = $session.Public
    $Rolle = 'Ziel'
}
if ($Rolle -notin @('Ziel','Verbinden')) { throw 'Unbekannte Rolle' }
if (!$Adresse) { $Adresse = Read-Host 'Ziel-Modus: IPv4 des Symcon-Servers | Verbinden: IPv4 des Zielrechners' }
if ($Adresse -notmatch '^\d{1,3}(\.\d{1,3}){3}$' -or ([ipaddress]$Adresse).ToString() -ne $Adresse) { throw 'IPv4 pruefen' }
$pub = Read-HWKey $PublicKey
if ($Rolle -eq 'Verbinden') {
    foreach ($p in @($dir,$key,$known)) { Test-HWPath $p; if (!(Test-Path $p)) { throw 'Zuerst Server ausfuehren' } }
    $line = "$Adresse $pub"
    $old = @(Get-Content $known | Where-Object { $_ -like "$Adresse *" })
    if ($old.Count -and $old -notcontains $line) { throw 'Hostkey abweichend! Direkt am Ziel pruefen.' }
    if (!$old.Count) { Add-Content -Encoding ascii -Path $known -Value $line }
    $json = & "$bin\ssh.exe" -F none -n -T -o BatchMode=yes -o ConnectTimeout=5 -o StrictHostKeyChecking=yes -o IdentitiesOnly=yes -o "UserKnownHostsFile=$known" -i $key "hwmonitor@$Adresse" hw-monitor
    if ($LASTEXITCODE) { throw 'SSH-Test fehlgeschlagen' }
    $data = $json | ConvertFrom-Json
    if ($null -eq $data.CPU -or $null -eq $data.Uptime) { throw 'Messung unvollstaendig' }
    if ($data.OS -in @('windows','linux')) {
        $tagLine = "# HWMonitor $Adresse $($data.OS) $($pub.Split(' ')[1])"
        if (@(Get-Content $known) -notcontains $tagLine) { Add-Content -Encoding ascii -Path $known -Value $tagLine }
    }
    $data
    return
}
$account = Get-LocalUser -Name hwmonitor -ErrorAction SilentlyContinue
$tag = 'HW Monitor SSH 3.0'
if ($account -and $account.Description -ne $tag) { throw 'Vorhandener Benutzer hwmonitor bleibt unveraendert. Manuelle Anleitung verwenden.' }
if (!$autoPair) {
$previous = Get-NetFirewallRule -Name OpenSSH-Server-In-TCP -ErrorAction SilentlyContinue
Enable-HWSSH Server
}
if (!$previous) {
    $rule = Get-NetFirewallRule -Name OpenSSH-Server-In-TCP -ErrorAction SilentlyContinue
    if ($rule) { Set-NetFirewallRule -Name OpenSSH-Server-In-TCP -RemoteAddress $Adresse }
    elseif (!(Get-NetFirewallRule -Name HWMonitorSSH -ErrorAction SilentlyContinue)) { New-NetFirewallRule -Name HWMonitorSSH -DisplayName 'HW Monitor SSH' -Direction Inbound -LocalPort 22 -Protocol TCP -Action Allow -RemoteAddress $Adresse | Out-Null }
} else { Write-Warning 'Bestehende Firewallregel bleibt erhalten. Quell-IP pruefen.' }
if (!$account) {
    if (Test-Path "$env:SystemDrive\Users\hwmonitor") { throw 'Vorhandenes Benutzerprofil manuell pruefen' }
    $bytes = New-Object byte[] 40
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    $password = ConvertTo-SecureString ('Aa1!' + [Convert]::ToBase64String($bytes)) -AsPlainText -Force
    $account = New-LocalUser -Name hwmonitor -Password $password -Description $tag -PasswordNeverExpires
}
$sid = $account.SID.Value
foreach ($group in @('S-1-5-32-545','S-1-5-32-558')) {
    if (!(Get-LocalGroupMember -SID $group | Where-Object { $_.SID.Value -eq $sid })) {
        Add-LocalGroupMember -SID $group -Member $account
    }
}
$profilePath = "$env:SystemDrive\Users\hwmonitor"
$sshDir = "$profilePath\.ssh"
$auth = "$sshDir\authorized_keys"
foreach ($p in @($profilePath,$sshDir,$auth)) { Test-HWPath $p }
if (!(Test-Path $sshDir)) { New-Item -ItemType Directory -Path $sshDir -Force | Out-Null }
Set-HWAccess $sshDir $sid $true
$record = 'from="' + $Adresse + '",restrict,command="' + (Get-HWMeasurement) + '" ' + $pub
if ((Test-Path $auth) -and (Get-Content $auth -Raw).Trim() -ne $record) { throw 'Andere authorized_keys vorhanden. Bitte manuell pruefen.' }
if (!(Test-Path $auth)) { Set-Content -Encoding ascii -Path $auth -Value $record }
Set-HWAccess $auth $sid $false
Start-HWServer
$hostLine = Read-HWKey (Get-Content "$env:ProgramData\ssh\ssh_host_ed25519_key.pub" -Raw)
if ($autoPair) {
    Write-Host 'Fertig. Im Konfigurator aktualisieren und Rechner erstellen.'
} else {
    Write-Host 'Hostkey fuer Verbinden auf dem Symcon-Server:'
    $hostLine
}
