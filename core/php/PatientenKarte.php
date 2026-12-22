<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Teil der Basis an der Patientenkarte (core.js, docs/MODUL-SCHNITTSTELLE.md „Patientenkarte“): Einwilligung in den Versand per E-Mail und
 * Wunsch für Rechnungen aus dem Verzeichnis, mit Quelle und Zeit, und die Schritte dazu. Nur mit dem Recht auf das Verzeichnis; der Patient wird
 * hier noch einmal gesucht (nur sicher: Patientennummer oder Name und Geburtsdatum), eine Kennung aus dem Browser zählt nie.
 */
final class PatientenKarte {
    public function __construct(private bool $darf, private bool $fragebogen) {}

    /** @return array<string,mixed>|null null = kein Recht oder kein sicherer Treffer */
    public function stand(array $patient): ?array {
        $e = $this->darf ? Verzeichnis::sicher($patient) : null;
        return $e ? $this->beschreiben($e) : null;
    }

    /** Schritt an der Karte ausführen: widerrufen | muendlich | anfordern | anfordern-zurueck | rechnung-post | rechnung-zurueck. Liefert Meldung und neuen Stand. */
    public function aktion(array $in, string $wer): array {
        if (!$this->darf) throw new \InvalidArgumentException('Dafür fehlt das Recht auf das Verzeichnis (Praxis → Benutzer und Gruppen).');
        $e = Verzeichnis::sicher(is_array($in['patient'] ?? null) ? $in['patient'] : []);
        if (!$e) throw new \InvalidArgumentException('Der Patient steht nicht eindeutig im Verzeichnis.');
        $rid = (int)$e['rid'];
        switch ($in['aktion']) {
            case 'widerrufen':
                Verzeichnis::einwilligungSetzen($rid, 'nein', 'hand', $wer);
                $text = 'Widerruf vermerkt: E-Mails gehen nicht mehr ohne Rückfrage.';
                break;
            case 'muendlich':
                if (Verzeichnis::ohneRueckfrage($e)) throw new \InvalidArgumentException('Der Patient hat schon schriftlich eingewilligt.');
                Verzeichnis::einwilligungSetzen($rid, 'ja', 'muendlich', $wer);
                $text = 'Mündliche Zustimmung vermerkt. Vor jedem Versand kommt weiter eine Rückfrage.';
                break;
            case 'anfordern':
                if (!$this->fragebogen) throw new \InvalidArgumentException('Das Modul Fragebogen ist nicht eingerichtet.');
                Verzeichnis::anfordern($rid, $wer);
                $s = Verzeichnis::rueckSekunden();
                return ['meldung' => 'Der Fragebogen wird gleich verschickt.', 'rueckgaengig' => $s > 0 ? ['aktion' => 'anfordern-zurueck', 'sekunden' => $s] : null,
                    'verzeichnis' => $this->beschreiben(Verzeichnis::eintrag($rid) ?? $e)];
            case 'anfordern-zurueck':
                if (!Verzeichnis::anfordernZurueck($rid, $wer)) throw new \InvalidArgumentException('Zu spät: Der Fragebogen ist schon unterwegs.');
                $text = 'Zurückgenommen: Es wurde nichts verschickt.';
                break;
            case 'rechnung-post':
                Verzeichnis::rechnungSetzen($rid, 'post', $wer);
                $text = 'Rechnungen kommen ab jetzt per Post.';
                break;
            case 'rechnung-zurueck':
                Verzeichnis::rechnungSetzen($rid, '', $wer, null, true);
                $text = 'Zurückgenommen: Es gilt wieder der bisherige Weg.';
                break;
            default:
                throw new \InvalidArgumentException('Unbekannter Schritt.');
        }
        return ['meldung' => $text, 'verzeichnis' => $this->beschreiben(Verzeichnis::eintrag($rid) ?? $e)];
    }

