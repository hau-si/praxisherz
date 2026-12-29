<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Geprüften Entwurf in die Akte geben, nur über die gemeinsame Kette der Basis (PraxisherzRueckweg). Üblicher Weg ist GDT: eine Datei an den PC, von
 * dem der Auftrag kam, mit Quittung. FHIR mit Aufruf und Device Flow gehen vor, sobald sie freigeschaltet und eingeschaltet sind – das entscheidet
 * nur die Basis. Alles ist ein einziger Teil („Akteneintrag“): Entweder steht der ganze Eintrag in der Akte oder nichts.
 */
final class Akte {
    public const TEIL = 'Akteneintrag';
    /** So viele Zeilen übernimmt T2med aus der GDT-Datei (T2medZugang::ZEILEN der Basis, Test); der Rest fiele dort still weg. */
    public const GDT_ZEILEN = 99;
    public const ARTEN = ['getrennt' => 'Je Feld ein eigener Eintrag', 'eins' => 'Ein Eintrag mit allen Feldern'];

    /** @return array{art:string,kuerzel:array<string,string>} */
    public static function einstellung(): array {
        $d = json_decode(Speicher::wert('akte', ''), true);
        $k = [];
        foreach (Entwurf::FELDER as $f => $_) $k[$f] = self::kuerzelGueltig($d['kuerzel'][$f] ?? null) ? $d['kuerzel'][$f] : \PraxisherzRueckweg::KUERZEL;
        return ['art' => isset(self::ARTEN[$d['art'] ?? '']) ? $d['art'] : 'getrennt', 'kuerzel' => $k];
    }

    private static function kuerzelGueltig(mixed $k): bool { return is_string($k) && preg_match('/^[A-Za-z0-9ÄÖÜäöü]{1,12}$/Du', $k) === 1; }

    public static function einstellen(array $p): void {
        $k = [];
        foreach (Entwurf::FELDER as $f => $name) {
            $w = trim(is_string($p['kuerzel'][$f] ?? null) ? $p['kuerzel'][$f] : '');
            if (!self::kuerzelGueltig($w)) throw new \InvalidArgumentException('Kürzel für ' . $name . ': nur Buchstaben und Ziffern, höchstens 12.');
            $k[$f] = $w;
        }
        Speicher::setzen('akte', (string)json_encode(['art' => isset(self::ARTEN[$p['art'] ?? '']) ? $p['art'] : 'getrennt', 'kuerzel' => $k], JSON_UNESCAPED_UNICODE));
    }

    public static function marke(array $s): \PraxisherzMarke {
        $id = $s['id'];
        return new \PraxisherzMarke((string)$s['marke'], static function (string $neu, string $alt) use ($id): bool {
            $q = Speicher::pdo()->prepare("UPDATE sitzungen SET marke = ? WHERE id = ? AND marke = ? AND stand = 'offen'");
            $q->execute([$neu, $id, $alt]);
            return $q->rowCount() === 1;
        });
    }

    private static function auftrag(\PraxisherzModul $k, array $s, int $jetzt): array {
        $p = Start::patient($k, (string)$s['kontext'], $jetzt);
        return ['kontext' => $p ? (string)$s['kontext'] : '', 'token' => Start::token($k, (string)$s['kontext'], $jetzt), 'bis' => $p['bis'] ?? null, 'patient' => $s['patient'], 'daten' => Speicher::$data, 'jetzt' => $jetzt];
    }

    /** Warum sich gerade nicht übertragen lässt (fertiger Satz), '' = geht. */
    public static function hindernis(\PraxisherzModul $k, array $s, ?int $jetzt = null): string {
        if ((int)$s['probe'] === 1) return 'Probeaufnahme ohne Patient: nichts zu übertragen. Für einen Eintrag den Patienten aus T2med öffnen.';
        if (Sitzungen::hoertNoch($s)) return 'Erst die Aufnahme beenden und den Text abwarten.';
        if ($s['e_stand'] === 'wartet') return 'Die KI schreibt gerade den Entwurf.';
        if (Entwurf::istLeer($s['entwurf'])) return 'Der Entwurf ist noch leer.';
        foreach (Entwurf::FELDER as $f => $name) if (mb_strlen($s['entwurf'][$f]) > Entwurf::MAX) return $name . ' ist zu lang für die Akte (' . mb_strlen($s['entwurf'][$f]) . ' von höchstens ' . Entwurf::MAX . ' Zeichen). Bitte kürzen.';
        if (self::einstellung()['art'] === 'eins' && mb_strlen(Entwurf::block($s['entwurf'])) > Entwurf::MAX) return 'Der Eintrag ist zusammen zu lang für die Akte (höchstens ' . Entwurf::MAX . ' Zeichen). Bitte kürzen oder unter Einstellungen → In die Akte „Je Feld ein eigener Eintrag“ wählen.';
        $wege = \PraxisherzRueckweg::moeglich($k, self::auftrag($k, $s, $jetzt ?? time()));
        if (!$wege) return \PraxisherzRueckweg::KEIN_WEG;
        if ($wege === ['gdt'] && ($n = self::gdtZeilen(Entwurf::block($s['entwurf']))) > self::GDT_ZEILEN) return 'Der Eintrag hat zu viele Zeilen für GDT (' . $n . ' von höchstens ' . self::GDT_ZEILEN . '). Bitte kürzen oder Zeilen zusammenziehen.';
        return '';
    }

