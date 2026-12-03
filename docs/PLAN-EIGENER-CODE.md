# Übernommener Code von Thomas Kienzle: MIT-Lizenz und Plan für den Rest

Stand: 03.12.2026. Keine Rechtsberatung; vor dem ersten Verkauf von einem Anwalt (IT-/Urheberrecht) bestätigen lassen.

## Was die MIT-Lizenz erlaubt

Die MIT-Lizenz erlaubt **jedem** ohne Vertrag und ohne Gebühr, den Code zu nutzen, zu kopieren, zu ändern, mit eigenem Code
zusammenzuführen, zu veröffentlichen, weiterzugeben, **unterzulizenzieren und zu verkaufen** – auch in kostenpflichtiger,
nicht offener Software und auch durch eine GmbH.

Einzige Pflicht: In allen Kopien oder **wesentlichen Teilen** muss der Vermerk „Copyright (c) … Thomas Kienzle“ samt
Lizenztext mitgeliefert werden. Gewährleistung und Haftung des Urhebers sind ausgeschlossen. Eine bereits unter MIT
veröffentlichte Fassung kann der Urheber nach herrschender Meinung nicht nachträglich zurückziehen; er kann nur künftige
Fassungen anders lizenzieren.

**Ergebnis:** Für den Code, der aus den öffentlichen MIT-Fassungen übernommen wurde, ist **kein Vertrag mit Thomas nötig**.
Praxisherz darf ihn unter der eigenen Nutzungslizenz verkaufen, solange der MIT-Hinweis mitgeliefert wird.

## Was die MIT-Lizenz nicht abdeckt

| Punkt | Warum | Lösung ohne Vertrag |
|---|---|---|
| Künftige Beiträge von Thomas in diesem Repository | Neuer Code gehört zunächst ihm; ohne Lizenzangabe ist unklar, ob er verkauft werden darf. In der sichtbaren Git-Geschichte gibt es keine Commits von ihm. | Regel in `CONTRIBUTING.md`: Beiträge stehen unter MIT (oder Thomas veröffentlicht sie in seinem eigenen Repository unter MIT, und sie werden von dort übernommen). Oder: Er trägt nichts mehr direkt bei. |
| Code, der nicht aus einer öffentlichen MIT-Fassung stammt | Z. B. privat geschickte Dateien – davon ist nichts bekannt. | Bei jeder weiteren Übernahme Quelle, Fassung und Lizenz in Release-Notiz bzw. `HERKUNFT.md` festhalten (wie bisher). |
| Fremde Rechte in seinem Code | MIT schließt jede Zusicherung aus. | Bekannte Drittteile stehen in `THIRD_PARTY_NOTICES.md` (Kienzlefon), Wartemusik von Johannes Plachetka (MIT). |
| Name „Kienzle“ in internen Namen | Kein Lizenzthema, aber ein Personenname (Namensrecht). Sichtbar ist er nirgends mehr. | Optional umbenennen (Schritt 3). |

## Bestand (was von Thomas stammt)

Quellen, alle unter MIT von Dr. Thomas Kienzle (bei kienzle-suite-beta „und Mitwirkende“):

| Quelle | Wo im Repository | Umfang | Grad des Umbaus |
|---|---|---|---|
| kienzlefon 2.7 | `modules/telefon/kienzlefon/` (Ordner mit eigener `LICENSE`, unverändert) | ca. 16 000 Zeilen Python | unverändert, nur eingebunden |
| Kienzlefax 3.5.0 | `modules/telefon/lib/kfx/` (Worker, AGI, PDF-Kopfzeile) | ca. 2 400 Zeilen | fast unverändert |
| Kienzlefax 3.5.0 | `modules/telefon/lib/anlage.py` (Vorlagen für Asterisk), `src/Anlage.php` | ca. 1 600 Zeilen | Vorlagen übernommen, Rest neu |
| Kienzlefax 3.5.0 | `modules/fax/src/Fax.php` (aus `kienzlefax.php`), `public/index.php` | ca. 1 400 Zeilen | stark umgebaut |
| t2med-terminzettel 1.3.1 (aus der SumUp-Suite) | `modules/terminzettel/lib/terminzettel.py`, `preview.py`, `escpos.py`, `calendar_qr.py`, `logo.py` | ca. 1 600 Zeilen | teilweise umgebaut |
| kienzle-sumup / kienzle-suite-beta | `modules/kasse/` (Kasse 2.0.0 = Übernahme), z. B. `InvoiceExport.php` | ca. 8 600 Zeilen gesamt | stark umgebaut, Kern (SumUp, GOÄ, Belege) übernommen |
| kienzle-suite-beta | Basis: `Auth.php`, `Passwords.php`, `Network.php`, `Throttle.php`, `Command.php`, `Problem.php`, `lib/kienzle/firewall.py`, `drucker.py`, `update.py`, `apparmor.py` | ca. 2 500 Zeilen | teilweise umgebaut |

Nicht von Thomas: alle übrigen Module (Signatur, QM, Aufgaben, Homepage, Fragebogen, Personal, Beispiel), Briefkasten,
Lizenzserver, Start-ISO, VM, Agent und der größte Teil der Basis.

## Plan

### Schritt 1 – Pflicht: MIT-Hinweis überall mitliefern (klein)

