# Installation mit dem HW Monitor Konfigurator

Für bestehende Libre-Instanzen, die lokale Messung und die Übersicht brauchst du **kein SSH-Setup**. Nach dem Update einmal den **HW Monitor Configurator** in Symcon anlegen. Vorhandene Instanzen erscheinen mit ihrer echten Instanz-ID automatisch unten in der Liste. Für alle gemeinsam eine Instanz **Alle Rechner** erstellen und diese Instanz direkt in die Kachelvisualisierung aufnehmen.

## SSH-Sensoren · Build 14

**Neu einrichten oder aktualisieren** – Im Konfigurator **Skripte und Installation** öffnen. Das aktuelle Skript auf dem Ziel starten. Windows über die PowerShell ISE als Administrator mit **F5**, Linux mit `sudo bash hwmonitor.sh`. OpenSSH kann installiert bleiben. Ein bereits vom Setup gekoppeltes Ziel erkennt das Skript an der Schlüsseldatei. Es aktualisiert den bekannten Vier-Werte-Messbefehl und behält Server-IP und Schlüssel bei. Bei abweichenden Einträgen bricht es ab. Manuell verwaltete Schlüssel vor jeder Änderung prüfen. Ohne aktualisierten festen Messbefehl erscheinen weiter nur die vier Basiswerte.

**Sensoren wählen** – In der Rechnerinstanz **Jetzt aktualisieren**, anschließend die Instanz erneut öffnen. Unter **SSH-Sensoren** pro Zeile **Variable** und **Kachel** unabhängig aktivieren. Nur CPU, RAM, Systemlaufwerk und Betriebszeit sind voreingestellt. Neue Werte bleiben zunächst abgewählt. Eigene Namen, Reihenfolge per Drag & Drop und Darstellung (Wert, Balken, Gauge oder Verlauf) einstellen und übernehmen. Textwerte erscheinen als Text. Abgewählte Variablen behalten ihren letzten Wert. Bei fehlenden Sensoren bleibt die Auswahl erhalten und die Kachel zeigt einen Strich.

| Bereich | Windows | Linux |
|---|---|---|
| System | Windows-Version, Modell, Prozessor, logische CPUs, Auslastung pro CPU, Takt, Prozesse | Distribution, Kernel, Modell, CPU, Auslastung und Takt je CPU, Prozesse, Systemlast |
| Speicher | RAM und virtueller Speicher | RAM, Cache und Swap |
| Laufwerke | Lokale Laufwerke, Volumes ohne Buchstaben, Partitionen, physische Datenträger, Modell, Status, Lese- und Schreibraten | Blockgeräte einschließlich Partitionen, Modelle, Status, Lese- und Schreibraten, lokale eingehängte Dateisysteme |
| Netzwerk | Empfang, Senden und Bandbreite je Schnittstelle | Empfang, Senden und Verbindungsgeschwindigkeit |
| Hardware nach Verfügbarkeit | Akku, GPU und GPU-Engines, ACPI-Temperaturen, Laufwerkstemperatur, Verschleiß und Betriebsstunden | hwmon und Thermalzonen, Temperatur, Lüfter, Spannung, Strom, Leistung, GPU-Last und Akku |

Ein physischer Datenträger kann mehrere Volumes enthalten. Gesamt, frei, belegt und Prozent beziehen sich auf Dateisysteme. Ein nicht eingehängter Datenträger meldet keine Belegung. Bei RAID, virtuellen Maschinen, fehlenden Treibern und eingeschränkten Zugriffsrechten sieht das Messkonto nur die vom Betriebssystem freigegebenen Geräte und Sensoren. ACPI-Zonen sind nicht automatisch CPU-Temperaturen. Das Messkonto braucht keine Administratorrechte. Das automatische Setup verwendet dafür das separate Konto `hwmonitor`. Ein vorhandenes eigenes SSH-Konto kann manuell in einer Rechnerinstanz eingerichtet werden. Für Linux werden Python 3.7 oder neuer unter `/usr/bin/python3` und gzip benötigt.

