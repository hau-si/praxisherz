<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Patientenkarte und Übersicht des Patienten (POST /kalender/patient-karte, PraxisherzKarte): Tag, Uhrzeit, Terminart und Stand – nie der Anlass; zur Blutabnahme nur, wie viele Zusatzwerte und welcher Schritt offen ist. */
final class Karte {
    /** Kommende Termine. */
    public static function zeilen(\PraxisherzModul $k, string $base, array $patient, string $vorgang): array {
        $o = [];
        foreach (Termine::fuerPatient($k, $patient, true) as $t) if ((string)$t['id'] !== $vorgang) $o[] = \PraxisherzKarte::zeile($t['art_name'] . ' ' . Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr' . ($t['stand'] === 'da' ? ' (ist da)' : ''),
            $base . '/?tag=' . $t['tag'] . '&id=' . $t['id'], 'kalender', $t['tag'] === Zeit::heute() ? 'warn' : '', 'Termin ' . Zeit::kurz($t['tag']) . ' ' . $t['uhr']);
        return $o;
    }

    /** Dazu Knöpfe zum Drucken: an jedem kommenden Termin und einer für alle ab morgen; ohne Bondrucker öffnen sie die Terminliste auf A4. @return array{offen:list<array>, verlauf:list<array>, merkmale:list<array>} */
    public static function uebersicht(\PraxisherzModul $k, string $base, array $patient): array {
        $offen = $verlauf = $merkmale = [];
        Laborauftrag::abgleichen($k);
        $bon = Bon::drucker($k) !== '';
        $alle = Bon::kommende($k, $patient);
        if ($alle && defined('PraxisherzKarte::MAX_MERKMALE')) {
            $da = Bon::alleGedruckt($k, array_column($alle, 'id'));
            $merkmale[] = \PraxisherzKarte::merkmal('Termine', ['symbol' => 'kalender', 'text' => count($alle) . ' ab morgen, der nächste am ' . Zeit::kurz($alle[0]['tag']) . (Anruf::istAnruf($alle[0]) ? ' ab ' : ' um ') . $alle[0]['uhr'] . ' Uhr',
                'knoepfe' => [['text' => 'Alle Termine drucken', 'symbol' => 'drucken', 'haupt' => true] + ($bon ? ['aktion' => 'zettel-alle', 'kennung' => $da ? 'nochmal' : '', 'frage' => $da ? 'Noch einmal drucken?' : ''] : ['link' => $base . '/terminliste?id=' . $alle[0]['id'], 'neu' => true])]]);
        }
        $termine = Termine::fuerPatient($k, $patient);
        array_unshift($merkmale, ...LaborAnsicht::merkmal($k, $base, $termine));
        foreach ($termine as $t) {
            $kommt = in_array($t['stand'], Termine::OFFEN, true) && $t['tag'] >= Zeit::heute();
            $z = \PraxisherzKarte::eintrag($t['beginn'], $t['art_name'], ['text' => Zeit::kurz($t['tag']) . (Anruf::istAnruf($t) ? ', Anruf ab ' : ', ') . $t['uhr'] . ' Uhr', 'stand' => Anruf::istAnruf($t) ? Anruf::stand($t['stand']) : Termine::STAENDE[$t['stand']], 'stufe' => ['fertig' => 'ok', 'da' => 'info', 'nicht_erschienen' => 'warn'][$t['stand']] ?? '',
                'symbol' => 'kalender', 'link' => $base . '/?tag=' . $t['tag'] . '&id=' . $t['id'], 'bereich' => 'Termine'] + ($kommt ? self::knopf($base, $t, $bon) : []));
            if ($kommt) $offen[] = $z; else array_unshift($verlauf, $z);
        }
        return ['offen' => $offen, 'verlauf' => $verlauf, 'merkmale' => $merkmale];
    }

    /** Zettel für genau diesen Termin */
    private static function knopf(string $base, array $t, bool $bon): array {
        if (!in_array($t['stand'], ['gebucht', 'vorgemerkt'], true) || $t['ende'] <= Zeit::jetzt()) return [];
        $da = $bon && Bon::gedruckt($t['id']);
        return ['knopf' => ['text' => 'Termin ' . Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr drucken', 'symbol' => 'drucken'] + ($bon ? ['aktion' => 'zettel', 'kennung' => $t['id'] . ($da ? '-nochmal' : ''), 'frage' => $da ? 'Noch einmal drucken?' : ''] : ['link' => $base . '/terminliste?id=' . $t['id'] . '&nur=1', 'neu' => true])];
    }

    /** Schritt an der Blutabnahme dieses Patienten; Kennung „12“ oder „12-ohne“ (bewusst ohne die noch nicht unterschriebenen Zusatzwerte) */
    private static function labor(\PraxisherzModul $k, array $p, array $in, callable $tun): string {
        if (!preg_match('/^([1-9][0-9]{0,11})(-ohne)?$/D', is_string($in['kennung'] ?? null) ? $in['kennung'] : '', $m) || !in_array((int)$m[1], array_column(Termine::fuerPatient($k, $p), 'id'), true)) throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
        $text = $tun((int)$m[1], isset($m[2]));
        Laborauftrag::abgleichen($k);
        return $text;
    }

    /** Schritte der Übersicht: dieselben Funktionen wie in der Tagesliste. @return array<string, callable> */
    public static function aktionen(\PraxisherzModul $k, string $wer): array {
        $antwort = static function (array $e): string { if (!$e[0] && $e[1] !== Bon::SCHON) throw new \InvalidArgumentException($e[1]); return $e[1]; };
        return [
            'zettel-alle' => static fn(array $p, array $in): string => $antwort(Bon::alle($k, $p, $wer, ($in['kennung'] ?? '') === 'nochmal')),
            'labor-blut' => static fn(array $p, array $in): string => self::labor($k, $p, $in, static fn(int $id, bool $ohne): string => Laborauftrag::blut($k, $id, $ohne, $wer)),
            'labor-blut-zurueck' => static fn(array $p, array $in): string => self::labor($k, $p, $in, static fn(int $id): string => Laborauftrag::blutZurueck($k, $id, $wer)),
            'labor-doch' => static fn(array $p, array $in): string => self::labor($k, $p, $in, static fn(int $id): string => Laborauftrag::doch($k, $id, $wer)),
            'zettel' => static function (array $p, array $in) use ($k, $wer, $antwort): string {
                if (!preg_match('/^([1-9][0-9]{0,11})(-nochmal)?$/D', is_string($in['kennung'] ?? null) ? $in['kennung'] : '', $m) || !in_array((int)$m[1], array_column(Termine::fuerPatient($k, $p, true), 'id'), true)) throw new \InvalidArgumentException('Nicht gedruckt: Den Termin gibt es nicht mehr.');
                return $antwort(Bon::einer($k, (int)$m[1], $wer, isset($m[2])));
            },
        ];
    }
}