Module werden als eigene Archive verteilt. Bisher hat nur die Kasse eine `LICENSE` mit dem MIT-Anhang; **Fax, Telefon
(Kienzlefax-Teile) und Terminzettel haben keinen**. Das verletzt die einzige Bedingung der MIT-Lizenz.

- `LICENSE` (gleich `core/LICENSE`) in `modules/fax`, `modules/telefon`, `modules/terminzettel`; Test, der die Dateien gleich hält, erweitern.
- `scripts/release-bauen` packt je Modul nur `modules/<id>/` – die Datei muss also im Modulordner liegen. Die Basis (auch VM-Abbild und Start-ISO) hat `core/LICENSE`.
- Anhang um „t2med-terminzettel“ ergänzen (bisher nur „SumUp-Suite und Kienzlefax“).

### Schritt 2 – Regel für künftige Beiträge (klein)

- `CONTRIBUTING.md`: Beiträge Dritter werden nur unter MIT angenommen (Satz im Pull Request bestätigen). Damit braucht es auch
  für neue Arbeit von Thomas keinen Vertrag; seine Beiträge fallen dann ebenfalls unter den MIT-Anhang.

### Schritt 3 – Optional: interne Namen (mittel, Risiko für bestehende Installationen)

- `kienzle-…`-Dienste, `/opt/kienzle`, `/etc/kienzle`, `/var/lib/kienzle`, `ks-…`-Benutzer, `Kienzle\Core`, `X-Kienzle-*`.
- Braucht eine Umzugsroutine im Installer (Daten, Dienste, AppArmor, nginx, Agent auf allen PCs). Der Nutzer hat den Umbau am
  27.11.2026 abgebrochen; nur auf eigenen Wunsch.

### Schritt 4 – Optional: Neubau der übernommenen Teile (groß)

Nur nötig, wenn Praxisherz ganz ohne MIT-Anhang auskommen soll. Der Anhang darf erst entfallen, wenn kein wesentlicher Teil mehr übrig ist.

Vorgehen je Teil:
1. Beschreibung des Verhaltens aus Oberfläche, Dateiformaten und Asterisk-Verhalten schreiben (nicht aus dem Code).
   Formate (Austauschordner, `job.json`, Kontextnamen `kfx-*`) und Abläufe sind nicht geschützt und dürfen bleiben.
2. Eigene Tests aus dieser Beschreibung (die Tests aus Kienzlefon nicht übernehmen).
3. Neu schreiben mit eigenem Aufbau, ohne Code zu kopieren.
4. Ähnlichkeitsprüfung gegen das Original (Token-Vergleich), dann das Original löschen und die Herkunft in der Release-Notiz festhalten.

Hinweis: Ein echter „Reinraum“ (Entwickler kennt das Original nicht) ist nicht möglich, weil der Code hier bekannt ist.
Geschützt ist aber nur der konkrete Text, nicht Idee oder Funktion; mit eigenem Aufbau ist das in der Praxis unbedenklich.

Reihenfolge (zuerst, was am meisten fremden Code entfernt):

| Nr. | Teil | Neu zu bauen | Aufwand |
|---|---|---|---|
| 4a | Kienzlefax-Worker und AGI (`lib/kfx`) | Faxversand mit Wiederholungen, Statusdatei, Sendebericht mit Kopfzeile | mittel |
| 4b | Asterisk-Vorlagen in `anlage.py` | Erzeugung von `pjsip.conf`, `extensions.conf`, `queues.conf` | mittel, gut testbar mit echtem Asterisk |
| 4c | Kienzlefon | in Teilen: Ansagen erzeugen (Piper/Google/Kokoro) → Sprachmenü-Dialplan und Zeiten → Whisper-Worker und Vorgänge → Rufgruppen-Dienst (Port 8767) → Weiterleitung/Middleware; danach Ordner `kienzlefon/` entfernen | groß (größter Brocken; nur die genutzten Teile, Middleware/KI-Übergabe/App entfallen) |
| 4d | Fax `Fax.php` | Reste aus `kienzlefax.php` (Auftragsformat, Telefonbuch) | klein bis mittel |
| 4e | Terminzettel | Lesen des T2med-Terminblatts, Bon-Layout, Kalender-QR | mittel |
| 4f | Kasse | SumUp-Anbindung, GOÄ-Rechnung, Belege, Letterxpress, Excel | groß (viel bereits umgebaut; zuerst Abgleich, was übrig ist) |
| 4g | Basis-Teile aus kienzle-suite-beta | Anmeldung/Passwortregeln, Firewall, Drucker, Updater, AppArmor, Bremse | mittel |

Jeder Teil bekommt eine eigene Version mit Release-Notiz; Telefon und Fax müssen vor der Freigabe auf der VM mit echter Leitung,
Faxgerät und Telefonen geprüft werden.

## Empfehlung

1. **Schritt 1 und 2 jetzt** – damit ist der Verkauf ohne Vertrag mit Thomas lizenzrechtlich abgesichert.
2. Schritt 3 und 4 nur, wenn Unabhängigkeit aus anderen Gründen gewünscht ist (z. B. Zusammenarbeit endet, Käufer der GmbH
   verlangt reinen Eigencode). Dann mit 4a/4b beginnen, Kienzlefon in Teilen.
3. Freiwillig trotzdem sinnvoll: eine kurze schriftliche Bestätigung von Thomas, dass seine Projekte unter MIT stehen und
   keine fremden Rechte enthalten (kein Vertrag mit Gegenleistung nötig).
