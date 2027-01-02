<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Teil des Telefons an der Übersicht des Patienten (Praxis → Verzeichnis; Wahl des Nutzers 22.12.2026: Entwurf A): offene Anliegen mit Bearbeitungsstand,
 * was zuletzt war (erledigte Anliegen, SMS, Anrufe), „Ruft gerade an“ und die Aufgabe zum Patienten. Eine Aufgabe ist ein Anliegen mit gewähltem Patienten und
 * Wiedervorlage bzw. Rückfrage beim Arzt – sie lebt nur hier, das Modul Aufgaben zählt sie wie jede Wiedervorlage.
 */
final class Uebersicht {
    /** @var array<string, list<array>> Anliegen des Patienten (nur dieser Aufruf) */
    private static array $da = [];
    /** Nach einer Änderung im selben Aufruf (und zwischen zwei Prüfungen im Test) neu lesen. */
    public static function neuLesen(): void { self::$da = []; }
    private static function anliegen(\PraxisherzModul $k, array $patient): array {
        return self::$da[md5((string)json_encode($patient) . Anlage::$data)] ??= PatientIndex::vorgaenge($k, $patient);
    }

    /** Eintrag im Verzeichnis zu den Angaben der Karte (nur sicher), sonst null. */
    private static function eintrag(array $patient): ?array {
        $v = \PraxisherzPatienten::verzeichnis();
        try { return $v ? $v::sicher($patient) : null; } catch (\PDOException) { return null; }
    }

    /** Nummer aus dem Verzeichnis für die neue Aufgabe, zuerst ein Handy: Ohne sie gäbe es am Anliegen weder „Zurückrufen“ noch „SMS: Rezept ist fertig“, „Karte fehlt“ oder „Nicht erreicht“. */
    private static function rufnummer(array $e): string {
        $alle = array_values(array_filter(array_map('strval', [$e['handy'] ?? '', ...(array)($e['telefone'] ?? [])]), static fn(string $n): bool => preg_match('/^\+?[0-9 ()\/.-]{3,30}$/D', $n) === 1));
        foreach ($alle as $n) if (Vorgaenge::handynummer($n) !== '') return $n;
        return $alle[0] ?? '';
    }

