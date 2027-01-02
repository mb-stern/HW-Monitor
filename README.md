# HW Monitor 3.0 für IP-Symcon

Der **HW Monitor Konfigurator** zeigt den Symcon-Server und erreichbare Libre- und Glances-Webserver. Jede Rechnerinstanz stellt ihre Messwerte als Variablen und als HTML-SDK-Kachel bereit. Über **Gemeinsame HTML-Kachel → Alle Rechner** entsteht eine Gesamtübersicht. Die Teilnahme ist in jeder Instanz einstellbar.

## Unterstützte Konfigurationen

| Einsatz | Datenquelle |
|---|---|
| Symcon-Server unter Windows oder Linux | Lokale PHP- und Symcon-Funktionen |
| Weitere Windows-Rechner | [Libre Hardware Monitor](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases) mit Webserver oder Glances |
| Weitere Linux-Rechner, Raspberry Pi und Mac | Glances mit REST-API 4 oder 5 |

### Raspberry Pi mit Symcon testen

Auf dem Pi die lokale Instanz **Rechnername · Lokal** verwenden. Der optionale [PHP-Test für die Symcon-Konsole](docs/Check-RaspberryPi.php) prüft zusätzlich, ob Temperatur, angeforderter CPU-Takt und Systemlaufzeit lesbar sind. Dazu den Inhalt in ein neues PHP-Skript auf dem Testsystem kopieren und einmal ausführen. Der Test legt keine Variablen an. Er fragt auch einen eventuell bereits laufenden lokalen Libre-Webserver auf Port 8085 ab. Eine fehlende Antwort ist für die lokale Messung unkritisch.

## Schnellstart

Neue Instanzen heißen **Rechnername · Quelle**, beispielsweise **Server · Lokal**, **Server · Glances** und **Server · Libre**. Bestehende Namen bleiben beim Update erhalten.

1. **Rechnername · Lokal** in der Liste auswählen und **Erstellen** anklicken. Eine vorhandene Instanz bleibt erhalten. Lokal funktioniert die Messung unter Windows und Linux.
2. Bei einem bestehenden Libre-System unter **Options → Remote Web Server** Port prüfen und den Webserver starten. Die Einstellungen durch reguläres Beenden über **File → Exit** speichern. Anschließend Libre wieder starten und bei Bedarf den Autostart aktivieren.
3. Für Glances unter **Installation und Downloads** das passende Skript auf dem Ziel ausführen. Als einzige Netzwerkangabe die private IPv4-Adresse des Symcon-Servers eingeben. Den Konfigurator anschließend erneut öffnen.
4. In der Liste den gefundenen Rechner auswählen, **Erstellen** und bei Bedarf die Sensorauswahl anpassen. Das Modul fragt standardmäßig alle 30 Sekunden ab. Für eine sofortige Messung **Jetzt aktualisieren** verwenden.

Die Hintergrundsuche prüft mit PHP-cURL die Standardports 8085 (Libre) und 61208 (Glances) im direkt angeschlossenen privaten IPv4-Netz, je Schnittstelle höchstens das eigene /24. Einige Sekunden warten. Nur gültige Messdaten ergeben einen Treffer. Die Rechnerliste blendet 127.0.0.1 aus. Derselbe Rechner kann als **Lokal**, **Libre** und **Glances** gleichzeitig erscheinen. Bereits erstellte Instanzen bleiben bei einem Ausfall sichtbar.

Für andere Ports oder Netze eine **HW Monitor**-Instanz direkt anlegen und dort Quelle, Adresse und Port festlegen. Bereits gespeicherte Suchadressen bleiben erhalten. HTTP nur im vertrauenswürdigen LAN verwenden.

## Gemeinsame Darstellung

Die lokale PHP-Kachel und Glances unter Windows zeigen standardmäßig alle erfassten Werte. Libre startet mit einer kompakten Auswahl. Alle drei gruppieren die Werte nach Komponente, Laufwerk und Netzwerkadapter. Mit **Kachel** die Anzeige reduzieren oder erweitern. **Variable** legt nur für angehakte Werte eine Symcon-Variable an. Bestehende Auswahlen und eigene Namen bleiben erhalten.

## Glances installieren

| Ziel | Download und Start |
|---|---|
| Windows / Dell | [Glances-Windows.ps1](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-Windows.ps1) · PowerShell ISE als Administrator → F5 |
| Debian / Ubuntu | [Glances-Linux.sh](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-Linux.sh) · `sudo bash Glances-Linux.sh` |
| Raspberry Pi OS ab Bookworm | [Glances-Raspi.sh](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-Raspi.sh) · `sudo bash Glances-Raspi.sh` |
| macOS | [Glances-macOS.sh](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-macOS.sh) · `bash Glances-macOS.sh` |

Fehlt Python, fragt das Skript vor der Installation nach. **J** bestätigt, **Enter** bricht ab. Die Einrichtung dauert einige Minuten. Windows startet Glances per Aufgabenplanung, Linux und Raspberry Pi per systemd, macOS bei Benutzeranmeldung. [Voraussetzungen, Autostart und Zugriff](docs/setup/README.md).

**Linux und Raspberry Pi** zeigen in der Glances-Kachel standardmäßig die Belegung von `/` und regulären Datenlaufwerken. Loop-Geräte, Boot- und Glances-Dienstpfade, `/var/tmp`, Lese- und Schreibraten der Datenträger sowie `lo` und als inaktiv gemeldete Netzwerkschnittstellen sind ab Build 31 abgewählt. Unter **Glances-Sensoren → Kachel** lassen sie sich einzeln einblenden. Eine bereits gespeicherte Auswahl hat Vorrang.

