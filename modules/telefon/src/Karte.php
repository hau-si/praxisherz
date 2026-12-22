<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Antwort des Telefons für die Patientenkarte der Basis (POST /telefon/patient-karte, PraxisherzKarte): offene Anliegen dieses Patienten,
 * seine Nummern zum Anrufen (Recht „Wählen“) und die SMS mit den zentralen Texten (Recht „Anliegen“). Nummern kommen nur aus dem Verzeichnis der
 * Basis und nur bei einem sicheren Treffer; beim Senden sucht der Server die Nummer noch einmal, eine Nummer aus dem Browser zählt nie.
 */
final class Karte {
    /** Eintrag im Verzeichnis zu den Angaben der Karte (nur sicher), sonst null. */
    private static function eintrag(array $patient): ?array {
        $v = \PraxisherzPatienten::verzeichnis();
        try { return $v ? $v::sicher($patient) : null; } catch (\PDOException) { return null; }
    }

    /** Offene Anliegen dieses Patienten: ein gewählter Patient zählt über die Nummer, sonst Name und Geburtsdatum. Ein Anrufer nur mit passender Nummer zählt nicht. */
    public static function zeilen(\PraxisherzModul $k, array $patient, string $vorgang): array {
        if (!$k->recht('vorgaenge')) return [];
        $out = [];
        foreach (Vorgaenge::liste($k, 'offen') as $v) {
            if (isset($v['fehler']) || $v['id'] === $vorgang) continue;
            $d = (array)($v['daten'] ?? []);
            $w = static fn(string $f): string => is_scalar($d[$f] ?? null) ? trim((string)$d[$f]) : '';
            $g = Vorgaenge::gewaehlt($k, $v);
            $wer = $g ? ['nummer' => (string)$g['nummer'], 'vorname' => (string)$g['vorname'], 'nachname' => (string)$g['nachname'], 'geburtsdatum' => (string)$g['geburt']]
                : ['vorname' => $w('vorname'), 'nachname' => $w('nachname'), 'geburtsdatum' => $w('geburtsdatum')];
            if (!\PraxisherzKarte::passt($patient, $wer)) continue;
            $s = (array)$v['stand'];
            $zeit = strtotime((string)($v['zeit'] ?? '')) ?: (int)($v['geaendert'] ?? 0);
            $was = match ((string)($v['typ'] ?? '')) { 'rezeptbestellung' => 'Rezept angefragt', 'ueb_req' => 'Überweisung angefragt', 'termin' => 'Termin angefragt', 'email' => 'E-Mail offen', 'rueckruf_details', 'rueckruf_tel_grund' => 'Rückruf gewünscht',
                'mehrere_anliegen' => 'Mehrere Anliegen', default => ($d['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung' ? 'Rezept oder Überweisung angefragt' : 'Anliegen offen' };
            $out[] = [(bool)($s['dringend'] ?? false), $zeit, \PraxisherzKarte::zeile($was . ', ' . \PraxisherzKarte::wann($zeit) . (($s['status'] ?? '') === 'ruecksprache' ? ' – beim Arzt' : ''),
                tf_basis() . '/?id=' . rawurlencode((string)$v['id']), 'telefon', ($s['dringend'] ?? false) ? 'err' : 'warn')];
        }
        usort($out, static fn($a, $b) => [$b[0], $b[1]] <=> [$a[0], $a[1]]);
        $zeilen = array_column($out, 2);
        if (count($zeilen) > \PraxisherzKarte::MAX) $zeilen = [...array_slice($zeilen, 0, \PraxisherzKarte::MAX - 1), \PraxisherzKarte::zeile((count($zeilen) - \PraxisherzKarte::MAX + 1) . ' weitere Anliegen', tf_basis() . '/', 'telefon', 'warn')];
        return $zeilen;
    }

    /** anrufen: Nummern zum Wählen; sms: Handynummer und Texte mit gefüllten Platzhaltern. Fehlt Recht, Nummer oder Zugang, fehlt das Feld. */
    public static function mehr(\PraxisherzModul $k, array $patient): array {
        $waehlen = $k->recht('waehlen');
        $sms = $k->recht('vorgaenge') && $k->nachrichtenBereit()['sms'];
        $e = $waehlen || $sms ? self::eintrag($patient) : null;
        if (!$e) return [];
        $out = [];
        $nummern = [];
        foreach ([...array_map(static fn($n) => [(string)$n['original'], (string)($n['art'] ?? '')], (array)($e['nummern'] ?? [])), [(string)($e['handy'] ?? ''), 'Handy']] as [$roh, $art]) {
            $nr = preg_replace('/[^0-9+]/', '', $roh) ?? '';
            if (preg_match('/^\+?[0-9]{3,20}$/D', $nr)) $nummern[Sms::nummer($roh) ?: $nr] ??= ['nummer' => $nr, 'anzeige' => trim($roh), 'art' => mb_substr($art, 0, 30)];
        }
        if ($waehlen && $nummern) $out['anrufen'] = array_values($nummern);
        $handy = $sms ? self::handys($e) : [];
        if ($handy) {
            $wer = Sms::alsAnliegen($e);
            $out['sms'] = ['kennung' => (string)array_key_first($handy), 'anzeige' => (string)reset($handy)[1], 'max' => Antworttexte::MAX_TEXT, 'aendern' => $k->darfTexte() ? \PraxisherzModul::texteAdresse('', 'sms') : '',
                'texte' => array_map(static fn($t) => ['titel' => (string)$t['titel'], 'text' => Antworttexte::einsetzen((string)$t['text'], $wer, $k->praxis())], $k->texte('sms', 'karte'))];
        }
        return $out;
    }

    /** Gültige Handynummern des Eintrags, die eingetragene zuerst: Kennung → [Nummer, Anzeige]. */
    private static function handys(array $e): array {
        $out = [];
        foreach ([(string)($e['handy'] ?? ''), ...array_map('strval', (array)($e['telefone'] ?? []))] as $roh) {
            $nr = Sms::handy($roh);
            if ($nr !== '' && (str_starts_with($nr, '+49') || $roh === ($e['handy'] ?? ''))) $out[substr(hash('sha256', $nr), 0, 12)] ??= [$nr, trim($roh)];
            // lesbar geschrieben wie in der Liste („0151 23456789“ statt „+4915…“)
            if ($nr !== '' && isset($out[$id = substr(hash('sha256', $nr), 0, 12)]) && !str_starts_with(trim($roh), '+')) $out[$id][1] = trim($roh);
        }
        return $out;
    }

    public static function sms(\PraxisherzModul $k, T2med $t2med, array $patient, array $ein): string {
        if (!$k->recht('vorgaenge')) throw new \InvalidArgumentException('Zum Senden fehlt das Recht „Anliegen“ im Telefon.');
        if (!$k->nachrichtenBereit()['sms']) throw new \InvalidArgumentException('SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).');
        $e = self::eintrag($patient);
        $ziel = $e ? self::handys($e)[is_string($ein['an'] ?? null) ? $ein['an'] : ''] ?? null : null;
        if ($ziel === null) throw new \InvalidArgumentException('Die Handynummer im Verzeichnis hat sich geändert. Bitte die Seite neu laden.');
        return Sms::senden($k, $t2med, $ziel[0], is_string($ein['text'] ?? null) ? $ein['text'] : '', false, '', null, trim($e['vorname'] . ' ' . $e['nachname']));
    }
}
