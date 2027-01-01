#requires -Version 5.1
# HW Monitor: als Administrator lokal ausfuehren. Keine privaten Schluessel kopieren!
# Server erstellt/verwendet nas. Ziel akzeptiert nur die Messung. Verbinden pinnt den Hostkey.
param([ValidateSet('Server','Ziel','Verbinden','Pruefen')][string]$Rolle,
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
    $feature = Get-WindowsCapability -Online -Name "OpenSSH.$Part~~~~0.0.1.0"
    if ($feature.State -ne 'Installed') {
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
function Get-HWMeasurement {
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
$pairSecret = ''
# HW_PAIR
if (!$Rolle) { $Rolle = Read-Host 'Server, Ziel, Verbinden oder Pruefen' }
if ($Rolle -eq 'Pruefen') {
    if ($PublicKey) { Read-HWKey $PublicKey }
    Write-Host 'Messbefehl geprueft, Zeichen:' (Get-HWMeasurement).Length
    Get-Command ssh.exe,ssh-keygen.exe -ErrorAction SilentlyContinue
    return
}
if (!([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw '64-Bit Windows PowerShell als Administrator starten'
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
$previous = Get-NetFirewallRule -Name OpenSSH-Server-In-TCP -ErrorAction SilentlyContinue
Enable-HWSSH Server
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
Set-Service sshd -StartupType Automatic
Start-Service sshd
$hostLine = Read-HWKey (Get-Content "$env:ProgramData\ssh\ssh_host_ed25519_key.pub" -Raw)
if (!$pairSecret) {
    Write-Host 'Hostkey fuer Verbinden auf dem Symcon-Server:'
    $hostLine
    return
}
# Select the local address used to reach Symcon. No UDP data is sent.
$route = [Net.Sockets.UdpClient]::new()
try {
    $route.Connect($Adresse,3777)
    $ip = $route.Client.LocalEndPoint.Address.ToString()
} finally { $route.Dispose() }
$name = $env:COMPUTERNAME
$hmac = [Security.Cryptography.HMACSHA256]::new([Text.Encoding]::ASCII.GetBytes($pairSecret))
try {
    $message = "$ip|$name|$hostLine"
    $signature = [Convert]::ToBase64String($hmac.ComputeHash([Text.Encoding]::ASCII.GetBytes($message)))
    $expected = [Convert]::ToBase64String($hmac.ComputeHash([Text.Encoding]::ASCII.GetBytes("ok|$message")))
} finally { $hmac.Dispose() }
$body = @{ip=$ip; name=$name; hostkey=$hostLine; mac=$signature} | ConvertTo-Json -Compress
try {
    $reply = Invoke-RestMethod -Method Post -Uri $callback -Body $body -ContentType 'application/json' -TimeoutSec 10 -MaximumRedirection 0
    if ($reply.proof -cne $expected) { throw 'Keine Bestaetigung' }
} catch {
    throw "SSH eingerichtet, Anmeldung nicht bestaetigt. In Symcon aktualisieren. Falls der PC fehlt: TCP 3777 zu $Adresse pruefen und ein neues Skript herunterladen."
}
Write-Host "Anmeldung von $name ($ip) bestaetigt. Im HW Monitor Konfigurator aktualisieren, PC auswaehlen und erstellen. Diese Datei loeschen."
