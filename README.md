# HW Monitor 3.0 für IP-Symcon

Ein Rechner pro Instanz, eine gemeinsame HTML-Übersicht. Der Symcon-Server kann unter Windows oder Linux laufen. Lokal sind keine SSH-Zugangsdaten nötig. Für entfernte Rechner verwendet das Modul den OpenSSH-Client des Symcon-Servers und den SSH-Dienst des Zielrechners. Es wird kein Monitoring-Agent installiert.

## Windows-PC direkt bei Symcon anmelden · Build 10

1. Im **HW Monitor Configurator** auf **Windows-PC hinzufügen** mit der LAN-Adresse des Symcon-Servers klicken. Bei mehreren Adressen die vom PC erreichbare auswählen. Fehlt der Knopf, das SSH-Schlüsselpaar einmalig auf dem Server mit der Rolle **Server** vorbereiten. Ein vorhandenes Paar aus `nas` und `nas.pub` kann weiterverwendet werden. Der Symcon-Dienst braucht Zugriff darauf und einen OpenSSH-Client.
2. Die persönliche Datei **HWMonitor-PC.ps1** auf dem neuen Windows-PC in der 64-Bit Windows PowerShell ISE als Administrator öffnen, prüfen und **F5** drücken. Sie richtet OpenSSH mit automatischem Start sowie das Konto `hwmonitor` für die Messung ein. Die Serveradresse und der öffentliche Schlüssel sind bereits eingetragen.
3. Nach der Bestätigung im Konfigurator **Aktualisieren**, PC-Namen und IP prüfen und **Erstellen** wählen. Die Anmeldung bleibt bis zu einer Stunde oder bis zum Neustart sichtbar. Erst nach dem Erstellen fragt Symcon die Messwerte per SSH ab. Bestehende Instanzen werden nicht überschrieben.

Die Datei ist persönlich. Nur der neueste Download pro Konfigurator ist einmalig 15 Minuten gültig. Anschließend löschen. Bei Ablauf neu herunterladen. Die normale GitHub-Datei ist für die manuelle Einrichtung.

Nur im vertrauenswürdigen LAN verwenden. Der PC sendet einmalig Name, IPv4-Adresse und öffentlichen SSH-Hostschlüssel per HTTP an Symcon (TCP 3777). Anfrage und Bestätigung sind mit HMAC-SHA256 authentifiziert, die Angaben sind im LAN lesbar. Der private Schlüssel bleibt auf dem Server. Keine Portweiterleitung ins Internet einrichten. Für Messungen muss Symcon den PC über TCP 22 erreichen. Möglichst feste Adressen verwenden. Die Instanz prüft den gespeicherten Hostschlüssel bei jeder Abfrage. Bei abweichenden Ports, Benutzern oder Linux-Zielen die manuelle Anleitung verwenden.

## Dieser Symcon-Server · Windows und Linux

Im Konfigurator **Symcon-Server** auswählen und erstellen. Gibt es die lokale Instanz bereits, genügt das Update. Die Messung nutzt ausschließlich Symcon- und PHP-Funktionen. Kein SSH, kein Libre, keine PowerShell, kein Shell-Prozess. Die Installationsskripte sind nur für die separate SSH-Betriebsart erforderlich.

In der Instanz unter **Lokale Sensoren** je Zeile getrennt auswählen:

- **Variable** legt eine Symcon-Variable an und aktualisiert sie. Zum Archivieren das Logging in Symcon einschalten.
- **Kachel** zeigt den Wert in der Einzelkachel und bei aktivierter Teilnahme auch in der Gesamtübersicht.
- Beide Haken sind unabhängig. Abgewählte Variablen bleiben mit ihrem letzten Wert und ihrer bisherigen ID erhalten. Beim erneuten Aktivieren werden sie wieder aktualisiert.

