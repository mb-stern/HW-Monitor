# Installation mit dem HW Monitor Konfigurator

Für bestehende Libre-Instanzen, die lokale Messung und die Übersicht brauchst du **kein SSH-Setup**. Nach dem Update einmal den **HW Monitor Configurator** in Symcon anlegen. Vorhandene Instanzen erscheinen mit ihrer echten Instanz-ID automatisch unten in der Liste. Für alle gemeinsam eine Instanz **Alle Rechner** erstellen und diese Instanz direkt in die Kachelvisualisierung aufnehmen.

## Windows-PC direkt bei Symcon anmelden · Build 10

1. Im **HW Monitor Configurator** auf **Windows-PC hinzufügen** mit der LAN-Adresse des Symcon-Servers klicken. Bei mehreren Adressen die vom PC erreichbare auswählen. Fehlt der Knopf, das SSH-Schlüsselpaar einmalig auf dem Server mit der Rolle **Server** vorbereiten. Ein vorhandenes Paar aus `nas` und `nas.pub` kann weiterverwendet werden. Der Symcon-Dienst braucht Zugriff darauf und einen OpenSSH-Client.
2. Die persönliche Datei **HWMonitor-PC.ps1** auf dem neuen Windows-PC in der 64-Bit Windows PowerShell ISE als Administrator öffnen, prüfen und **F5** drücken. Sie richtet OpenSSH mit automatischem Start sowie das Konto `hwmonitor` für die Messung ein. Die Serveradresse und der öffentliche Schlüssel sind bereits eingetragen.
3. Nach der Bestätigung im Konfigurator **Aktualisieren**, PC-Namen und IP prüfen und **Erstellen** wählen. Die Anmeldung bleibt bis zu einer Stunde oder bis zum Neustart sichtbar. Erst nach dem Erstellen fragt Symcon die Messwerte per SSH ab. Bestehende Instanzen werden nicht überschrieben.

Die Datei ist persönlich. Nur der neueste Download pro Konfigurator ist einmalig 15 Minuten gültig. Anschließend löschen. Bei Ablauf neu herunterladen. Die normale GitHub-Datei ist für die manuelle Einrichtung.

Nur im vertrauenswürdigen LAN verwenden. Der PC sendet einmalig Name, IPv4-Adresse und öffentlichen SSH-Hostschlüssel per HTTP an Symcon (TCP 3777). Anfrage und Bestätigung sind mit HMAC-SHA256 authentifiziert, die Angaben sind im LAN lesbar. Der private Schlüssel bleibt auf dem Server. Keine Portweiterleitung ins Internet einrichten. Für Messungen muss Symcon den PC über TCP 22 erreichen. Möglichst feste Adressen verwenden. Die Instanz prüft den gespeicherten Hostschlüssel bei jeder Abfrage. Bei abweichenden Ports, Benutzern oder Linux-Zielen die manuelle Anleitung verwenden.

## Manuelle Einrichtung

Für neue SSH-Ziele im Konfigurator **Rechner vorbereiten – Anleitung** öffnen und **Windows herunterladen (.ps1)** oder **Linux herunterladen (.sh)** wählen. Symcon lädt das Skript von GitHub und prüft vor der Ausgabe die SHA-256-Prüfsumme. Der Download startet keine Installation. Alternativ den Ordner `docs/setup` aus dem Repository verwenden. Immer das Skript für das Betriebssystem des Rechners verwenden, an dem du gerade arbeitest. Keine Netzwerksuche und keine automatische Installation auf fremden Rechnern.

| Rolle | Wo ausführen? | Windows PowerShell (64 Bit, Administrator) | Linux mit Bash und systemd |
|---|---|---|---|
| Server | Einmal auf dem Symcon-Server | `.\HWMonitor.ps1 -Rolle Server` | `sudo bash hwmonitor.sh Server` |
| Ziel | Einmal auf jedem überwachten Rechner | `.\HWMonitor.ps1 -Rolle Ziel` | `sudo bash hwmonitor.sh Ziel` |
| Verbinden | Pro Ziel wieder auf dem Symcon-Server | `.\HWMonitor.ps1 -Rolle Verbinden` | `sudo bash hwmonitor.sh Verbinden` |

[Windows-Skript](HWMonitor.ps1) · [Linux-Skript](hwmonitor.sh). Über **Download raw file** speichern. Vor dem Start prüfen. Unter Windows kann eine heruntergeladene, überprüfte Datei über Eigenschaften → Zulassen freigegeben werden. Gruppenrichtlinien beachten. In der PowerShell ISE kannst du die Datei öffnen und mit F5 starten. Ohne Parameter fragt das Skript nach der Rolle. Die Befehle in der Tabelle setzen voraus, dass du im Ordner der Skripte bist.

## 1. Server

Das Skript prüft bzw. installiert den OpenSSH-Client und bereitet die Dateien für den Dienstbenutzer vor. Standardpfade:

| Datei | Windows | Linux |
|---|---|---|
| Privater Schlüssel | `C:/ProgramData/HWMonitor/nas` | `/var/lib/hwmonitor/nas` |
| Hostschlüssel | `C:/ProgramData/HWMonitor/known_hosts` | `/var/lib/hwmonitor/known_hosts` |

