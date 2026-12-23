<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Live-Gespräch mit der KI am Telefon (Wunsch des Nutzers 12.12.2026; keine Entwürfe gezeigt): Nach der Begrüßung des einfachen Ablaufs
 * nimmt die KI das Anliegen im Gespräch auf und fragt nach; Name, Geburtsdatum und Rückrufnummer fragt danach der einfache Ablauf mit
 * festen Ansagen ab (diese Aufnahmen gehen nie an die KI). Ist kein Platz frei oder die KI nicht bereit, läuft der Ablauf wie bisher.
 * Ablauf im Telefon: lib/kzf_live.py; TEXTE, WANN und die Grenzen müssen dort gleich bleiben (Test). Einstellungen in <daten>/live.json.
 *
 * Gefragt wird nur über die KI-Anbieter der Basis (eilige Aufträge). So viele Gespräche gleichzeitig, wie der Anbieter in der Basis
 * gleichzeitige Anfragen bekommt. Externe Dienste (Anbieter außerhalb des Praxisnetzes, Sprachausgabe von Google) nur mit Zustimmung hier.
 */
final class Live {
    public const WANN = ['immer' => 'Immer', 'zu' => 'Nur außerhalb der Telefonzeit', 'offen' => 'Nur während der Telefonzeit'];
    /** Kleinste, größte Zahl von Wortwechseln, Vorgabe. */
    public const RUNDEN = [3, 12, 8];
    public const MAX_TEXT = 600;
    public const MAX_ANWEISUNG = 2000;
    public const TEXTE = [
        'begruessung' => ['Die KI meldet sich', 'Sie sprechen mit dem KI-Assistenten der Praxis, das Gespräch wird aufgezeichnet. Wenn Sie das nicht möchten, legen Sie bitte auf. '
            . 'Sagen Sie mir kurz, worum es geht, oder drücken Sie eine Taste für das Tastenmenü.'],
        'nochmal' => ['Nicht verstanden', 'Das habe ich leider nicht verstanden. Bitte sagen Sie es noch einmal.'],
        'menue' => ['Wechsel ins Tastenmenü', 'Ich leite Sie weiter in unser Tastenmenü.'],
        'aufnahme' => ['Die KI antwortet nicht mehr', 'Vielen Dank. Ich habe Ihr Anliegen aufgenommen und gebe es an das Praxisteam weiter.'],
        'person' => ['Vor den Fragen zur Person', 'Damit wir Ihr Anliegen zuordnen können, brauche ich noch Ihre Angaben.'],
        'notfall' => ['Notfall', 'Bei einem Notfall legen Sie bitte auf und wählen Sie sofort die 1 1 2.'],
    ];
    public const WARNUNG = 'Bei einem externen Dienst verlässt das Gespräch die Praxis: die Aufnahmen dessen, was Anrufende zu ihrem Anliegen sagen (ihre Stimme, oft Gesundheitsdaten, '
        . 'manchmal nennen sie dabei von sich aus ihren Namen), der Text daraus und – bei der Sprachausgabe von Google – die Antworten der KI. Name, Geburtsdatum und Rückrufnummer fragt '
        . 'die Anlage getrennt ab; diese Aufnahmen gehen nie an die KI. Die allgemeinen Voraussetzungen (Vertrag zur Auftragsverarbeitung, Rechtsgrundlage, Schweigepflicht) haben Sie beim '
        . 'Einrichten des Anbieters in der Basis bestätigt. Für Gespräche brauchen Sie zusätzlich einen Hinweis in den Datenschutzinformationen der Praxis und eine Prüfung, ob eine '
        . 'Datenschutz-Folgenabschätzung nötig ist. Ein KI-Server im eigenen Praxisnetz mit der Sprachausgabe Piper vermeidet jede Übermittlung.';

    private static function datei(): string { return Anlage::$data . '/live.json'; }

    public static function leer(): array {
        return ['an' => false, 'anbieter' => '', 'modell' => '', 'anbieter_ton' => '', 'modell_ton' => '', 'wann' => 'immer', 'runden' => self::RUNDEN[2], 'texte' => [], 'anweisung' => '',
            'zugestimmt' => null, 'ersatz_ja' => []];
    }

    public static function laden(): array {
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        $e = self::leer();
        if (!is_array($d)) return $e;
        $e['an'] = ($d['an'] ?? false) === true;
        foreach (['anbieter', 'anbieter_ton'] as $f) if (is_string($d[$f] ?? null) && preg_match('/^[a-f0-9]{8}$/D', $d[$f])) $e[$f] = $d[$f];
        foreach (['modell', 'modell_ton'] as $f) if (is_string($d[$f] ?? null) && preg_match('#^[A-Za-z0-9._:/@-]{1,80}$#D', $d[$f])) $e[$f] = $d[$f];
        if (isset(self::WANN[(string)($d['wann'] ?? '')])) $e['wann'] = (string)$d['wann'];
        $e['runden'] = max(self::RUNDEN[0], min(self::RUNDEN[1], (int)($d['runden'] ?? self::RUNDEN[2]) ?: self::RUNDEN[2]));
        foreach ((array)($d['texte'] ?? []) as $n => $v) if (is_string($n) && isset(self::TEXTE[$n]) && is_string($v) && $v !== '') $e['texte'][$n] = $v;
        if (is_string($d['anweisung'] ?? null)) $e['anweisung'] = mb_substr($d['anweisung'], 0, self::MAX_ANWEISUNG);
        if (is_array($d['zugestimmt'] ?? null) && is_array($d['zugestimmt']['ziele'] ?? null)) $e['zugestimmt'] = $d['zugestimmt'];
        if (is_array($d['ersatz_ja'] ?? null)) $e['ersatz_ja'] = $d['ersatz_ja'];
        return $e;
    }

