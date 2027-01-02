<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Anliegen auf der Liste „Für den nächsten Kontakt“ (gehört der Basis, Knopf „Auf die Liste“ an der Patientenkarte). Die Basis nennt in
 * kontaktliste.json (Ordner der Verbindung „arbeitsplatz“, docs/MODUL-SCHNITTSTELLE.md) nur Kennung und Stand; hier folgt das Anliegen: offen ⇒ „Später“ mit
 * der Marke „Auf der Liste“, abgehakt ⇒ erledigt, von der Liste genommen ⇒ wieder unter den offenen. Das Anliegen selbst bleibt immer im Telefon.
 *
 * Im Stand eines Anliegens steht dafür „liste“: stand offen|erledigt, marke (letzter gesehener Schritt), seit, an (false = trotzdem vorn zeigen),
 * dringend (war es schon beim Zurücklegen), wv (Wiedervorlage, die da schon fällig war; gilt wieder, wenn das Anliegen die Liste verlässt) und
 * wvda (Wiedervorlage beim Abhaken; „Rückgängig“ setzt sie wieder ein).
 */
final class Kontaktliste {
    /** Satz im Verlauf des Anliegens; davor steht der Name, den die Basis nennt. */
    public const TAT = 'hat es auf der Liste für den nächsten Kontakt abgehakt';
    /** Höchstens so viele Punkte nimmt eine Seite nebenbei von der Liste (uebrig). */
    public const UEBRIG_MAX = 10;
    private const MAX = 4 * 1024 * 1024;

    private static function merk(): string { return Anlage::$data . '/kienzlefon/kontaktliste.json'; }

    /** Inhalt der Datei der Basis; '' = es gibt keine, null = nicht zu sehen (ohne Verbindung, Verweis, zu groß): dann bleibt alles, wie es ist. */
    private static function inhalt(): ?string {
        $o = Anrufe::basisOrdner();
        if ($o === '' || !@is_dir($o) || is_link($o)) return null;
        $f = $o . '/kontaktliste.json';
        if (is_link($f)) return null;
        if (!@file_exists($f)) return '';
        $t = @is_file($f) && (int)@filesize($f) <= self::MAX ? @file_get_contents($f) : false;
        return is_string($t) && $t !== '' ? $t : null;
    }

