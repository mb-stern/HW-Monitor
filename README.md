# HW Monitor 3.0 für IP-Symcon

Ein Rechner pro Instanz, eine gemeinsame HTML-Übersicht. Der Symcon-Server kann unter Windows oder Linux laufen. Lokal sind keine SSH-Zugangsdaten nötig. Für entfernte Rechner verwendet das Modul den OpenSSH-Client des Symcon-Servers und den SSH-Dienst des Zielrechners. Es wird kein Monitoring-Agent installiert.

## Geräte finden – ohne Routerzugang

Der **HW Monitor Configurator** liest beim Öffnen bzw. Aktualisieren vorhandene Informationen. Zum Start sind keine Router-Zugangsdaten nötig. Unter **Geräteerkennung und Filter** kannst du einzelne Quellen und Filter anpassen.

| Herkunft | Aussage |
|---|---|
| Eingerichtet | Bestehende Instanz mit ihrer ID, einschließlich Libre Hardware Monitor |
| Nachbartabelle | Windows `arp.exe -a` oder Linux `/proc/net/arp` des Symcon-Servers. Eine lokale IPv4 und ggf. MAC sind bekannt. |
| known_hosts | SSH-Hostschlüssel für eine IPv4 in der eingestellten Datei. Das neue Setup ergänzt nach erfolgreicher Messung die Zuordnung zu Windows oder Linux. |
| Geräteliste | Optionale Symcon-Stringvariable aus einer vorhandenen Automation oder einem beliebigen Router |
| FRITZ!Box | Optionaler TR-064-Import, standardmäßig deaktiviert |

Die Nachbartabelle enthält nur kürzlich bekannte Geräte im lokalen Netz, darunter auch Drucker und andere Geräte. Ein Eintrag bestätigt weder Erreichbarkeit noch Betriebssystem. Schlafende Rechner, andere VLANs und Hosts ohne kürzlichen Kontakt können fehlen. Es gibt keinen automatischen Portscan und keine Anmeldung an unbekannten Geräten. Automatisch importiert werden private IPv4-Adressen aus 10/8, 172.16/12 und 192.168/16. Für andere Adressen und DNS-Namen die manuelle Liste verwenden.

**So richtest du einen Rechner ein**

1. Den Konfigurator öffnen und **Aktualisieren**. Für Symcon selbst und die Übersicht gibt es eigene Vorschläge.
2. Bei **Quelle wählen** entscheidest du beim Erstellen zwischen Windows SSH, Linux SSH und Libre. Bei mehreren gemeldeten Diensten zeigt Symcon die verfügbaren Varianten zur Auswahl. Sind beide Dienste eingerichtet, dürfen SSH und Libre am selben Rechner eigene Instanzen haben. Bei Libre ist 8085 der Startwert. Danach die gewünschten Sensoren in der Instanz auswählen.
3. Für SSH das [Setup](setup/README.md) ausführen. Der Zielrechner sendet während **Verbinden** sein Betriebssystem mit den Messdaten zurück. Der Client speichert die Zuordnung als Kommentar in der Hostdatei. Sie gilt nur für diesen Hostschlüssel. Die SSH-Verbindung geht vom Symcon-Server aus. Es gibt keinen dauerhaften Sender und keinen zusätzlichen eingehenden Dienst auf dem Symcon-Server.
4. **Übernehmen** und den Konfigurator neu öffnen. Für bereits bekannte SSH-Ziele ohne OS-Kennung zwischen Windows und Linux wählen. Gehashte Hostnamen und Einträge mit abweichendem Port werden aus der Hostdatei nicht automatisch importiert. Die manuelle Liste bleibt nutzbar.
5. Unter **Ausblenden** z. B. `192.168.1.15, 02:11:22:33:44:55` eintragen. **Ausgeblendete Geräte wieder anzeigen** hebt die Sperrliste vorübergehend auf. Die Offline-Filterung bezieht sich nur auf explizit gemeldete Statuswerte. Geräte mit unbekanntem Status bleiben sichtbar. Die Filter löschen keine Instanzen und stoppen keine Abfrage.
6. In jeder Rechnerinstanz bestimmt **In Gesamtübersicht anzeigen**, ob die gemeinsame Kachel den Rechner beim nächsten Aktualisieren einbezieht. Standardmäßig sind alle enthalten.