    public static function text(array $e, string $name): string { return trim((string)($e['texte'][$name] ?? '')) ?: self::TEXTE[$name][1]; }

    /** Sprachausgabe der Anlage, wie sie wirklich spricht (piper, google, kokoro). */
    private static function stimme(): string {
        return Anlage::googleErsatz() ? 'google' : (string)(Anlage::laden()['kienzlefon']['tts'] ?? 'piper');
    }

    /** Was die Praxis verlässt: ['a:<id>' => Name des externen Anbieters, 't:google' => 'Sprachausgabe von Google']. */
    public static function externe(array $e, \PraxisherzModul $k): array {
        $out = [];
        foreach ([$e['anbieter'], $e['anbieter_ton']] as $id) {
            if ($id === '') continue;
            $a = $k->kiAnbieterMit($id);
            if ($a && $a['extern']) $out['a:' . $id] = $a['name'];
        }
        if (self::stimme() === 'google') $out['t:google'] = 'Sprachausgabe von Google';
        ksort($out);
        return $out;
    }

    /** Externe Anbieter, die bei Ausfall einspringen würden (Einstellung der Basis): [Kennung => Name]. Ohne Zustimmung springen sie nicht ein, das Gespräch geht trotzdem. */
    public static function ersatzExterne(array $e, \PraxisherzModul $k): array {
        $out = [];
        foreach ([$e['anbieter'], $e['anbieter_ton']] as $id) if (($x = ($k->kiAnbieterMit($id) ?? [])['ersatz'] ?? null) && $x['extern']) $out[$x['id']] = $x['name'];
        return $out;
    }

    /** Hinweise, wo die Zustimmung für einen externen Ersatz fehlt. @return list<string> */
    public static function ersatzFehlt(array $e, \PraxisherzModul $k): array {
        return array_values(array_unique(array_filter(array_map(fn($id) => $k->kiErsatzFehlt($id, isset($e['ersatz_ja'][($k->kiAnbieterMit($id) ?? [])['ersatz']['id'] ?? ''])), [$e['anbieter'], $e['anbieter_ton']]))));
    }

    /** So viele Gespräche gleichzeitig: die kleinere Zahl gleichzeitiger Anfragen der beiden Anbieter (in der Basis eingestellt). */
    public static function plaetze(array $e, \PraxisherzModul $k): int {
        $n = [];
        foreach ([$e['anbieter'], $e['anbieter_ton']] as $id) $n[] = (int)(($k->kiAnbieterMit($id) ?? [])['plaetze'] ?? 1);
        return max(1, min($n));
    }

    /** Warum das Gespräch gerade nicht geführt wird ('' = bereit, 'aus' = ausgeschaltet). Gleiche Regeln wie kzf_live.grund. */
    public static function grund(?\PraxisherzModul $k = null, ?array $cfg = null): string {
        $e = self::laden();
        if (!$e['an']) return 'aus';
        $k ??= tf_modul();
        $cfg ??= Anlage::laden();
        if (!($cfg['kienzlefon']['aktiv'] ?? false)) return 'Das Sprachmenü ist aus.';
        if (!Einfach::einstellungen($cfg)['an']) return 'Für das Gespräch mit der KI bitte den einfachen Ablauf wählen.';
        $a = $k->kiAnbieterMit($e['anbieter']);
        $b = $k->kiAnbieterMit($e['anbieter_ton']);
        if (!$a || !$b) return 'Ein gewählter KI-Anbieter ist nicht mehr eingerichtet.';
        if (!$a['bereit'] || !$b['bereit']) return 'Für einen gewählten KI-Anbieter sind die Datenschutz-Hinweise in der Basis noch nicht bestätigt.';
        if ($e['modell_ton'] === '' && $b['modell_ton'] === '') return 'Für „' . $b['name'] . '“ ist kein Modell für Aufnahmen eingetragen (in der Basis oder hier).';
        if (!Anlage::ttsBereit()) return 'Für das Gespräch ist noch keine Stimme eingerichtet.';
        $ok = is_array($e['zugestimmt']) ? array_filter((array)$e['zugestimmt']['ziele'], 'is_string') : [];
        if (array_diff(array_keys(self::externe($e, $k)), $ok)) return 'Für einen externen Dienst fehlt die Zustimmung: Bitte unten die Hinweise lesen und zustimmen.';
        foreach (self::TEXTE as $n => $_) if (!is_file(Anlage::$data . '/kienzlefon/live/' . $n . '.ulaw')) return 'Die Ansagen des Gesprächs werden noch erzeugt (einige Minuten).';
        return '';
    }