## Windows und Linux koppeln

Der **HW Monitor Configurator** sucht gezielt nach offenen Einrichtungsskripten im lokalen Netz. Ist OpenSSH bereits installiert, aber der Rechner noch nicht gekoppelt, das Skript erneut starten und offen lassen. OpenSSH allein meldet den Rechner nicht an. Nach dem Erstellen der Instanz kann das Skript geschlossen bleiben. Beide Downloads sind allgemein verwendbar und laufen nicht ab. Der lokale Symcon-Server und Libre-Instanzen brauchen keine SSH-Einrichtung.

1. **Einmalig am Symcon-Server** benötigt der Symcon-Dienst einen OpenSSH-Client und Zugriff auf `nas` und `nas.pub`. Falls im Konfigurator der Hinweis „SSH-Schlüssel fehlt“ erscheint, im Skriptordner als Administrator `.\HWMonitor.ps1 -Rolle Server` oder unter Linux `sudo bash hwmonitor.sh Server` ausführen. Ein vollständiges vorhandenes Schlüsselpaar bleibt erhalten.
2. **Am Zielrechner** das passende Skript unter **Skripte und Installation** herunterladen. Vor dem Start Quelle und Datei prüfen. Das Skript kann OpenSSH installieren und Hostschlüssel erzeugen. Das Fenster nach dem Start offen lassen.
   - **Windows** – Die 64-Bit Windows PowerShell ISE als Administrator öffnen, `HWMonitor.ps1` laden und **F5** drücken.
   - **Beim ersten Start** – Die erste Installation von OpenSSH unter Windows kann mehrere Minuten dauern, auch ohne sichtbaren Fortschritt. Das Fenster offen lassen und das Skript nicht erneut starten. Erst wenn das Skript zur Rechnersuche auffordert, mit Schritt 3 fortfahren.
   - **Bei der Windows-Meldung „nicht digital signiert“** im Download-Ordner mit der rechten Maustaste auf `HWMonitor.ps1` klicken. Unter **Eigenschaften → Allgemein → Sicherheit** das Häkchen bei **Zulassen** setzen. Mit **Übernehmen → OK** bestätigen und das Skript in der ISE erneut mit **F5** starten. Die Freigabe gilt nur für diese Datei. Die PowerShell-Richtlinie bleibt unverändert. Fehlt **Zulassen** oder bleibt die Sperre bestehen, die geltenden Richtlinien prüfen.
   - **Linux** – Mit systemd und Python ab 3.7 im Downloadordner `sudo bash hwmonitor.sh` ausführen.
3. **In Symcon** den Konfigurator öffnen oder **Aktualisieren** wählen. Die Suche startet automatisch. In der Liste **Rechner** die Zeile mit Status **Gefunden** auswählen und direkt unter der Liste **Verbinden** anklicken. Ein neu gefundener Rechner ist bis zum Start der Kopplung von **Alle erstellen** ausgenommen. Fehlt er, unter **Skripte und Installation** seine private IPv4-Adresse eintragen und übernehmen. Bei direkter Suche muss das neue Skript laufen. Das Feld für die automatische Suche wieder leeren.
4. **Am Zielrechner** Server-IP und alle zwölf Zeichen des Prüfcodes mit Symcon vergleichen. Nur bei Übereinstimmung mit **J** bestätigen. Andernfalls abbrechen. Das Skript richtet das eingeschränkte Konto `hwmonitor` und den automatischen SSH-Start ein.
5. **Nach der Erfolgsmeldung am Ziel** in Symcon **Aktualisieren**, Zeile mit dem passenden Prüfcode auswählen und **Erstellen** anklicken. Die Zeile mit Prüfcode zeigt einen Verbindungsversuch. Erst die erste SSH-Abfrage prüft die Verbindung. Bei Abbruch **Kopplungsversuch verwerfen** wählen und bei Bedarf neu suchen. Verwerfen entfernt nur den Vorschlag in Symcon. Es entzieht keinen bereits erteilten SSH-Zugriff.

