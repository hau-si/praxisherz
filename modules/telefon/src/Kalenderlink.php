<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * „Patient wählt selbst“ am Anliegen: Terminlink per SMS. Link, Text und Versand gehören dem Modul Kalender; das Telefon gibt ihm nach dem Klick dieselbe verschlüsselte
 * Übergabe wie bei „Termin geben“ (Kalendertermin) und glaubt danach nur seiner Standdatei kalender_telefon/links/<Anliegen>.json, nie dem Browser. Der Knopf erscheint
 * erst, wenn der Kalender im Angebot das Feld „link“ meldet (app.js). Beispiele aller Formate: tests/kalenderlink-beispiel.json.
 *
 * Solange der Link gilt, wartet das Anliegen unter „Später“. Bucht der Patient, erledigt es der gewöhnliche Termin (Kalendertermin). Bucht niemand, meldet das der
 * Kalender; bleibt er stumm, holt es die Wiedervorlage am ersten Praxistag danach zurück. Verloren geht es also nie.
 */
final class Kalenderlink {
    private const LEBT = ['wartet', 'offen'];
    private const STAENDE = ['wartet', 'offen', 'gebucht', 'abgelaufen', 'fehler', 'zurueck', 'erledigt'];
    private const SMS = ['wartet', 'gesendet', 'fehler'];
    /** Länger gilt kein Link. Steht mehr in der Datei, ist sie kaputt: Das Anliegen verschwände sonst auf Jahre unter „Später“. */
    private const TAGE_MAX = 62;
    /** Grund der Wiedervorlage, die vom Link stammt (Wiedervorlage::GRUND). Eine eigene bleibt, wie sie ist. */
    public const GRUND = 'link';

    // ---- Stand am Anliegen ------------------------------------------------------------------------------------------