    /** @return ?array<string, array{stand:string, marke:string, zeit:int, wer:string}> null = unlesbar */
    private static function lesen(string $inhalt): ?array {
        if ($inhalt === '') return [];
        $d = json_decode($inhalt, true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_array($d['vorgaenge'] ?? null)) return null;
        $o = [];
        foreach ($d['vorgaenge'] as $id => $e) {
            if (!is_array($e) || !in_array($e['stand'] ?? '', ['offen', 'erledigt'], true) || !is_string($e['marke'] ?? null) || !preg_match('/^\d{1,18}\.\d{1,18}$/D', $e['marke'])) continue;
            $wer = trim((string)preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', is_string($e['wer'] ?? null) ? $e['wer'] : ''));
            $o[(string)$id] = ['stand' => $e['stand'], 'marke' => $e['marke'], 'zeit' => min(time(), max(0, (int)($e['zeit'] ?? 0))) ?: time(), 'wer' => mb_substr($wer, 0, 100)];
        }
        return $o;
    }

    /** Stand der Basis übernehmen; tut nur etwas, wenn sich ihre Datei geändert hat. Wirft nie. */
    public static function abgleichen(): void {
        $inhalt = self::inhalt();
        if ($inhalt === null) return;
        $pruef = $inhalt === '' ? '' : hash('sha256', $inhalt);
        if ($pruef === self::gemerkt()) return;
        try {
            Anlage::gesperrt('vorgaenge', static function (): void {
                $inhalt = self::inhalt();          // unter der Sperre noch einmal: Eine ältere Fassung darf nie nach einer neueren gelten
                $da = $inhalt === null ? null : self::lesen($inhalt);
                if ($da === null) return;
                $alle = true;
                foreach (array_unique([...array_map('strval', array_keys($da)), ...Vorgaenge::mitListe()]) as $id) {
                    try { self::schritt($id, $da[$id] ?? null); } catch (\Throwable $e) { $alle = false; error_log('telefon: Liste für den nächsten Kontakt: ' . get_class($e)); }
                }
                if ($alle) self::merken($inhalt === '' ? '' : hash('sha256', $inhalt), array_values(array_filter(self::geloescht(), static fn(string $id): bool => ($da[$id]['stand'] ?? '') === 'offen')));
                Wiedervorlage::melden();
            });
        } catch (\Throwable $e) {
            error_log('telefon: Liste für den nächsten Kontakt: ' . get_class($e));
        }
    }

    private static function gemerkt(): string {
        $d = json_decode((string)@file_get_contents(self::merk()), true);
        return is_string($d['pruef'] ?? null) ? $d['pruef'] : '';
    }

    /** Endgültig gelöschte Anliegen, deren Punkt in der Basis noch offen steht (uebrig). @return list<string> */
    private static function geloescht(): array {
        $d = json_decode((string)@file_get_contents(self::merk()), true);
        return array_values(array_filter((array)($d['geloescht'] ?? []), is_string(...)));
    }

    private static function merken(string $pruef, array $geloescht): void { Anlage::atomar(self::merk(), (string)json_encode(['pruef' => $pruef] + ($geloescht ? ['geloescht' => $geloescht] : [])), 0600); }

    /** Vor dem endgültigen Löschen (unter der Sperre): Steht das Anliegen noch auf der Liste, nur die Kennung merken – sonst bliebe dort ein Punkt ohne Anliegen. */
    public static function endgueltig(string $id, array $stand): void {
        if (self::drauf($stand)) self::merken(self::gemerkt(), array_slice(array_values(array_unique([...self::geloescht(), $id])), -200));
    }

    private static function punkt(string $marke): string { return explode('.', $marke)[0]; }

    /** Ein Anliegen nachziehen; $e = Stand der Basis, null = steht dort nicht (mehr). */
    private static function schritt(string $id, ?array $e): void {
        $ort = Vorgaenge::ort($id);
        if ($ort === null) return;
        $s = Vorgaenge::stand($id, $ort);
        $alt = $s['liste'];
        if ($e === null) {
            // Von der Liste genommen ⇒ wieder unter den offenen. Was dort abgehakt wurde, bleibt erledigt (die Basis nennt es nur einige Tage).
            if ($alt !== null && $alt['stand'] === 'offen') Vorgaenge::listeSetzen($id, $ort, null, $s['wv'] ?? $alt['wv']);
            return;
        }
        if ($alt !== null && $alt['marke'] === $e['marke'] && $alt['stand'] === $e['stand']) return;
        $derselbe = $alt !== null && self::punkt($alt['marke']) === self::punkt($e['marke']);
        if ($e['stand'] === 'offen') {
            // Nur der Text oder das Datum des Punkts ist neu
            if ($derselbe && $alt['stand'] === 'offen') { Vorgaenge::listeSetzen($id, $ort, ['marke' => $e['marke']] + $alt, $s['wv']); return; }
            $wv = Wiedervorlage::faellig(['wv' => $s['wv']]) ? $s['wv'] : null;
            $neu = ['stand' => 'offen', 'marke' => $e['marke']] + ($derselbe ? $alt : ['seit' => $e['zeit'], 'an' => true, 'dringend' => $s['dringend'], 'wv' => $wv]);
            $zurueck = $derselbe && $alt['stand'] === 'erledigt';
            Vorgaenge::listeSetzen($id, $ort, ['wvda' => null] + $neu, $wv !== null && !$derselbe ? null : $s['wv'] ?? ($zurueck ? $alt['wvda'] : null));
            if ($zurueck) Vorgaenge::tatWeg(tf_modul(), $id, self::TAT);
            // „Rückgängig“ in der Liste öffnet das Anliegen wieder. Wurde es dagegen erst nach diesem Schritt hier abgeschlossen, bleibt es dabei (uebrig)
            if ($ort !== 'offen' && ($alt !== null || Vorgaenge::seit($id, $ort) <= $e['zeit'])) Vorgaenge::verschieben($id, 'offen');
            return;
        }
        $neu = ['stand' => 'erledigt', 'marke' => $e['marke']] + ($alt ?? ['seit' => $e['zeit'], 'an' => true, 'dringend' => $s['dringend'], 'wv' => null]);
        // Ein älterer Punkt als der zuletzt gesehene: Der neuere ist wieder von der Liste, abgehakt hat gerade niemand – wie „von der Liste genommen“
        if ($alt !== null && (int)self::punkt($e['marke']) < (int)self::punkt($alt['marke'])) { Vorgaenge::listeSetzen($id, $ort, $neu, $s['wv'] ?? ($alt['stand'] === 'offen' ? $alt['wv'] : null)); return; }
        Vorgaenge::listeSetzen($id, $ort, ['wvda' => $s['wv']] + $neu, $s['wv']);
        if ($ort === 'offen') Vorgaenge::erledigtVon(tf_modul(), $id, $e['wer'] !== '' ? $e['wer'] : 'Das Team', $e['zeit'], self::TAT, self::nochOffen($s));
    }

    /** Darf das Abhaken in der Liste das Anliegen nicht schließen? Frage beim Arzt, ungelesene Antwort, E-Mail kam nicht an: Davon weiß dort niemand, es bleibt vorn. */
    private static function nochOffen(array $s): bool {
        return ($s['status'] ?? '') === 'ruecksprache' || (is_array($s['antwort'] ?? null) && empty($s['antwort']['gesehen'])) || (is_array($s['mail']['fehler'] ?? null) && empty($s['mail']['fehler']['gesehen'])) || Kim::fehler($s) !== null;
    }

    // ---- Wo das Anliegen steht ----------------------------------------------------------------------------------------------------------

    /** Steht das Anliegen auf der Liste (offen)? */
    public static function drauf(array $stand): bool { return ($stand['liste']['stand'] ?? '') === 'offen'; }

    /**
     * Wartet es auf den nächsten Kontakt, steht es unter „Später“. Neues holt es nach vorn wie bei der Wiedervorlage: Antwort vom Arzt, unzustellbare E-Mail,
     * vergeblicher Anruf, eine Antwort per KIM, die nicht hinausging, eine inzwischen fällige Wiedervorlage, „dringend“. Eine offene Frage bleibt beim Arzt.
     */
    public static function wartet(array $stand): bool {
        if (!self::drauf($stand) || !$stand['liste']['an'] || ($stand['status'] ?? '') === 'ruecksprache') return false;
        $l = $stand['liste'];
        if ((($stand['dringend'] ?? false) && !$l['dringend']) || Wiedervorlage::faellig($stand)) return false;
        $k = (array)($stand['anrufe']['k'] ?? []);
        $anruf = $k ? max($k) : 0;
        return max((int)($stand['antwort']['zeit'] ?? 0), (int)($stand['mail']['fehler']['da'] ?? 0), (int)(Kim::fehler($stand)['da'] ?? 0), $anruf > (int)($stand['anrufe']['gespraech'] ?? 0) ? $anruf : 0) <= $l['seit'];
    }

    /** Nach vorn holen, ohne den Punkt anzufassen (den entfernt nur die Basis): „Übernehmen“, „Wieder öffnen“, „Zurückholen“ ohne Patientenkarte. */
    public static function vor(string $id): void { self::umlegen($id, false); }

    /** Wieder unter „Später“ legen, obwohl etwas Neues dazukam. */
    public static function bleibt(string $id): void { self::umlegen($id, true); }

    private static function umlegen(string $id, bool $an): void {
        Anlage::gesperrt('vorgaenge', static function () use ($id, $an): void {
            if (Vorgaenge::ort($id) !== 'offen') return;
            $s = Vorgaenge::stand($id, 'offen');
            if (!self::drauf($s)) return;
            $faellig = $an && Wiedervorlage::faellig($s);
            Vorgaenge::listeSetzen($id, 'offen', ['an' => $an] + ($an ? ['seit' => time(), 'dringend' => $s['dringend']] : []) + ($faellig ? ['wv' => $s['wv']] : []) + $s['liste'], $faellig ? null : $s['wv']);
            Wiedervorlage::melden();
        });
    }

    /**
     * Hier erledigt oder gelöscht, während der Punkt in der Basis noch offen steht. Den nimmt der Browser still von der Liste (Ansicht::listeUebrig,
     * Praxisherz.listeWeg in app.js; Module schreiben nie in die Basis), und zwar erst, wenn „Rückgängig“ abgelaufen ist. @return list<string>
     */
    public static function uebrig(): array {
        if (!($da = self::lesen((string)self::inhalt()))) return [];
        $o = [];
        foreach ($da as $id => $e) {
            if ($e['stand'] !== 'offen' || !in_array($ort = Vorgaenge::ort((string)$id), ['erledigt', 'papierkorb'], true)) continue;
            $s = Vorgaenge::stand((string)$id, $ort);
            if (!self::drauf($s) || time() <= max(($s['abschluss']['zurueck'] ?? false) === true ? 0 : (int)($s['abschluss']['bis'] ?? 0), (int)($s['rueck']['ab'] ?? 0))) continue;
            $o[] = (string)$id;
        }
        foreach (self::geloescht() as $id) if (($da[$id]['stand'] ?? '') === 'offen' && Vorgaenge::ort($id) === null) $o[] = $id;
        return array_slice($o, 0, self::UEBRIG_MAX);
    }
}