### Windows meldet „Start-Service sshd“ fehlgeschlagen

Ab Build 16 das aktuelle Windows-Skript mit demselben Administratorkonto erneut über F5 starten. Eine bereits eingerichtete Kopplung bleibt erhalten. Bei angehaltenem Dienst korrigiert das Skript die Rechte der interaktiv erzeugten privaten Standard-Hostschlüssel, sofern sie dem ausführenden Benutzer gehören und keine weiteren Konten oder Sonderregeln eingetragen sind. Es ersetzt keine Schlüssel. Es prüft die Konfiguration mit `sshd.exe -t` und versucht den Start auch bei aktuellem Messbefehl erneut.

Bei „OpenSSH (sshd) laeuft“ im Konfigurator aktualisieren und den Rechner erstellen oder die bestehende Instanz abfragen. Fehlt der Kopplungsvorschlag nach einem Modulneustart, das Skript mit `-Rolle Koppeln` starten. Bei erneutem Fehler die Meldung und die Windows-Ereignisanzeige unter **OpenSSH → Operational** und **System** prüfen. Die Warnung zur vorhandenen Firewallregel bedeutet, dass sie unverändert bleibt. Ihre erlaubten Quelladressen separat prüfen.

### Netzwerk und Sicherheit

- Beide Rechner brauchen ein gemeinsames vertrauenswürdiges LAN mit privater IPv4-Adresse. Die Suche verwendet lokale IPv4-Schnittstellen für mDNS (UDP 5353, `224.0.0.251`, `_hwmonitor._udp.local`). Das laufende Skript antwortet mit Name, Betriebssystem, zufälliger Sitzungskennung und öffentlichem Hostschlüssel. Die Kopplungsanfrage geht per UDP 49737 ans Ziel. Diese Angaben sind im LAN lesbar. Der Vergleich bindet beide öffentlichen Schlüssel, Serveradresse und Sitzung an den Prüfcode. Private Schlüssel bleiben auf ihren Rechnern.
- Das Windows-Skript legt während der Kopplung eine temporäre Firewallregel für das lokale Subnetz in privaten Netzwerken und Domänen an. Unter Linux müssen die beiden UDP-Ports während der Einrichtung erreichbar sein. Bei blockiertem Multicast zuerst die direkte Suche über die Ziel-IP (UDP 49737) versuchen. Bei getrennten Netzen die manuelle Einrichtung verwenden. Keine Portweiterleitung ins Internet einrichten.
- Nach Ende des Skripts braucht HW Monitor nur SSH vom Symcon-Server zum Ziel (TCP 22). Vorhandene Firewallregeln prüfen und Zugriff auf den Server als Quelle begrenzen. Möglichst feste IP-Adressen verwenden. Das Modul prüft den gespeicherten SSH-Hostschlüssel. Der eingerichtete Benutzerschlüssel darf nur von der bestätigten Server-IP den festen Messbefehl ausführen. Kein zusätzlicher Monitoring-Dienst und kein Rückruf an Symcon.
- Die Vorschläge sind bis zum Neustart flüchtig. Bei einem Neustart vor dem Erstellen die Kopplung ausdrücklich über `.\HWMonitor.ps1 -Rolle Koppeln` oder `sudo bash hwmonitor.sh Koppeln` wiederholen. Bereits erstellte Instanzen bleiben erhalten. Für abweichende Ports oder Benutzer die manuelle Einrichtung verwenden.

## Manuelle Einrichtung

Unter **Skripte und Installation** im Konfigurator **Windows herunterladen** oder **Linux herunterladen** wählen. Symcon lädt das Skript von GitHub und prüft vor der Ausgabe die SHA-256-Prüfsumme. Der Download startet keine Installation. Alternativ den Ordner `docs/setup` aus dem Repository verwenden. Immer das Skript für das Betriebssystem des Rechners verwenden, an dem du gerade arbeitest. Keine Netzwerksuche und keine automatische Installation auf fremden Rechnern.

