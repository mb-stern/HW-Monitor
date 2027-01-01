# HW Monitor 3.0

[Lokale Sensoren, SSH und Gesamtübersicht](../README.md) · [Installationsskripte](../docs/setup/README.md)

## SSH für Windows und Linux

Im Konfigurator **Skripte und Installation** aufklappen, das passende Skript am Ziel starten und den Konfigurator aktualisieren. Bei einer bestehenden Kopplung das neue Skript einmal zur Aktualisierung ausführen. In der Rechnerinstanz nach der ersten Messung **SSH-Sensoren** öffnen und Variable und Kachel getrennt auswählen. [Messwerte und Hinweise](../README.md)

## Libre Hardware Monitor einrichten

1. In Libre Hardware Monitor den Webserver aktivieren. Prüfen, ob `http://<Adresse>:8085/data.json` vom Symcon-Server erreichbar ist.
2. In Symcon eine Instanz **HW Monitor** anlegen. Für Libre unter **Verbindung, Intervall und Verlauf** Adresse und Port eintragen. Übernehmen und das Formular neu öffnen. Auch auf dem Symcon-Rechner selbst kann Libre genutzt werden.
3. In der Liste die gewünschten Sensoren unter **Aktiv** markieren, unter **Darstellung** zwischen Balken, Gauge, Verlauf und Nur Wert wählen und übernehmen. Die Spalte **Messwert** enthält eine Momentaufnahme. Bei einer Störung steht die Meldung oberhalb der Liste.
4. Für die HTML-SDK-Kachel die **Instanz** in der Kachelvisualisierung auswählen. Die Kachel zeigt die angehakten Sensoren mit aktuellem Wert, Minimum und Maximum. Für die gemeinsame Kachel im Konfigurator **Alle Rechner** anlegen.

## Variablen

Jeder ausgewählte Libre-Sensor erhält eine numerische Istwertvariable unter der Instanz. Aktivierte Sensoren werden anhand der Sensor-ID zugeordnet. Bei einer Abwahl stoppt die Aktualisierung. Die Variable bleibt mit ihrem letzten Wert erhalten, damit Archivdaten und Verknüpfungen erhalten bleiben. Bereits vorhandene Variablen für Pfad, Minimum und Maximum werden für aktive Sensoren weiter aktualisiert. Bei neuen Sensoren entstehen diese zusätzlichen Variablen nicht.

## Versionsprüfung

Beim Start und anschließend im laufenden Betrieb prüft das Modul automatisch die stabile GitHub-Version. Der Hinweis erscheint in der Instanz und im Konfigurator. Bei älteren Libre-Versionen kann die installierte Versionsnummer in den Daten fehlen. Die Sensorabfrage funktioniert unabhängig von GitHub.

## PHP

`HW_Update(12345);` fragt die Instanz mit der angegebenen ID ab. `HW_LibreVersion(12345);` liefert den gespeicherten Versionshinweis.

## Versionen

**Version 3.0 (development)**

* HTML-SDK für die Rechner und die Gesamtübersicht, lokale PHP-Messungen und SSH.
* Quellenspezifische Formulare, parallele Quellen auf demselben Rechner und automatische Libre-Versionsprüfung.

**Version 2.2 (31.01.2026)**
* Anpassungen zur Storekompatibilität.

**Version 2.1 (02.01.2026)**
* Umbau auf IPOSModuleStrict und hochsetzen der Kompatibilität auf 8.1.

**Version 2.0 (20.10.2025)**
* Komplette Überarbeitung mit Checkbox-basierter Auswahl. Achtung, beim Update werden bestehende Variablen gelöscht.
* Automatische Sensor-Erkennung aus JSON.
* Variablennamen basieren nun auf der Sensor-UID.
* Benutzer kann Variablennamen beibehalten.
* Automatische Bereinigung nicht aktivierter Sensoren.

**Version 1.9 (15.06.2025)**
* Variablen bleiben erhalten, wenn keine Daten vom Hardware Monitor verfügbar sind.
* Einige Codeoptimierungen

**Version 1.8 (22.12.2024)**
* Anpassung Modulname
* Anpassung Readme mit geänderter URL

**Version 1.7 (19.12.2024)**
* Der Name des Wertes wird wieder angezeigt.

**Version 1.6 (07.07.2024)**
* Spenden-Button hinzugefügt.
* Dokumentationslink hinzugefügt.

**Version 1.5 (05.05.2024)**
* Fehler behoben, dass alle Variablen gelöscht wurden, wenn die Verbindung unterbrochen war.

**Version 1.4 (18.03.2024)**
* Variablen mit Präfix (ID XX) übersichtlicher dargestellt.
* Nur noch vier Variablen pro ID (vorher sechs).

**Version 1.3 (17.02.2024)**
* Codeanpassung für Store-Kompatibilität.
* Debug und Fehlermeldungen verbessert.

**Version 1.2 (05.02.2024)**
* Debug hinzugefügt.
* Muster-IP-Adresse entfernt.
* Fenstergröße für ID-Liste im Formular angepasst.

**Version 1.1 (23.01.2024)**
* Variablenprofile erstellt und zugeordnet.

**Version 1.0 (21.01.2024)**
* Initiale Version.

---

### 9. Lizenz

Dieses Modul steht unter der **MIT-Lizenz**.  
© 2025 Stefan Künzli  
[https://opensource.org/licenses/MIT](https://opensource.org/licenses/MIT)