    private function beschreiben(array $e): array {
        $tag = static fn(int $z): string => $z > 0 ? date('d.m.Y', $z) : '';
        $schriftlich = Verzeichnis::ohneRueckfrage($e);
        $ein = (string)$e['einw'];
        $quelle = Verzeichnis::EINW_QUELLE[(string)$e['einw_quelle']] ?? '';
        $angefragt = (int)($e['anfrage'] ?? 0);
        // „Ja“ nie ohne Quelle: ohne bekannte Quelle gilt der Stand als offen.
        [$marke, $stufe, $text] = match (true) {
            $schriftlich => ['E-Mail erlaubt', 'ok', 'Schriftlich, ohne Rückfrage'],
            $ein === 'ja' && $quelle !== '' => ['E-Mail nur mündlich', 'warn', 'Nur mündlich: vor jedem Versand eine Rückfrage'],
            $ein === 'nein' => ['E-Mail abgelehnt', 'err', 'Abgelehnt oder widerrufen'],
            $angefragt > 0 => ['E-Mail angefragt', 'warn', 'Fragebogen angefordert'],
            $ein === 'geschickt' => ['E-Mail angefragt', 'warn', 'Fragebogen geschickt, noch nicht ausgefüllt'],
            default => ['E-Mail offen', 'warn', 'Keine Einwilligung'],
        };
        $vorher = Verzeichnis::rechnungVorher($e);
        $grund = !$schriftlich && $angefragt === 0 ? (Verzeichnis::ANFRAGE_GRUND[(string)($e['anfrage_stand'] ?? '')] ?? '') : '';
        $kontakt = (string)$e['email'] !== '' || Verzeichnis::handyVon($e) !== '';
        $anfragen = $this->fragebogen && !$schriftlich && $angefragt === 0 && $kontakt;
        $wunsch = (string)$e['rechnung'];
        [$wq, $wz] = array_pad((array)(Verzeichnis::herkunft($e)['wunsch'] ?? []), 2, 0);
        $wq = is_string($wq) ? (Verzeichnis::EINW_QUELLE[$wq] ?? ($wq === '' ? '' : ucfirst($wq))) : '';
        [$rMarke, $rStufe, $rText] = match (true) {
            $wunsch === '' => ['Rechnungsweg offen', 'warn', 'Nicht festgelegt'],
            $wunsch === 'mail' && !$schriftlich => ['Rechnung per E-Mail: Einwilligung fehlt', 'warn', 'Schriftliche Einwilligung fehlt'],
            default => ['Rechnung per ' . Verzeichnis::RECHNUNG[$wunsch], 'ok', ''],
        };
        return [
            'link' => PatientenSeite::PFAD . '?id=' . (int)$e['rid'],
            'mail' => ['marke' => $marke, 'kurz' => $schriftlich ? 'E-Mail' : $marke, 'stufe' => $stufe, 'text' => $text . ($grund !== '' ? ' – letzter Versuch: ' . $grund : ''),
                'seit' => $schriftlich || $ein !== '' ? $tag((int)$e['einw_zeit']) : ($angefragt > 0 ? $tag($angefragt) : ''), 'quelle' => $ein !== '' && $ein !== 'geschickt' ? $quelle : '',
                'wer' => $ein !== '' && !$schriftlich ? (string)$e['einw_wer'] : '',
                'widerrufen' => $ein === 'ja', 'muendlich' => $ein !== 'ja', 'anfragen' => $anfragen],
            // „stand“ = der Weg selbst statt „Ja“: ein Versandweg ist keine Einwilligung
            'rechnung' => ['marke' => $rMarke, 'kurz' => $wunsch !== '' ? 'Rechnungsweg' : $rMarke, 'stand' => $wunsch !== '' ? Verzeichnis::RECHNUNG[$wunsch] : '', 'zurueck' => $vorher ? Verzeichnis::RECHNUNG[$vorher[0]] : '', 'stufe' => $rStufe, 'text' => $rText, 'seit' => $wunsch !== '' ? $tag((int)$wz) : '', 'quelle' => $wunsch !== '' ? $wq : '',
                'post' => $wunsch === 'mail', 'anfragen' => $anfragen && ($wunsch === '' || $wunsch === 'mail')],
        ];
    }
}
