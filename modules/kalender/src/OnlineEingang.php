<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Buchungen und Absagen von der Homepage übernehmen (Ordner eingang/), jede genau einmal. Lesen kann sie nur dieses Modul (OnlineSoll::paar). */
final class OnlineEingang {
    /** So viele unlesbare Buchungen am Tag nacheinander halten die Online-Buchung an. Kam dazwischen eine lesbare, passt der Schlüssel: Dann bleibt nur die jeweilige Zeit gesperrt. */
    private const UNLESBAR = 3;

    public static function eingang(\PraxisherzModul $k): int {
        $n = 0;
        $dateien = @glob(Online::$austausch . '/eingang/*.json') ?: [];
        usort($dateien, static fn(string $a, string $b): int => [(int)@filemtime($a), $a] <=> [(int)@filemtime($b), $b]);
        foreach (array_slice($dateien, 0, 100) as $f) {
            if (!Online::buchung($b = basename($f, '.json')) || is_link($f)) { @unlink($f); continue; }
            $roh = (int)@filesize($f) <= 65536 ? (string)@file_get_contents($f) : '';
            // Scheitert eine Datei immer wieder, wird sie nach fünf Minuten wie eine unlesbare behandelt: Sie darf die anderen nicht aufhalten
            try { self::annehmen($k, $b, $roh); $n++; }
            catch (\Throwable $e) {
                if (time() - (int)@filemtime($f) < 300) { error_log('kalender online: Eingang ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); continue; }
                self::annehmen($k, $b, $roh, true);
            }
            @unlink($f);
        }
        return $n;
    }

    /** Eine Buchung oder Absage übernehmen, genau einmal; danach steht sie in quittung, und das Plugin löscht den Geheimtext. */
    private static function annehmen(\PraxisherzModul $k, string $buchung, string $roh, bool $unlesbar = false): void {
        $h = json_decode($roh, true);
        $platz = Online::platz($h['platz'] ?? null) ? $h['platz'] : '';
        $kiste = is_array($h) && ($h['lesbar'] ?? null) === true && is_string($h['daten'] ?? null) ? base64_decode($h['daten'], true) : false;
        $klar = $kiste !== false && !$unlesbar ? sodium_crypto_box_seal_open($kiste, OnlineSoll::paar($k)) : false;
        $d = $klar !== false ? json_decode($klar, true) : null;
        // Was offen daneben steht, muss zum Inhalt passen
        if (!is_array($d) || ($d['buchung'] ?? null) !== $buchung || !in_array($d['art'] ?? null, ['buchung', 'absage', 'da', ...(Verschieben::an() ? ['verschieben'] : [])], true) || (!in_array($d['art'], ['absage', 'da'], true) && ($platz === '' || ($d['platz'] ?? null) !== $platz)) || ($d['art'] === 'absage' && $platz !== '')) $d = null;
        // Wann das Paket auf dem Webspace ankam; fehlt die Angabe oder liegt sie in der Zukunft, dann jetzt
        $eingang = is_int($h['eingang'] ?? null) && $h['eingang'] > 0 ? min($h['eingang'], Zeit::jetzt()) : Zeit::jetzt();
        Speicher::schreiben(static function () use ($k, $buchung, $platz, $d, $eingang): void {
            $da = Speicher::zeile('SELECT * FROM online_eingang WHERE buchung = ?', [$buchung]);
            // Schon übernommen, nur die Quittung kam nicht an (oder der Webspace wurde zurückgespielt): wieder quittieren, sonst käme das Paket nach acht Tagen endlos
            if ($da && $da['ergebnis'] !== 'fehlt') { Speicher::tun('UPDATE online_eingang SET zeit = ? WHERE buchung = ?', [Zeit::jetzt(), $buchung]); return; }
            if ($da) { Speicher::tun('DELETE FROM online_eingang WHERE buchung = ?', [$buchung]); Speicher::tun('DELETE FROM klaeren WHERE buchung = ?', [$buchung]); }
            $merken = static function (string $art, ?int $termin, string $ergebnis, int $frei = 0) use ($buchung, $platz): void {
                Speicher::tun('INSERT INTO online_eingang(buchung, art, termin, platz, ergebnis, frei, zeit) VALUES(?, ?, ?, ?, ?, ?, ?)', [$buchung, $art, $termin, $platz, $ergebnis, $frei, Zeit::jetzt()]);
            };
            // Über einen Terminlink gebucht: Wer es ist, steht hier. Ein Code, den es nie gab, ist so viel wert wie ein unlesbares Paket
            $link = $d !== null && $d['art'] === 'buchung' && array_key_exists('link', $d) ? Terminlink::zumCode($d['link']) : null;
            $fremd = $d !== null && $d['art'] === 'buchung' && array_key_exists('link', $d) && !$link;
            if ($fremd) $d = null;
            if ($d === null) {
                $merken($platz === '' ? 'absage' : 'buchung', null, $fremd ? 'fremd' : 'unlesbar');      // fremd: gelesen, nur der Code des Terminlinks ist unbekannt
                if ($platz === '') return;                                                              // eine Absage ohne lesbaren Code bewirkt nichts
                Online::sperren($platz);
                Klaeren::melden('unlesbar', null, $platz, $buchung);
                if (!$fremd && Speicher::zahl("SELECT COUNT(*) FROM online_eingang WHERE art = 'buchung' AND ergebnis = 'unlesbar' AND zeit >= CAST(? AS INTEGER)
                    AND zeit > COALESCE((SELECT MAX(zeit) FROM online_eingang WHERE ergebnis NOT IN ('unlesbar', 'fehlt')), 0)", [(int)Zeit::punkt(Zeit::heute(), 0)]) >= self::UNLESBAR) Online::anhalten($k, '', 'unlesbar');
                return;
            }
            if ($d['art'] === 'da') { $merken('absage', null, Anmeldung::annehmen($k, $d, $eingang) ? 'ok' : 'nichts'); return; }
            if ($d['art'] === 'absage') {
                $t = Termine::absagenPerLink($k, is_string($d['code'] ?? null) ? $d['code'] : '', $eingang);
                $merken('absage', $t, $t ? 'ok' : 'nichts');
                return;
            }
            $z = Speicher::zeile("SELECT * FROM online WHERE platz = ? AND stand IN ('angeboten', 'wird_geholt', 'gesperrt')", [$platz]);
            if ($d['art'] === 'verschieben') {
                $e = Verschieben::annehmen($k, $d, $buchung, $z, (int)$platz, $eingang);
                $merken('buchung', $e['termin'], $e['ergebnis'], $e['frei'] ?? 0);
                return;
            }
            $id = $link ? Terminlink::buchen($k, $link, $d, $buchung, $z, (int)$platz, $eingang) : Termine::online($k, $d, $buchung, $z, (int)$platz, null, $eingang);
            if ($z) Speicher::tun("UPDATE online SET stand = 'gebucht', seit = ? WHERE nr = ?", [Zeit::jetzt(), $z['nr']]);
            $merken('buchung', $id, 'ok');
        });
    }
}
