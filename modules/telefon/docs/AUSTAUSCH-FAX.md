# Austauschordner Fax ↔ Telefon

Pfad: `/var/spool/kienzle/austausch/fax_telefon` (von der Basis angelegt, sobald beide Module installiert sind; root, 0770,
ACL nur für `ks-fax` und `ks-telefon`). Die Ordner und Feldnamen stammen aus der ersten Fassung (Kienzlefax 3.5.0) und sind geblieben;
der Dienst dahinter (`lib/kfx/faxdienst.py`) ist seit Telefon 0.1.0-beta.100 eigener Code von Praxisherz.

| Ordner | Schreibt | Liest | Inhalt |
|---|---|---|---|
| `staging/<job>/` | fax | – | Auftrag im Aufbau (wird danach atomar nach `queue/` verschoben) |
| `queue/<job>/` | fax, Fax-Dienst | Fax-Dienst, fax | `job.json`, `doc.pdf`, `source.pdf`; Abbruch: `cancel.requested = true` in `job.json` |
| `processing/<job>/` | Fax-Dienst | fax (Anzeige) | laufender Versand; `job.json` mit `status`, `attempt`, `retry`, `live` |
| `sendeberichte/` | Fax-Dienst | fax (holt ab) | `<name>__<job>.json` und `<name>__<job>__OK.pdf` (Bericht + Dokument) |
| `sendeberichte/eingang/` | Fax-Dienst | fax (holt ab) | Original des erfolgreich gesendeten Faxes zum erneuten Senden; das Modul fax hebt es nur 7 Tage auf, danach bleibt nur noch der Bericht |
| `sendefehler/berichte/` | Fax-Dienst | fax (holt ab) | `<name>__<job>.json` und `<name>__<job>__FAILED.pdf` |
| `sendefehler/eingang/` | Fax-Dienst | fax (holt ab) | Original des fehlgeschlagenen Faxes zum erneuten Senden |
| `empfang/` | `fax-empfangen` (Asterisk) | fax (holt ab) | `<JJJJMMTT-hhmmss>_<absender>_<id>.pdf` und `.json` (`empfangen`, `absender`, `seiten`, `status`); die JSON-Datei kommt zuletzt |

`job.json` beim Anlegen (wie `kienzlefax.php`):

```json
{"job_id": "JOB-20260101-120000-abc123", "created_at": "2026-01-01T12:00:00+01:00", "status": "queued",
 "source": {"src": "vFax1", "filename_original": "Befund.pdf"},
 "recipient": {"name": "Labor Beispiel", "number": "49309876543"},
 "options": {"ecm": true, "resolution": "fine"}, "kienzle": {"benutzer": "mfa1"}}
```

Nummern ohne `+`/`00`, national mit `49` (`030 9876543` → `49309876543`); der Dialplan `fax-out` wählt `0…` bzw. `00…`.

Regeln:
- Dateien und Ordner mit Gruppenrechten anlegen (0660/0770), sonst greift die Vorgabe-ACL nicht.
- Fertige Berichte und empfangene Faxe holt das Modul fax sofort in seinen Datenordner; im Austauschordner bleiben nur
  laufende Aufträge (Datensparsamkeit, Löschfristen im Modul fax).
- Der Fax-Dienst läuft im Modul telefon (`kienzle-telefon-fax`), weil er die Telefonanlage (AMI) braucht.

## Felder, die der Fax-Dienst schreibt (seit Telefon 0.1.0-beta.100)

- `status`: `queued` → `preparing` → `calling` → `sending`; zwischen zwei Versuchen `retry` (wieder in `queue/`, `retry.next_try_at`);
  im Bericht `OK` oder `FAILED` mit `finalized_at`.
- `attempt.current|max|last_reason`, `versuche`: je Versuch `{nr, zeit, grund, ecm, rate, faxerror, dialstatus, seiten}`.
- `result`: `reason` (OK, BUSY, NOANSWER, CONGESTION, CHANUNAVAIL, FAX, OTHER, GESPERRT, cancelled, UNTERBROCHEN, DOKUMENT, ZEIT),
  `pages` (Seiten des Dokuments), `faxpages_sent`, `faxstatus`, `faxerror`, `dialstatus`, `hangupcause`, `bitrate`.
- Ein Auftrag in `processing/` beim Start des Dienstes gilt als unterbrochen und wird als Fehlerbericht abgelegt, nie erneut gesendet.