Neue Vorschläge übernehmen die MAC, sofern bekannt. Bei bestehenden Instanzen lässt sie sich manuell ergänzen. Eine eindeutige neue IP zur gespeicherten MAC erzeugt einen Hinweis. IP-Adresse und SSH-Vertrauen werden aus Sicherheitsgründen nicht automatisch umgeschrieben. MAC-Adressen können wechseln oder mehrfach vorkommen.

### Optionale externe Geräteliste

Eine vorhandene Symcon-Stringvariable unter **Geräteerkennung und Filter** auswählen. Der Inhalt kann eine JSON-Liste, ein JSON-Objekt mit `devices` oder eine Hosts-XML mit `Item` und `IPAddress`, `HostName`, `MACAddress`, `Active` sein. Nur die IP ist Pflicht. Beispiel mit zwei Quellen auf demselben Rechner:

```json
[
  {"ip":"192.168.1.15","name":"Büro","mac":"02:11:22:33:44:55","online":true,"services":["windows","libre"]},
  {"ip":"192.168.1.16","name":"NAS","services":["linux"]},
  {"ip":"192.168.1.17","name":"Werkstatt","online":false}
]
```

Zulässige Quellen sind `windows`, `linux`, `ssh` (OS unbekannt) und `libre`. Für dieselbe IP werden Quellen zusammengeführt. Explizite Angaben der Importvariable haben Vorrang bei Name und Status. Die Geräteliste enthält keine privaten Schlüssel oder Passwörter.

Bei Bedarf zusätzlich **FRITZ!Box TR-064** aktivieren. Lokale Box-IP sowie Benutzer mit Leseberechtigung für die Heimnetzliste angeben. Der Zugriff für Anwendungen muss auf der Box freigegeben sein. Benötigt werden PHP-cURL und DOM. Nur in vertrauenswürdigen Netzen einsetzen. HTTP Digest auf Port 49000 verschlüsselt die Geräteliste nicht. Zugangsdaten sind Teil der Symcon-Konfiguration. Bei einem Fehler bleiben die anderen Quellen verfügbar.

## Empfohlener Einstieg mit Konfigurator

[Installationsskripte mit Schritt-für-Schritt-Anleitung für Windows und Linux](setup/README.md)

Nach dem Update auf **development** einmal die Instanz **HW Monitor Configurator** anlegen. Sie listet **alle bereits in dieser Bibliothek eingerichteten Libre-Hardware-Monitor-Instanzen** mit Adresse, Port und bisheriger Instanz-ID. Die Erkennung erfolgt beim Öffnen des Formulars. Die bestehenden Instanzen werden weder kopiert noch umkonfiguriert. Variablen und Archivzuordnungen bleiben erhalten. Keine Suche nach noch nicht eingerichteten Libre-Servern im Netzwerk.

Für neue SSH-Rechner gemeinsame Pfade einmal oben setzen. Fehlende Rechner bei Bedarf manuell ergänzen. Bei Bedarf einen eigenen Schlüsselpfad pro Ziel verwenden. Nach Übernehmen unten die gewünschten Instanzen und **Alle Rechner** erstellen. Für die Übersicht selbst sind keine Pfade nötig. Bei bereits vorhandenen Instanzen wirken Änderungen an den Vorgaben nicht rückwirkend.

## Manuelle Einrichtung in Symcon