    // ---- Zeilen -----------------------------------------------------------------------------------------------------
    /** Kurzes Wort für die Art; nie Inhalt. */
    public static function titel(array $v): string {
        if (($v['daten']['aufgabe'] ?? false) === true && ($v['typ'] ?? '') === 'sonstiges') return 'Aufgabe';
        return match ((string)($v['typ'] ?? '')) { 'rezeptbestellung' => 'Rezept', 'ueb_req' => 'Überweisung', 'termin' => 'Termin', 'email' => 'E-Mail', 'kim' => 'KIM-Nachricht', 'sms' => 'SMS', 'aufgelegt' => 'Anruf', 'mehrere_anliegen' => 'Mehrere Anliegen',
            'rueckruf_details', 'rueckruf_tel_grund' => 'Rückruf', default => ($v['daten']['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung' ? 'Rezept oder Überweisung' : 'Anliegen' };
    }

    private static function zeit(array $v): int { return strtotime((string)($v['zeit'] ?? '')) ?: (int)($v['geaendert'] ?? 0); }

    /** Wann ein Anliegen erledigt wurde. */
    public static function erledigtZeit(array $v): int { return (int)($v['stand']['erledigt']['zeit'] ?? 0) ?: (int)$v['geaendert']; }

    /** Was von einem erledigten Anliegen im kurzen Verlauf bleibt: Art und wer. @return array{art:string, titel:string, wer:string} */
    public static function kurz(array $v): array { return ['art' => 'anliegen', 'titel' => self::titel($v), 'wer' => mb_substr((string)($v['stand']['erledigt']['name'] ?? ''), 0, 100)]; }

    private static function offeneZeile(array $v): array {
        $s = (array)$v['stand'];
        $zeit = self::zeit($v);
        $woher = ['anruf' => 'Anrufbeantworter', 'email' => 'E-Mail', 'kim' => 'von einer Praxis', 'sms' => 'SMS', 'homepage' => 'Online-Anfrage', 'hand' => '', 'aufgelegt' => 'niemanden erreicht'][Vorgaenge::herkunft((string)$v['id'])] ?? '';
        $aufgabe = ($v['daten']['aufgabe'] ?? false) === true;
        $liste = Kontaktliste::wartet($s);
        $wv = !$liste && is_array($s['wv'] ?? null) ? $s['wv'] : null;
        [$stand, $stufe, $wer] = match (true) {
            $s['status'] === 'ruecksprache' => ['beim Arzt', 'info', 'bei ' . (string)($s['rs']['an_name'] ?? '')],
            is_array($s['antwort'] ?? null) && !($s['antwort']['gesehen'] ?? false) => ['Antwort da', 'warn', 'bei ' . $s['name']],
            $liste => ['auf der Liste', '', ''],
            $wv !== null && $wv['tag'] < Wiedervorlage::heute() => ['überfällig', 'warn', ''],
            $wv !== null => [($wv['tag'] === Wiedervorlage::heute() ? 'bis ' : 'am ') . preg_replace('/^(?:am )/', '', Wiedervorlage::tagText((string)$wv['tag'])), $wv['tag'] === Wiedervorlage::heute() ? 'warn' : '', ''],
            $s['status'] === 'bearbeitung' => ['in Arbeit', 'warn', 'bei ' . $s['name']],
            default => ['noch offen', '', ''],
        };
        if ($wv !== null && !$wer) {
            $stand = preg_replace('/^am (morgen|übermorgen)$/u', '$1', $stand);
            $wer = ($wv['fuer_name'] ?? '') !== '' ? 'für ' . $wv['fuer_name'] : ($s['name'] !== '' ? 'bei ' . $s['name'] : '');
        }
        if ($s['dringend'] ?? false) { $stufe = 'err'; if ($stand === 'noch offen') $stand = 'dringend'; }
        // Eine Aufgabe haben Kollegen hier selbst geschrieben: Sie steht mit ihrem Text da, sonst wüsste niemand, was zu tun ist. Alles andere nur mit der Art.
        $text = $aufgabe ? trim((string)preg_replace('/\s+/u', ' ', (string)($v['daten']['anliegen'] ?? ''))) : '';
        return \PraxisherzKarte::eintrag($zeit, $text !== '' ? (mb_strlen($text) > 80 ? mb_substr($text, 0, 78) . '…' : $text) : self::titel($v), ['text' => implode(' · ', array_filter([$aufgabe ? self::titel($v) . ', ' . \PraxisherzKarte::wann($zeit) : ($woher !== '' ? $woher . ', ' : '') . \PraxisherzKarte::wann($zeit), $wer])),
            'stand' => $stand, 'stufe' => $stufe, 'symbol' => $aufgabe ? 'checkliste' : 'telefon', 'link' => tf_basis() . '/?id=' . rawurlencode((string)$v['id']), 'bereich' => 'Anliegen']);
    }

    /**
     * Alles für die Übersicht. „offen“ und „verlauf“ aus PraxisherzKarte::eintrag, „aufgabe“ = Auswahl für das Formular (nur mit Recht), „anruf“ = gerade am
     * Telefon (fehlt ohne Recht, sonst null oder der Anruf).
     */
    public static function daten(\PraxisherzModul $k, array $patient, ?int $jetzt = null): array {
        $jetzt ??= time();
        $offen = $verlauf = $ohne = [];
        $anliegen = $k->recht('vorgaenge');
        $anrufe = $k->recht('anrufe') && $k->recht('patienten');
        if ($anliegen) {
            $sms = Vorgaenge::smsListe();
            foreach (self::anliegen($k, $patient) as $v) {
                $ohne[] = 'v:' . $v['id'];
                $link = tf_basis() . '/?id=' . rawurlencode((string)$v['id']);
                if ($v['ort'] === 'offen') $offen[] = self::offeneZeile($v);
                elseif ($v['typ'] !== 'aufgelegt') $verlauf[] = self::verlaufZeile(self::erledigtZeit($v), self::kurz($v), $link);
                foreach ((array)($sms[$v['id']] ?? []) as $x) if (is_array($x) && is_string($x['job'] ?? null)) { $ohne[] = 's:' . $x['job']; $verlauf[] = self::verlaufZeile((int)($x['zeit'] ?? 0), ['art' => 'sms'], $link); }
            }
        }
        if ($anrufe && ($nummern = self::nummern($patient))) {
            $da = array_flip($ohne);
            foreach (Anrufer::liste($k) as $a) {
                if (!isset($nummern[Anrufer::schluessel((string)$a['nummer'])])) continue;
                $ohne[] = 'a:' . $a['id'];
                if (isset($a['vorgang']) && isset($da['v:' . $a['vorgang']])) continue;      // steht schon als Anliegen da
                $verlauf[] = self::verlaufZeile((int)$a['zeit'], ['art' => 'anruf', 'stand' => (string)$a['art'], 'wer' => self::telefonName((string)$a['telefon'])], tf_basis() . '/anrufe');
            }
        }
        foreach (Kurzverlauf::liste($k, $patient, $ohne, \PraxisherzKarte::MAX_VERLAUF, $jetzt) as $z) {
            if (($z['daten']['art'] ?? '') === 'anruf' ? $anrufe : $anliegen) $verlauf[] = self::verlaufZeile($z['zeit'], $z['daten'], '');
        }
        usort($offen, static fn($a, $b) => $b['zeit'] <=> $a['zeit']);
        usort($verlauf, static fn($a, $b) => $b['zeit'] <=> $a['zeit']);
        return ['offen' => $offen, 'verlauf' => $verlauf] + ($anliegen ? ['aufgabe' => self::auswahl($k)] : []) + ($anrufe ? ['anruf' => self::anruf($k, $patient)] : []);
    }

    private static function verlaufZeile(int $zeit, array $d, string $link): array {
        $wer = (string)($d['wer'] ?? '');
        return match ($d['art'] ?? '') {
            'sms' => \PraxisherzKarte::eintrag($zeit, 'SMS geschickt', ['symbol' => 'sms', 'link' => $link, 'bereich' => 'Anliegen']),
            'anruf' => \PraxisherzKarte::eintrag($zeit, 'Anruf', ['text' => $wer !== '' ? 'Telefon ' . preg_replace('/^Telefon /', '', $wer) : '', 'stand' => ['angenommen' => 'angenommen', 'band' => 'auf Band'][$d['stand'] ?? ''] ?? 'nicht erreicht',
                'stufe' => ($d['stand'] ?? '') === 'angenommen' ? 'ok' : '', 'symbol' => 'anruf', 'link' => $link, 'bereich' => 'Anrufe']),
            default => \PraxisherzKarte::eintrag($zeit, (string)($d['titel'] ?? 'Anliegen'), ['text' => $wer !== '' ? 'von ' . $wer : '', 'stand' => 'erledigt', 'stufe' => 'ok', 'symbol' => 'telefon', 'link' => $link, 'bereich' => 'Anliegen']),
        };
    }

    // ---- Anrufe -----------------------------------------------------------------------------------------------------
    /** Nummern, die nur diesem Patienten gehören (Vergleichsschlüssel → Anzeige); eine Nummer der Familie zählt nicht. @return array<string, string> */
    private static function nummern(array $patient): array {
        $e = self::eintrag($patient);
        $out = [];
        if ($e) foreach ([...array_map('strval', (array)($e['telefone'] ?? [])), (string)($e['handy'] ?? '')] as $roh) {
            $s = Anrufer::schluessel($roh);
            if ($s !== '' && !isset($out[$s]) && Anrufer::nurVon($roh, (int)$e['rid'])) $out[$s] = trim($roh);
        }
        return $out;
    }

    public static function telefonName(string $nummer): string {
        if ($nummer === '') return '';
        foreach ((array)(Anlage::laden()['nebenstellen'] ?? []) as $n) if ((string)$n['nummer'] === $nummer) return (string)($n['name'] ?? '') !== '' ? (string)$n['name'] : $nummer;
        return $nummer;
    }

    /** Ist genau dieser Patient gerade am Telefon? @return array{text:string, wo:string}|null */
    public static function anruf(\PraxisherzModul $k, array $patient): ?array {
        if (!$k->recht('anrufe') || !$k->recht('patienten') || !Anlage::eingerichtet() || !($nummern = self::nummern($patient))) return null;
        $s = Anrufe::standGemerkt($k, Anlage::laden());
        foreach ((array)($s['telefone'] ?? []) as $t) {
            if (!in_array($t['art'], ['klingelt', 'belegt'], true) || ($a = $nummern[Anrufer::schluessel((string)$t['partner'])] ?? '') === '') continue;
            return ['text' => $t['art'] === 'belegt' ? 'Am Telefon' : (($t['waehlt'] ?? false) ? 'Wird gerade angerufen' : 'Ruft gerade an'), 'wo' => implode(' · ', array_filter([$a, 'Telefon ' . preg_replace('/^Telefon /', '', $t['name'] !== '' ? $t['name'] : $t['nummer'])]))];
        }
        foreach ((array)($s['warteschlange'] ?? []) as $w) if (($a = $nummern[Anrufer::schluessel((string)($w['wahl'] ?: $w['nummer']))] ?? '') !== '') return ['text' => 'Ruft gerade an', 'wo' => $a . ' · Warteschlange'];
        return null;
    }

    // ---- Aufgabe ----------------------------------------------------------------------------------------------------
    private const ZIELE_SOFORT = 6;

    /** Auswahl für das Formular der Übersicht: für wen (art ich|platz|arzt zum Antippen, person in der Liste) und Tage. */
    public static function auswahl(\PraxisherzModul $k): array {
        $ziele = [['id' => 'u:' . $k->benutzer(), 'name' => 'Ich', 'art' => 'ich']];
        $liste = [];
        foreach (Wiedervorlage::plaetze() as $i => $p) { $z = ['id' => 'p:' . $p['id'], 'name' => $p['name'], 'art' => $i < self::ZIELE_SOFORT ? 'platz' : 'person']; if ($i < self::ZIELE_SOFORT) $ziele[] = $z; else $liste[] = $z; }
        $aerzte = Vorgaenge::aerzte($k->personen(), $k->benutzer());
        foreach ($aerzte as $i => $a) {
            if (count($aerzte) === 1) $ziele[] = ['id' => 'arzt:' . $a['login'], 'name' => 'Arzt', 'titel' => $a['name'], 'art' => 'arzt'];
            elseif ($i < 3) $ziele[] = ['id' => 'arzt:' . $a['login'], 'name' => $a['name'], 'titel' => 'Arzt', 'art' => 'arzt'];
            else $liste[] = ['id' => 'arzt:' . $a['login'], 'name' => $a['name'] . ' (Arzt)', 'art' => 'person'];
        }
        $schon = array_column($aerzte, 'login');
        foreach ($k->personen() as $p) if ($p['login'] !== $k->benutzer() && !in_array($p['login'], $schon, true) && in_array('vorgaenge', $p['rechte'], true)) $liste[] = ['id' => 'u:' . $p['login'], 'name' => $p['name'], 'art' => 'person'];
        $h = Wiedervorlage::heute();
        $paket = Wiedervorlage::paket($k);
        $morgen = Wiedervorlage::naechster($paket, $h);
        $fr = date('Y-m-d', (int)strtotime('friday', (int)strtotime($h)));
        if ($fr <= $morgen || !Wiedervorlage::offen($fr, $paket)) $fr = Wiedervorlage::naechsteWoche($paket, $h);
        $tage = [['tag' => $h, 'text' => 'heute'], ['tag' => $morgen, 'text' => Wiedervorlage::tagText($morgen)]];
        if ($fr > $morgen) $tage[] = ['tag' => $fr, 'text' => Wiedervorlage::tagText($fr)];
        return ['ziele' => [...$ziele, ...array_slice($liste, 0, 60)], 'tage' => $tage, 'ab' => $h, 'bis' => date('Y-m-d', (int)strtotime($h . ' +' . Wiedervorlage::MAX_TAGE . ' days')), 'max' => 1000,
            'arten' => array_map(static fn(string $id, array $a): array => ['id' => $id, 'name' => $a[1]], array_keys(Vorgaenge::HAND), array_values(Vorgaenge::HAND))];
    }

    private static function gemerkt(): array {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/karte-aufgaben.json'), true);
        return is_array($d) ? array_filter($d, static fn($z): bool => is_array($z) && (int)($z['zeit'] ?? 0) > time() - 3600) : [];
    }
    private static function merken(array $alle): void { Anlage::atomar(Anlage::$data . '/karte-aufgaben.json', (string)json_encode($alle, JSON_UNESCAPED_UNICODE), 0600); }

    /** Bearbeitungsstand als Prüfwert: Hat seit dem Anlegen jemand etwas daran getan? */
    private static function spur(\PraxisherzModul $k, string $id): string { return hash('sha256', json_encode(Vorgaenge::stand($id)) . '|' . count(Vorgaenge::kommentare($k, $id))); }

    /** Aufgabe anlegen: text, art (Vorgaenge::HAND, leer = Sonstiges; danach ist sie unter „Anliegen“ einsortiert), fuer (u:<login> | p:<Arbeitsplatz> | arzt:<login>), wann (JJJJ-MM-TT), sendung (Kennung des Klicks – dieselbe legt nichts doppelt an). */
    public static function aufgabe(\PraxisherzModul $k, array $patient, array $ein): array {
        if (!$k->recht('vorgaenge')) throw new \InvalidArgumentException('Für Aufgaben fehlt das Recht „Anliegen“ im Telefon.');
        $w = static fn(string $f): string => is_string($ein[$f] ?? null) ? trim($ein[$f]) : '';
        $text = $w('text'); $fuer = $w('fuer'); $wann = $w('wann'); $sendung = $w('sendung');
        $art = $w('art') !== '' ? $w('art') : 'sonstiges';
        if (!isset(Vorgaenge::HAND[$art])) throw new \InvalidArgumentException('Bitte die Art antippen, z. B. Rezept oder Rückruf.');
        if (!preg_match('/^[a-f0-9]{32}$/D', $sendung)) throw new \InvalidArgumentException('Bitte die Seite neu laden.');
        if ($text === '' || mb_strlen($text) > 1000) throw new \InvalidArgumentException('Bitte kurz aufschreiben, was zu tun ist (höchstens 1000 Zeichen).');
        $arzt = preg_match('/^arzt:([a-z0-9][a-z0-9._-]{0,63})$/D', $fuer, $m) ? $m[1] : '';
        $e = self::eintrag($patient);
        if ($e === null) throw new \InvalidArgumentException('Dieser Patient steht nicht eindeutig im Verzeichnis.');
        // Erst alles prüfen, dann anlegen: Eine Aufgabe ohne Empfänger oder Tag bliebe sonst liegen
        Wiedervorlage::tagPruefen($wann, true);
        $name = $arzt === '' ? Wiedervorlage::zielName($k, $fuer) : (array_column(Vorgaenge::aerzte($k->personen(), $k->benutzer()), 'name', 'login')[$arzt] ?? '');
        if ($name === '') throw new \InvalidArgumentException('Bitte wählen, für wen die Aufgabe ist.');
        $g = Anlage::gesperrt('karteaufgaben', static function () use ($k, $e, $text, $fuer, $wann, $arzt, $name, $sendung, $art): array {
            $alle = self::gemerkt();
            $marke = hash('sha256', $k->benutzer() . '|' . $sendung);
            if (isset($alle[$marke])) return $alle[$marke];
            $id = Vorgaenge::anlegen($k, ['art' => $art, 'text' => $text, 'telefon' => self::rufnummer($e), 'nummer' => (string)$e['nummer'], 'patient' => $e, 'aufgabe' => true]);
            try {
                if ($arzt !== '') Vorgaenge::ruecksprache($k, $id, $arzt, $k->personen(), 'Bis ' . Wiedervorlage::datumKurz($wann) . ': ' . $text);
                else Wiedervorlage::setzen($k, $id, ['wann' => $wann, 'fuer' => $fuer], true);
            } catch (\Throwable $x) { Vorgaenge::verschieben($id, 'papierkorb'); throw $x; }
            $tag = Wiedervorlage::tagText($wann);
            $alle[$marke] = ['id' => $id, 'zeit' => time(), 'wer' => $k->benutzer(), 'spur' => self::spur($k, $id), 'meldung' => ($art === 'sonstiges' ? 'Aufgabe' : Vorgaenge::HAND[$art][1]) . ' für ' . ($fuer === 'u:' . $k->benutzer() ? 'Sie' : $name) . ' gespeichert (' . $tag . ').'];
            self::merken($alle);
            return $alle[$marke];
        });
        self::neuLesen();
        $rest = method_exists($k, 'rueckRest') ? $k->rueckRest((int)$g['zeit']) : 0;
        return ['meldung' => $g['meldung']] + ($rest > 0 ? ['rueckgaengig' => ['aktion' => 'aufgabe-zurueck', 'kennung' => $g['id'], 'sekunden' => $rest]] : []);
    }

    /** „Rückgängig“: nur die eigene, noch unberührte Aufgabe, solange der Knopf dasteht. Sie liegt danach im Papierkorb. */
    public static function aufgabeZurueck(\PraxisherzModul $k, array $ein): string {
        if (!$k->recht('vorgaenge')) throw new \InvalidArgumentException('Dafür fehlt das Recht „Anliegen“ im Telefon.');
        $id = is_string($ein['kennung'] ?? null) ? $ein['kennung'] : '';
        Anlage::gesperrt('karteaufgaben', static function () use ($k, $id): void {
            foreach (self::gemerkt() as $g) {
                if ($g['id'] !== $id || $g['wer'] !== $k->benutzer() || time() - (int)$g['zeit'] > $k->rueckWarten()) continue;
                Anlage::gesperrt('vorgaenge', static function () use ($k, $id, $g): void {
                    if (Vorgaenge::ort($id) === 'papierkorb') return;       // Doppelklick
                    if (Vorgaenge::ort($id) !== 'offen' || self::spur($k, $id) !== $g['spur']) throw new \InvalidArgumentException('An der Aufgabe hat schon jemand gearbeitet. Bitte unter „Anliegen“ ansehen.');
                    Vorgaenge::verschieben($id, 'papierkorb');
                });
                return;
            }
            throw new \InvalidArgumentException('Das geht nicht mehr. Die Aufgabe steht unter „Noch offen“ und lässt sich dort erledigen.');
        });
        self::neuLesen();
        return 'Zurückgenommen.';
    }

    /** Offene Anliegen für die Zeilen der Patientenkarte in den Modulen. @return list<array> */
    public static function offene(\PraxisherzModul $k, array $patient): array { return array_values(array_filter(self::anliegen($k, $patient), static fn($v) => $v['ort'] === 'offen')); }
}
