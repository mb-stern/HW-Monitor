# HW Monitor 3.0 für IP-Symcon

Der **HW Monitor Konfigurator** zeigt den Symcon-Server und erreichbare Libre-Webserver. Jede Rechnerinstanz stellt ihre Messwerte als Variablen und als HTML-SDK-Kachel bereit. Über **Gemeinsame HTML-Kachel → Alle Rechner** entsteht eine Gesamtübersicht. Die Teilnahme ist in jeder Instanz einstellbar.

## Unterstützte Konfigurationen

| Einsatz | Datenquelle |
|---|---|
| Symcon-Server unter Windows oder Linux | Lokale PHP- und Symcon-Funktionen |
| Weitere Windows-Rechner | [Libre Hardware Monitor 0.9.4](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases/tag/v0.9.4) mit Webserver |
| Weitere Linux-Rechner | Libre ist experimentell und für diese Konfiguration nicht freigegeben. |

Die Versionsangabe bezeichnet die getestete Windows-Konfiguration. Andere Webserver mit kompatiblen Daten bleiben erreichbar.

### Raspberry Pi mit Symcon testen

Auf dem Pi die lokale Instanz **Symcon-Server** verwenden. Der optionale [PHP-Test für die Symcon-Konsole](docs/Check-RaspberryPi.php) prüft zusätzlich, ob Temperatur, angeforderter CPU-Takt und Systemlaufzeit lesbar sind. Dazu den Inhalt in ein neues PHP-Skript auf dem Testsystem kopieren und einmal ausführen. Der Test legt keine Variablen an. Er fragt auch einen eventuell bereits laufenden lokalen Libre-Webserver auf Port 8085 ab. Eine fehlende Antwort ist für die lokale Messung unkritisch.

Libre 0.9.4 verwendet zur [CPU-Erkennung](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/blob/v0.9.4/LibreHardwareMonitorLib/Hardware/OpCode.cs) x86-Maschinencode. Das ist keine native ARM-Lösung für den Raspberry Pi. Die [Laufwerkserkennung](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/blob/v0.9.4/LibreHardwareMonitorLib/Hardware/Storage/StorageGroup.cs) wird unter Linux übersprungen.

## Schnellstart

1. **Symcon-Server** in der Liste auswählen und **Erstellen** anklicken. Eine vorhandene Instanz bleibt erhalten. Lokal funktioniert die Messung unter Windows und Linux.
2. Für einen weiteren Windows-Rechner [Libre Hardware Monitor 0.9.4](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases/tag/v0.9.4) starten. Unter **Options → Remote Web Server** Port prüfen und den Webserver starten. Die Einstellungen durch reguläres Beenden über **File → Exit** speichern. Anschließend Libre wieder starten und bei Bedarf den Autostart aktivieren.
3. Unter **Libre Hardware Monitor** im Konfigurator die private IPv4-Adresse eintragen, z. B. `192.168.1.50` oder `192.168.1.50:8086`. Mehrere Ziele durch Kommas trennen. **Übernehmen** und bei Bedarf **Aktualisieren** wählen. Auf dem Symcon-Server prüft der Konfigurator Port 8085 automatisch. Eine lokale PHP- und eine Libre-Instanz können nebeneinander bestehen.
4. In der Liste den gefundenen Rechner auswählen, **Erstellen** und die Sensoren in der Instanz aktivieren. Das Modul fragt standardmäßig alle 30 Sekunden ab. Für eine sofortige Messung **Jetzt aktualisieren** verwenden.

Der Konfigurator prüft die lokalen Adressen und die angegebenen Ziele über `/data.json`. Er durchsucht kein ganzes Subnetz. Bereits erstellte Instanzen bleiben auch bei einem Ausfall sichtbar. Den unverschlüsselten Webserver nur im vertrauenswürdigen LAN verwenden und den Zugriff möglichst auf den Symcon-Server begrenzen.

## Wenn Laufwerke fehlen

Auf dem Symcon-Rechner `http://<IP>:8085/data.json` öffnen und die Liste mit dem Gerätebaum in Libre vergleichen. Das Modul kann nur die dort veröffentlichten Sensoren übernehmen. Die Zahl der Laufwerksbuchstaben muss nicht der Zahl physischer Laufwerke entsprechen. Für die Belegung aller lokal gemeldeten Laufwerke die lokale Instanz verwenden.

Das optionale [Windows-Diagnoseskript](docs/Check-LibreDisks.ps1) lokal auf dem Rechner mit Libre ausführen. Es vergleicht Partitionen, Datenträger, Speichercontroller und die lokale Libre-Ausgabe. Es ändert keine Einstellungen. Bei abweichendem Port `-Port 8086` angeben.

### HPE Smart Array S100i und Libre Hardware Monitor

Auf einem **HPE ProLiant DL20 Gen10 mit Smart Array S100i SR Gen10** fehlten unter Libre Hardware Monitor 0.9.6 alle drei logischen RAID-Volumes bereits in `/data.json`. Nach dem Wechsel zurück auf [Version 0.9.4](https://github.com/LibreHardwareMonitor/LibreHardwareMonitor/releases/tag/v0.9.4) waren sie wieder sichtbar.

| Libre-Version | Erkannte Datenträger | Laufwerkssensoren im Modul |
|---|---|---:|
| 0.9.6 | NVMe-SSD und USB-Festplatte | 30 |
| 0.9.4 | Dieselben beiden Geräte und drei HPE-RAID-Volumes | 35 |

Mit 0.9.4 lieferte Libre für alle drei RAID-Volumes die Speicherbelegung. Bei den RAID-Volumes und der USB-Festplatte zeigten die Aktivitäts- und Übertragungswerte jedoch einen Strich. Ein Strich bedeutet, dass kein Messwert vorliegt.

Der Vergleich deutet auf ein Kompatibilitätsproblem mit dieser Controller-Konfiguration hin. Wer denselben Fehler beobachtet, kann 0.9.4 in einem separaten Ordner testen. Vor dem Vergleich Libre vollständig beenden und jeweils nur eine Version starten.

## Dieser Symcon-Server · Windows und Linux

Im Konfigurator **Symcon-Server** auswählen und erstellen. Gibt es die lokale Instanz bereits, genügt das Update. Die Messung nutzt ausschließlich Symcon- und PHP-Funktionen.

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

**Umstellung ab Build 5:** CPU, RAM, Systemlaufwerk und Laufzeit sind voreingestellt. Die lokale Variable `Uptime` enthält ab jetzt Sekunden seit dem Start des Symcon-Dienstes (`IPS_GetKernelStartTime`). Bei älteren Archivdaten und eigenen Automationen den Wechsel von Rechner- auf Dienstlaufzeit beachten. Derselbe Rechner kann parallel über mehrere Instanzen mit unterschiedlichen Quellen abgefragt werden.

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

Unter **Lokale Sensoren** zusätzlich das Häkchen **Kachel** setzen. Bei Libre genügt **Aktiv**. Die Auswahl der Darstellung verändert keine Variablen oder Archiv-Einstellungen.

Der Verlauf entsteht ab Auswahl aus echten Messungen. Beim ersten Laden einer Kurve liest das Modul, falls vorhanden, bis zu 1.000 bereits archivierte Werte der betreffenden Variable aus dem gewählten Zeitraum. Die Anzeige fasst die Messungen in etwa 120 Zeitabschnitte zusammen. Ohne Archiv bleibt der Verlauf im flüchtigen Instanzpuffer. Nach einem Neustart oder einem Wechsel des Zeitraums kann er neu beginnen. Die Kurve erscheint ab zwei Messpunkten.

## Lizenz

MIT