    /** Feld „link“ aus dem Stand des Anliegens, geprüft; null = keiner. vorgang = Anliegen, zu dem ihn der Kalender führt; vorher = Wiedervorlage, die er abgelöst hat. */
    public static function ausStand(mixed $l): ?array {
        if (!is_array($l) || !is_int($l['fassung'] ?? null) || !in_array($l['stand'] ?? '', self::STAENDE, true) || !is_string($l['bis'] ?? null) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $l['bis'], $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
        $t = static fn(string $f): string => is_string($l[$f] ?? null) ? $l[$f] : '';
        return ['vorgang' => $t('vorgang'), 'fassung' => $l['fassung'], 'stand' => $l['stand'], 'bis' => $l['bis'], 'sms' => in_array($t('sms'), self::SMS, true) ? $t('sms') : 'wartet', 'wer' => mb_substr($t('wer'), 0, 120), 'zeit' => is_int($l['zeit'] ?? null) ? $l['zeit'] : 0,
            'fuer' => $t('fuer'), 'vorher' => is_string($l['vorher']['tag'] ?? null) ? $l['vorher'] : null];
    }

    public static function lebt(?array $l): bool { return in_array($l['stand'] ?? '', self::LEBT, true); }

    /** Kann der Patient gerade selbst wählen? */
    public static function unterwegs(array $stand): bool { return self::lebt($stand['link'] ?? null) && $stand['link']['bis'] >= Wiedervorlage::heute(); }

    /**
     * Muss sich wieder jemand kümmern? '' | abgelaufen (niemand hat gewählt) | fehler (kam nicht an) | stumm (die Frist ist vorbei, der Kalender hat aber nichts gemeldet) |
     * gewaehlt (der Patient hat gewählt, der Termin selbst kam hier aber nicht an). Gab es seit dem Link einen Termin, geht es um den; nur ein zurückgenommener zählt nicht.
     */
    public static function vergeblich(array $stand): string {
        $l = $stand['link'] ?? null;
        if ($l === null || Kalendertermin::gilt($stand) !== null) return '';
        $t = $stand['termin'] ?? null;
        $seither = $t !== null && $t['zeit'] >= $l['zeit'];
        if ($l['stand'] === 'gebucht') return $seither ? '' : 'gewaehlt';
        if ($seither && $t['stand'] === 'abgesagt') return '';
        return self::lebt($l) ? (self::unterwegs($stand) ? '' : 'stumm') : (in_array($l['stand'], ['abgelaufen', 'fehler'], true) ? $l['stand'] : '');
    }

    /** Stammt diese Wiedervorlage vom Link? */
    public static function vomLink(?array $wv): bool { return ($wv['grund'] ?? '') === self::GRUND; }

    /** Wiedervorlage aus einem früheren Stand: Eine vom Link gilt nur, solange er lebt. */
    public static function wvPruefen(?array $wv, array $stand): ?array { return self::vomLink($wv) && !self::unterwegs($stand) ? $stand['link']['vorher'] ?? null : $wv; }

    /** Bis wann das Anliegen wartet: erster Praxistag, nachdem der Link abgelaufen ist. $wer = Name der Person, die ihn geschickt hat. */
    public static function wiedervorlage(\PraxisherzModul $k, array $x): array {
        $ich = $x['wer'] !== '' && $x['wer'] === ($k->name() ?: $k->benutzer()) ? $k->benutzer() : '';
        return ['von' => $ich, 'von_name' => $x['wer']] + Vorgaenge::wvStand($k, Wiedervorlage::naechster(Wiedervorlage::paket($k), $x['bis']), '', self::GRUND);
    }

    // ---- Übergabe und Standdateien ----------------------------------------------------------------------------------

    /** Lässt sich an dieses Anliegen ein Link schicken? Nur an eine hinterlegte oder mit dem Klick bestätigte Handynummer ($kasten = Kalendertermin::kasten). */
    public static function geht(array $stand, ?array $kasten): bool { return $kasten !== null && $kasten['patient'] !== null && in_array($kasten['weg'], ['sms', 'stimmt'], true) && !self::unterwegs($stand) && self::vergeblich($stand) !== 'gewaehlt'; }

    /** Klick auf „Link schicken“: Angaben verschlüsselt für den Kalender ablegen (Kalendertermin::uebergabe). @return array{code:string, kennung:string} */
    public static function uebergabe(\PraxisherzModul $k, string $id, string $marke): array {
        self::einsammeln($k);
        $v = Vorgaenge::eins($k, $id);
        if ($v !== null && !isset($v['fehler']) && self::unterwegs($v['stand'])) throw new \InvalidArgumentException(($v['stand']['link']['wer'] !== '' ? $v['stand']['link']['wer'] . ' hat gerade' : 'Es wurde') . ' schon einen Terminlink geschickt, er gilt bis ' . Wiedervorlage::datumKurz($v['stand']['link']['bis']) . ' Es wurde nichts verschickt.');
        $x = $v !== null ? Kalendertermin::kasten($k, $v) : null;
        if ($x !== null && $x['patient'] !== null && !self::geht($v['stand'], $x)) throw new \InvalidArgumentException('An diese Nummer geht kein Terminlink. Es wurde nichts verschickt.');
        try { return Kalendertermin::uebergabe($k, $id, $marke); }
        catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException(str_replace('nichts vergeben', 'nichts verschickt', $e->getMessage())); }
    }

    /** Eine Standdatei lesen und prüfen; null = unbrauchbar. */
    private static function lesen(string $f): ?array {
        if (is_link($f) || (int)@filesize($f) > 20000) return null;
        $d = json_decode((string)@file_get_contents($f), true);
        $id = basename($f, '.json');
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['vorgang'] ?? '') !== $id || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $id)) return null;
        $l = self::ausStand(array_diff_key($d, ['vorher' => 1]));
        if ($l === null || $l['bis'] > Wiedervorlage::plus(Wiedervorlage::heute(), self::TAGE_MAX)) return null;
        // Kam die SMS nicht an, wartet niemand auf den Patienten, auch wenn der Link selbst noch gälte
        return ['zeit' => min($l['zeit'], time()), 'stand' => self::lebt($l) && $l['sms'] === 'fehler' ? 'fehler' : $l['stand']] + $l;
    }

    /** Neue Stände übernehmen (wie Kalendertermin::einsammeln). @return int Zahl der Änderungen */
    public static function einsammeln(?\PraxisherzModul $k = null): int {
        return Kalendertermin::neue('links', 'kalenderlinks.json', static function (string $f) use (&$k): bool {
            $x = self::lesen($f);
            return $x !== null && Vorgaenge::linkAngekommen($k ??= tf_modul(), $x);
        });
    }
}