Die Spalte **Wert** ist eine Momentaufnahme beim Öffnen des Formulars. Nach einer Änderung der Betriebsart übernehmen und das Formular neu öffnen. Die tatsächliche Auswahl richtet sich nach dem Betriebssystem und den vom Server gelieferten Daten.

| Gruppe | Mögliche Werte |
|---|---|
| CPU | Aktuelle mittlere Auslastung der logischen Prozessoren, einzelne Kerne, Anzahl und 60-Sekunden-Mittel |
| Arbeitsspeicher | Physischer und virtueller Speicher sowie Auslagerung, jeweils Auslastung und Gesamt-, Frei- und Belegtwerte |
| Laufwerke | Belegung des Systemlaufwerks und weiterer gemeldeter Laufwerke, Speicherplatz für Symcon-Daten |
| Netzwerk | IP, MAC, Adapter, Linkgeschwindigkeit, empfangene und gesendete Daten sowie Übertragungsraten |
| Prozesse | Prozessanzahl, Symcon-Threads, Handles, Arbeitssatz, virtueller Speicher und Auslagerung |
| System | Rechnername, Betriebssystem, Architektur, Kernel-, PHP- und Symcon-Version, Dienststart und Laufzeit |
| Akku | Ladestand, Netzstatus, Ladezustand und gemeldete Laufzeiten, sofern verfügbar |

Die Netzwerkdatenrate ergibt sich aus zwei aufeinanderfolgenden Zählerständen. Nach Neustart oder Zählerrücksetzung erscheint vorübergehend ein Strich. Ausgefallene Sensoren werden nicht durch erfundene Nullwerte ersetzt.

**Umstellung ab Build 5:** CPU, RAM, Systemlaufwerk und Laufzeit sind voreingestellt. Die lokale Variable `Uptime` enthält ab jetzt Sekunden seit dem Start des Symcon-Dienstes (`IPS_GetKernelStartTime`). Bei älteren Archivdaten und eigenen Automationen den Wechsel von Rechner- auf Dienstlaufzeit beachten. SSH-Ziele liefern weiterhin die Rechnerlaufzeit. Derselbe Rechner kann parallel über mehrere Instanzen mit unterschiedlichen Quellen abgefragt werden.

## Libre Hardware Monitor und HTML-SDK

Für Libre eine Instanz **HW Monitor** mit der Adresse und dem HTTP-Port des Webservers (Standard 8085) anlegen. Übernehmen und das Formular neu öffnen. Unter **Sensoren** die gewünschten Zeilen aktivieren und erneut übernehmen. Je aktivem Sensor wird ein Istwert als Variable unter der Instanz angelegt. Minimum und Maximum erscheinen als Zusatzinformation in der Kachel. Auch eine auf dem Symcon-Rechner laufende Libre-Installation ist zulässig. Die lokale PHP-Instanz bleibt davon unabhängig.

Die **Instanz selbst** in die Kachelvisualisierung aufnehmen. Sie liefert eine HTML-SDK-Kachel, die nach jeder Messung automatisch aktualisiert wird. Ältere Dashboard-Variablen bleiben für bestehende Verknüpfungen nutzbar. Neue Instanzen benötigen keine HTMLBox. Zur Gesamtansicht die Instanz **Alle Rechner** hinzufügen.

Die installierte Libre-Version kommt aus `/data.json`. Wenn das Feld `Version` fehlt, erscheint **Unbekannt**. Beim Start einer konfigurierten Libre-Instanz vergleicht das Modul die Version mit dem [aktuellen stabilen GitHub-Release](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases/latest). Weitere Prüfungen erfolgen bei aktiven Messzyklen nach 24 Stunden, bei Fehlern frühestens nach einer Stunde. Das Ergebnis erscheint in der Instanz und im Konfigurator. GitHub erhält bei der Abfrage keine Sensordaten. Es werden keine Updates installiert.

## Sensoren sortieren · Build 9

