# Abonnement im Programm – Plan

Stand 02.12.2026. Entscheidungen des Nutzers. **Gebaut (Basis 0.22.0-beta.87, Lizenzserver 0.1.0-beta.5):** Preisberechnung, Abo-Daten und
-Abläufe auf dem Lizenzserver, die Abo-Seite nach Entwurf C, Pause, Empfehlung – alles mit einem **nachgestellten Zahlungsdienst** (Testmodus, bucht kein Geld).
**Seit Lizenzserver 0.1.0-beta.12 / Basis 0.22.0-beta.118:** Stripe als Zahlungsdienst (`lizenzserver/src/Stripe.php`, vorerst **nur Testschlüssel**), Adminpanel mit
Tarifen (Preise je Tarif, Fassungen, Standard, Zuteilung je Lizenz), Vertriebspartnern (Code, Link, Provision), Zahlungsübersicht, Protokoll und Zwei-Faktor-Anmeldung
(`lizenzserver/README.md`). Echte Zahlungen erst nach Gründung der Firma (Wahl des Nutzers: Stripe; Firma geplant, Empfehlung GmbH, Zeitpunkt offen).

## Entscheidungen

| Punkt | Entscheidung |
|---|---|
| Oberfläche | Entwurf C: Zustand des Abos oben, drei Kacheln (Stellen ändern, Pausieren, Zahlung und Rechnungen), Rechner mit + und − zum Aufklappen (aus Entwurf A). Seite: Einrichtung → Updates → Reiter „Lizenz“. |
| Preis | 39,00 € im Monat je Praxis, die erste volle Arztstelle ist enthalten (Mindestpreis). Jede weitere Stelle 19,00 € im Monat, anteilig (Dreiviertel 14,25 €, halbe 9,50 €). In Weiterbildung kostenlos. Beispiel 2 Vollzeit + 1 Dreiviertel + 1 Halbtags + 1 Weiterbildung = 3,25 Stellen = 81,75 €. |
| Jahresabo | 15 % Nachlass auf zwölf Monatspreise (Grundpreis 397,80 €, je weiterer Viertelstelle 48,45 € im Jahr). |
| Test | 1 Monat kostenlos. |
| Praxis wirbt Praxis | Jede Praxis hat einen Empfehlungscode. Hat die geworbene Praxis 3 Monate bezahlt, bekommen **beide** einen Monat gratis. |
| Pause | Nichts wird abgebucht, die Module sind sofort gesperrt (ohne 21-Tage-Frist); Telefon, Fax und Verwaltung laufen, Daten bleiben. „Fortsetzen“ schaltet sofort wieder frei. |
| Berechtigte | Keine Beschränkung auf Praxisformen oder Arztzahl; wer ein gültiges Abo hat, darf nutzen (`LICENSE`). |
| Verkäufer | Geplant: eigene Firma (Empfehlung GmbH, Zeitpunkt offen); bis dahin keine bezahlten Verträge. **Vor der ersten echten Zahlung nötig**, ebenso AGB, Impressum, Widerrufsregeln und Rechnungen mit richtiger Umsatzsteuer-Angabe. |
| Zahlungsdienst | Stripe (Entscheidung des Nutzers 02.12.2026): Abo mit Stückzahlen, SEPA-Lastschrift und Karte, Bezahlseite, Kundenportal, Pausieren, anteilige Verrechnung, Meldungen per Webhook. Angebunden im Testmodus; Buchhaltung per DATEV-Export-App oder Lexware Office mit Partner-Anbindung (offen). |

## Ablauf (geplant)

```
Praxisserver (Seite Lizenz)        Lizenzserver                       Zahlungsdienst
  Stellen wählen, „Abo abschließen“ ─▶ /v1/abo/start  ─ legt Bezahlvorgang an ─▶
  Browser öffnet die Bezahlseite  ◀── Adresse der Bezahlseite ◀──────────────────
                                       /zahlung (Meldung) ◀── „bezahlt“ ─────────
                                       verlängert gueltig_bis um 1 Monat + Puffer
  praxisherz-lizenz prüft sofort neu ──▶ /v1/pruefen ── signierte Antwort mit Abo-Stand
```

- Zahlungsdaten berühren weder den Praxisserver noch den Lizenzserver; übertragen werden nur die Stückzahlen je Stellenanteil und ein Empfehlungscode.
- Posten beim Zahlungsdienst: „Grundpreis“ (Stückzahl 1) und „weitere Viertelstelle“ (4,75 € im Monat; Stückzahl = Viertelstellen über die erste Stelle hinaus), je einmal monatlich und jährlich.
- Stellen ändern: neue Stückzahl, der Zahlungsdienst verrechnet anteilig. Zahlungsart, Rechnungen und Kündigung im Kundenportal des Zahlungsdienstes.
- Bleibt eine Zahlung aus, wird nicht verlängert: Lizenz läuft ab → 21 Tage Frist → Sperre (wie bisher, `docs/LIZENZ.md`).
- Pause: Der Lizenzserver meldet den Status `pausiert`; die Basis sperrt sofort (ohne Frist).
- Gratismonat (Werbung): Gutschrift in Höhe eines Monatspreises bei beiden Praxen, sobald die dritte Rechnung der geworbenen Praxis bezahlt ist; je geworbener Praxis einmal.
- Test: ein Schlüssel mit 30 Tagen Laufzeit, einmal je Praxis. Weil ein neuer Server schon zum Laden der Programmdateien einen Schlüssel braucht, wird der Testschlüssel
  auf der Internetseite des Herausgebers ausgestellt (nicht im Programm).

## Bausteine und Reihenfolge

1. **Erledigt:** Preisberechnung `lizenzserver/src/Preis.php` (in Cent und Viertelstellen, mit Tests), Lizenztext „kostenpflichtig“.
2. **Erledigt bis auf den echten Zahlungsdienst** (`Abos.php`, `Zahlung.php` mit `ZahlungTest`). Lizenzserver: Abo-Daten je Lizenz (Stellen, Zahlweise, Status, Empfehlungscode, Kundennummer beim Zahlungsdienst), Anbindung des Zahlungsdienstes
   (Bezahlvorgang anlegen, Meldungen mit geprüfter Signatur annehmen, Kundenportal, Pause, Stückzahl ändern, Gutschrift), Abo-Stand in der signierten Antwort.
   Zugangsdaten des Zahlungsdienstes über `/einrichten`. Tests mit nachgestelltem Zahlungsdienst.
3. **Erledigt.** Basis: Seite nach Entwurf C, Rechner (dieselbe Formel wie `Preis.php`; ein Test hält beide gleich), Aufträge über den Dienst `praxisherz-lizenz`
   (die Weboberfläche selbst hat kein Netz), Status `pausiert`.
4. Internetseite für Bestellung und Testschlüssel, Neuinstallation mit Schlüsseleingabe am Bildschirm.

## Offen

- Konto beim Zahlungsdienst (braucht Gewerbe und Bankkonto), Umsatzsteuer (Kleinunternehmer oder nicht), AGB und Widerruf, Rechnungstext.
- Nachweis der Stellen: nur Selbstauskunft mit Bestätigung; nicht prüfbar.
- Jahresabo und Stellenänderung im laufenden Jahr (anteilige Nachberechnung), Rückerstattung bei Kündigung im Jahresabo.
