<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Briefvorlagen für T2med aus Bausteinen: anlegen, freigeben, als ODT ausgeben, prüfen; dazu die Testseite mit allen Platzhaltern. Nie Patientendaten: Die Vorlage enthält nur Platzhalter. */
final class Vorlagen {
    use Helfer;

    public const MAX = 60;
    public const MAX_BAUSTEINE = 40;
    /** Baustein → [Name, Art des Eingabefelds ('' = fest), Vorgabe, Inhalt der festen Bausteine als Zeilen oder Name der Tabellenfunktion]. */
    public const BAUSTEINE = [
        'briefkopf' => ['Briefkopf aus T2med', '', '', '${Behandlungsort.briefkopf(breite=16cm,hoehe=passend)}'],
        'absender' => ['Absender', '', '', '${Behandlungsort.name}, ${Behandlungsort.strasseHausnummer()}, ${Behandlungsort.plzOrt()}'],
        'arzt' => ['Anschrift Arzt', '', '', '${AdressierterArzt.praxisname}' . "\n" . '${AdressierterArzt.vollstaendigerName()}' . "\n" . '${AdressierterArzt.strasseHausnummer()}' . "\n" . '${AdressierterArzt.plzOrt()}'],
        'patient' => ['Anschrift Patient', '', '', '${Patient.anrede}' . "\n" . '${Patient.vollstaendigerName()}' . "\n" . '${Patient.strasseHausnummer()}' . "\n" . '${Patient.plzOrt()}'],
        'datum' => ['Ort und Datum', '', '', '${Behandlungsort.ort}, ${Sonstiges.aktuellesDatum(format=TT.MM.JJJJ)}'],
        'betreff' => ['Betreff', 'zeile', 'Patient: ${Patient.vollstaendigerName()}, geboren am ${Patient.geburtsdatum(format=TT.MM.JJJJ)}', ''],
        'anredearzt' => ['Anrede Arzt', '', '', '${AdressierterArzt.vollstaendigeBriefAnrede()}'],
        'anredepatient' => ['Anrede Patient', '', '', '${Patient.briefAnrede()}'],
        'ueberschrift' => ['Überschrift', 'zeile', '', ''],
        'text' => ['Text', 'mehrzeilig', '', ''],
        'diagnosen' => ['Dauerdiagnosen', '', '', 'Diagnosen.aktiveDauerhafte'],
        'medikation' => ['Medikationsplan', '', '', 'Karteikarte.medikationsplanEintraege'],
        'allergien' => ['Allergien', '', '', 'Allergien.alleAllergien'],
        'labor' => ['Ausgewählte Laborwerte', '', '', 'Laborblatt.ausgewaehlteEintraege'],
        'gruss' => ['Gruß', 'zeile', 'Mit freundlichen Grüßen', ''],
        'unterschrift' => ['Unterschrift', '', '', '${Arzt.vollstaendigerName()}' . "\n" . '${Arzt.berufsbezeichnung()}'],
    ];
    public const ANFANG = ['arzt' => ['Brief an einen Arzt', ['briefkopf', 'arzt', 'datum', 'betreff', 'anredearzt', 'text', 'diagnosen', 'gruss', 'unterschrift']], 'patient' => ['Brief an den Patienten', ['briefkopf', 'patient', 'datum', 'betreff', 'anredepatient', 'text', 'gruss', 'unterschrift']], 'leer' => ['Leere Vorlage', []]];

    /** @return list<array> mit bausteine als Liste [{art, text}] */
    public static function liste(): array {
        $o = self::tun('SELECT * FROM t2vorlagen ORDER BY titel COLLATE NOCASE, id')->fetchAll();
        foreach ($o as &$v) $v['bausteine'] = (array)json_decode($v['bausteine'], true);
        return $o;
    }
    public static function eine(int $id): ?array { return array_values(array_filter(self::liste(), static fn(array $v): bool => (int)$v['id'] === $id))[0] ?? null; }
    /** Kennzeichen des Inhalts: gegen Überschreiben und gegen Freigeben einer anderen Fassung. */
    public static function stand(array $v): string { return substr(hash('sha256', (string)json_encode([$v['titel'], $v['bausteine']])), 0, 32); }