1. In der Modulverwaltung das Repository `https://github.com/mb-stern/HW-Monitor.git` mit Branch **development** einrichten. Bei vorhandener Bibliothek den Branch wechseln, keine zweite Kopie mit derselben ID installieren. Vor dem Test die Konfiguration sichern. Mindestversion IP-Symcon 8.1.
2. Eine Instanz **HW Monitor** erstellen, nach dem Rechner benennen und **Dieser Symcon-Server** auswählen. Übernehmen und **Jetzt aktualisieren** drücken. Das Intervall ist in Sekunden angegeben (Standard 30, 0 für manuell).
3. Für jeden weiteren Rechner eine Instanz **Windows über SSH** oder **Linux über SSH** anlegen. Die Auswahl bezeichnet das Zielsystem. Unten die IP-Adresse oder den DNS-Namen und unter **SSH-Zugang** Benutzer, SSH-Port (normalerweise 22), Schlüsseldatei und known_hosts eintragen. Der HTTP-Port gehört nur zu Libre.
4. Eine weitere Instanz mit **Gesamtübersicht** anlegen. Die Stringvariable **Hardware Monitor** (`Dashboard`, Profil `~HTMLBox`) in die Visualisierung aufnehmen. Bei Bedarf die HTMLBox-Höhe an die Anzahl der Rechner anpassen. Die Übersicht liest bei jeder Aktualisierung alle Rechnerinstanzen dieser Bibliothek aus. Weitere Übersichten werden übersprungen. Jede Rechnerinstanz hat auch eine eigene Kachel.

Bestehende Instanzen bleiben auf **Libre Hardware Monitor**. Nach einem Wechsel der Betriebsart das Formular erneut öffnen. Für verschiedene Quellen separate Instanzen verwenden. Bereits vorhandene Variablen der vorherigen Quelle werden beim Umschalten nicht automatisch bereinigt. [Libre konfigurieren und Sensoren auswählen](HW%20Monitor/README.md).

## SSH auf dem Symcon-Server vorbereiten

Alle Pfade im Formular beziehen sich auf den **Symcon-Server**. Nur der öffentliche Schlüssel mit Endung `.pub` wird auf das Ziel kopiert. Einen eigenen Schlüssel pro Ziel verwenden. Beispiele für einen Rechner namens `nas` mit IPv4-Adresse `192.168.1.50`. Adresse und Dateinamen anpassen. Unterstützt sind absolute lokale Pfade ohne Leerzeichen mit Buchstaben (ASCII), Ziffern, Punkt, Minus und Unterstrich.

### Symcon unter Windows

In PowerShell zuerst das Konto prüfen, unter dem der Symcon-Dienst läuft. Der interaktiv angemeldete Benutzer kann ein anderer sein.

```powershell
Get-CimInstance Win32_Service | Where-Object Name -Match 'symcon' | Select-Object Name,StartName
Get-Command ssh.exe,ssh-keygen.exe
```

Falls der Client fehlt, als Administrator `Add-WindowsCapability -Online -Name OpenSSH.Client~~~~0.0.1.0` ausführen. Das Modul erwartet `C:\Windows\System32\OpenSSH\ssh.exe`. Für lokale Windows-Messungen wird Windows PowerShell unter `C:\Windows\System32\WindowsPowerShell\v1.0` verwendet.

Im Dienstkonto oder durch den zuständigen Administrator einen geschützten Ordner anlegen. Das folgende Beispiel für einen **neuen** Ordner setzt ein Dienstkonto **LocalSystem** voraus. Bei anderem Konto die Zugriffsrechte an dieses Konto anpassen. Keine allgemein lesbaren privaten Schlüssel verwenden.

```powershell
$dir = 'C:\ProgramData\HWMonitor'
New-Item -ItemType Directory -Path $dir
icacls $dir /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F'
ssh-keygen -t ed25519 -f "$dir\nas"
Get-Content "$dir\nas.pub"
```

Für den unbeaufsichtigten Betrieb beide Passphrasenfragen mit Enter beantworten. Vorhandene Schlüssel nicht überschreiben. Der private Schlüssel ermöglicht den Zugriff als Zielbenutzer. Zugriff auf Verzeichnis und Sicherungen begrenzen.

### Symcon unter Linux

OpenSSH-Client installieren (Debian/Ubuntu: `sudo apt install openssh-client`). Den tatsächlichen Dienstbenutzer ermitteln und im Beispiel anstelle von `symcon` einsetzen.