In der Rechnerinstanz eine Sensorzeile mit der Maus an die gewünschte Stelle ziehen und **Übernehmen** drücken. Die Reihenfolge gilt für die Liste, die Einzelkachel und beim nächsten Aktualisieren auch für den jeweiligen Rechner in der Gesamtübersicht. Neue Sensoren erscheinen am Ende. Ausgeblendete Werte behalten ihre Position. Variablen-IDs und die Reihenfolge im Objektbaum ändern sich dadurch nicht.

## Eigene Namen · Build 8

Im Formular jeder Rechnerinstanz steht oben **Eigener Name des Rechners**. Der Name erscheint im Konfigurator, auf der Einzelkachel und in der Gesamtübersicht. Ohne Eingabe gilt der Instanzname aus dem Objektbaum.

In der Sensorliste unter **Eigener Name** lässt sich jeder Messwert separat benennen. Nach **Übernehmen** zeigt die Kachel den gewählten Text. Eine neue Variable erhält den Namen bei ihrer Erstellung. Bestehende Objektnamen und IDs bleiben erhalten. Ein leeres Feld setzt die Anzeige auf den ursprünglichen Namen zurück. Die Gesamtübersicht aktualisiert sich beim nächsten Abruf.

## Darstellung und Vollbild · Build 7

Die Kachel übernimmt Farben, Schrift und Abstände der Symcon-Visualisierung. Ab Symcon 9.1 ist Maximieren aktiviert, sofern die Vollbildkonstante im SDK verfügbar ist. Auf älteren Versionen ab 8.1 bleibt die normale HTML-SDK-Kachel aktiv. Das Layout passt sich an die verfügbare Breite an.

In der jeweiligen Rechnerinstanz pro Sensor **Darstellung** wählen und **Übernehmen**. Die Gesamtübersicht verwendet dieselbe Darstellung wie die Einzelkachel.

- **Balken** oder **Gauge** zeigen den Messwert mit Skala. Prozentwerte reichen von 0 bis 100. Andere Skalen werden anhand der Messwerte und, sofern vorhanden, des von Libre gemeldeten Maximums berechnet. Die Skala ist kein Grenzwert.
- **Verlauf** zeigt den aktuellen Wert, die Kurve und den kleinsten und größten dargestellten Wert. **Zeitraum für Verlauf** gilt für alle Kurven dieser Instanz. Möglich sind 15 Minuten, eine Stunde (Standard), sechs Stunden und 24 Stunden. Bei Libre ist die Einstellung unter **Verbindung, Intervall und Verlauf**.
- **Nur Wert** eignet sich für lange Angaben. Text wie IP-Adressen und Rechnernamen wird unabhängig von der Auswahl stets als Text angezeigt.

Unter **Lokale Sensoren** zusätzlich das Häkchen **Kachel** setzen. Bei Libre genügt **Aktiv**. Für SSH gibt es eine eigene Tabelle **Darstellung in der Kachel**. Die Auswahl der Darstellung verändert keine Variablen oder Archiv-Einstellungen.

Der Verlauf entsteht ab Auswahl aus echten Messungen. Beim ersten Laden einer Kurve liest das Modul, falls vorhanden, bis zu 1.000 bereits archivierte Werte der betreffenden Variable aus dem gewählten Zeitraum. Die Anzeige fasst die Messungen in etwa 120 Zeitabschnitte zusammen. Ohne Archiv bleibt der Verlauf im flüchtigen Instanzpuffer. Nach einem Neustart oder einem Wechsel des Zeitraums kann er neu beginnen. Die Kurve erscheint ab zwei Messpunkten.

## Installationsskripte

[Windows – HWMonitor.ps1](docs/setup/HWMonitor.ps1) · [Linux – hwmonitor.sh](docs/setup/hwmonitor.sh) · [Anleitung](docs/setup/README.md)

Im Konfigurator unter **Rechner vorbereiten – Anleitung** das passende Skript herunterladen. Auf GitHub alternativ die jeweilige Datei öffnen und **Download raw file** wählen.

