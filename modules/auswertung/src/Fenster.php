<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Fenster „Offene Ziffern“ am PC: POST /agent/auswertung/fenster (docs/MODUL-SCHNITTSTELLE.md). Der Agent schickt den Aufruf aus T2med (GDT-Datei oder FHIR-Kontext), hier entsteht der Inhalt.
 *
 * Wer fragt, sagt nie der Agent: Welcher PC es ist und ob dort jemand mit dem Recht „Hinweise je Patient“ angemeldet ist, steht in der Kopfzeile der Basis. Ohne diese Person wird der Aufruf nicht einmal gelesen.
 * Zugeordnet wird nur über die Patientennummer; passt das Geburtsdatum nicht dazu, gibt es nichts zu sehen. Am Bildschirm sitzt oft der Patient mit davor: Die Sätze hier nennen deshalb nie eine Diagnose, und der
 * Grund aus dem Regelpaket geht nicht mit. Alles bleibt eine Frage. Nichts davon wird gespeichert oder protokolliert.
 */
final class Fenster {
    public const AKTION = 'auswertung-offen';
    public const MAX = 65536;
    /** Höchstens so viele Aufrufe je PC in GRENZE Sekunden: Niemand soll Nummern durchprobieren. */
    public const AUFRUFE = 40;
    private const GRENZE = 600;
    private const JE_TEIL = 4;
    private const HEUTE_FEHLT = 'Heutiges ist noch nicht dabei.';
    /** Art der Frage → Abschnitt, Farbe, Marke, Ersatzsatz */
    private const ART = [
        'moeglich' => ['Heute ansprechen', 'potenzial', 'Potenzial', 'Heute ansprechen?'],
        'vergessen' => ['Zur Abrechnung', 'nachtrag', 'Nachtrag', 'Gemacht und nicht eingetragen?'],
        'gestrichen' => ['Zur Abrechnung', 'gestrichen', 'Prüfen', 'Wird womöglich gestrichen. Stimmt das so?'],
        'diagnose' => ['Zur Abrechnung', 'pruefen', 'Prüfen', 'Ist die Begründung in der Akte belegt?'],
        'privat' => ['Zur Abrechnung', 'pruefen', 'Prüfen', 'Privatrechnung vollständig?'],
    ];
    /** @return array{fenster:?array<string,mixed>}|array{noch:bool} */
    public static function antwort(\PraxisherzModul $k, string $platz, array $server, array $in): array {
        $b = self::basis($server);
        if (!preg_match('/^[0-9a-f]{16}$/D', $platz)) throw new \InvalidArgumentException('Unbekannter Rechner.');
        $art = $in['art'] ?? null;
        if ($art === 'noch') return ['noch' => $b['person'] !== '' && $b['darf'] && $b['hinweise'] !== '' && is_string($in['person'] ?? null) && hash_equals($b['person'], $in['person'])];
        if (!in_array($art, ['gdt', 'fhir', 'angebot'], true)) throw new \InvalidArgumentException('Unbekannte Anfrage.');
        $still = $art === 'angebot';
        // Nur das Angebot, das die Basis für genau diesen PC hat; die Nummer nennt sie, nicht der Agent
        if ($still && ($b['angebot'] === null || !is_string($in['kennung'] ?? null) || !hash_equals($b['angebot']['kennung'], $in['kennung']))) return ['fenster' => null];
        if (!$still && ($in['aktion'] ?? null) !== self::AKTION) throw new \InvalidArgumentException('Unbekannte Aktion.');
        $ohne = static fn(string $titel, string $hinweis, bool $link = false): array => ['fenster' => $still ? null : ['patient' => false, 'titel' => $titel, 'unter' => '', 'hinweis' => $hinweis, 'stand' => '', 'abschnitte' => [],
            'oeffnen' => $link ? aw_basis() . '/patienten' : '', 'aufgabe' => '', 'person' => '']];
        if ($b['hinweise'] === '') { HinweisEmpfang::weg(); return $ohne('Offene Ziffern ist ausgeschaltet', 'Ein Admin schaltet es ein: Einrichtung → T2med → Zahlen aus T2med.'); }
        if ($b['person'] === '') return $ohne('Bitte in Praxisherz anmelden', 'Danach in T2med noch einmal auf „Offene Ziffern“ klicken.', true);
        if (!$b['darf']) return $ohne('Kein Zugriff', 'An diesem PC ist jemand ohne das Recht „Hinweise je Patient“ angemeldet.');
        if (!$still && !self::zaehlen($platz)) return $ohne('Zu viele Aufrufe', 'Bitte in ein paar Minuten noch einmal versuchen.');
        try { $p = $still ? ['nummer' => $b['angebot']['nummer'], 'geburtsdatum' => '', 'vorname' => '', 'nachname' => ''] : self::patient($k, $in); }
        catch (\InvalidArgumentException | \RuntimeException $e) { return $ohne('Das hat nicht geklappt', mb_substr($e->getMessage(), 0, 200)); }
        $l = Patienten::gilt($b['hinweise']) ? Patienten::stand() : null;
        if ($l === null) return $ohne('Noch keine Hinweise', 'Sie kommen mit der nächsten Datensicherung von T2med.');
        $da = Personen::namen([$p['nummer']])[$p['nummer']] ?? null;
        if ($da !== null && $da['geburt'] !== '' && $p['geburtsdatum'] !== '' && $da['geburt'] !== $p['geburtsdatum'])
            return $ohne('Patient nicht eindeutig', 'Nummer und Geburtsdatum aus T2med passen nicht zum Verzeichnis. Deshalb zeigt Praxisherz hier nichts.');
        $n = Patienten::zurNummer($k, $p['nummer']);
        [$q, $fragen] = $n === null ? ['', []] : PatientenAnsicht::offene($k, $n);
        $name = array_filter([$da['nachname'] ?? $p['nachname'], $da['vorname'] ?? $p['vorname']]); $geburt = ($da['geburt'] ?? '') !== '' ? $da['geburt'] : $p['geburtsdatum'];
        $ziel = $n === null ? '' : aw_basis() . '/patienten?q=' . $q . '&p=' . $n;
        [$teile, $mehr] = self::abschnitte($fragen);
        if ($still && !$teile) return ['fenster' => null];
        $hinweis = $n === null ? 'In der Sicherung steht zu diesem Patienten noch nichts.' : (!$fragen ? 'Nichts offen.' : ($mehr > 0 ? ($mehr === 1 ? 'Eine weitere Frage' : $mehr . ' weitere Fragen') . ' in Praxisherz.' : ''));
        return ['fenster' => ['patient' => true, 'titel' => $name ? implode(', ', $name) : 'Patient aus T2med', 'unter' => $geburt !== '' ? 'geb. ' . Quartal::tag($geburt) : '', 'hinweis' => $hinweis, 'stand' => self::stand($l),
            'abschnitte' => $teile, 'oeffnen' => $ziel === '' ? '' : $ziel . '#aw-patient', 'aufgabe' => $fragen && $b['aufgaben'] ? $ziel . '&aufgabe=1#aw-patient' : '', 'person' => $b['person']]];
    }