| Rolle | Wo ausführen? | Windows PowerShell (64 Bit, Administrator) | Linux mit Bash und systemd |
|---|---|---|---|
| Server | Einmal auf dem Symcon-Server | `.\HWMonitor.ps1 -Rolle Server` | `sudo bash hwmonitor.sh Server` |
| Ziel | Einmal auf jedem überwachten Rechner | `.\HWMonitor.ps1 -Rolle Ziel` | `sudo bash hwmonitor.sh Ziel` |
| Verbinden | Pro Ziel wieder auf dem Symcon-Server | `.\HWMonitor.ps1 -Rolle Verbinden` | `sudo bash hwmonitor.sh Verbinden` |

[Windows-Skript](HWMonitor.ps1) · [Linux-Skript](hwmonitor.sh). Über **Download raw file** speichern. Vor dem Start prüfen. Bei einer Windows-Signaturmeldung die Hinweise in Schritt 2 oben beachten. Ohne Parameter startet die Kopplung oder die Aktualisierung einer bestehenden Einrichtung. Für die manuelle Einrichtung die Rolle ausdrücklich angeben. Die Befehle in der Tabelle setzen voraus, dass du im Ordner der Skripte bist.

## 1. Server

Das Skript prüft bzw. installiert den OpenSSH-Client und bereitet die Dateien für den Dienstbenutzer vor. Standardpfade:

| Datei | Windows | Linux |
|---|---|---|
| Privater Schlüssel | `C:/ProgramData/HWMonitor/nas` | `/var/lib/hwmonitor/nas` |
| Hostschlüssel | `C:/ProgramData/HWMonitor/known_hosts` | `/var/lib/hwmonitor/known_hosts` |

Ein vollständiges vorhandenes Paar `nas` und `nas.pub` bleibt erhalten. Bei fehlendem Paar wird ein Ed25519-Schlüssel ohne Passphrase erzeugt. Unvollständige Paare nicht überschreiben. Bestehende Dateien vorher sichern. Den Ordner nur für HW Monitor verwenden, da das Setup die Berechtigungen für das Dienstkonto setzt. Unter Windows bei mehreren Diensten das tatsächliche Konto explizit angeben, z. B. `-Dienstkonto LocalSystem` nur bei Betrieb als LocalSystem. Unter Linux etwa `sudo bash hwmonitor.sh Server symcon` für den Benutzer symcon.

Die ausgegebene Zeile **ssh-ed25519 ...** ist der öffentliche Benutzerschlüssel. Sie darf auf mehrere Ziele übertragen werden. Die Datei **nas** selbst bleibt immer auf dem Server.

## 2. Ziel

Zuerst die feste IPv4-Adresse des **Symcon-Servers** und dann den öffentlichen Schlüssel aus Schritt 1 einfügen. Das Skript richtet OpenSSH, den automatischen Start des SSH-Dienstes und ein eigenes Konto `hwmonitor` ohne Administratorrechte ein. Der Schlüssel ist auf diese Quell-IP und den eingebetteten Messbefehl beschränkt. Er liefert die Basiswerte und die verfügbaren SSH-Sensoren. Ein Shell-Test mit `hostname` liefert deshalb ebenfalls die Messdaten. Ein fremdes bestehendes Konto oder abweichende Schlüssel werden nicht überschrieben.