## In drei Schritten zum ersten Rechner

1. Den **HW Monitor Configurator** öffnen. Den Symcon-Server kannst du direkt auswählen und erstellen. Bestehende Libre- und SSH-Instanzen werden mit ihrer bisherigen ID angezeigt.
2. Für Windows den Schnellstart oben verwenden. Für die manuelle Einrichtung **Rechner vorbereiten – Anleitung** aufklappen. Die [Installationsskripte](docs/setup/README.md) einmalig ausführen. Auf dem Symcon-Server **Server**, auf dem Ziel **Ziel**, danach zurück auf dem Server **Verbinden**. Zwischen den Rechnern werden nur öffentliche Schlüssel ausgetauscht. Ein bereits eingerichteter Server braucht den ersten Schritt nur einmal.
3. Im Konfigurator **Aktualisieren**, den vorbereiteten Rechner auswählen und erstellen. Für die gemeinsame Übersicht **Gemeinsame HTML-Kachel** aufklappen und **Alle Rechner** erstellen.

Symcon startet die Abfragen selbst, standardmäßig alle 30 Sekunden. Für eine sofortige Messung in der Rechnerinstanz **Jetzt aktualisieren** drücken. Die Schaltfläche **Aktualisieren** im Konfigurator liest die Liste und die letzten Messergebnisse neu ein. Die Zielrechner antworten auf Anfragen. Nur der Windows-Schnellstart sendet eine einmalige Anmeldung.

### Welche Geräte erscheinen?

**Vorbereitet** bedeutet, dass das Setup beim Verbindungstest eine Windows- oder Linux-Kennung mit passendem SSH-Hostschlüssel gespeichert hat. Das ist kein Live-Status. Bestehende Instanzen zeigen das Ergebnis ihrer letzten Abfrage. Die Liste nutzt weder Routerdaten noch Nachbartabellen oder allgemeine SSH-Einträge. Ältere Einstellungen für diese Quellen bleiben in bestehenden Konfigurationen ungenutzt. Der Konfigurator kontaktiert keinen Router.

Bei einem geänderten Hostschlüssel zuerst die Ursache prüfen. Ältere oder individuell eingerichtete Ziele ohne Setup-Kennung lassen sich weiterhin direkt als Instanz anlegen. Einmal angelegte Instanzen erscheinen automatisch im Konfigurator. Unter **Erweitert** lassen sich IP-Adressen oder DNS-Namen ausblenden und abweichende SSH-Pfade für neue Instanzen angeben. Das Ausblenden löscht keine Instanzen und stoppt keine Abfragen. Die Option **In Gesamtübersicht anzeigen** in der jeweiligen Instanz steuert die gemeinsame Kachel.

## Manuelle Einrichtung in Symcon

1. In der Modulverwaltung das Repository `https://github.com/mb-stern/HW-Monitor.git` mit Branch **development** einrichten. Bei vorhandener Bibliothek den Branch wechseln, keine zweite Kopie mit derselben ID installieren. Vor dem Test die Konfiguration sichern. Mindestversion IP-Symcon 8.1.
2. Eine Instanz **HW Monitor** erstellen, nach dem Rechner benennen und **Dieser Symcon-Server** auswählen. Übernehmen und **Jetzt aktualisieren** drücken. Das Intervall ist in Sekunden angegeben (Standard 30, 0 für manuell).
3. Für jeden weiteren Rechner eine Instanz **Windows über SSH** oder **Linux über SSH** anlegen. Die Auswahl bezeichnet das Zielsystem. Unten die IP-Adresse oder den DNS-Namen und unter **SSH-Zugang** Benutzer, SSH-Port (normalerweise 22), Schlüsseldatei und known_hosts eintragen. Der HTTP-Port gehört nur zu Libre.
4. Eine weitere Instanz mit **Gesamtübersicht** anlegen. Die Instanz direkt in die Kachelvisualisierung aufnehmen. Die Übersicht liest bei jeder Aktualisierung alle Rechnerinstanzen dieser Bibliothek aus. Weitere Übersichten werden übersprungen. Jede Rechnerinstanz hat auch eine eigene Kachel.