    /** Aufruf über den gemeinsamen Starter-Schlüssel (Agent zu alt für das Fenster): nie Daten, nur ein Satz. */
    public static function starter(): array { return ['error' => 'Für „Offene Ziffern“ braucht dieser PC den neuen Praxisherz-Agent. Er aktualisiert sich meist von selbst.']; }

    /** @return array{person:string, darf:bool, aufgaben:bool, hinweise:string, angebot:?array{kennung:string, nummer:string}} was nicht passt, gilt als „nein“ */
    private static function basis(array $server): array {
        $d = json_decode(rawurldecode((string)($server['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true); $d = is_array($d) && is_array($d['fenster'] ?? null) ? $d['fenster'] : [];
        $a = is_array($d['angebot'] ?? null) ? $d['angebot'] : []; $person = is_string($d['person'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $d['person']) ? $d['person'] : '';
        return ['person' => $person, 'darf' => $person !== '' && ($d['darf'] ?? false) === true, 'aufgaben' => ($d['aufgaben'] ?? false) === true, 'hinweise' => is_string($d['hinweise'] ?? null) ? $d['hinweise'] : '',
            'angebot' => is_string($a['kennung'] ?? null) && $a['kennung'] !== '' && is_string($a['nummer'] ?? null) && preg_match('/^[1-9]\d{0,11}$/D', $a['nummer']) ? ['kennung' => $a['kennung'], 'nummer' => $a['nummer']] : null];
    }

    /** Patient aus dem Aufruf: nur Nummer, Geburtsdatum und Name. @return array{nummer:string, geburtsdatum:string, vorname:string, nachname:string} */
    private static function patient(\PraxisherzModul $k, array $in): array {
        if (\PraxisherzGdt::istAufruf($k, $in['art'] === 'gdt' ? $in : array_diff_key($in, ['gdt' => 1]))) {
            $roh = is_string($in['gdt'] ?? null) ? base64_decode($in['gdt'], true) : false;
            if ($roh === false) throw new \InvalidArgumentException('Die Datei von T2med fehlt.');
            $p = \PraxisherzGdt::lesen($roh);
        } else {
            [$kontext, $url, $token] = array_map(static fn(string $f): string => is_string($in[$f] ?? null) ? $in[$f] : '', ['context_id', 'fhir_base_url', 'oauth_token']);
            $f = aw_fhir($k);
            if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext) || $token === '' || strlen($token) > 16000 || !$f->erlaubt($url)) throw new \InvalidArgumentException('Der Aufruf aus T2med ist nicht vollständig.');
            $p = $f->patient($kontext, $token);
        }
        $nummer = ltrim((string)($p['nummer'] ?? ''), '0');
        if (!preg_match('/^[1-9]\d{0,11}$/D', $nummer)) throw new \InvalidArgumentException('T2med hat keine Patientennummer geschickt.');
        return ['nummer' => $nummer] + array_map('strval', array_intersect_key($p, ['geburtsdatum' => 1, 'vorname' => 1, 'nachname' => 1])) + ['geburtsdatum' => '', 'vorname' => '', 'nachname' => ''];
    }

    /** @param list<array<string,mixed>> $fragen das Wichtigste zuerst @return array{0:list<array<string,mixed>>, 1:int} Abschnitte und Zahl der Fragen, die nicht mehr hineinpassen */
    private static function abschnitte(array $fragen): array {
        $regeln = array_column(Patienten::paket()['regeln'] ?? [], null, 'kennung'); $teile = ['Warnung' => [], 'Heute ansprechen' => [], 'Zur Abrechnung' => []]; $mehr = 0;
        foreach ($fragen as $h) {
            $r = $regeln[$h['kennung']] ?? []; if (isset($r['nur_arzt'])) { $mehr++; continue; }      // Das entscheidet nur der Arzt. Wer am PC sitzt, ist hier nicht bekannt.
            [$teil, $art, $marke, $sonst] = self::ART[$h['art']];
            if (PatientenAnsicht::warnt($h)) [$teil, $marke] = ['Warnung', 'Warnung'];
            if (count($teile[$teil]) >= self::JE_TEIL) { $mehr++; continue; }
            $teile[$teil][] = ['art' => $art, 'marke' => $marke, 'ziffer' => count($h['ziffern']) === 1 ? (string)$h['ziffern'][0] : '', 'text' => $r['kurz'] ?? $sonst];
        }
        $aus = [];
        foreach (array_filter($teile) as $t => $z) $aus[] = ['titel' => $t, 'zeilen' => $z];
        return [$aus, $mehr];
    }

    private static function stand(array $l): string {
        $z = (new \DateTimeImmutable('@' . Sicherung::zeitpunkt((string)$l['stand'])))->setTimezone(new \DateTimeZone('Europe/Berlin')); $heute = Quartal::heute(); $tag = $z->format('Y-m-d');
        return 'Stand der T2med-Sicherung: ' . ($tag === $heute ? 'heute' : ($tag === (new \DateTimeImmutable($heute))->modify('-1 day')->format('Y-m-d') ? 'gestern' : Quartal::tag($tag))) . ', ' . $z->format('H:i') . ' Uhr. ' . self::HEUTE_FEHLT;
    }

    /** Aufrufe dieses PCs zählen, nur im Arbeitsspeicher. false = zu viele */
    private static function zaehlen(string $platz): bool {
        $f = @fopen(\PraxisherzModul::fluechtig(Speicher::$data) . '/fenster-' . $platz, 'c+');
        if (!$f) return true;
        flock($f, LOCK_EX); $jetzt = time();
        $l = array_filter(array_map('intval', explode(' ', (string)stream_get_contents($f))), static fn(int $t): bool => $t > $jetzt - self::GRENZE && $t <= $jetzt);
        $gut = count($l) < self::AUFRUFE;
        if ($gut) { $l[] = $jetzt; ftruncate($f, 0); rewind($f); fwrite($f, implode(' ', $l)); }
        fclose($f);
        return $gut;
    }
}
