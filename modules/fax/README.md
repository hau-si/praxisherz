# Fax – Modul von Praxisherz

Papierloses Fax: am PC auf einen Faxdrucker drucken oder Dateien hineinziehen, Empfänger wählen, senden – und empfangene Faxe im Browser lesen.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![fax-senden](../../docs/screenshots/fax-senden.png)

![fax-eingang](../../docs/screenshots/fax-eingang.png)

## Was es kann

- **Senden:** Faxdrucker vFax (weitere unter Einstellungen → Faxdrucker, auch mit fester Nummer, z. B. „Labor“), Hochladen per Ziehen; mehrere Dokumente in der Reihenfolge des Anhakens als ein Fax
  oder je Dokument ein Fax; Vorschau der ersten Seite; Empfänger aus Telefonbuch, Favoriten und „zuletzt“.
- **Sendeprotokoll und Fehlerberichte**, erneut senden.
- **Faxeingang:** Absender aus dem Telefonbuch, Texterkennung (die Suche findet Wörter im Faxtext; quer oder kopfüber empfangene Seiten werden dabei richtig herum gedreht; der Text liegt unsichtbar in der PDF und lässt sich markieren), E-Mail bei neuem Fax, Ablage im Netzwerkordner (erst wenn Drehen und Texterkennung fertig sind).
- **Telefonbuch** mit Favoriten.
- **Archiv:** Erledigte Faxe kommen per Knopf ins Archiv. Werden exportierte Faxe aus dem Exportordner auf dem Netzwerkspeicher entfernt (z. B. weil T2med sie eingelesen hat), archiviert das Modul sie von selbst als gelesen (abschaltbar unter Einstellungen).
- **Mit dem Modul Dokumente:** Übernimmt Dokumente die Faxe (dort Einstellungen → Eingänge), liegen neue Faxe nur noch in dessen Posteingang; der Faxeingang zeigt dann nur frühere Faxe und gescheiterte Empfänge.
- **Papierkorb:** Im Eingang gelöschte Faxe bleiben 7 Tage im Papierkorb und lassen sich wiederherstellen.
- **Hinweise:** Neue Faxe erscheinen als Zähler in der Seitenleiste und auf der Startseite von Praxisherz, auf Wunsch mit Ton. Scheitert die E-Mail zum Faxeingang, meldet das Modul auch das.
- **Einstellungen** im einheitlichen Aufbau: links die Bereiche, rechts immer nur ein Bereich.

## Was man braucht

- Das Modul Telefon (Telefonanlage); eine Praxis nur mit Fax richtet dort nur die Faxleitung ein.
- Praxisherz-Agent auf den Arbeitsplätzen (Faxdrucker).

## Einrichten

1. Zuerst das Modul Telefon installieren und die Faxleitung eintragen.
2. Unter Einrichtung → Module „Fax“ installieren; unter Fax → Einstellungen Faxdrucker, Aufbewahrung, Texterkennung und Benachrichtigung einstellen.
3. Faxe ins Ausland sind gesperrt, bis ein Administrator sie unter Fax → Einstellungen → „Sperren“ erlaubt; teure Sondernummern (0900, 0137, 0138, 118, 019) bleiben immer gesperrt.

## Rechte

Vergeben unter Praxis → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Faxe senden, Sendeprotokoll und Fehlerberichte** (`senden`)
- **Faxeingang lesen und löschen** (`eingang`)
- **Telefonbuch bearbeiten** (`telefonbuch`)

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