- Windows mit Standardprofilen unter `C:\Users` und OpenSSH als optionaler Windows-Komponente. Das Konto erhält ein zufälliges Kennwort und Zugriff auf Leistungsdaten. Das Skript begrenzt eine neu eingerichtete SSH-Firewallregel auf die Server-IP. Vorhandene Regeln eigenständig prüfen.
- Linux mit systemd und apt oder dnf. Bei anderen Distributionen OpenSSH zuvor installieren. Vorhandene Firewallregeln werden unter Linux nicht geändert. TCP 22 nur vom Symcon-Server zulassen. Keine Portweiterleitung aus dem Internet einrichten.
- Das Setup verwendet Port 22. Individuelle Ports, andere Benutzernamen, vorhandene eigene SSH-Konten oder getrennte Schlüssel pro Rechner über die [manuelle Einrichtung](../../README.md) konfigurieren. Bei Änderung der Server-IP oder des Messbefehls muss der hinterlegte Eintrag in authorized_keys geprüft und gegebenenfalls manuell angepasst werden.

Die am Ende ausgegebene Zeile **ssh-ed25519 ...** ist der öffentliche **Hostschlüssel des Zielrechners**. Sie unterscheidet sich vom Schlüssel aus Schritt 1. Direkt vom jeweiligen Ziel über einen vertrauenswürdigen Weg übernehmen.

## 3. Verbinden

Auf dem Symcon-Server die IPv4-Adresse des **Zielrechners** und dessen öffentlichen Hostschlüssel aus Schritt 2 eingeben. Der Hostschlüssel wird in known_hosts hinterlegt. Abweichende vorhandene Einträge nicht ungeprüft ersetzen. Die SSH-Abfrage sollte vier Messwerte und bei neuen Zielen das Feld `OS` liefern. Das Skript ergänzt in `known_hosts` einen Kommentar mit IP, Betriebssystem und öffentlichem Hostschlüssel. Beim Aktualisieren erkennt der Konfigurator das Ziel ohne Routeranbindung. Der Kommentar ersetzt keinen SSH-Schlüsseleintrag. Bei geändertem Hostschlüssel wird die alte OS-Kennung ignoriert.

Bereits eingerichtete ältere Zielskripte liefern weiterhin Messwerte ohne `OS`. Dann einmalig eine HW-Monitor-Instanz direkt mit Windows SSH oder Linux SSH einrichten. Der Konfigurator zeigt sie automatisch an. Keine bestehenden Schlüssel löschen oder überschreiben. Bei unbekanntem Messbefehl die vorhandene authorized_keys manuell prüfen. Unter Windows läuft dieser Test mit dem aufrufenden Administrator. Deshalb anschließend die Abfrage auch in Symcon unter dem Dienstkonto testen.

## 4. Konfigurator und Kachel

1. In Symcon den **HW Monitor Configurator** öffnen und **Aktualisieren**. Individuelle SSH-Pfade lassen sich bei Bedarf unter **Erweitert** einstellen.
2. Den Eintrag **Vorbereitet** auswählen und erstellen. Symcon fragt den Rechner anschließend automatisch ab. Die Spalte **Letzte Abfrage** zeigt nach dem Aktualisieren das Ergebnis der letzten Messung. Für eine sofortige Abfrage in der Rechnerinstanz **Jetzt aktualisieren** drücken.
3. Für die Übersicht **Gemeinsame HTML-Kachel** aufklappen und **Alle Rechner** erstellen. Die Kachel verwendet die letzten Messwerte der Einzelinstanzen.
4. Fehlt ein Rechner, zuerst das Ergebnis von **Verbinden** prüfen. Im aktuellen Setup liefert die Messung das Feld OS und die Datei known_hosts enthält den passenden Kommentar. Ein beliebiger SSH-Hostschlüssel genügt nicht. Bei älteren Einrichtungen eine Rechnerinstanz direkt in Symcon anlegen.

Die Skripte laufen einmalig. Der Symcon-Timer ruft den SSH-Client bei Bedarf auf. Es gibt keinen zusätzlichen Monitoring-Dienst. Bei einer Deinstallation den Schlüsselzugriff des dedizierten Kontos entfernen. Den SSH-Dienst nur abschalten, wenn keine anderen Benutzer ihn benötigen.
