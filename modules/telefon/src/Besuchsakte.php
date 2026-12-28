<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Dokumentation eines Hausbesuchs in die T2med-Akte schreiben. Die Basis führt sie (Praxis → Hausbesuche, Besuchsdoku), hat aber selbst keinen Weg zu T2med; ihre Seite schickt sie
 * mit einem Klick hierher. Wege wie jeder Akteneintrag des Telefons: Aufruf aus der Akte, ohne Aufruf nur mit Freigabe, sonst GDT (\PraxisherzRueckweg).
 *
 * Je Dokumentation (Kennung der Basis) liegt hier nur, was daraus wurde – nie Text oder Patient: So geht dieselbe Dokumentation nie zweimal hinaus, auch nicht nach einem Abbruch
 * oder einem zweiten Klick. Den Patienten liest das Modul selbst aus dem Verzeichnis.
 */
final class Besuchsakte {
    private const TEIL = 'Hausbesuch';
    /** So lange bleibt der Merker (Tage): länger, als die Basis die Dokumentation behält. */
    private const BEHALTEN = 400;
    /** Procedere hat in T2med ein kurzes Textfeld: längere Therapie geht in mehreren Einträgen hinaus, nichts wird abgeschnitten. */
    private const PROCEDERE_MAX = 300;
    private const TEXT_MAX = 4000;
    /** Karteikartentyp „Notiz“ in T2med. */
    private const KUERZEL = 'n';

    private static function datei(string $kennung): string {
        if (!preg_match('/^[0-9a-f]{16}$/D', $kennung)) throw new \InvalidArgumentException('Ungültige Anfrage.');
        $o = Anlage::$data . '/besuchsakte';
        if (!is_dir($o)) mkdir($o, 0700, true);
        return "$o/$kennung.json";
    }

    private const FRUEHER = 'In der Akte steht eine frühere Fassung dieses Texts. Bitte dort vergleichen und Fehlendes als Nachtrag schreiben.';

    /** n = Stand der Dokumentation, der zuletzt hinausging. @return array{marke:string, gdt:string, fertig:int, text:string, n:int} */
    private static function lesen(string $kennung): array {
        $d = json_decode((string)@file_get_contents(self::datei($kennung)), true);
        return (is_array($d) ? array_intersect_key($d, ['marke' => 1, 'gdt' => 1, 'fertig' => 1, 'text' => 1, 'n' => 1]) : []) + ['marke' => '', 'gdt' => '', 'fertig' => 0, 'text' => '', 'n' => 0];
    }