    public static function anlegen(array $p, array $wer): int {
        $titel = Befragung::zeile($p['titel'] ?? '', 120, 'Name der Vorlage', true);
        $anfang = is_string($p['anfang'] ?? null) ? $p['anfang'] : '';
        $b = array_map(static fn(string $a): array => ['art' => $a, 'text' => self::BAUSTEINE[$a][2]], self::ANFANG[$anfang][1] ?? throw new \InvalidArgumentException('Bitte einen Anfang wählen.'));
        return self::transaktion(static function () use ($titel, $b, $wer): int {
            if ($da = self::gerade('t2vorlagen', ['titel' => $titel, 'geaendert_von' => $wer['name']], 'geaendert')) return $da;
            if (count(self::liste()) >= self::MAX) throw new \InvalidArgumentException('Höchstens ' . self::MAX . ' Vorlagen.');
            self::tun('INSERT INTO t2vorlagen (titel, bausteine, geaendert, geaendert_von) VALUES (?, ?, ?, ?)', [$titel, json_encode($b, JSON_UNESCAPED_UNICODE), time(), $wer['name']]);
            return self::neueId();
        });
    }

    /** Formular mit allen Bausteinen speichern; der gedrückte Knopf („tun“) verschiebt, entfernt oder ergänzt dabei einen. Jede Änderung hebt die Freigabe auf. */
    public static function speichern(int $id, array $p, array $wer): void {
        $titel = Befragung::zeile($p['titel'] ?? '', 120, 'Name der Vorlage', true);
        $b = [];
        foreach (is_array($p['b'] ?? null) ? array_values($p['b']) : [] as $z) {
            $art = is_array($z) && is_string($z['art'] ?? null) ? $z['art'] : '';
            if (!isset(self::BAUSTEINE[$art])) throw new \InvalidArgumentException('Unbekannter Baustein.');
            [$name, $feld] = self::BAUSTEINE[$art];
            $b[] = ['art' => $art, 'text' => $feld === '' ? '' : ($feld === 'zeile' ? Befragung::zeile($z['text'] ?? '', 500, $name) : self::mehrzeilig($z['text'] ?? '', 5000, $name))];
        }
        $tun = is_string($p['tun'] ?? null) ? $p['tun'] : 'speichern';
        if (preg_match('/^neu-([a-z]{1,20})$/D', $tun, $m) && isset(self::BAUSTEINE[$m[1]])) $b[] = ['art' => $m[1], 'text' => self::BAUSTEINE[$m[1]][2]];
        elseif (preg_match('/^(hoch|runter|weg)-(\d{1,2})$/D', $tun, $m) && isset($b[$i = (int)$m[2]])) {
            $j = $m[1] === 'hoch' ? $i - 1 : $i + 1;
            if ($m[1] === 'weg') array_splice($b, $i, 1); elseif (isset($b[$j])) [$b[$i], $b[$j]] = [$b[$j], $b[$i]];
        }
        if (count($b) > self::MAX_BAUSTEINE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_BAUSTEINE . ' Bausteine.');
        $tabellen = array_filter(array_column($b, 'art'), self::istTabelle(...));
        if (count($tabellen) !== count(array_unique($tabellen))) throw new \InvalidArgumentException('Jede Tabelle passt nur einmal in eine Vorlage.');
        self::transaktion(static function () use ($id, $titel, $b, $p, $wer): void {
            $v = self::eine($id) ?? throw new \InvalidArgumentException('Die Vorlage gibt es nicht mehr.');
            if (self::stand(['titel' => $titel, 'bausteine' => $b]) === self::stand($v)) return;
            if (!is_string($p['stand'] ?? null) || !hash_equals(self::stand($v), $p['stand'])) throw new \InvalidArgumentException('Nicht gespeichert: ' . $v['geaendert_von'] . ' hat die Vorlage inzwischen geändert.');
            self::tun("UPDATE t2vorlagen SET titel = ?, bausteine = ?, frei_am = 0, frei_name = '', geaendert = ?, geaendert_von = ? WHERE id = ?", [$titel, json_encode($b, JSON_UNESCAPED_UNICODE), time(), $wer['name'], $id]);
        });
    }

    public static function freigeben(int $id, mixed $stand, array $wer): void {
        self::transaktion(static function () use ($id, $stand, $wer): void {
            $v = self::eine($id) ?? throw new \InvalidArgumentException('Die Vorlage gibt es nicht mehr.');
            if (!is_string($stand) || !hash_equals(self::stand($v), $stand)) throw new \InvalidArgumentException('Nicht freigegeben: Die Vorlage wurde inzwischen geändert.');
            if ((int)$v['frei_am'] > 0) return;
            if (!$v['bausteine']) throw new \InvalidArgumentException('Die Vorlage ist noch leer.');
            if (array_filter(self::pruefung($v)['funde'], static fn(array $f): bool => $f['stufe'] === 'err')) throw new \InvalidArgumentException('Bitte zuerst die Fehler in den Platzhaltern beheben.');
            if (Dokumente::vierAugen() && $v['geaendert_von'] === $wer['name']) throw new \InvalidArgumentException('Vier-Augen-Prinzip: Freigeben muss jemand anderes.');
            self::tun('UPDATE t2vorlagen SET frei_am = ?, frei_name = ? WHERE id = ?', [time(), $wer['name'], $id]);
        });
    }

