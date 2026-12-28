<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Patient zu einem Termin vom Telefonmenü (kalender_telefon/menue/patient/<Anliegen>.json, versiegelt): Das Team hört im Telefon den Namen und wählt den Patienten, hier kommt er an den Termin. Nie von selbst,
 * denn Rufnummern sind fälschbar. Liegt die Datei nicht mehr da, ist sie angekommen; eine Quittung gibt es nicht. Nur neuere Fassungen zählen, patient = null hebt die Zuordnung auf.
 */
final class MenuePatient {
    private const NAME = '/^([A-Za-z0-9_-]{1,80})\.json$/D';
    private const ARBEIT = '/^p-([A-Za-z0-9_-]{1,80})\.json$/D';
    /** Gibt es zu einem Anliegen (noch) keinen Termin, wartet die Zuordnung so lange. */
    private const WARTEN = 86400;

    /** Scheitert eine, kommen die anderen trotzdem dran, und der Fehler erst danach; nach einem Tag ist auch sie weg. @return int Zahl der übernommenen Zuordnungen */
    public static function runde(\PraxisherzModul $k): int {
        foreach (MenueAuftrag::dateien('patient', self::NAME) as $n) @rename(Menue::ordner('patient') . '/' . $n, Menue::ordner('arbeit') . '/p-' . $n);
        $zahl = 0; $fehler = null;
        foreach (MenueAuftrag::dateien('arbeit', self::ARBEIT) as $n) {
            if (MenueAuftrag::wartet()) break;                                                        // ein Anrufer wartet, eine Zuordnung nicht
            $datei = Menue::ordner('arbeit') . '/' . $n;
            $d = MenueAuftrag::oeffnen(Menue::schluessel($k), (string)@file_get_contents($datei), 'patient', $vorgang = substr($n, 2, -5));
            try { $u = $d ? self::uebernehmen($k, $vorgang, $d) : false; }
            catch (\Throwable $e) { $fehler = $e; $u = null; }
            if ($u === null && abs(time() - (int)@filemtime($datei)) < self::WARTEN) continue;
            @unlink($datei);                                                                          // erst nach dem COMMIT: Bricht es vorher ab, kommt sie noch einmal dran
            $zahl += (int)$u;
        }
        if ($fehler) throw $fehler;
        return $zahl;
    }

    /** @return bool|null true = übernommen, false = nichts zu tun (ungültig oder nicht neuer), null = kein Termin zu diesem Anliegen */
    private static function uebernehmen(\PraxisherzModul $k, string $vorgang, array $d): ?bool {
        if (($d['vorgang'] ?? null) !== $vorgang || !is_int($d['fassung'] ?? null) || !array_key_exists('patient', $d)) return false;
        $p = null;
        if ($d['patient'] !== null) {
            foreach (['nummer', 'vorname', 'nachname', 'geburtsdatum'] as $f) if (!is_string($d['patient'][$f] ?? null)) return false;
            try { $p = Angaben::patient($d['patient']); } catch (\InvalidArgumentException) { return false; }
        }
        $wer = is_string($d['wer'] ?? null) && trim($d['wer']) !== '' ? mb_substr(trim($d['wer']), 0, 120) : 'Telefon';
        return Speicher::schreiben(static function () use ($k, $vorgang, $d, $p, $wer): ?bool {
            $z = Speicher::zeile("SELECT nr, termin, patient FROM menue WHERE vorgang = ? AND stand = 'gebucht'", [$vorgang]);
            if (!$z) return null;
            if ($d['fassung'] <= (int)$z['patient']) return false;
            Speicher::tun('UPDATE menue SET patient = CAST(? AS INTEGER) WHERE nr = ?', [$d['fassung'], $z['nr']]);
            Termine::zuordnen($k, (int)$z['termin'], $p, $wer);
            return true;
        });
    }
}