    private static function setzen(string $kennung, array $neu, ?string $nurWennMarke = null): bool {
        return Anlage::gesperrt('besuchsakte', static function () use ($kennung, $neu, $nurWennMarke): bool {
            $war = self::lesen($kennung);
            if ($nurWennMarke !== null && $war['marke'] !== $nurWennMarke) return false;
            if ($neu + $war == $war) return true;
            $datei = self::datei($kennung); $inhalt = (string)json_encode($neu + $war, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            // Erst auf der Platte, dann an T2med: Nach einem Stromausfall fehlte sonst der Merker, und der Eintrag ginge ein zweites Mal hinaus
            $h = @fopen($datei . '.neu', 'wb');
            if (!$h || fwrite($h, $inhalt) !== strlen($inhalt) || !fflush($h) || !rename($datei . '.neu', $datei) || !fsync($h) || !fclose($h)) throw new \RuntimeException('Der Stand ließ sich nicht festhalten. Es wurde nichts geschrieben.');
            return true;
        });
    }

    private static function marke(string $kennung): \PraxisherzMarke {
        return new \PraxisherzMarke(self::lesen($kennung)['marke'], static fn(string $neu, string $alt): bool => self::setzen($kennung, ['marke' => $neu], $alt));
    }

    /** Anfrage der Seite: befehl schreiben | stand | ja | nein. Liefert stand (fertig | unterwegs | schreibt | unklar | offen) und text. */
    public static function antworten(\PraxisherzModul $k, \Closure $t2med, array $in, ?int $jetzt = null): array {
        $jetzt ??= time();
        $kennung = is_string($in['kennung'] ?? null) ? $in['kennung'] : '';
        self::datei($kennung);
        switch ($in['befehl'] ?? '') {
            case 'stand': return self::stand($k, $kennung, $jetzt);
            case 'ja': case 'nein':
                $s = self::stand($k, $kennung, $jetzt);
                if ($s['stand'] !== 'unklar') return $s;
                $m = self::marke($kennung);
                $m->beantworten($in['befehl'] === 'ja', $m->kennung(), $jetzt);
                return self::stand($k, $kennung, $jetzt);
            case 'schreiben': return self::schreiben($k, $t2med, $kennung, $in, $jetzt);
        }
        throw new \InvalidArgumentException('Ungültige Anfrage.');
    }

    /** Was wurde aus dieser Dokumentation? „offen“ = sicher nicht in der Akte. */
    public static function stand(\PraxisherzModul $k, string $kennung, int $jetzt): array {
        $z = self::lesen($kennung);
        if ($z['fertig'] > 0) return ['stand' => 'fertig', 'text' => $z['text']];
        $m = self::marke($kennung);
        if ($z['gdt'] !== '') {
            $q = \PraxisherzGdt::quittung($k, $z['gdt']);
            if (in_array($q['stand'], ['liegt', 'unterwegs', 'wartet'], true)) return ['stand' => 'unterwegs', 'text' => ['liegt' => 'Der PC holt die Datei gleich ab.', 'unterwegs' => 'Die Datei ist am PC angekommen.', 'wartet' => 'T2med hat am PC das vorige Ergebnis noch nicht übernommen.'][$q['stand']]];
            // „weg“: keine Spur mehr – dann muss jemand nachsehen
            $m->setzen([self::TEIL], ['ok' => 'ok', 'fehler' => ''][$q['stand']] ?? 'unklar', $jetzt);
            self::setzen($kennung, ['gdt' => '']);
            \PraxisherzGdt::quittungWeg($k, $z['gdt']);
            if ($q['stand'] === 'fehler') return ['stand' => 'offen', 'text' => 'Am PC ließ sich die Datei für T2med nicht schreiben' . ($q['text'] !== '' ? ': ' . $q['text'] : '.')];
        }
        if ($m->laeuft($jetzt)) return ['stand' => 'schreibt', 'text' => ''];
        if ($m->unklar()) return ['stand' => 'unklar', 'text' => \PraxisherzMarke::HINWEIS];
        if (!$m->steht(self::TEIL)) return ['stand' => 'offen', 'text' => ''];
        self::setzen($kennung, ['fertig' => $jetzt]);
        return ['stand' => 'fertig', 'text' => $z['text']];
    }

    private static function schreiben(\PraxisherzModul $k, \Closure $t2med, string $kennung, array $in, int $jetzt): array {
        $s = self::stand($k, $kennung, $jetzt);
        $n = is_int($in['n'] ?? null) ? $in['n'] : 0;
        if ($s['stand'] !== 'offen') {          // zweiter Klick oder zweiter PC: nie noch einmal
            if (self::lesen($kennung)['n'] === $n) return $s;
            self::setzen($kennung, ['text' => self::FRUEHER]);          // inzwischen in Praxisherz geändert: nie so tun, als stünde das Neue dort
            return self::stand($k, $kennung, $jetzt);
        }
        $texte = self::texte($in['texte'] ?? null);
        $kopf = self::text($in['kopf'] ?? '', 60);
        $zeit = is_int($in['zeit'] ?? null) && $in['zeit'] > 0 && $in['zeit'] <= $jetzt + 60 ? $in['zeit'] : $jetzt;
        $p = is_int($in['rid'] ?? null) ? Verzeichnis::eintrag($in['rid']) : null;
        if (!$p || $p['art'] !== 'patient' || ltrim(trim((string)$p['nummer']), '0') === '' || (string)$p['geburt'] === '') return ['stand' => 'offen', 'text' => 'Im Verzeichnis fehlen zu diesem Patienten Patientennummer oder Geburtsdatum.'];
        if ((string)($in['geb'] ?? '') !== (string)$p['geburt']) return ['stand' => 'offen', 'text' => 'Im Verzeichnis steht inzwischen eine andere Person. Bitte die Seite neu laden.'];

        $a = ['patient' => ['pid' => '', 'nummer' => (string)$p['nummer'], 'nachname' => (string)$p['nachname'], 'vorname' => (string)$p['vorname'], 'geburtsdatum' => (string)$p['geburt']]];
        $akte = Akte::aktuell($k, $jetzt);
        $richtig = $akte !== null && ltrim(trim((string)($akte['patient']['nummer'] ?? '')), '0') === ltrim(trim((string)$p['nummer']), '0');
        if ($richtig) {
            $a['kontext'] = (string)$akte['kontext']; $a['token'] = (string)$akte['token']; $a['bis'] = (int)$akte['bis'];
            $a['patient']['pid'] = (string)($akte['patient']['id'] ?? ''); $a['patient']['geschlecht'] = (string)($akte['patient']['geschlecht'] ?? '');
        } elseif (!Akte::gdt($k) && !Akte::ohneAkteAn($k)) {
            return ['stand' => 'offen', 'text' => ($akte !== null ? 'In T2med ist ein anderer Patient geöffnet. ' : '') . 'Bitte die Akte dieses Patienten in T2med öffnen, dort „SMS an Patienten“ klicken und danach hier noch einmal „In die Akte schreiben“.'];
        }
        $gdt = self::gdtText($texte, $kopf);
        self::setzen($kennung, ['n' => $n, 'text' => '']);
        $marke = self::marke($kennung);
        try {
            $r = \PraxisherzRueckweg::ablegen($k, $a + ['marke' => $marke, 'fhir' => $t2med, 'daten' => Anlage::$data, 'aktion' => Sms::AKTION, 'titel' => 'Hausbesuch', 'jetzt' => $jetzt, 'quittung' => true,
                'platz' => static fn(): string => \PraxisherzGdt::platzHier($k),
                'teile' => [['name' => self::TEIL, 'gdt' => ['text' => $gdt], 'fhir' => static fn($f, string $kontext, string $token) => $f->transaktionSenden($token, self::ressource($kontext, $texte, $kopf, $zeit))]]]);
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            if ($e->getMessage() === \PraxisherzMarke::LAEUFT) return ['stand' => 'schreibt', 'text' => ''];
            if ($marke->abgebrochen($jetzt)) return ['stand' => 'unklar', 'text' => $e instanceof \PraxisherzUnklar ? $e->getMessage() : \PraxisherzMarke::HINWEIS];
            return ['stand' => 'offen', 'text' => $e->getMessage()];
        }
        self::setzen($kennung, ['gdt' => $r['kennung'], 'text' => mb_substr((string)$r['text'], 0, 400)]);
        self::aufraeumen($jetzt);
        return self::stand($k, $kennung, $jetzt);
    }

    private static function text(mixed $v, int $max): string {
        $t = trim((string)preg_replace(['/\R/u', '/[^\P{C}\n]+/u'], ["\n", ' '], is_scalar($v) ? (string)$v : ''));
        if (mb_strlen($t) > $max) throw new \InvalidArgumentException('Der Text ist zu lang.');
        return $t;
    }

    /** @return array<string,string> */
    private static function texte(mixed $v): array {
        $o = [];
        foreach (['anamnese', 'befund', 'therapie', 'notiz'] as $k) if (($t = self::text(is_array($v) ? $v[$k] ?? '' : '', self::TEXT_MAX + 200)) !== '') $o[$k] = $t;
        if (!$o) throw new \InvalidArgumentException('Es steht noch nichts da.');
        return $o;
    }

    /** Stücke von höchstens $max Zeichen, möglichst an einer Zeile, einem Satz oder einem Wort getrennt. @return list<string> */
    public static function stuecke(string $t, int $max): array {
        $o = [];
        while (mb_strlen($t) > $max) {
            $s = mb_substr($t, 0, $max);
            $p = 0;
            foreach (["\n", '. ', ' '] as $trenner) if (($x = mb_strrpos($s, $trenner)) !== false && $x > $max / 3) { $p = $x + mb_strlen($trenner); break; }
            $o[] = trim(mb_substr($t, 0, $p ?: $max));
            $t = ltrim(mb_substr($t, $p ?: $max));
        }
        if ($t !== '') $o[] = $t;
        return $o;
    }

    /** Alle Einträge als eine Transaktion (alles oder nichts): Anamnese und Befund mit Werten als Observation, Therapie als Procedere, Notiz als Freitext – nur dokumentierte Profile. */
    public static function ressource(string $kontext, array $texte, string $kopf, int $zeit): array {
        $wann = date(DATE_ATOM, $zeit); $sd = 'https://fhir.t2med.de/StructureDefinition/';
        $id = [['system' => \PraxisherzFhir::KONTEXT, 'value' => $kontext]];
        $e = [];
        foreach ($texte as $art => $t) {
            if (!$e && $kopf !== '') $t = $kopf . ($art === 'therapie' ? ': ' : "\n") . $t;          // der erste Eintrag sagt, woher alles kommt
            foreach (self::stuecke($t, $art === 'therapie' ? self::PROCEDERE_MAX : self::TEXT_MAX) as $stueck) {
                if ($art === 'therapie') $r = ['resourceType' => 'Procedure', 'meta' => ['profile' => [$sd . 'FhirApiProcedureProcedere|1.0.0']], 'identifier' => $id, 'code' => ['text' => $stueck],
                    'extension' => [['url' => $sd . 'FhirApiFeststellungszeitpunkt', 'valueDateTime' => $wann]]];
                else $r = ['resourceType' => 'Observation', 'meta' => ['profile' => [$sd . ['anamnese' => 'FhirApiObservationAnamnese', 'befund' => 'FhirApiObservationBefund', 'notiz' => 'FhirApiObservationFreitext'][$art] . '|1.0.0']], 'identifier' => $id]
                    + ($art === 'notiz' ? ['extension' => [['url' => $sd . 'FhirApiFreitextKuerzel', 'valueString' => self::KUERZEL]]] : []) + ['status' => 'final', 'effectiveDateTime' => $wann, 'valueString' => $stueck];
                $e[] = ['request' => ['method' => 'POST', 'url' => $r['resourceType']], 'resource' => $r];
            }
        }
        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => $e];
    }

    /** Für GDT: je Teil eine Zeile, weil T2med je nach Gerät nur wenige Zeilen übernimmt. */
    public static function gdtText(array $texte, string $kopf): string {
        $o = $kopf !== '' ? [$kopf] : [];
        foreach ($texte as $k => $t) $o[] = ['anamnese' => 'Anamnese', 'befund' => 'Befund', 'therapie' => 'Therapie', 'notiz' => 'Notiz'][$k] . ': ' . preg_replace('/\s*\n\s*/', ' / ', $t);
        return implode("\n", $o);
    }

    private static function aufraeumen(int $jetzt): void {
        foreach (glob(Anlage::$data . '/besuchsakte/*.json') ?: [] as $f) if ((int)@filemtime($f) < $jetzt - self::BEHALTEN * 86400) @unlink($f);
    }
}