```sh
sudo install -d -m 700 -o symcon /var/lib/hwmonitor
sudo -u symcon ssh-keygen -t ed25519 -f /var/lib/hwmonitor/nas
sudo -u symcon cat /var/lib/hwmonitor/nas.pub
```

Passphrase für diesen dedizierten Schlüssel leer lassen. Der Client muss unter `/usr/bin/ssh` vorhanden sein.

## Windows als SSH-Ziel

PowerShell als Administrator öffnen. Nur bei fehlender Serverkomponente installieren. Der SSH-Dienst wird für eingehende Verbindungen benötigt. Den Firewallzugriff auf die IP des Symcon-Servers begrenzen und Port 22 nicht ins Internet weiterleiten. Vor Änderungen an bestehenden Regeln andere SSH-Nutzer berücksichtigen.

```powershell
Get-WindowsCapability -Online -Name OpenSSH.Server*
# Nur wenn nicht installiert
Add-WindowsCapability -Online -Name OpenSSH.Server~~~~0.0.1.0
Set-Service sshd -StartupType Automatic
Start-Service sshd
Get-NetFirewallRule -Name OpenSSH-Server-In-TCP
ssh-keygen -lf C:\ProgramData\ssh\ssh_host_ed25519_key.pub
```

Einen lokalen Standardbenutzer `hwmonitor` mit sicherem Kennwort und ohne Administratorrechte anlegen. Für die Leistungsdaten bei Bedarf die lokale Gruppe **Leistungsüberwachungsbenutzer** verwenden. Einmal als dieser Benutzer anmelden und in dessen PowerShell den vollständigen Inhalt der Datei `nas.pub` als eine Zeile eintragen.

```powershell
New-Item -ItemType Directory -Force "$HOME\.ssh"
Add-Content -Encoding ascii -Path "$HOME\.ssh\authorized_keys" -Value 'restrict ssh-ed25519 AAAA... hier-durch-eigenen-Key-ersetzen'
Get-CimInstance Win32_OperatingSystem | Select-Object FreePhysicalMemory
Get-CimInstance Win32_PerfFormattedData_PerfOS_Processor -Filter "Name='_Total'" | Select-Object PercentProcessorTime
```

