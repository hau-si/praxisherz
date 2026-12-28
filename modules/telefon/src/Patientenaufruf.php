<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * „Patientenübersicht“ aus der geöffneten Akte in T2med (Aufruf praxisherz://?aktion=telefon-patient oder GDT-Gerät; Wunsch des Nutzers 22.12.2026):
 * ein Klick öffnet die Übersicht der Basis mit genau diesem Patienten. Starten und Einlösen macht Akte (der Patient gilt danach auch für
 * Akteneinträge und die anderen Module dieses Tabs), hier geht es um das Ziel: Es entscheidet allein die Patientennummer, das Geburtsdatum muss dazu
 * passen. Fehlt der Patient im Verzeichnis, legt ein Knopf ihn an – als Meldung an die Basis, das Modul schreibt nie selbst.
 * Seite: /telefon/patient (?k=<Prüfwert des Aufrufs>, nie Name, Geburtsdatum oder Patientennummer).
 */
final class Patientenaufruf {
    public const AKTION = 'telefon-patient';
    /** So oft fragt die Seite nach dem Anlegen im Sekundentakt nach, ob die Basis den Patienten übernommen hat. */
    public const WARTEN_MAX = 20;

    /** Adresse, die der Browser öffnet: über die Basis, damit auch Personen ohne Zugang zum Telefon eine Erklärung sehen (ältere Basis: gleich das Modul). */
    public static function pfad(): string {
        return defined('PraxisherzModul::PATIENT_OEFFNEN') ? \PraxisherzModul::PATIENT_OEFFNEN : tf_basis() . '/patient';
    }

    /** Prüfwert eines Aufrufs für die Adresse: Die Seite zeigt nie den Patienten eines anderen, inzwischen neueren Aufrufs. */
    public static function marke(string $kontext): string { return substr(hash('sha256', 'patient:' . $kontext), 0, 16); }

    public static function adresse(string $kontext): string { return tf_basis() . '/patient?k=' . self::marke($kontext); }

    /**
     * Wohin geht es mit diesem Patienten aus T2med? $p = {nummer, vorname, nachname, geburt} aus Akte.
     * art: ziel (Adresse in „ziel“) | neu (fehlt im Verzeichnis, darf angelegt werden) | meldung. „eintrag“ = Kennung eines Eintrags, den man sich
     * ansehen sollte (nur mit dem Recht auf das Verzeichnis), „hinweis“ = Satz vor dem Anlegen.
     * @return array{art:string, ziel:string, meldung:string, eintrag:int, hinweis:string}
     */
    public static function lage(\PraxisherzModul $k, array $p): array {
        $aus = static fn(string $art, string $meldung = '', string $ziel = '', int $eintrag = 0, string $hinweis = ''): array
            => ['art' => $art, 'ziel' => $ziel, 'meldung' => $meldung, 'eintrag' => $k->darfPatienten() ? $eintrag : 0, 'hinweis' => $hinweis];
        $a = ['nummer' => ltrim(trim((string)($p['nummer'] ?? '')), '0'), 'vorname' => (string)($p['vorname'] ?? ''), 'nachname' => (string)($p['nachname'] ?? ''), 'geburtsdatum' => (string)($p['geburt'] ?? '')];
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $a['nummer'])) return $aus('meldung', 'T2med hat keine eindeutige Patientennummer mitgeschickt. Bitte suchen Sie den Patienten im Verzeichnis.');
        try {
            $v = \PraxisherzPatienten::verzeichnis();
            $e = $v ? $v::nachPatientennummer($a['nummer']) : null;
            if ($e !== null) {
                if ($v::sicher($a) === null) return $aus('meldung', 'Die Patientennummer aus T2med gehört im Verzeichnis zu einem Eintrag mit anderem Geburtsdatum oder Namen. Zur Sicherheit wird nichts geöffnet. Bitte vergleichen Sie beide Angaben.', '', (int)$e['rid']);
                $z = Anrufer::patientZiel($k, (int)$e['rid']);
                return $z['ziel'] !== '' ? $aus('ziel', '', $z['ziel']) : $aus('meldung', $z['meldung']);
            }
            $gleiche = $v ? array_filter($v::suchen($a['nummer'], 20, 'patient'), static fn(array $x): bool => ltrim((string)$x['nummer'], '0') === $a['nummer']) : [];
            if ($gleiche) return $aus('meldung', 'Diese Patientennummer steht mehrfach im Verzeichnis (mit und ohne führende Null). Bitte löschen Sie dort den überzähligen Eintrag.', '', (int)reset($gleiche)['rid']);
            if (!$k->darfPatienten()) return $aus('meldung', 'Dieser Patient steht noch nicht im Verzeichnis. Zum Anlegen fehlt Ihnen das Recht „Verzeichnis“. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.');
            if ($a['nachname'] === '' || $a['geburtsdatum'] === '') return $aus('meldung', 'Dieser Patient steht noch nicht im Verzeichnis, und T2med hat Name oder Geburtsdatum nicht mitgeschickt. Bitte ergänzen Sie das in T2med und klicken Sie dort noch einmal.');
            // Gleicher Name und gleiches Geburtsdatum unter einem anderen Eintrag: nie von selbst zuordnen
            $b = $v ? $v::finden('', $a['vorname'], $a['nachname'], $a['geburtsdatum']) : null;
            if ($b !== null && ltrim((string)$b['nummer'], '0') === '' && $v::dieselbePerson($a, ['nummer' => '', 'vorname' => $b['vorname'], 'nachname' => $b['nachname'], 'geburtsdatum' => $b['geburt']]))
                return $aus('meldung', 'Im Verzeichnis gibt es schon einen Eintrag mit diesem Namen und Geburtsdatum, aber ohne Patientennummer. Bitte tragen Sie dort die Nummer aus T2med ein und klicken Sie dann in T2med noch einmal.', '', (int)$b['rid']);
            return $aus('neu', '', '', (int)($b['rid'] ?? 0), $b !== null || ($v && $v::mehrdeutig($a)) ? 'Achtung: Im Verzeichnis steht schon jemand mit ähnlichem oder gleichem Namen und diesem Geburtsdatum. Bitte vergleichen Sie vor dem Anlegen.' : '');
        } catch (\PDOException) {
            return $aus('meldung', 'Das Verzeichnis lässt sich gerade nicht lesen. Bitte klicken Sie in T2med gleich noch einmal.');
        }
    }

    /**
     * Patient mit den Angaben aus T2med anlegen: Meldung an die Basis, die ihn über die Patientennummer (und nur darüber) wiedererkennt. Mehrfaches
     * Absenden legt ihn nicht doppelt an.
     */
    public static function anlegen(\PraxisherzModul $k, array $p): void {
        if (!$k->darfPatienten()) throw new \InvalidArgumentException('Zum Anlegen fehlt Ihnen das Recht „Verzeichnis“. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.');
        $l = self::lage($k, $p);
        if ($l['art'] === 'ziel') return;      // war inzwischen schon da
        if ($l['art'] !== 'neu') throw new \InvalidArgumentException($l['meldung']);
        $m = ['patient' => ['nummer' => ltrim((string)$p['nummer'], '0'), 'vorname' => (string)$p['vorname'], 'nachname' => (string)$p['nachname'], 'geburtsdatum' => (string)$p['geburt'], 'geschlecht' => (string)($p['geschlecht'] ?? '')],
            'anlegen' => true, 'nur_nummer' => true, 'wer' => $k->name()];
        foreach ((array)($p['telefone'] ?? []) as $t) $m += [Sms::handy((string)$t) !== '' ? 'handy' : 'telefon' => (string)$t];      // je Art die erste Nummer
        if (!\PraxisherzPatienten::melden($m)) throw new \RuntimeException('Das Verzeichnis nimmt gerade nichts an. Bitte versuchen Sie es noch einmal oder fragen Sie den Admin.');
    }

    // ---- Seite -------------------------------------------------------------------------------------------------------------

    /** Seite, solange der Browser den Code einlöst (app.js, #tf-laden). */
    public static function laden(string $csrf): string {
        return self::rahmen('<div id="tf-laden" class="tf-laden" role="status" data-leer="Kein Aufruf aus T2med offen. Bitte klicken Sie in der geöffneten Akte in T2med noch einmal auf „Patientenübersicht“.">Patient wird aus T2med geladen …</div>'
            . '<input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '">', false);
    }

    public static function meldung(array $l): string {
        return self::rahmen('<p class="error" role="alert">' . tf_h($l['meldung']) . '</p>' . ($l['eintrag'] > 0 ? self::eintragKnopf($l['eintrag'], 'primary') : ''), true);
    }

    /** Patient fehlt im Verzeichnis: Angaben aus T2med zeigen und mit einem Knopf anlegen. */
    public static function neu(array $p, array $l, string $k, string $csrf, string $fehler = ''): string {
        $geb = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string)$p['geburt'], $m) ? "$m[3].$m[2].$m[1]" : '';
        $karte = \PraxisherzModul::patientKarte(['name' => trim($p['vorname'] . ' ' . $p['nachname']), 't2med' => true, 'info' => 'geb. ' . $geb . ' · Nr. ' . $p['nummer']]);
        return '<div class="tf"><header class="seitenkopf"><div><p class="eyebrow">Telefon</p><h1>Neuer Patient</h1></div></header>' . ($fehler !== '' ? '<p class="error" role="alert">' . tf_h($fehler) . '</p>' : '')
            . '<div class="pk-platz">' . $karte . '</div><section class="card"><p>Dieser Patient steht noch nicht im Verzeichnis von Praxisherz.</p>' . ($l['hinweis'] !== '' ? '<p class="error">' . tf_h($l['hinweis']) . '</p>' . ($l['eintrag'] > 0 ? self::eintragKnopf($l['eintrag'], 'secondary') : '') : '')
            . '<form method="post" action="' . tf_h(tf_basis()) . '/patient"><input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="k" value="' . tf_h($k) . '">'
            . '<p class="actions"><button class="primary">Anlegen und Übersicht öffnen</button> <a class="button secondary" href="/">Zur Startseite</a></p></form></section></div>';
    }

    /** Die Basis übernimmt die Meldung gleich (Dienst praxisherz-patienten): kurz warten, die Seite fragt von selbst nach. */
    public static function warten(): string { return self::rahmen('<p class="tf-laden" role="status">Patient wird angelegt, die Übersicht öffnet sich gleich …</p>', false); }

    private static function eintragKnopf(int $rid, string $art): string { return '<p><a class="button ' . $art . '" href="/verwaltung/patienten?id=' . $rid . '">Eintrag im Verzeichnis ansehen</a></p>'; }

    /** $weg: Knopf „Zur Startseite“ zeigen oder erst einmal verstecken (app.js zeigt ihn bei einem Fehler). */
    private static function rahmen(string $inhalt, bool $weg): string {
        return '<div class="tf"><section class="card"><h2>Patientenübersicht</h2>' . $inhalt . '<p' . ($weg ? '' : ' id="tf-laden-weg" hidden') . '><a class="button secondary" href="/">Zur Startseite</a></p></section></div>';
    }
}
