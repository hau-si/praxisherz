# Code von Thomas Kienzle in Praxisherz: Herkunft, Lizenz, Stand

Stand: 03.12.2026. Keine Rechtsberatung; vor dem ersten Verkauf von einem Anwalt (IT-/Urheberrecht) bestätigen lassen.

## Was die MIT-Lizenz erlaubt

Die MIT-Lizenz erlaubt **jedem** ohne Vertrag und ohne Gebühr, den Code zu nutzen, zu ändern, mit eigenem Code zusammenzuführen,
weiterzugeben, **unterzulizenzieren und zu verkaufen** – auch in kostenpflichtiger, nicht offener Software und auch durch eine GmbH.
Einzige Pflicht: In allen Kopien oder wesentlichen Teilen muss der Vermerk „Copyright (c) … Thomas Kienzle“ samt Lizenztext
mitgeliefert werden. Eine unter MIT veröffentlichte Fassung kann der Urheber nach herrschender Meinung nicht zurückziehen.

Code **ohne** Lizenzdatei ist dagegen „alle Rechte vorbehalten“: Er darf ohne Zustimmung des Urhebers weder übernommen noch
verkauft werden, auch wenn er öffentlich auf GitHub steht.

## Bestand (geprüft am 03.12.2026 an den öffentlichen Repositories)

| Quelle | Lizenz dort | Wo in Praxisherz | Stand |
|---|---|---|---|
| kienzlefon 2.7 | **MIT** (`LICENSE`) | `modules/telefon/kienzlefon/` (unverändert, eigene `LICENSE`) | bleibt, unbedenklich |
| kienzlefax-fuer-linux 3.5.0 | **MIT** (`LICENSE`) | Vorlagen in `modules/telefon/lib/anlage.py` (Leitungen, Kanalgrenze, Telefonie), der Faxversand (`modules/telefon/lib/kfx/`) ist seit Telefon beta.100 eigener Code; das Modul Fax (`Fax.php`) ist seit 12.12.2026 entfernt, Fax senden ist im Modul Dokumente neu geschrieben (`Faxen.php`, eigener Code) | bleibt für den Rest; MIT-Hinweis im Anhang der `LICENSE`, seit Fax beta.37/Telefon beta.63 auch im Modularchiv |
| kienzle-suite-beta (praxisherz-sumup, Branch `rechnungseingang`) | Projekt von Dr. Simon Hauck | Basis (Anmeldung, Firewall, Drucker, Updater …), Kasse | eigener Code, bleibt |

Nicht von Thomas: alle übrigen Module, Briefkasten, Lizenzserver, Start-ISO, VM, Agent und der größte Teil der Basis.

## Wie neu geschrieben wurde

- Verhalten beschrieben aus Oberfläche, Dateiformaten und Aufrufern; öffentliche Schnittstellen, Datenformate und Ausgaben (z. B. ESC/POS-Bytes,
  JSON-Felder, Kalendereinträge) bleiben gleich – Formate und Abläufe sind nicht geschützt.
- Rümpfe, Aufbau, Namen, Kommentare und die Tests mit eigenem Aufbau neu geschrieben.
- Ähnlichkeitsprüfung gegen das Original (gleiche Zeilen ab 25 Zeichen): vorher bis 100 % je Datei, nachher nur noch allgemeine Zeilen
  (Signaturen, Standardaufrufe). Werte stehen in den Release-Notizen der Teile.
- Hinweis: Ein „Reinraum“ (Entwickler kennt das Original nicht) war nicht möglich. Geschützt ist der konkrete Text, nicht Idee oder Funktion.
- Die frühere Git-Geschichte enthält den alten Code weiterhin. Vor einem Verkauf klären, ob das Repository mit neuer Geschichte
  beginnen soll (es wird ohnehin privat), und ob die alten öffentlichen Releases gelöscht werden.

## Regeln für die Zukunft

- `CONTRIBUTING.md`: Beiträge anderer nur unter MIT; fremder Code nur mit nachgewiesener passender Lizenz, Quelle und Lizenz festhalten.
- Die Anbindung an die Projekte von Thomas ist seit dem 08.12.2026 beendet: Es wird nichts mehr aus seinen Repositories nachgezogen. Neuer Code von ihm käme nur noch als Beitrag mit dem Satz aus `CONTRIBUTING.md`.

## Offen (nicht beauftragt)

- Interne Namen mit „praxisherz“ (`praxisherz-…`-Dienste, `/opt/praxisherz`, `Praxisherz\Core`): kein Lizenzthema, aber ein Personenname; Umbau braucht eine Umzugsroutine.
- Neubau der MIT-Teile (Kienzlefon, Kienzlefax-Worker): rechtlich nicht nötig.
- Freiwillig sinnvoll: kurze schriftliche Bestätigung von Thomas, dass kienzlefon und kienzlefax unter MIT stehen und keine fremden Rechte enthalten.
