# Telefon – Modul von Praxisherz

Telefonanlage auf dem Praxisserver: Leitungen, Telefone, Warteschlange, Sprachmenü mit Ansagen – und aufgesprochene Anliegen der Anrufer
(Rezept, Termin, Überweisung, Rückruf) als Text zum Abarbeiten.

Version 0.1.0-beta.46 (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![telefon-vorgaenge](../../docs/screenshots/telefon-vorgaenge.png)

![telefon-statistik](../../docs/screenshots/telefon-statistik.png)

![telefon-anlage](../../docs/screenshots/telefon-anlage.png)

## Was es kann

- **Anlage:** Leitungen der Anbieter, Telefone der Praxis (automatische Einrichtung für Snom-Telefone über die MAC-Adresse), Warteschlange, Rufgruppen,
  Kanalgrenze. Stellt auch die Faxleitung für das Modul Fax bereit.
- **Sprachmenü:** Ansagen per Sprachausgabe auf dem Server (wahlweise nachladbar), Wartemusik, Zeiten und Vertretung aus Praxis → Öffnungszeiten.
- **Vorgänge:** Anrufer sprechen ihr Anliegen auf; die Spracherkennung auf dem Server macht daraus eine Karte (Name, Geburtsdatum, Rückrufnummer, Anliegen).
  Reiter Neu, In Bearbeitung, Erledigt, Papierkorb; Übernehmen, Dringend, Kommentare, Zurückrufen, SMS an den Anrufer, Tonaufnahme 14 Tage anhören.
  Vorgänge liegen verschlüsselt auf dem Server.
- **Anrufe:** Live-Übersicht (wer wartet, wer telefoniert), per Klick wählen über das eigene Telefon.
- **Statistik:** Anrufe je Tag, Anliegen, angenommene Anrufe, Wartezeit, Zeiten mit den meisten Anrufen – ohne Nummern und Namen.
- **T2med:** Patienten suchen und die Akte am Arbeitsplatz öffnen.

## Was man braucht

- SIP-Leitung eines Anbieters und SIP-Telefone (z. B. Snom).
- Firewall (wird vom Modul angemeldet): Telefone 5060/UDP und Einrichtung 8780/TCP im Praxisnetz, Anbieter 5070/UDP und Sprache 12000–12999/UDP nach außen.
- Für die Spracherkennung genug Arbeitsspeicher und Speicherplatz (Modelle werden auf Wunsch nachgeladen).

## Einrichten

1. Unter Betrieb → Module „Telefon“ installieren.
2. Telefon → Einstellungen: Leitung eintragen, Telefone anlegen, Rufnummern zuordnen.
3. Optional: Sprachmenü, Ansagen, Wartemusik und Spracherkennung einschalten.

## Rechte

Vergeben unter Praxis → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Zustand der Anlage ansehen** (`status`)
- **Namen der Telefone und Warteschlange ändern** (`nebenstellen`)
- **aufgesprochene Anliegen (Rezept, Termin, Rückruf …) lesen und erledigen** (`vorgaenge`)
- **Live-Übersicht der Anrufe sehen (wer wartet, wer telefoniert)** (`anrufe`)
- **per Klick wählen und zurückrufen (eigenes Telefon klingelt zuerst)** (`waehlen`)
- **Telefone in den Rufgruppen Normal und ROT an- und abmelden** (`rufgruppen`)
- **Zeiten, Ansagetexte und Menütasten des Sprachmenüs ändern** (`sprachmenue`)
- **Patienten im T2med-Telefonverzeichnis suchen und Akte in T2med öffnen** (`patienten`)
- **Anrufstatistik sehen (ohne Nummern und Namen)** (`statistik`)

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
