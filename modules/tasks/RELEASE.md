# Release-Notizen Tasks

## 0.1.0-beta.3

- **Kacheln für „Team heute“ auf der Startseite von Praxisherz** (Wunsch des Nutzers): Mit dem Recht „listen“ liefert das Modul Besetzung der Arbeitsplätze (unbesetzt ist rot, wenn dort heute Aufgaben anstehen), Aufgaben heute mit Balken je Arbeitsplatz und Funktion sowie die Geräte mit fälliger Wartung (`GET /tasks/hinweise?team=1`, Basis 0.22.0-beta.75).
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM**.

## 0.1.0-beta.2

- **Versäumtes wird sichtbar** (Wunsch des Nutzers): Der Verlauf beginnt mit „Nicht erledigt“ – jede Aufgabe, deren Zeitraum abgelaufen ist, ohne dass jemand abgehakt hat (7 Tage bis 1 Jahr). Gezählt wird erst ab dem Anlegen der Aufgabe.
- Mit dem Recht „listen“ zeigt der Verlauf zusätzlich **„Erledigt je Arbeitsplatz und Funktion“** (erledigt von fällig, Anteil in Prozent), und „Mein Überblick“ auf der Startseite meldet, wie viele Aufgaben gestern offen blieben.
- Die Hinweise an Praxisherz tragen jetzt eine Zahl: offene Aufgaben und überfällige Geräte erscheinen als Zähler neben „Tasks“ in der Seitenleiste und im Titel des Browser-Tabs (Basis 0.22.0-beta.73).
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM**.

## 0.1.0-beta.1

- **Neues Modul „Tasks“** (Wunsch des Nutzers, Entwurf A „Mein Tag“ mit der Tafel aus Entwurf B als Reiter „Team“), Webpfad `/tasks`.
- **Start – Meine Aufgaben:** eine Abhakliste je Person: die Aufgaben des heutigen Arbeitsplatzes, der eigenen Funktionen und die Aufgaben für alle, gegliedert in „Heute“, „Diese Woche“ und „Diesen Monat und später“. Beim Abhaken stehen Kürzel und Uhrzeit dabei; den eigenen Haken kann man zurücknehmen.
- **Arbeitsplatz für heute:** entweder selbst wählen („Heute bin ich: Labor“) oder aus dem Wochenplan der Praxisleitung; die eigene Wahl gilt für den Tag und geht vor.
- **Team:** Tafel mit einer Spalte je Arbeitsplatz (wer ist heute dort, Fortschritt), darunter die Funktionen. Jede Person mit Zugang darf überall abhaken. Die Seite lädt jede Minute neu.
- **Listen** (Recht „listen“): Aufgaben anlegen für alle, einen Arbeitsplatz oder eine Funktion; Intervalle täglich (mit Wochentagen), wöchentlich, monatlich, quartalsweise, halbjährlich, jährlich oder alle n Tage; Arbeitsplätze und Funktionen pflegen (Funktion = einzelne Personen und/oder eine Gruppe der Basis); Wochenplan Montag bis Samstag. Mitgeliefert: Empfang, Labor, Telefon, Eingriffsraum sowie Impf-, Praxis- und Abrechnungsmanagement.
- **Gerätebuch:** Geräte mit Standort, Seriennummer, Wartungsintervall, nächster Fälligkeit und Ansprechpartner (Firma, Name, Telefon, E-Mail); „Wartung eintragen“ berechnet die nächste Fälligkeit. Überfälliges rot, in den nächsten 30 Tagen Fälliges gelb; fällige Geräte erscheinen bei Personen mit dem Recht „geraete“ auch auf der Startseite des Moduls.
- **Verlauf:** wer hat wann was abgehakt (7 Tage bis 1 Jahr) und die eingetragenen Wartungen.
- Aufgaben und Geräte können freiwillig auf ein QM-Dokument verweisen (Nummer aus `/qm/dokument/…`).
- Meldet der Startseite von Praxisherz, was ansteht (`GET /tasks/hinweise`, braucht Basis 0.22.0-beta.70).
- Urlaub und Abwesenheiten sind bewusst noch nicht enthalten. Ein versäumter Zeitraum wird nicht nachgetragen: eine nicht abgehakte tägliche Aufgabe ist am nächsten Tag wieder neu offen.
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM**.
