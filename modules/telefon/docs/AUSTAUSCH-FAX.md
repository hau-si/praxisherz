# Austauschordner Dokumente ↔ Telefon (Fax)

Pfad: `/var/spool/praxisherz/austausch/dokumente_telefon` (von der Basis angelegt, sobald beide Module installiert sind; root, 0770,
ACL nur für `ph-dokumente` und `ph-telefon`). Bis Telefon 0.1.0-beta.100 hieß der Ordner `fax_telefon` (Modul Fax, das im Modul
Dokumente aufgegangen ist); Ordner und Feldnamen sind gleich geblieben. Der Dienst dahinter (`lib/kfx/faxdienst.py`) und die Seite
im Modul Dokumente (`src/Faxen.php`) sind eigener Code von Praxisherz.

| Ordner | Schreibt | Liest | Inhalt |
|---|---|---|---|
| `staging/<job>/` | dokumente | – | Auftrag im Aufbau (wird danach in einem Schritt nach `queue/` verschoben) |
| `queue/<job>/` | dokumente, Fax-Dienst | Fax-Dienst, dokumente | `job.json`, `doc.pdf`; Abbruch: `cancel.requested = true` in `job.json` |
| `processing/<job>/` | Fax-Dienst | dokumente (Anzeige, Abbruch) | laufender Versand; `job.json` mit `status`, `attempt`, `retry`, `versuche` |
| `sendeberichte/` | Fax-Dienst | dokumente (holt ab) | `<name>__<job>.json` und `<name>__<job>__OK.pdf` (Bericht + Dokument) |
| `sendeberichte/eingang/` | Fax-Dienst | dokumente (löscht) | Kopie des gesendeten Dokuments; das Modul dokumente hat sein eigenes Exemplar und löscht sie |
| `sendefehler/berichte/` | Fax-Dienst | dokumente (holt ab) | `<name>__<job>.json` und `<name>__<job>__FAILED.pdf` |
| `sendefehler/eingang/` | Fax-Dienst | dokumente (löscht) | Kopie des nicht gesendeten Dokuments |
| `empfang/` | `fax-empfangen` (Asterisk) | dokumente (holt ab) | `<JJJJMMTT-hhmmss>_<absender>_<id>.pdf` und `.json` (`empfangen`, `absender`, `seiten`, `status`); die JSON-Datei kommt zuletzt |

`job.json` beim Anlegen:

```json
{"job_id": "JOB-20260101-120000-abc123", "created_at": "2026-01-01T12:00:00+01:00", "status": "queued",
 "source": {"src": "dokumente", "filename_original": "fax-17.pdf"},
 "recipient": {"name": "Labor Beispiel", "number": "49309876543"},
 "options": {"ecm": true, "resolution": "fine"}, "praxisherz": {"benutzer": "mfa1"}}
```

Nummern ohne `+`/`00`, national mit `49` (`030 9876543` → `49309876543`); der Dialplan `fax-out` wählt `0…` bzw. `00…`.
Der Dateiname im Auftrag nennt nur die Nummer des Faxes im Modul dokumente, nie den Titel des Dokuments.

Regeln:
- Dateien und Ordner mit Gruppenrechten anlegen (0660/0770), sonst greift die Vorgabe-ACL nicht.
- Fertige Berichte und empfangene Faxe holt das Modul dokumente sofort in seinen Datenordner; im Austauschordner bleiben nur
  laufende Aufträge (Datensparsamkeit, Löschfristen im Modul dokumente).
- Der Fax-Dienst läuft im Modul telefon (`praxisherz-telefon-fax`), weil er die Telefonanlage (AMI) braucht.

## Felder, die der Fax-Dienst schreibt

- `status`: `queued` → `preparing` → `calling` → `sending`; zwischen zwei Versuchen `retry` (wieder in `queue/`, `retry.next_try_at`);
  im Bericht `OK` oder `FAILED` mit `finalized_at`.
- `attempt.current|max|last_reason`, `versuche`: je Versuch `{nr, zeit, grund, ecm, rate, faxerror, dialstatus, seiten}`.
- `result`: `reason` (OK, BUSY, NOANSWER, CONGESTION, CHANUNAVAIL, FAX, OTHER, GESPERRT, cancelled, UNTERBROCHEN, DOKUMENT, ZEIT),
  `pages` (Seiten des Dokuments), `faxpages_sent`, `faxstatus`, `faxerror`, `dialstatus`, `hangupcause`, `bitrate`.
- Ein Auftrag in `processing/` beim Start des Dienstes gilt als unterbrochen und wird als Fehlerbericht abgelegt, nie erneut gesendet.
