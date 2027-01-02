# HW Monitor 3.0 für IP-Symcon

**Entwicklungsstand · Build 31 · Branch `development` · IP-Symcon ab 8.1**

Wie stark ist der Symcon-Server ausgelastet? Wie viel Platz ist auf dem Datenlaufwerk frei? **Für diese Werte reicht die lokale Instanz.** Sie nutzt die in Symcon verfügbaren PHP- und Systemfunktionen. Auf dem Symcon-Server unter Windows oder Linux ist dafür keine zusätzliche Software erforderlich.

Weitere Rechner lassen sich über Glances oder Libre Hardware Monitor einbinden. Jeder Rechner erhält eine eigene HTML-SDK-Kachel. Die optionale Kachel **Alle Rechner** fasst die ausgewählten Instanzen zusammen.

## Welche Datenquelle passt zu welchem Rechner?

| Rechner | Datenquelle | Was muss auf dem Rechner laufen? |
|---|---|---|
| Symcon-Server unter Windows oder Linux | **Lokal** | IP-Symcon genügt |
| Raspberry Pi mit eigener Symcon-Installation | **Lokal** | IP-Symcon auf dem Pi genügt für die lokale Kachel |
| Windows-PC oder Windows-Server im Netzwerk | **Glances** oder **Libre** | Glances mit REST-API 4/5 oder Libre Hardware Monitor mit aktiviertem Webserver |
| Linux-Rechner oder Raspberry Pi im Netzwerk | **Glances** | Glances mit REST-API 4/5 |
| Mac mit macOS im Netzwerk | **Glances** | Glances mit REST-API 4/5 |

Wer Symcon auf zwei Rechnern betreibt, kann beide Ansichten nutzen. Auf dem Raspberry Pi zeigt **Lokal** die Werte des Pi an. Soll auch der Windows-Server diese Werte in seiner Übersicht anzeigen, Glances auf dem Pi einrichten und dessen Glances-Instanz im Konfigurator des Windows-Servers erstellen.

Mehrere Quellen können parallel genutzt werden. Wer zum Beispiel zusätzlich zur lokalen Laufwerksbelegung die GPU-Temperatur des Windows-Servers sehen möchte, kann auf demselben Rechner Libre aktivieren. Welche Sensoren verfügbar sind, hängt vom Betriebssystem, der Hardware und der jeweiligen Datenquelle ab.

## Schnellstart

