# Dokumente

Posteingang der Praxis für Faxe, gescannte Post und hochgeladene Dateien. Versionen und Änderungen: [RELEASE.md](RELEASE.md).

## Was es kann

- **Eingänge:** Netzwerkordner „Scaneingang“ (PDF, PNG, JPEG vom Scanner), empfangene Faxe aus dem Modul Fax (sie liegen dann nur noch hier), Hochladen im Browser
  (auch per Ziehen auf die Liste). KIM-Nachrichten folgen in einer späteren Version.
- **Aufbereitung** (jeder Schritt abschaltbar): leere Seiten entfernen, Text erkennen, wenn das Dokument keinen enthält (der Text liegt danach
  unsichtbar über dem Bild), Seiten gerade drehen, große Dateien verkleinern. Seiten lassen sich auch von Hand drehen und entfernen.
- **Erfassung durch eine KI** (freiwillig; über einen KI-Anbieter der Basis: eigener Server im Praxisnetz oder externer Dienst): Art (Facharztbrief, Krankenhausbrief, Anfrage
  Pflegeheim, Werbung, Sonstiges), Absender, Datum, Betreff, Zusammenfassung, Patient und **Dringendes** (z. B. neue Krebsdiagnose, eilige Anfrage
  aus dem Pflegeheim, geänderter Medikamentenplan). Die KI schlägt nur vor; alles lässt sich ändern. Daraus entsteht ein einheitlicher Name
  („Krankenhausbrief Klinikum Beispielstadt 08.12.2026“).
- **Patient in T2med:** Suche mit Nachname, Vorname und Geburtsdatum; bei mehreren Treffern wählt die Anmeldung.
- **Arbeiten am Dokument:** Aufgaben anlegen (für eine Person oder alle, mit Fälligkeit), Akte in T2med öffnen, einer Ärztin oder einem Arzt zur
  Ansicht schicken, erledigen, Papierkorb (7 Tage).
- **Vidieren:** Vorgelegte Dokumente stehen unter „Zu vidieren“; Dringendes liegt dort von selbst zusätzlich, bis es ärztlich gesehen ist.
  Der Vermerk der Ärztin oder des Arztes geht zurück an die Anmeldung.
- **Ablage in T2med:** das Dokument als PDF in die Akte, auf Wunsch mit einem Karteieintrag aus Titel, Zusammenfassung und Vermerk.

## Was man braucht

- Einen Scanner oder ein Multifunktionsgerät, das in einen Netzwerkordner (SMB) scannt. Für Faxe das Modul Fax.
- Für die KI: einen eigenen Rechner mit Grafikkarte im Praxisnetz (OpenAI-kompatible Schnittstelle) **oder** einen externen Dienst, eingerichtet unter Einrichtung → Verbindungen → KI-Anbieter. Bei einem
  externen Dienst verlässt der vollständige Text jedes Dokuments die Praxis; das geht nur nach bestätigtem Datenschutz-Hinweis durch den Admin.
- Für Suche und Ablage in T2med: die Anmeldung ohne Aufruf aus der Akte (Einrichtung → T2med) und die Freigabe dieser Funktion durch T2med.

## Einrichten

1. Einrichtung → Module → „Dokumente“ installieren.
2. Einrichtung → Dienste → Netzwerkordner: Zugang für die Freigabe „Scaneingang“ ansehen und am Scanner als Ziel eintragen.
3. Für die KI: Einrichtung → Verbindungen → KI-Anbieter anlegen.
4. Dokumente → Einstellungen: Eingänge, Aufbereitung, KI (Anbieter wählen) und T2med nach Bedarf einschalten.
5. Praxis → Benutzer und Gruppen: Ärztinnen und Ärzten das Recht „Dokumente vidieren“ geben.

## Rechte

- **Posteingang bearbeiten** (`eingang`, für MFA vorgewählt): Dokumente sehen, Angaben ändern, Aufgaben, vorlegen, ablegen, erledigen.
- **Dokumente vidieren** (`vidieren`): vorgelegte und dringende Dokumente ansehen und als gesehen vermerken.
- Einstellungen nur Admins. Aufgaben abhaken dürfen alle mit Zugang zum Modul.

## Stand

Nur mit Tests und in der Vorschau geprüft: nicht auf der VM, nicht mit echtem Scanner, Fax, KI-Dienst oder T2med. Der Text der
Datenschutz-Hinweise ist nicht rechtlich geprüft.