    public static function loeschen(int $id): void { self::tun('DELETE FROM t2vorlagen WHERE id = ?', [$id]); }

    // ---- Datei --------------------------------------------------------------------------------------------------------------

    private static function istTabelle(string $art): bool { return self::BAUSTEINE[$art][3] !== '' && !str_contains(self::BAUSTEINE[$art][3], '$'); }

    /** Angaben zu „Gruppe.funktion“ aus der Platzhalterliste. */
    private static function platzhalter(string $name): array { [$g, $n] = explode('.', $name); return array_values(array_filter(Platzhalter::alle($g), static fn(array $a): bool => $a['name'] === $n))[0]; }

    /** Inhalt eines festen Bausteins, wie er in der Vorlage steht (für die Anzeige). */
    public static function inhalt(string $art): string { return self::istTabelle($art) ? self::platzhalter(self::BAUSTEINE[$art][3])['code'] : self::BAUSTEINE[$art][3]; }

    public static function odt(array $v): string {
        $o = '';
        foreach ($v['bausteine'] as ['art' => $art, 'text' => $text]) {
            if (self::istTabelle($art)) { $a = self::platzhalter(self::BAUSTEINE[$art][3]); $o .= Odt::absatz(self::BAUSTEINE[$art][0], 'Abschnitt') . Odt::absatz($a['code'], 'Klein') . Odt::tabelle($a['tabelle'], $a['spalten'], $a['zeilen']); continue; }
            $t = self::BAUSTEINE[$art][1] !== '' ? $text : self::BAUSTEINE[$art][3];
            if ($t !== '') $o .= Odt::absatz($t, match ($art) { 'betreff' => 'Fett', 'ueberschrift' => 'Abschnitt', 'absender' => 'Klein', default => 'Standard' }) . (in_array($art, ['briefkopf', 'arzt', 'patient', 'datum', 'gruss'], true) ? Odt::absatz('') : '');
        }
        return Odt::bauen($v['titel'], $o);
    }

    /** Alle Platzhalter (oder eine Gruppe) in einer Datei: in T2med laden, bei einem Testpatienten öffnen und ansehen, was leer bleibt. */
    public static function testseite(string $gruppe = ''): string {
        $titel = 'Testseite für T2med' . ($gruppe !== '' ? ': ' . $gruppe : '');
        $o = Odt::absatz($titel, 'Titel') . Odt::absatz('Nur mit einem Testpatienten öffnen. Links steht der Name, darunter setzt T2med den Wert ein.');
        $g = '';
        foreach (Platzhalter::alle($gruppe) as $a) {
            if ($a['gruppe'] !== $g) $o .= Odt::absatz($g = $a['gruppe'], 'Abschnitt');
            $o .= Odt::absatz($a['gruppe'] . '.' . $a['name'] . ($a['tabelle'] !== '' ? ' in Tabelle ' . $a['tabelle'] : ''), 'Klein') . Odt::absatz($a['code']) . ($a['tabelle'] !== '' ? Odt::tabelle($a['tabelle'], $a['spalten'], $a['zeilen']) : '');
        }
        return Odt::bauen($titel, $o);
    }

    // ---- Prüfen -------------------------------------------------------------------------------------------------------------

    /** Eigene Vorlage prüfen: so, wie sie als Datei herauskommt. */
    public static function pruefung(array $v): array { return self::pruefen(self::odt($v)); }

    /** ODT-Datei oder Text prüfen; nichts wird gespeichert. @return array{zahl:int,funde:list<array>} */
    public static function pruefen(string $bytes): array {
        if (str_starts_with($bytes, 'PK')) {
            $d = Odt::lesen($bytes);
            $e = Platzhalter::pruefen($d['text'], $d['tabellen']);
            foreach (array_unique($d['doppelt']) as $t) $e['funde'][] = ['stufe' => 'err', 'wo' => $t, 'text' => 'Zwei Tabellen haben denselben Namen.', 'statt' => ''];
            foreach ($d['geteilt'] as $t) $e['funde'][] = ['stufe' => 'warn', 'wo' => mb_strimwidth($t, 0, 120, '…'), 'text' => 'Mitten im Platzhalter wechselt die Formatierung. Bitte markieren, löschen und in einem Zug neu einfügen.', 'statt' => $t];
            return $e;
        }
        if (strlen($bytes) > 500_000 || !mb_check_encoding($bytes, 'UTF-8') || str_contains($bytes, "\0")) throw new \InvalidArgumentException('Das ist keine ODT-Datei. DOC und DOCX bitte zuerst in LibreOffice als ODT speichern.');
        return Platzhalter::pruefen($bytes);
    }
}