    /** Zeilen in der GDT-Datei: je Zeile höchstens 200 Zeichen (wie T2medZugang::zeilen der Basis). */
    public static function gdtZeilen(string $text): int {
        return $text === '' ? 0 : array_sum(array_map(static fn(string $z): int => max(1, (int)ceil(mb_strlen(rtrim($z)) / 200)), explode("\n", $text)));
    }

    /** Eine Transaktion für alles: alle Einträge oder keiner. */
    public static function bundle(string $kontext, array $e, int $zeit): array {
        $o = self::einstellung();
        if ($o['art'] === 'eins') return \PraxisherzRueckweg::freitext($kontext, (string)reset($o['kuerzel']), Entwurf::block($e), $zeit);
        $b = ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => []];
        foreach (Entwurf::FELDER as $f => $name) if ($e[$f] !== '') $b['entry'][] = \PraxisherzRueckweg::freitext($kontext, $o['kuerzel'][$f], $name . "\n" . $e[$f], $zeit)['entry'][0];
        return $b;
    }

    /**
     * Übertragen. $nr = Fassung des Entwurfs, die auf der Seite stand; $geprueft = Haken „mit dem Gespräch verglichen“. Liefert den Satz für die Anzeige.
     */
    public static function uebertragen(\PraxisherzModul $k, \Closure $fhir, string $id, int $nr, bool $geprueft, string $wer, ?int $jetzt = null): string {
        $jetzt ??= time();
        $s = Sitzungen::eins($k, $id) ?? throw new \InvalidArgumentException('Dieses Gespräch gibt es nicht mehr.');
        if ($s['stand'] !== 'offen') throw new \InvalidArgumentException('Dieser Eintrag ist schon übertragen.');
        if ((int)$s['e_nr'] !== $nr) throw new Konflikt('Nicht übertragen: Der Entwurf wurde inzwischen geändert. Hier steht der neue Stand, bitte ansehen.');
        if (!$geprueft) throw new \InvalidArgumentException('Bitte zuerst bestätigen, dass Sie den Entwurf mit dem Gespräch verglichen haben.');
        if (($g = self::hindernis($k, $s, $jetzt)) !== '') throw new \InvalidArgumentException($g);
        return self::senden($k, $fhir, $s, $wer, $jetzt);
    }

    /** „Steht der Eintrag in T2med?“ beantwortet: Ja = fertig, Nein = noch einmal schreiben. */
    public static function nachgesehen(\PraxisherzModul $k, \Closure $fhir, string $id, bool $steht, string $kennung, string $wer, ?int $jetzt = null): string {
        $jetzt ??= time();
        $s = Sitzungen::eins($k, $id);
        if (!$s || $s['stand'] !== 'offen') throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        $m = self::marke($s);
        $m->beantworten($steht, $kennung, $jetzt);
        $s['marke'] = $m->text();
        return self::senden($k, $fhir, $s, $wer, $jetzt);
    }

    private static function senden(\PraxisherzModul $k, \Closure $fhir, array $s, string $wer, int $jetzt): string {
        $marke = self::marke($s);
        $e = $s['entwurf'];
        $zeit = (int)$s['erstellt'];
        try {
            $r = \PraxisherzRueckweg::ablegen($k, ['platz' => static fn(): string => \PraxisherzGdt::platzHier($k), 'aktion' => 'doku', 'titel' => 'Gespräch vom ' . doku_uhr($zeit, 'd.m.Y'), 'fhir' => $fhir, 'marke' => $marke, 'quittung' => true,
                'teile' => [['name' => self::TEIL, 'gdt' => ['text' => Entwurf::block($e)],
                    'fhir' => static fn($f, string $kontext, string $token) => $f->transaktionSenden($token, self::bundle($kontext, $e, $zeit))]],
                'abgelaufen' => 'Die Verbindung zur Patientenakte ist abgelaufen. Bitte in T2med erneut „Gespräch dokumentieren“ aufrufen.'] + self::auftrag($k, $s, $jetzt));
        } catch (\Throwable $x) {
            if ($x->getMessage() !== \PraxisherzMarke::LAEUFT) {
                $offen = $marke->abgebrochen($jetzt);
                $text = $offen ? \PraxisherzMarke::HINWEIS : ($x instanceof \RuntimeException && !$x instanceof \PDOException || $x instanceof \InvalidArgumentException ? $x->getMessage() : 'Das Übertragen hat nicht geklappt. Bitte noch einmal versuchen.');
                if ($text !== $x->getMessage()) error_log('doku akte: ' . get_class($x));
                Speicher::pdo()->prepare('UPDATE sitzungen SET fehler = ? WHERE id = ?')->execute([mb_substr($text, 0, 500), $s['id']]);
                if ($x instanceof \PraxisherzPatientUnpassend) throw $x;
                throw new \RuntimeException($text, 0, $x);
            }
            throw $x;
        }
        $gdt = $r['kennung'] !== '' ? $r['kennung'] : '';
        Speicher::pdo()->prepare("UPDATE sitzungen SET stand = 'uebertragen', uebertragen = ?, uebertragen_von = ?, akte_weg = ?, gdt = ?, gdt_stand = '', gdt_text = '', fehler = '', marke = '', e_stand = '' WHERE id = ? AND stand = 'offen'")
            ->execute([$jetzt, mb_substr($wer, 0, 80), mb_substr((string)$r['text'], 0, 600), $gdt, $s['id']]);
        return $gdt !== '' ? 'An den PC für T2med übergeben. Unten steht, sobald die Datei geschrieben ist.' : trim('In die Akte übertragen. ' . $r['text']);
    }

    /** Quittungen des PCs einsammeln (ok oder nicht geschrieben). $nur = ein Gespräch. */
    public static function quittungen(\PraxisherzModul $k, ?string $nur = null): void {
        $q = Speicher::pdo()->prepare("SELECT id, gdt FROM sitzungen WHERE gdt != '' AND gdt_stand = ''" . ($nur !== null ? ' AND id = ?' : ''));
        $q->execute($nur !== null ? [$nur] : []);
        foreach ($q->fetchAll() as $z) {
            $x = \PraxisherzGdt::quittung($k, (string)$z['gdt']);
            if (!in_array($x['stand'], ['ok', 'fehler'], true)) continue;
            Speicher::pdo()->prepare('UPDATE sitzungen SET gdt_stand = ?, gdt_text = ? WHERE id = ?')->execute([$x['stand'], $x['text'], $z['id']]);
            \PraxisherzGdt::quittungWeg($k, (string)$z['gdt']);
        }
    }

    /** Satz zum Stand der GDT-Datei; [Text, Art ok|warn|err]. */
    public static function gdtStand(\PraxisherzModul $k, array $s): array {
        if ($s['gdt'] === '') return ['', ''];
        $x = $s['gdt_stand'] !== '' ? ['stand' => $s['gdt_stand'], 'text' => $s['gdt_text']] : \PraxisherzGdt::quittung($k, $s['gdt']);
        return match ($x['stand']) {
            'ok' => ['Am PC für T2med geschrieben. T2med übernimmt den Eintrag, wenn das Gerät in der Akte bestätigt wird.', 'ok'],
            'fehler' => ['Am PC nicht geschrieben' . ($x['text'] !== '' ? ': ' . rtrim($x['text'], '.') : '') . '. Bitte noch einmal übertragen.', 'err'],
            'liegt' => ['Wartet auf den PC: Der Praxisherz-Agent dort hat die Datei noch nicht abgeholt.', 'warn'],
            'unterwegs' => ['Vom PC abgeholt, die Bestätigung kommt gleich.', 'warn'],
            'wartet' => ['T2med hat am PC das vorige Ergebnis noch nicht übernommen. Danach geht es von selbst weiter.', 'warn'],
            default => ['Vom PC kam keine Bestätigung. Bitte in der Akte nachsehen.', 'warn'],
        };
    }

    /** Hat der PC die Datei sicher nicht geschrieben, geht der Eintrag wieder auf „offen“ und lässt sich noch einmal übertragen. */
    public static function wiederOeffnen(\PraxisherzModul $k, string $id): void {
        self::quittungen($k, $id);
        $q = Speicher::pdo()->prepare("UPDATE sitzungen SET stand = 'offen', gdt = '', gdt_stand = '', gdt_text = '', uebertragen = 0, uebertragen_von = '', akte_weg = '', geaendert = ? WHERE id = ? AND stand = 'uebertragen' AND gdt_stand = 'fehler'");
        $q->execute([time(), $id]);
        if ($q->rowCount() !== 1) throw new \InvalidArgumentException('Dieser Eintrag lässt sich nicht noch einmal übertragen, sonst stünde er doppelt in der Akte.');
    }
}
