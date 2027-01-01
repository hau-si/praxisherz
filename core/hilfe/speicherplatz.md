---
titel: Speicherplatz und Protokoll des Servers
kurz: Sehen, was Platz braucht, Überflüssiges löschen und für eine Fehlersuche ausführlich mitschreiben lassen.
gruppe: Einrichten
reihe: 95
suche: speicherplatz platz platte festplatte ssd voll vm wächst größer aufräumen löschen trim verschleiß protokoll journal log debug debugmodus ausführlich fehlersuche
programm: /verwaltung/server?bereich=zustand
symbol: archiv
seiten: /verwaltung/server?bereich=zustand#aufraeumen /verwaltung/sicherheit?bereich=diagnose#protokoll
aufgaben: nein
stand: 27.12.2026
---
Praxisherz räumt einmal in der Woche von selbst auf. Wollen Sie sofort Platz schaffen, geht das auch von Hand. Dafür brauchen Sie ein Admin-Konto.

## Aufräumen {#aufraeumen}

#### Nachsehen
Öffnen Sie **Einrichtung → Server** und oben [[Zustand]]. Unter „Speicherplatz“ steht, was weg kann und wie viel Platz es braucht. Mit [[Neu messen]] wird die Liste aufgefrischt.

Unter [[Was den Platz braucht]] steht je Teil, wie viel er belegt und wie viel im letzten Monat dazukam. Die zweite Zahl erscheint etwa 30 Tage nach der ersten Messung.

#### Löschen
Nehmen Sie den Haken weg, wo etwas bleiben soll. Klicken Sie auf [[Ausgewähltes aufräumen]] und bestätigen Sie die Frage.

> Danach: Oben steht, wie viel frei geworden ist.

> Klappt nicht: Läuft gerade eine Sicherung oder ein Update, wird nichts gelöscht. Versuchen Sie es danach noch einmal.

Nie gelöscht werden Patientendaten, Dokumente, Aufnahmen, Rechnungen, Sicherungen, Papierkörbe und Einstellungen. Was Praxisherz nicht kennt, nennt es nur.

Wie lange Praxisherz Faxe, Termine und andere Daten behält, stellen Sie unter [Löschfristen](/hilfe/loeschfristen) ein. Dort steht auch, wie viel Platz sie brauchen.

## Die virtuelle Maschine wächst weiter {#vm}
Eine virtuelle Maschine (VM) ist ein Server als Datei, zum Beispiel auf einem Synology-NAS. Diese Datei wird beim Löschen oft nicht kleiner. Praxisherz benutzt den frei gewordenen Platz aber wieder, deshalb wächst sie viel langsamer. Ob Ihre VM freien Platz zurückgeben kann, steht unter „Speicherplatz“. Wird der Platz auf dem NAS knapp, fragen Sie Ihre IT-Betreuung; die Schritte stehen in der technischen Anleitung zur Installation unter „Die VM wächst“.

## Ausführlich mitschreiben {#protokoll}
Normalerweise schreibt der Server nur Fehler und Wichtiges auf. Bittet Sie jemand bei der Fehlersuche darum, lassen Sie ihn kurz alles aufschreiben. Patientendaten stehen auch dann nicht darin.

#### Einschalten
Öffnen Sie **Einrichtung → Sicherheit** und dort [[Diagnose]]. Unter „Ausführliches Protokoll“ klicken Sie auf [[Für 1 Stunde einschalten]].

> Danach: Auf jeder Einrichtungsseite steht oben, dass es an ist. Es schaltet sich von selbst wieder aus.