    /** Formular speichern. Liefert die Meldung. */
    public static function speichern(\PraxisherzModul $k, array $p): string {
        $alt = self::laden();
        $e = $alt;
        $e['an'] = !empty($p['an']);
        foreach (['anbieter' => 'Antworten der KI', 'anbieter_ton' => 'Verstehen (Sprache in Text)'] as $f => $was) {
            $id = (string)($p[$f] ?? '');
            if ($id !== '' && !$k->kiAnbieterMit($id)) throw new \InvalidArgumentException($was . ': Bitte einen der eingerichteten KI-Anbieter wählen.');
            $e[$f] = $id;
        }
        foreach (['modell' => 'Modell für die Antworten', 'modell_ton' => 'Modell für das Verstehen'] as $f => $was) {
            $v = trim((string)($p[$f] ?? ''));
            if ($v !== '' && !preg_match('#^[A-Za-z0-9._:/@-]{1,80}$#D', $v)) throw new \InvalidArgumentException($was . ': nur Buchstaben, Ziffern und . _ : / - @.');
            $e[$f] = $v;
        }
        if ($e['an']) {
            if ($e['anbieter'] === '' || $e['anbieter_ton'] === '') throw new \InvalidArgumentException('Für das Gespräch mit der KI bitte je einen KI-Anbieter für die Antworten und für das Verstehen wählen.');
            $b = $k->kiAnbieterMit($e['anbieter_ton']);
            if ($e['modell_ton'] === '' && ($b['modell_ton'] ?? '') === '') throw new \InvalidArgumentException('Modell für das Verstehen fehlt (bei „' . ($b['name'] ?? '') . '“ ist in der Basis kein Modell für Aufnahmen eingetragen).');
        }
        $e['wann'] = isset(self::WANN[(string)($p['wann'] ?? '')]) ? (string)$p['wann'] : 'immer';
        $r = (int)($p['runden'] ?? self::RUNDEN[2]);
        if ($r < self::RUNDEN[0] || $r > self::RUNDEN[1]) throw new \InvalidArgumentException('Wortwechsel: eine Zahl von ' . self::RUNDEN[0] . ' bis ' . self::RUNDEN[1] . '.');
        $e['runden'] = $r;
        if (is_array($p['text'] ?? null)) {
            foreach ($p['text'] as $name => $v) {
                if (!is_string($name) || !isset(self::TEXTE[$name])) continue;
                $v = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)$v) ?? '');
                if (mb_strlen($v) > self::MAX_TEXT) throw new \InvalidArgumentException(self::TEXTE[$name][0] . ': höchstens ' . self::MAX_TEXT . ' Zeichen.');
                if ($v === '' || $v === self::TEXTE[$name][1]) unset($e['texte'][$name]); else $e['texte'][$name] = $v;
            }
        }
        $a = trim(preg_replace('/[\x00-\x09\x0b-\x1f\x7f]+/u', ' ', str_replace("\r", '', (string)($p['anweisung'] ?? ''))) ?? '');
        if (mb_strlen($a) > self::MAX_ANWEISUNG) throw new \InvalidArgumentException('Hinweise für die KI: höchstens ' . self::MAX_ANWEISUNG . ' Zeichen.');
        $e['anweisung'] = $a;
        // Datenschutz: externe Dienste nur mit ausdrücklicher Zustimmung; kommt einer hinzu, erneut.
        $meldung = 'Gespeichert.';
        $externe = $e['an'] ? self::externe($e, $k) : [];
        $ziele = is_array($alt['zugestimmt']) ? array_values(array_filter((array)$alt['zugestimmt']['ziele'], 'is_string')) : [];
        $bisher = $ziele ? array_combine($ziele, array_pad(array_slice((array)($alt['zugestimmt']['namen'] ?? []), 0, count($ziele)), count($ziele), '')) : [];
        $ja = !empty($p['datenschutz']);
        if (array_diff_key($externe, $bisher) && !$ja) throw new \InvalidArgumentException('Externer Dienst (' . implode(', ', $externe) . '): Bitte zuerst die Hinweise lesen und zustimmen.');
        if ($ja && array_diff_key($externe, $bisher)) {
            $e['zugestimmt'] = ['ziele' => array_keys($externe), 'namen' => array_values($externe), 'von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => time()];
            $meldung = 'Gespeichert. Ihre Zustimmung ist mit Name und Zeit vermerkt.';
        } else {
            $bleibt = array_intersect_key($bisher, $externe);
            $e['zugestimmt'] = $bleibt ? ['ziele' => array_keys($bleibt), 'namen' => array_values($bleibt)] + $alt['zugestimmt'] : null;
        }
        [$e['ersatz_ja'], $m] = $k->kiErsatzZustimmung($e['an'] ? self::ersatzExterne($e, $k) : [], $alt['ersatz_ja'], $p['ersatz_ja'] ?? null);
        if ($m !== '') $meldung .= ' ' . $m;
        Anlage::atomar(self::datei(), json_encode($e, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", 0600);
        return $meldung;
    }
}