1. In **Module Control** die Bibliothek aus [mb-stern/HW-Monitor](https://github.com/mb-stern/HW-Monitor/tree/development) hinzufügen oder aktualisieren. Für diesen Entwicklungsstand den Branch `development` wählen. Die Git-Adresse lautet `https://github.com/mb-stern/HW-Monitor.git`.
2. Den **HW Monitor Konfigurator** anlegen oder öffnen. In der Rechnerliste **Rechnername · Lokal** auswählen und **Erstellen** anklicken.
3. Die erstellte **Instanz selbst** zur Kachelvisualisierung hinzufügen. Eine HTMLBox wird nicht benötigt. Die Aktualisierung erfolgt standardmäßig alle 30 Sekunden.
4. In der Instanz bei Bedarf die Sensoren anpassen und **Übernehmen** wählen. Für die reine Anzeige müssen keine Variablen angelegt werden.
5. Für weitere Rechner [Glances installieren](#glances-installieren) oder [Libre einrichten](#libre-hardware-monitor). Den Konfigurator erneut öffnen, die Suche abwarten und die gewünschten Einträge erstellen.
6. Für die Übersicht im Konfigurator **Gemeinsame HTML-Kachel → Alle Rechner** erstellen und diese Instanz ebenfalls zur Visualisierung hinzufügen. Über **In Gesamtübersicht anzeigen** entscheidet jede Rechnerinstanz, ob sie dort erscheint.

## Lokale Messung mit PHP

Die lokale Instanz liest immer den Rechner aus, auf dem diese Symcon-Installation läuft. Dazu sind weder Python noch Glances oder Libre erforderlich. Je nach Plattform stehen folgende Werte zur Verfügung.

| Gruppe | Mögliche Werte |
|---|---|
| CPU | Aktuelle mittlere Auslastung der logischen Prozessoren, Auslastung je Kern, Kernanzahl und 60-Sekunden-Mittel |
| Arbeitsspeicher | Physischer und virtueller Speicher sowie Auslagerung, jeweils Auslastung und Gesamt-, Frei- und Belegtwerte |
| Laufwerke | Belegung des Systemlaufwerks und weiterer gemeldeter Laufwerke, Speicherplatz für Symcon-Daten |
| Netzwerk | IP, MAC, Adapter, Linkgeschwindigkeit, empfangene und gesendete Daten sowie Übertragungsraten |
| Prozesse | Prozessanzahl, Symcon-Threads, Handles, Arbeitssatz, virtueller Speicher und Auslagerung |
| System | Rechnername, Betriebssystem, Architektur, Kernel-, PHP- und Symcon-Version, Dienststart und Laufzeit |
| Akku | Ladestand, Netzstatus, Ladezustand und gemeldete Laufzeiten, sofern verfügbar |

Die Netzwerkdatenrate ergibt sich aus zwei aufeinanderfolgenden Zählerständen. Nach Neustart oder Zählerrücksetzung erscheint vorübergehend ein Strich. Ausgefallene Sensoren werden nicht durch erfundene Nullwerte ersetzt.

Lokal zeigt `Uptime` die Sekunden seit dem Start des Symcon-Dienstes an. Glances liefert die Laufzeit des Betriebssystems. Ein Neustart des Symcon-Dienstes kann deshalb zu unterschiedlichen Anzeigen führen.

### Raspberry Pi mit Symcon testen

Auf dem Pi die lokale Instanz **Rechnername · Lokal** verwenden. Der optionale [PHP-Test für die Symcon-Konsole](docs/Check-RaspberryPi.php) prüft zusätzlich, ob Temperatur, angeforderter CPU-Takt und Systemlaufzeit lesbar sind. Dazu den Inhalt in ein neues PHP-Skript auf dem Testsystem kopieren und einmal ausführen. Der Test legt keine Variablen an. Er fragt auch einen eventuell bereits laufenden lokalen Libre-Webserver auf Port 8085 ab. Eine fehlende Antwort ist für die lokale Messung unkritisch.

## Kacheln und Variablen

| Quelle | Vorauswahl bei neuen Instanzen |
|---|---|
| Lokal über PHP | Alle erfassten Werte |
| Glances unter Windows und macOS | Alle erfassten Werte |
| Glances unter Linux und Raspberry Pi OS | Kompakte Auswahl ohne Loop-Geräte, Hilfslaufwerke und Datenträgerraten |
| Libre Hardware Monitor | Ausgewählte Hauptwerte für CPU, RAM, Laufwerke, Netzwerk und gegebenenfalls GPU und Temperaturen |

Die Kachel gruppiert zusammengehörige Werte. So stehen Größe, Belegung und freier Platz eines Laufwerks in einem Feld. Die Felder verteilen sich beim Vergrößern und Verkleinern gleichmäßig auf die Zeilen. CPU-Kerne erhalten eine eigene Zeile.

In der Einzelkachel bestimmt auch die Höhe, wie viele vollständige Reihen auf einmal sichtbar sind. Mit Mausrad, Touchpad oder Wischen durch die weiteren Gruppen blättern. Der Scrollbalken bleibt ausgeblendet. Sehr hohe Gruppen lassen sich innerhalb der Ansicht weiter durchscrollen. Beim Maximieren wird die Aufteilung neu berechnet.

- **Kachel** blendet einen Wert in der Einzelansicht und der Gesamtübersicht ein oder aus.
- **Variable** legt für diesen Messwert eine Symcon-Variable unter der Instanz an. Beide Häkchen sind unabhängig. Für eine dauerhafte Historie zusätzlich die Archivierung in Symcon aktivieren.
- **Eigener Name** ändert die Beschriftung eines Sensors. **Eigener Name des Rechners** gilt für Konfigurator, Einzelkachel und Übersicht. Ohne Eingabe gilt der Instanzname, z. B. **Server · Lokal**.
- Für die **Reihenfolge** die Sensorzeilen per Drag-and-drop verschieben und übernehmen. Die erste sichtbare Zeile einer Gruppe bestimmt deren Position. Die Reihenfolge im Objektbaum und die Variablen-IDs bleiben erhalten.

Um bei wenig freiem Speicher eine Automatisierung auszulösen, beim freien Speicher des Datenlaufwerks **Variable** anhaken. Die übrigen Werte können weiterhin ausschließlich auf der Kachel erscheinen.

### Darstellung und Vollbild

Die Kacheln übernehmen die von Symcon bereitgestellten Farben, Schriftgröße und Abstände. Ab Symcon 9.1 lässt sich die Kachel maximieren, sofern die Vollbildfunktion im SDK verfügbar ist. Bei älteren Versionen ab 8.1 bleibt die normale Kachel aktiv.

In der jeweiligen Rechnerinstanz pro Sensor **Darstellung** wählen und **Übernehmen**. Die Gesamtübersicht verwendet dieselbe Darstellung wie die Einzelkachel.

- **Balken** oder **Gauge** zeigen den Messwert mit Skala. Prozentwerte reichen von 0 bis 100. Andere Skalen werden anhand der Messwerte und, sofern vorhanden, des von Libre gemeldeten Maximums berechnet. Die Skala ist kein Grenzwert.
- **Verlauf** zeigt den aktuellen Wert, die Kurve und den kleinsten und größten dargestellten Wert. **Zeitraum für Verlauf** gilt für alle Kurven dieser Instanz. Möglich sind 15 Minuten, eine Stunde (Standard), sechs Stunden und 24 Stunden. Bei Libre ist die Einstellung unter **Verbindung, Intervall und Verlauf**.
- **Nur Wert** eignet sich für lange Angaben. Text wie IP-Adressen und Rechnernamen wird unabhängig von der Auswahl stets als Text angezeigt.

Der Verlauf entsteht ab Auswahl aus echten Messungen. Beim ersten Laden einer Kurve liest das Modul, falls vorhanden, bis zu 1.000 bereits archivierte Werte der betreffenden Variable aus dem gewählten Zeitraum. Die Anzeige fasst die Messungen in etwa 120 Zeitabschnitte zusammen. Ohne Archiv bleibt der Verlauf im flüchtigen Instanzpuffer. Nach einem Neustart oder einem Wechsel des Zeitraums kann er neu beginnen. Die Kurve erscheint ab zwei Messpunkten.

## Glances installieren

Auf dem **zu überwachenden Rechner** das passende Skript aus **Installation und Downloads** im Konfigurator oder aus der folgenden Tabelle ausführen. Im Skript die private IPv4-Adresse des **abfragenden Symcon-Servers** eingeben. Symcon ruft die Daten ab. Auf dem Symcon-Server selbst ist dafür keine zusätzliche Installation nötig. Die Skripte richten Glances 5.0.1 ein und beschränken den Zugriff auf die angegebene IP und den Zielrechner selbst.

| Ziel | Download und Start |
|---|---|
| Windows x64 | [Glances-Windows.ps1](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-Windows.ps1) · PowerShell ISE als Administrator → F5 |
| Debian / Ubuntu mit systemd | [Glances-Linux.sh](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-Linux.sh) · `sudo bash Glances-Linux.sh` |
| Raspberry Pi OS ab Bookworm | [Glances-Raspi.sh](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-Raspi.sh) · `sudo bash Glances-Raspi.sh` |
| macOS | [Glances-macOS.sh](https://raw.githubusercontent.com/mb-stern/HW-Monitor/development/docs/setup/Glances-macOS.sh) · `bash Glances-macOS.sh` |

Fehlt Python, fragt das Skript vor der Installation nach. **J** bestätigt, **Enter** bricht ab. Die Einrichtung dauert einige Minuten. Windows startet Glances per Aufgabenplanung, Linux und Raspberry Pi per systemd, macOS bei Benutzeranmeldung. [Voraussetzungen, Autostart und Zugriff](docs/setup/README.md).

Unter Windows die heruntergeladene Datei vor dem Ausführen prüfen. Bei der Meldung „nicht digital signiert“ die Hinweise in der [Windows-Anleitung](docs/setup/README.md) beachten. Die Linux-Skripte setzen Python ab 3.11 in den Paketquellen voraus. Unter macOS wird Python ab 3.11 oder Homebrew benötigt.

### Bestehende Glances-Installation

Ist Glances bereits eingerichtet, vom Symcon-Server aus `http://ZIEL-IP:61208/api/5/all` oder `http://ZIEL-IP:61208/api/4/all` aufrufen. Liefert die [REST-API](https://glances.readthedocs.io/en/latest/api/restful.html) JSON mit CPU- und RAM-Werten ohne Anmeldung, ist kein weiteres Setup erforderlich. Der Browser auf dem Zielrechner allein prüft die Erreichbarkeit aus Symcon nicht.

Glances liefert je nach System CPU und Kerne, RAM, Swap, Laufzeit, Dateisysteme, Datenträger- und Netzwerkverkehr sowie Temperaturen, Lüfter und Akku. Die Belegung bezieht sich auf Dateisysteme. Ein Dateisystem entspricht nicht zwingend einer physischen Festplatte.

**Linux und Raspberry Pi** zeigen bei Glances für die CPU Auslastung, Benutzer, System und Leerlauf. Beim Arbeitsspeicher sind Belegung, Gesamt, Belegt und Verfügbar vorausgewählt. Fehlt Verfügbar, erscheint stattdessen Frei. I/O-Wartezeit und Cache bleiben wählbar.

Die Glances-Kachel zeigt unter Linux standardmäßig die Belegung von `/` und regulären Datenlaufwerken. Loop-Geräte, Boot- und Glances-Dienstpfade, `/var/tmp`, Lese- und Schreibraten der Datenträger sowie `lo` und als inaktiv gemeldete Netzwerkschnittstellen sind ab Build 31 abgewählt. Unter **Glances-Sensoren → Kachel** lassen sie sich einzeln einblenden. Eine bereits gespeicherte Auswahl hat Vorrang.

## Libre Hardware Monitor

1. Unter Windows [Libre Hardware Monitor](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases) starten. Unter **Options → Remote Web Server** den Port prüfen und den Webserver aktivieren.
2. Die Einstellungen durch reguläres Beenden über **File → Exit** speichern. Libre erneut starten und bei Bedarf den Autostart aktivieren.
3. Vom Symcon-Server aus `http://ZIEL-IP:8085/data.json` prüfen. Im Konfigurator den Eintrag **Rechnername · Libre** erstellen.

Unter **Sensoren** die Vorauswahl beliebig erweitern oder reduzieren. Minimum und Maximum erscheinen, sofern geliefert, als Zusatzinformation. Der Konfigurator zeigt die gemeldete Libre-Version in der Spalte **Quelle** an. Es gibt keine automatische Update-Empfehlung.

## Automatische Suche und Fehlersuche

Die Hintergrundsuche prüft mit PHP-cURL die Standardports 8085 (Libre) und 61208 (Glances) im direkt angeschlossenen privaten IPv4-Netz, je Schnittstelle höchstens das eigene /24. Einige Sekunden warten. Nur gültige Messdaten ergeben einen Treffer. Die Rechnerliste blendet 127.0.0.1 aus. Derselbe Rechner kann als **Lokal**, **Libre** und **Glances** gleichzeitig erscheinen. Bereits erstellte Instanzen bleiben bei einem Ausfall sichtbar.

Für andere Ports oder Netze eine **HW Monitor**-Instanz direkt anlegen und dort Quelle, Adresse und Port festlegen. Bereits gespeicherte Suchadressen bleiben erhalten. HTTP nur im vertrauenswürdigen LAN verwenden.

Die Suche benötigt weder eine FRITZ!Box noch einen SSH-Zugang. Prüfen, ob der Webserver läuft, der Port erreichbar ist und die Firewall Anfragen von der Symcon-IP zulässt. Bei den mitgelieferten Glances-Skripten nach einem Wechsel der Symcon-IP das Skript erneut mit der neuen Adresse ausführen.

### Wenn Laufwerke in Libre fehlen

Auf dem Symcon-Rechner `http://<IP>:8085/data.json` öffnen und die Liste mit dem Gerätebaum in Libre vergleichen. Das Modul kann nur die dort veröffentlichten Sensoren übernehmen. Die Zahl der Laufwerksbuchstaben muss nicht der Zahl physischer Laufwerke entsprechen. Für die Belegung aller lokal gemeldeten Laufwerke die lokale Instanz verwenden.

Das optionale [Windows-Diagnoseskript](docs/Check-LibreDisks.ps1) lokal auf dem Rechner mit Libre ausführen. Es vergleicht Partitionen, Datenträger, Speichercontroller und die lokale Libre-Ausgabe. Es ändert keine Einstellungen. Bei abweichendem Port `-Port 8086` angeben.

Bei RAID-Controllern kann die Erkennung je nach Libre-Version variieren. Ein Strich bedeutet, dass kein Messwert vorliegt.

## Hinweise zum Update

- Vorhandene Instanzen und eigene Namen bleiben erhalten. Gespeicherte Sensorauswahlen haben Vorrang vor den neuen Standardwerten.
- Die bisherigen **Aktiv**-Häkchen von Libre werden für **Variable** und **Kachel** übernommen. Bestehende Verknüpfungen mit älteren Dashboard-Variablen bleiben nutzbar.
- Bei früher automatisch angelegten lokalen oder Glances-Variablen ohne gespeicherte Auswahl prüfen, ob **Variable** für alle weiterhin benötigten Messwerte aktiviert ist. Das gilt besonders für Automatisierungen und Archive.
- Abgewählte Variablen behalten ihre ID und den letzten Wert. Sie werden erst nach erneuter Auswahl wieder aktualisiert.
- Bei alten Archivdaten beachten, dass die lokale Laufzeit seit Build 5 den Symcon-Dienst beschreibt.

[Moduldetails und Versionsverlauf](HW%20Monitor/README.md) · [Einrichtung und Autostart](docs/setup/README.md)

## Lizenz

MIT
