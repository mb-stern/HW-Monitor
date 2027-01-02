# HW Monitor 3.0

[Installation, unterstützte Systeme und Gesamtübersicht](../README.md)

## Datenquelle wählen

- **Lokal** liest den Symcon-Server unter Windows oder Linux einschließlich Raspberry Pi OS direkt über PHP und Symcon aus. Dafür ist keine Zusatzsoftware nötig.
- **Glances** bindet Windows, Linux, Raspberry Pi OS und macOS über die REST-API 4 oder 5 ein. [Installationsskripte und Einrichtung](../README.md#glances-installieren)
- **Libre Hardware Monitor** liefert unter Windows die vom Webserver bereitgestellten Hardware- und Sensorwerte.

Unter **Kachel** die sichtbaren Werte auswählen. **Variable** nur für Messwerte aktivieren, die zusätzlich als Symcon-Variable benötigt werden. [Darstellung und Vollbild](../README.md#darstellung-und-vollbild)

## Libre Hardware Monitor einrichten

1. In Libre Hardware Monitor den Webserver aktivieren. Prüfen, ob `http://<Adresse>:8085/data.json` vom Symcon-Server erreichbar ist.
2. In Symcon eine Instanz **HW Monitor** anlegen. Für Libre unter **Verbindung, Intervall und Verlauf** Adresse und Port eintragen. Übernehmen und das Formular neu öffnen. Auch auf dem Symcon-Rechner selbst kann Libre genutzt werden.
3. Unter **Kachel** die kompakte Vorauswahl anpassen, **Variable** nur bei Bedarf anhaken, unter **Darstellung** zwischen Balken, Gauge, Verlauf und Nur Wert wählen und übernehmen. Die Spalte **Messwert** enthält eine Momentaufnahme. Bei einer Störung steht die Meldung oberhalb der Liste.
4. Für die HTML-SDK-Kachel die **Instanz** in der Kachelvisualisierung auswählen. Die Kachel zeigt die angehakten Sensoren mit aktuellem Wert, Minimum und Maximum. Für die gemeinsame Kachel im Konfigurator **Alle Rechner** anlegen.

## Variablen

Jeder unter **Variable** ausgewählte Libre-Sensor erhält eine numerische Istwertvariable unter der Instanz. Aktivierte Sensoren werden anhand der Sensor-ID zugeordnet. Bei einer Abwahl stoppt die Aktualisierung. Die Variable bleibt mit ihrem letzten Wert erhalten, damit Archivdaten und Verknüpfungen erhalten bleiben. Bereits vorhandene Variablen für Pfad, Minimum und Maximum werden für aktive Sensoren weiter aktualisiert. Bei neuen Sensoren entstehen diese zusätzlichen Variablen nicht.

## Libre-Version

Die Instanz zeigt die von Libre gemeldete Version ohne Update-Empfehlung. Glances nutzt eine eigene Instanz und ändert die Libre-Auswahl nicht.

## PHP

`HW_Update(12345);` fragt die Instanz mit der angegebenen ID ab. `HW_LibreVersion(12345);` liefert die gemeldete Version.

## Versionen

**Version 3.0 (development, Build 31)**

* HTML-SDK für die Rechner und die Gesamtübersicht, lokale PHP-Messungen und Libre.
* Quellenspezifische Formulare, parallele Quellen auf demselben Rechner und Glances-Unterstützung.

**Version 2.2 (31.01.2026)**
* Anpassungen zur Storekompatibilität.

**Version 2.1 (02.01.2026)**
* Umbau auf IPSModuleStrict und hochsetzen der Kompatibilität auf 8.1.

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

## Lizenz

Dieses Modul steht unter der **MIT-Lizenz**.  
© 2025 Stefan Künzli  
[https://opensource.org/licenses/MIT](https://opensource.org/licenses/MIT)