<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Antwort des Telefons für die Patientenkarte der Basis (POST /telefon/patient-karte, PraxisherzKarte): offene Anliegen dieses Patienten,
 * seine Nummern zum Anrufen (Recht „Wählen“) und die SMS mit den zentralen Texten (Recht „Anliegen“), beides nur zusammen mit dem Recht „Im Telefonbuch
 * suchen“ (patienten) – sonst ließe sich hier jede Nummer erfragen, die die Suche verweigert. Nummern kommen nur aus dem Verzeichnis der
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
        foreach (Uebersicht::offene($k, $patient) as $v) {
            if ($v['id'] === $vorgang || $v['typ'] === 'aufgelegt') continue;
            $d = (array)($v['daten'] ?? []);
            $s = (array)$v['stand'];
            $zeit = strtotime((string)($v['zeit'] ?? '')) ?: (int)($v['geaendert'] ?? 0);
            $kurz = match ((string)($v['typ'] ?? '')) { 'rezeptbestellung' => 'Rezept', 'ueb_req' => 'Überweisung', 'termin' => 'Termin', 'email' => 'E-Mail', 'kim' => 'KIM', 'sms' => 'SMS', 'rueckruf_details', 'rueckruf_tel_grund' => 'Rückruf',
                default => ($d['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung' ? 'Rezept' : 'Anliegen' };
            $was = match ((string)($v['typ'] ?? '')) { 'rezeptbestellung' => 'Rezept angefragt', 'ueb_req' => 'Überweisung angefragt', 'termin' => 'Termin angefragt', 'email' => 'E-Mail offen', 'kim' => 'KIM-Nachricht offen', 'sms' => 'SMS offen', 'rueckruf_details', 'rueckruf_tel_grund' => 'Rückruf gewünscht',
                'mehrere_anliegen' => 'Mehrere Anliegen', default => ($d['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung' ? 'Rezept oder Überweisung angefragt' : 'Anliegen offen' };
            $out[] = [(bool)($s['dringend'] ?? false), $zeit, \PraxisherzKarte::zeile($was . ', ' . \PraxisherzKarte::wann($zeit) . (($s['status'] ?? '') === 'ruecksprache' ? ' – beim Arzt' : ''),
                tf_basis() . '/?id=' . rawurlencode((string)$v['id']), 'telefon', ($s['dringend'] ?? false) ? 'err' : (is_array($s['wv'] ?? null) && $s['wv']['tag'] <= date('Y-m-d') ? 'warn' : ''),
                $kurz . (($s['status'] ?? '') === 'ruecksprache' ? ' beim Arzt' : ' ' . \PraxisherzKarte::wannKurz($zeit)))];
        }
        usort($out, static fn($a, $b) => [$b[0], $b[1]] <=> [$a[0], $a[1]]);
        return array_column($out, 2);
    }

    /** anrufen: Nummern zum Wählen; sms: Handynummer und Texte mit gefüllten Platzhaltern. Fehlt Recht, Nummer oder Zugang, fehlt das Feld. */
    public static function mehr(\PraxisherzModul $k, array $patient): array {
        $suchen = $k->recht('patienten');
        $waehlen = $suchen && $k->recht('waehlen');
        $darfSms = $suchen && $k->recht('vorgaenge');
        $sms = $darfSms && $k->nachrichtenBereit()['sms'];
        $e = $waehlen || $darfSms ? self::eintrag($patient) : null;
        if (!$e) return [];
        $out = $darfSms && !$sms ? ['ohne' => ['sms' => 'verbindung']] : [];
        $nummern = [];
        foreach ([...array_map(static fn($n) => [(string)$n['original'], (string)($n['art'] ?? '')], (array)($e['nummern'] ?? [])), [(string)($e['handy'] ?? ''), 'Handy']] as [$roh, $art]) {
            $nr = preg_replace('/[^0-9+]/', '', $roh) ?? '';
            if (preg_match('/^\+?[0-9]{3,20}$/D', $nr)) $nummern[Sms::nummer($roh) ?: $nr] ??= ['nummer' => $nr, 'anzeige' => trim($roh), 'art' => mb_substr($art, 0, 30)];
        }
        // Heimpatient (ältere Basis: gibt es nicht): Wohnbereich vor Heim, nach den eigenen Nummern des Patienten; nur zum Anrufen, nie für SMS
        $v = \PraxisherzPatienten::verzeichnis();
        foreach ($v && method_exists($v, 'heimVon') ? ($v::heimVon($e)['rufe'] ?? []) : [] as $r) {
            $nr = preg_replace('/[^0-9+]/', '', $r['nummer']) ?? '';
            if (preg_match('/^\+?[0-9]{3,20}$/D', $nr)) $nummern[Sms::nummer($r['nummer']) ?: $nr] ??= ['nummer' => $nr, 'anzeige' => trim($r['nummer']), 'art' => $r['art'], 'heim' => true];
        }
        if ($waehlen && $nummern) $out['anrufen'] = array_values($nummern);
        elseif ($waehlen) $out['ohne']['anrufen'] = 'nummer';      // die Karte zeigt dann den Weg ins Verzeichnis (core.js fehltTeil)
        // Ohne Telefon an diesem Platz gleich hier eines für die Person wählen (dieselbe Auswahl wie „Mein Telefon“ im Modul)
        if (isset($out['anrufen'])) {
            $cfg = Anlage::laden();
            if (Anrufe::meinTelefon($k, $cfg) === '') $out['telefone'] = array_values(array_map(static fn(array $n): array => ['nummer' => (string)$n['nummer'], 'name' => (string)($n['name'] ?? $n['nummer'])], (array)($cfg['nebenstellen'] ?? [])));
            if (($out['telefone'] ?? null) === [] && $k->recht('nebenstellen')) $out['telefone_link'] = tf_basis() . '/einstellungen?b=telefone';
        }
        $handy = $sms ? self::handys($e) : [];
        if ($sms && !$handy) {
            $out['ohne']['sms'] = 'handy';
            // Eingetragen ist nur die Handynummer des Heims: dorthin geht nichts, die Karte sagt es und führt zum Eintrag
            if (($heim = Verzeichnis::festName(Sms::handy((string)($e['handy'] ?? '')))) !== '') $out['ohne']['wem'] = $heim;
        }
        if ($handy) {
            $wer = Sms::alsAnliegen($e);
            // Steht die Nummer nur aus einem Fragebogen oder Anliegen da und hat sie niemand bestätigt, gibt es nur den neutralen Text
            $eigen = Verzeichnis::seine($e, (string)reset($handy)[0]);
            $out['sms'] = ['kennung' => (string)array_key_first($handy), 'anzeige' => (string)reset($handy)[1], 'max' => Antworttexte::MAX_TEXT, 'aendern' => $k->darfTexte() ? \PraxisherzModul::texteAdresse('', 'sms') : '',
                'texte' => !$eigen ? [['titel' => 'Bitte rufen Sie uns an', 'text' => Sofort::neutralerText($k)]] : array_map(static fn($t) => ['titel' => (string)$t['titel'], 'text' => Antworttexte::einsetzen((string)$t['text'], $wer, $k->praxis(), null, $e)], $k->texte('sms', 'karte'))];
            // Dieselbe Nummer hat eine Auskunftsperson: Hinweis vor dem Senden; hat der Patient ihr die Auskunft entzogen, dazu eine Rückfrage
            $f = Verzeichnis::fremd($e, (string)reset($handy)[0]);
            if ($f || !$eigen) $out['sms'] += ['hinweis' => trim(implode(' ', array_column($f, 'satz')) . ($eigen ? '' : ' Diese Nummer ist noch nicht bestätigt. Im Verzeichnis beim Patienten „Nummer stimmt“ klicken, dann stehen hier alle Texte.')),
                'frage' => \PraxisherzPatienten::fremdFrage($f) ?: ($eigen ? '' : FertigAnsicht::UNGEPRUEFT), 'fremd' => implode(',', [...array_column($f, 'marke'), ...($eigen ? [] : ['ungeprueft'])])];
        }
        return $out;
    }

    /** Gültige Handynummern des Eintrags, die eingetragene zuerst: Kennung → [Nummer, Anzeige]. Nie die eines Heims, auch wenn sie beim Patienten steht. */
    private static function handys(array $e): array {
        $out = [];
        foreach ([(string)($e['handy'] ?? ''), ...array_map('strval', (array)($e['telefone'] ?? []))] as $roh) {
            $nr = Sms::handy($roh);
            if (Verzeichnis::festName($nr) !== '') continue;
            if ($nr !== '' && (str_starts_with($nr, '+49') || $roh === ($e['handy'] ?? ''))) $out[substr(hash('sha256', $nr), 0, 12)] ??= [$nr, trim($roh)];
            // lesbar geschrieben wie in der Liste („0151 23456789“ statt „+4915…“)
            if ($nr !== '' && isset($out[$id = substr(hash('sha256', $nr), 0, 12)]) && !str_starts_with(trim($roh), '+')) $out[$id][1] = trim($roh);
        }
        uasort($out, static fn(array $a, array $b): int => Verzeichnis::seine($e, $b[0]) <=> Verzeichnis::seine($e, $a[0]));       // zuerst eine, die zum Patienten gehört
        return $out;
    }

    /** Telefon der Person wählen, wenn am Platz keines zugeordnet ist („telefone“). */
    public static function telefon(\PraxisherzModul $k, array $ein): string {
        if (!$k->recht('waehlen')) throw new \InvalidArgumentException('Zum Wählen fehlt das Recht „Wählen“ im Telefon.');
        $nr = is_string($ein['telefon'] ?? null) ? $ein['telefon'] : '';
        if ($nr === '') throw new \InvalidArgumentException('Bitte ein Telefon wählen.');
        Anrufe::meinTelefonSetzen($k, Anlage::laden(), $nr);
        return 'Ihr Telefon ist gemerkt.';
    }

    /** So lange gilt eine Sendekennung: Kommt dieselbe SMS noch einmal (Antwort verloren gegangen), geht sie kein zweites Mal hinaus. */
    private const SENDUNG_FRIST = 3600;

    /** @return string|array Meldung, solange „Rückgängig“ geht mit dem Feld „rueckgaengig“ (PraxisherzKarte::beantworten) */
    public static function sms(\PraxisherzModul $k, T2med $t2med, array $patient, array $ein): string|array {
        if (!$k->recht('vorgaenge') || !$k->recht('patienten')) throw new \InvalidArgumentException('Zum Senden fehlt das Recht „Anliegen“ oder „Patienten suchen“ im Telefon.');
        if (!$k->nachrichtenBereit()['sms']) throw new \InvalidArgumentException('SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).');
        $e = self::eintrag($patient);
        $ziel = $e ? self::handys($e)[is_string($ein['an'] ?? null) ? $ein['an'] : ''] ?? null : null;
        if ($ziel === null) throw new \InvalidArgumentException('Die Handynummer im Verzeichnis hat sich geändert. Bitte die Seite neu laden.');
        if (($f = Verzeichnis::fremd($e, $ziel[0])) && ($grund = \PraxisherzPatienten::fremdPruefen($f, $ein['fremd'] ?? '')) !== '') throw new \InvalidArgumentException($grund);
        $text = is_string($ein['text'] ?? null) ? trim($ein['text']) : '';
        if (!Verzeichnis::seine($e, $ziel[0]) && $text !== Sofort::neutralerText($k) && !in_array('ungeprueft', explode(',', is_string($ein['fremd'] ?? null) ? $ein['fremd'] : ''), true)) throw new \InvalidArgumentException('Diese Handynummer ist noch nicht bestätigt. Es wurde nichts verschickt. Bitte die Seite neu laden.');
        $warten = method_exists($k, 'rueckWarten') ? $k->rueckWarten() : 0;
        $los = static function () use ($k, $t2med, $ziel, $text, $e, $warten, $patient): array {
            $zeit = time();
            $meldung = Sms::senden($k, $t2med, $ziel[0], $text, false, '', null, trim($e['vorname'] . ' ' . $e['nachname']), $warten, $job);
            Kurzverlauf::sms($k, (string)$job, $patient, $zeit);
            return ['zeit' => $zeit, 'meldung' => $meldung] + ($warten > 0 ? ['job' => (string)$job] : []);
        };
        $antwort = static fn(array $g): string|array => is_string($g['job'] ?? null) && method_exists($k, 'rueckRest') && ($s = $k->rueckRest((int)$g['zeit'])) > 0
            ? ['meldung' => $g['meldung'], 'rueckgaengig' => ['aktion' => 'sms-zurueck', 'kennung' => $g['job'], 'sekunden' => $s]] : (string)$g['meldung'];
        $sendung = is_string($ein['sendung'] ?? null) && preg_match('/^[a-f0-9]{32}$/D', $ein['sendung']) ? $ein['sendung'] : '';
        if ($sendung === '') return $antwort($los());
        // Je Person unter Sperre: prüfen, senden, merken (nur Prüfwert und Zeit). Scheitert das Senden, bleibt nichts gemerkt.
        $marke = hash('sha256', $sendung . '|' . $ziel[0] . '|' . $text);
        return $antwort(Anlage::gesperrt('kartesms', static function () use ($k, $los, $marke): array {
            $wer = hash('sha256', $k->benutzer());
            $alt = self::sendungen();
            if (($alt["$wer:$marke"] ?? null) !== null) return $alt["$wer:$marke"];
            $alt["$wer:$marke"] = $neu = $los();
            self::sendungenSchreiben($alt);
            return $neu;
        }));
    }

    /** Gemerkte Sendungen der Patientenkarte: Prüfwert → Zeit, Meldung und Auftrag (keine Nummer, kein Text). */
    private static function sendungen(): array {
        $alt = json_decode((string)@file_get_contents(Anlage::$data . '/karte-sms.json'), true);
        return is_array($alt) ? array_filter($alt, static fn($z): bool => is_array($z) && (int)($z['zeit'] ?? 0) > time() - self::SENDUNG_FRIST) : [];
    }

    private static function sendungenSchreiben(array $alle): void {
        try { Anlage::atomar(Anlage::$data . '/karte-sms.json', (string)json_encode($alle, JSON_UNESCAPED_UNICODE), 0600); } catch (\Throwable $x) { error_log('telefon karte-sms: ' . get_class($x)); }
    }

    /** „Rückgängig“ in der Patientenkarte: nur die eigene SMS (Sms::liste ist je Person), nur solange sie noch nicht hinausgegangen ist. */
    public static function smsZurueck(\PraxisherzModul $k, array $ein): string {
        if (!$k->recht('vorgaenge') || !$k->recht('patienten')) throw new \InvalidArgumentException('Dafür fehlt das Recht „Anliegen“ oder „Patienten suchen“ im Telefon.');
        $job = is_string($ein['kennung'] ?? null) ? $ein['kennung'] : '';
        Anlage::gesperrt('kartesms', static function () use ($k, $job, &$schon): void {
            Sms::zuruecknehmen($k, $job, null, $schon);
            self::sendungenSchreiben(array_filter(self::sendungen(), static fn($z): bool => ($z['job'] ?? '') !== $job));   // dieselbe SMS lässt sich danach wieder schicken
        });
        return Sms::zurueckMeldung('sms', (bool)$schon);
    }
}