Den Teil ab `ssh-ed25519` vollständig ersetzen. Für Administratoren gilt standardmäßig ein anderer Schlüsselpfad. Die Anleitung geht von einem Standardkonto aus. [Windows OpenSSH installieren](https://learn.microsoft.com/en-us/windows-server/administration/openssh/openssh_install_firstuse) · [Schlüsselverwaltung](https://learn.microsoft.com/en-us/windows-server/administration/openssh/openssh_keymanagement).

## Linux als SSH-Ziel

Beispiel für Debian/Ubuntu mit einem neuen Benutzer. Wenn bereits ein passendes Konto existiert, den Schritt zur Benutzeranlage überspringen.

```sh
sudo apt install openssh-server
sudo systemctl enable --now ssh
sudo adduser --disabled-password --gecos "" hwmonitor
sudo install -d -m 700 -o hwmonitor -g hwmonitor /home/hwmonitor/.ssh
printf '%s\n' 'restrict ssh-ed25519 AAAA... hier-durch-eigenen-Key-ersetzen' | sudo -u hwmonitor tee -a /home/hwmonitor/.ssh/authorized_keys
sudo chmod 600 /home/hwmonitor/.ssh/authorized_keys
ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub
```

Ab `ssh-ed25519` die vollständige Zeile aus `nas.pub` einsetzen. Das Konto braucht eine funktionierende Shell, kein sudo. Benötigt werden `/bin/sh`, `awk`, `sleep`, `df`, `base64` und lesbare Dateien in `/proc`. SSH in der Firewall nur für den Symcon-Server zulassen. [Ubuntu OpenSSH](https://documentation.ubuntu.com/server/how-to/security/openssh-server/).

## Hostschlüssel prüfen und verbinden

Vom Symcon-Server aus verbinden. Genau denselben Hostnamen bzw. dieselbe IP und denselben Port wie später im Formular verwenden. Den angezeigten SHA256-Fingerabdruck mit dem **direkt am Ziel** ermittelten ED25519-Fingerabdruck vergleichen. Nur bei Übereinstimmung mit `yes` bestätigen. Bei unbekannter Änderung zuerst die Ursache klären.

Windows als Symcon-Server (PowerShell mit Zugriff auf den Schlüsselordner):

```powershell
ssh -F none -p 22 -o HostKeyAlgorithms=ssh-ed25519 -o UserKnownHostsFile=C:/ProgramData/HWMonitor/known_hosts -o IdentitiesOnly=yes -i C:/ProgramData/HWMonitor/nas hwmonitor@192.168.1.50 hostname
```

Linux als Symcon-Server:

```sh
sudo -u symcon ssh -F none -p 22 -o HostKeyAlgorithms=ssh-ed25519 -o UserKnownHostsFile=/var/lib/hwmonitor/known_hosts -o IdentitiesOnly=yes -i /var/lib/hwmonitor/nas hwmonitor@192.168.1.50 hostname
```

Der Rechnername sollte ohne Kennworteingabe erscheinen. Zur Kontrolle erneut mit zusätzlichen Optionen `-o BatchMode=yes -o StrictHostKeyChecking=yes` vor dem Benutzernamen testen. Im Formular die beiden Pfade hinter `-i` und `UserKnownHostsFile=` eintragen. Kein Passwort in Symcon speichern. Das Modul verwendet feste Messbefehle. Der SSH-Schlüssel selbst erlaubt weiterhin Shell-Befehle unter diesem Konto. `restrict` beschränkt unter anderem Weiterleitungen. Bei fester Quell-IP lässt sich zusätzlich `from="192.168.1.10",restrict` anstelle von `restrict` setzen (IP des Symcon-Servers anpassen).

## Messwerte und Fehlerdiagnose

- **CPU**, **RAM**, **Disk** in Prozent, **Uptime** in Sekunden, **Available** als Ergebnis des letzten Messversuchs. Windows verwendet CIM, Linux misst CPU über etwa eine Sekunde und RAM anhand von MemAvailable. Disk betrifft das Windows-Systemlaufwerk bzw. unter Linux das Dateisystem von `/`. Für Temperaturen oder Lüfter weiterhin Libre verwenden.
- Die Kachel markiert Werte ab 90 % orange. Bei Fehlern bleiben die letzten Zahlenvariablen erhalten, Available wird falsch. Die Übersicht zeigt den Fehler. Nach mehr als drei Intervallen (mindestens 45 Sekunden) gilt eine Messung als veraltet. Manuelle Instanzen zeigen den Zeitstempel. Nach einem Neustart ggf. manuell aktualisieren.
- Die Übersicht greift nur auf zwischengespeicherte Daten zu. Ein Fehler bedeutet nicht zwingend, dass der Rechner ausgeschaltet ist. Debug-Ausgabe der Rechnerinstanz prüfen. Bei SSH-Fehlern Benutzer, Schlüsselrechte, Hostname, Port und known_hosts unter dem Dienstkonto prüfen. Keine zusätzlichen Ausgaben in Shell-Startdateien erzeugen.
- Lokale und SSH-Abfragen benötigen PHP `proc_open`, ein beschreibbares temporäres Verzeichnis und die Berechtigung, Programme zu starten. SSH-Verbindungsaufbau maximal 5 Sekunden, Prozesslimit 12 Sekunden. Für viele Rechner Abfragen zeitlich versetzen. Bei Containern beziehen sich lokale Messwerte auf die sichtbaren Systemressourcen.
- Entwicklungstest mit PHP 8.2+ im Repository: `php -d zend.assertions=1 -d assert.exception=1 tests/smoke.php`. Der Test simuliert Symcon und drei Rechner. Reale SSH-Verbindungen separat prüfen.