Ein vollständiges vorhandenes Paar `nas` und `nas.pub` bleibt erhalten. Bei fehlendem Paar wird ein Ed25519-Schlüssel ohne Passphrase erzeugt. Unvollständige Paare nicht überschreiben. Bestehende Dateien vorher sichern. Den Ordner nur für HW Monitor verwenden, da das Setup die Berechtigungen für das Dienstkonto setzt. Unter Windows bei mehreren Diensten das tatsächliche Konto explizit angeben, z. B. `-Dienstkonto LocalSystem` nur bei Betrieb als LocalSystem. Unter Linux etwa `sudo bash hwmonitor.sh Server symcon` für den Benutzer symcon.

Die ausgegebene Zeile **ssh-ed25519 ...** ist der öffentliche Benutzerschlüssel. Sie darf auf mehrere Ziele übertragen werden. Die Datei **nas** selbst bleibt immer auf dem Server.

## 2. Ziel

Zuerst die feste IPv4-Adresse des **Symcon-Servers** und dann den öffentlichen Schlüssel aus Schritt 1 einfügen. Das Skript richtet OpenSSH, den automatischen Start des SSH-Dienstes und ein eigenes Konto `hwmonitor` ohne Administratorrechte ein. Der Schlüssel ist auf diese Quell-IP und den eingebetteten Messbefehl beschränkt. Er liefert CPU, RAM, Systemlaufwerk und Betriebszeit. Ein Shell-Test mit `hostname` liefert deshalb ebenfalls die Messdaten. Ein fremdes bestehendes Konto oder abweichende Schlüssel werden nicht überschrieben.

- Windows mit Standardprofilen unter `C:\Users` und OpenSSH als optionaler Windows-Komponente. Das Konto erhält ein zufälliges Kennwort und Zugriff auf Leistungsdaten. Das Skript begrenzt eine neu eingerichtete SSH-Firewallregel auf die Server-IP. Vorhandene Regeln eigenständig prüfen.
- Linux mit systemd und apt oder dnf. Bei anderen Distributionen OpenSSH zuvor installieren. Vorhandene Firewallregeln werden unter Linux nicht geändert. TCP 22 nur vom Symcon-Server zulassen. Keine Portweiterleitung aus dem Internet einrichten.
- Das Setup verwendet Port 22. Individuelle Ports, andere Benutzernamen, vorhandene eigene SSH-Konten oder getrennte Schlüssel pro Rechner über die [manuelle Einrichtung](../../README.md) konfigurieren. Bei Änderung der Server-IP oder des Messbefehls muss der hinterlegte Eintrag in authorized_keys geprüft und gegebenenfalls manuell angepasst werden.

Die am Ende ausgegebene Zeile **ssh-ed25519 ...** ist der öffentliche **Hostschlüssel des Zielrechners**. Sie unterscheidet sich vom Schlüssel aus Schritt 1. Direkt vom jeweiligen Ziel über einen vertrauenswürdigen Weg übernehmen.

## 3. Verbinden

Auf dem Symcon-Server die IPv4-Adresse des **Zielrechners** und dessen öffentlichen Hostschlüssel aus Schritt 2 eingeben. Der Hostschlüssel wird in known_hosts hinterlegt. Abweichende vorhandene Einträge nicht ungeprüft ersetzen. Die SSH-Abfrage sollte vier Messwerte und bei neuen Zielen das Feld `OS` liefern. Das Skript ergänzt in `known_hosts` einen Kommentar mit IP, Betriebssystem und öffentlichem Hostschlüssel. Beim Aktualisieren erkennt der Konfigurator das Ziel ohne Routeranbindung. Der Kommentar ersetzt keinen SSH-Schlüsseleintrag. Bei geändertem Hostschlüssel wird die alte OS-Kennung ignoriert.

Bereits eingerichtete ältere Zielskripte liefern weiterhin Messwerte ohne `OS`. Dann einmalig eine HW-Monitor-Instanz direkt mit Windows SSH oder Linux SSH einrichten. Der Konfigurator zeigt sie automatisch an. Keine bestehenden Schlüssel löschen oder überschreiben. Für einen Wechsel des fest hinterlegten Messbefehls die vorhandene authorized_keys manuell prüfen. Unter Windows läuft dieser Test mit dem aufrufenden Administrator. Deshalb anschließend die Abfrage auch in Symcon unter dem Dienstkonto testen.

## 4. Konfigurator und Kachel

1. In Symcon den **HW Monitor Configurator** öffnen und **Aktualisieren**. Individuelle SSH-Pfade lassen sich bei Bedarf unter **Erweitert** einstellen.
2. Den Eintrag **Vorbereitet** auswählen und erstellen. Symcon fragt den Rechner anschließend automatisch ab. Die Spalte **Letzte Abfrage** zeigt nach dem Aktualisieren das Ergebnis der letzten Messung. Für eine sofortige Abfrage in der Rechnerinstanz **Jetzt aktualisieren** drücken.
3. Für die Übersicht **Gemeinsame HTML-Kachel** aufklappen und **Alle Rechner** erstellen. Die Kachel verwendet die letzten Messwerte der Einzelinstanzen.
4. Fehlt ein Rechner, zuerst das Ergebnis von **Verbinden** prüfen. Im aktuellen Setup liefert die Messung das Feld OS und die Datei known_hosts enthält den passenden Kommentar. Ein beliebiger SSH-Hostschlüssel genügt nicht. Bei älteren Einrichtungen eine Rechnerinstanz direkt in Symcon anlegen.

Die Skripte laufen einmalig. Der Symcon-Timer ruft den SSH-Client bei Bedarf auf. Es gibt keinen zusätzlichen Monitoring-Dienst. Bei einer Deinstallation den Schlüsselzugriff des dedizierten Kontos entfernen. Den SSH-Dienst nur abschalten, wenn keine anderen Benutzer ihn benötigen.
