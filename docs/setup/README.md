# HW Monitor einrichten

Den Symcon-Server lokal per PHP auslesen. Für Libre den Webserver einschalten. Für Glances im Konfigurator **Installation und Downloads** öffnen und das Skript auf dem Ziel starten. [Downloads und Startbefehle](../../README.md#glances-installieren).

- Windows benötigt Python 3.12 für alle Benutzer. Fehlt es, versucht das Skript die Installation per WinGet. Bei „nicht digital signiert“ die Datei prüfen und ggf. unter **Eigenschaften → Zulassen** freigeben. Autostart über die Aufgabe **HWMonitor-Glances** mit dem lokalen Dienstkonto. Die Firewallregel gilt für private und Domänennetze.
- Debian, Ubuntu und Raspberry Pi OS benötigen systemd und Python ab 3.11. Der Dienst **hwmonitor-glances** läuft mit einem eigenen dynamischen Benutzer. Status mit `systemctl status hwmonitor-glances`.
- macOS benötigt Python ab 3.11 oder Homebrew. **de.hwmonitor.glances** läuft als LaunchAgent ab Anmeldung. Eingehende Verbindungen bei Bedarf in der lokalen Firewall zulassen.

Das Skript richtet [Glances 5.0.1](https://pypi.org/project/Glances/5.0.1/) in einer eigenen Python-Umgebung ein und prüft CPU und RAM lokal. Glances selbst lauscht auf 127.0.0.1:61218. Ein mitgelieferter HTTP-Handler liefert auf TCP 61208 ausschließlich ausgewählte Messgruppen an localhost und die angegebene private Symcon-IP. Kein Prozessverzeichnis, keine Weboberfläche, keine Übertragung ins Internet. HTTP ist unverschlüsselt. Nur im vertrauenswürdigen LAN verwenden und keine Portweiterleitung einrichten.

Bei geänderter Symcon-IP das Skript erneut ausführen. Im Browser auf dem Symcon-Server `http://ZIEL-IP:61208/api/5/all` prüfen. Bereits laufende Glances-Server auf dem Standardport direkt verwenden.