Unter Windows bleiben alle erfassten Glances-Werte voreingestellt. Zusammengehörige Werte stehen in einem gemeinsamen Feld, etwa Belegung, Größe und freier Speicher je Laufwerk. Die erste sichtbare Zeile einer Gruppe legt deren Position fest. **Variable** nur für gewünschte Werte aktivieren und übernehmen. **Kachel** steuert die Anzeige unabhängig davon. Gespeicherte Auswahlen bleiben erhalten. Reihenfolge, Anzeigename, Balken, Gauge und Verlauf funktionieren wie bei lokalen Sensoren. Verfügbar sind je nach System CPU und Kerne, RAM, Swap, Laufzeit, Dateisysteme, Datenträger- und Netzwerkverkehr sowie Temperaturen, Lüfter und Akku. Die Laufzeit gilt für das Betriebssystem. Ein Dateisystem ist kein physisches Laufwerk. Glances kann nur Sensoren des jeweiligen Betriebssystems melden.

Bestehende [Glances-Webserver](https://glances.readthedocs.io/en/latest/api/restful.html) mit ungeschütztem JSON-Endpunkt `/api/5/all` oder `/api/4/all` können ohne Setup verwendet werden. Den Netzwerkzugriff auf den Symcon-Server begrenzen.

## Wenn Laufwerke fehlen

Auf dem Symcon-Rechner `http://<IP>:8085/data.json` öffnen und die Liste mit dem Gerätebaum in Libre vergleichen. Das Modul kann nur die dort veröffentlichten Sensoren übernehmen. Die Zahl der Laufwerksbuchstaben muss nicht der Zahl physischer Laufwerke entsprechen. Für die Belegung aller lokal gemeldeten Laufwerke die lokale Instanz verwenden.

Das optionale [Windows-Diagnoseskript](docs/Check-LibreDisks.ps1) lokal auf dem Rechner mit Libre ausführen. Es vergleicht Partitionen, Datenträger, Speichercontroller und die lokale Libre-Ausgabe. Es ändert keine Einstellungen. Bei abweichendem Port `-Port 8086` angeben.

Bei RAID-Controllern kann die Erkennung je nach Libre-Version variieren. Ein Strich bedeutet, dass kein Messwert vorliegt.

## Dieser Symcon-Server · Windows und Linux

Im Konfigurator **Rechnername · Lokal** auswählen und erstellen. Gibt es die lokale Instanz bereits, genügt das Update. Die Messung nutzt ausschließlich Symcon- und PHP-Funktionen.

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

**Ab Build 25** zeigt die lokale Kachel standardmäßig alle verfügbaren Messwerte, gruppiert nach Komponente, Laufwerk und Netzwerkadapter. Neue Variablen entstehen nur durch Auswahl. Gespeicherte Häkchen bleiben erhalten. Bei bisher automatisch angelegten, ungespeicherten Variablen **Variable** aktivieren, damit sie weiter aktualisiert werden.

Die lokale Variable `Uptime` enthält seit Build 5 Sekunden seit dem Start des Symcon-Dienstes (`IPS_GetKernelStartTime`). Bei älteren Archivdaten und eigenen Automationen den Wechsel von Rechner- auf Dienstlaufzeit beachten. Derselbe Rechner kann parallel über mehrere Instanzen mit unterschiedlichen Quellen abgefragt werden.

## Libre Hardware Monitor und HTML-SDK

Für Libre eine Instanz **HW Monitor** mit der Adresse und dem HTTP-Port des Webservers (Standard 8085) anlegen. Übernehmen und das Formular neu öffnen. Unter **Sensoren** die Vorauswahl anpassen und übernehmen. Standardmäßig erscheinen je nach Verfügbarkeit CPU- und GPU-Auslastung, Arbeitsspeicher, Temperaturen, Laufwerksbelegung und Übertragungsraten. Bisherige **Aktiv**-Häkchen werden für Variable und Kachel übernommen. Minimum und Maximum erscheinen als Zusatzinformation in der Kachel. Auch eine auf dem Symcon-Rechner laufende Libre-Installation ist zulässig. Die lokale PHP-Instanz bleibt davon unabhängig.

Die **Instanz selbst** in die Kachelvisualisierung aufnehmen. Sie liefert eine HTML-SDK-Kachel, die nach jeder Messung automatisch aktualisiert wird. Ältere Dashboard-Variablen bleiben für bestehende Verknüpfungen nutzbar. Neue Instanzen benötigen keine HTMLBox. Zur Gesamtansicht die Instanz **Alle Rechner** hinzufügen.

Die installierte Libre-Version wird, falls gemeldet, ohne Update-Hinweis angezeigt. Bestehende Instanzen, Sensor-IDs und Variablen bleiben erhalten.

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

Für die Anzeige bei allen drei Quellen das Häkchen **Kachel** setzen. Die Auswahl der Darstellung verändert keine Variablen oder Archiv-Einstellungen.

Der Verlauf entsteht ab Auswahl aus echten Messungen. Beim ersten Laden einer Kurve liest das Modul, falls vorhanden, bis zu 1.000 bereits archivierte Werte der betreffenden Variable aus dem gewählten Zeitraum. Die Anzeige fasst die Messungen in etwa 120 Zeitabschnitte zusammen. Ohne Archiv bleibt der Verlauf im flüchtigen Instanzpuffer. Nach einem Neustart oder einem Wechsel des Zeitraums kann er neu beginnen. Die Kurve erscheint ab zwei Messpunkten.

## Lizenz

MIT