Die Quelle wird bei der Ersteinrichtung gewählt. Das konfigurierte Formular zeigt nur Einstellungen der gewählten Quelle. Für verschiedene Quellen separate Instanzen verwenden. Bereits vorhandene Variablen der vorherigen Quelle werden beim Umschalten nicht automatisch bereinigt. [Libre konfigurieren und Sensoren auswählen](HW%20Monitor/README.md).

## SSH auf dem Symcon-Server vorbereiten

Alle Pfade im Formular beziehen sich auf den **Symcon-Server**. Nur der öffentliche Schlüssel mit Endung `.pub` wird auf das Ziel kopiert. Einen eigenen Schlüssel pro Ziel verwenden. Beispiele für einen Rechner namens `nas` mit IPv4-Adresse `192.168.1.50`. Adresse und Dateinamen anpassen. Unterstützt sind absolute lokale Pfade ohne Leerzeichen mit Buchstaben (ASCII), Ziffern, Punkt, Minus und Unterstrich.

### Symcon unter Windows

In PowerShell zuerst das Konto prüfen, unter dem der Symcon-Dienst läuft. Der interaktiv angemeldete Benutzer kann ein anderer sein.

```powershell
Get-CimInstance Win32_Service | Where-Object Name -Match 'symcon' | Select-Object Name,StartName
Get-Command ssh.exe,ssh-keygen.exe
```

Falls der Client fehlt, als Administrator `Add-WindowsCapability -Online -Name OpenSSH.Client~~~~0.0.1.0` ausführen. Das Modul erwartet `C:\Windows\System32\OpenSSH\ssh.exe`.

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

- **CPU**, **RAM**, **Disk** in Prozent, **Uptime** in Sekunden, **Available** als Ergebnis des letzten Messversuchs. Auf entfernten SSH-Zielen verwendet Windows CIM, Linux misst CPU über etwa eine Sekunde und RAM anhand von MemAvailable. Disk betrifft das Windows-Systemlaufwerk bzw. unter Linux das Dateisystem von `/`. Für Temperaturen oder Lüfter eine separate Libre-Instanz verwenden.
- Die Kachel markiert Werte ab 90 % orange. Bei Fehlern bleiben die letzten Zahlenvariablen erhalten, Available wird falsch. Die Übersicht zeigt den Fehler. Nach mehr als drei Intervallen (mindestens 45 Sekunden) gilt eine Messung als veraltet. Manuelle Instanzen zeigen den Zeitstempel. Nach einem Neustart ggf. manuell aktualisieren.
- Die Übersicht greift nur auf zwischengespeicherte Daten zu. Ein Fehler bedeutet nicht zwingend, dass der Rechner ausgeschaltet ist. Debug-Ausgabe der Rechnerinstanz prüfen. Bei SSH-Fehlern Benutzer, Schlüsselrechte, Hostname, Port und known_hosts unter dem Dienstkonto prüfen. Keine zusätzlichen Ausgaben in Shell-Startdateien erzeugen.
- Nur SSH-Abfragen benötigen PHP `proc_open`, ein beschreibbares temporäres Verzeichnis und die Berechtigung, Programme zu starten. SSH-Verbindungsaufbau maximal 5 Sekunden, Prozesslimit 12 Sekunden. Für viele Rechner Abfragen zeitlich versetzen. Bei Containern beziehen sich lokale Messwerte auf die sichtbaren Systemressourcen.
- Entwicklungstest mit PHP 8.2+ im Repository: `php -d zend.assertions=1 -d assert.exception=1 tests/smoke.php`. Der Test simuliert Symcon und drei Rechner. Reale SSH-Verbindungen separat prüfen.
