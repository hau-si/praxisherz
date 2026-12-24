<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Anfragen von Kassen, Ämtern, Gerichten und Versicherungen mit Frist (Dokumentart „anfrage“).
 *
 * Praxisherz schlägt Art und Frist nur vor: aus dem erkannten Text („bis zum 12.01.2027“, „innerhalb von 14 Tagen“) oder von der KI. Es gilt erst, was
 * jemand bestätigt (Spalte frist). Bis dahin steht der Vorschlag am Dokument und in der Liste, damit er nicht übersehen wird. „Beantwortet“ beendet die
 * Frist, „Erledigt“ mit Rückfrage auch. Wiedervorlage und Aufgaben bleiben, was sie sind: Hier geht es nur um den Tag, an dem die Antwort dort sein muss.
 */
final class Frist {
    public const ART = 'anfrage';
    /** Schnellwahl ohne gefundene Frist, gerechnet ab heute. */
    public const WOCHEN = [1 => '1 Woche', 2 => '2 Wochen', 4 => '4 Wochen'];
    /** So viele Praxistage vorher wird die Frist gelb. */
    public const GELB = 3;
    private const STELLE_MAX = 220;
    /** Absender, die Anfragen stellen (Muster => wie Praxisherz ihn nennt). */
    private const STELLEN = [
        '/Medizinische[rn]?\s+Dienst|\bMDK?\b(?=[\s,:].{0,60}(?:Begutacht|Gutacht|Anforder|Unterlagen))/isu' => 'Medizinischer Dienst',
        '/Rentenversicherung/iu' => 'Rentenversicherung',
        '/Versorgungsamt|Amt\s+für\s+(?:Soziale\s+Angelegenheiten|Versorgung)|Schwerbehinder\p{L}*(?:recht|verfahren|antrag|angelegenheit)/iu' => 'Versorgungsamt',
        '/\p{L}*gericht(?![\p{L}])|Staatsanwaltschaft/iu' => 'Gericht',
        '/Berufsgenossenschaft|Unfallkasse/iu' => 'Berufsgenossenschaft',
        '/Agentur\s+für\s+Arbeit|Jobcenter|Jugendamt|Gesundheitsamt|Sozialamt|Landratsamt|Betreuungsstelle|Führerscheinstelle|Fahrerlaubnisbehörde/iu' => 'Amt',
        '/Pflegekasse|(?:Kranken|Gesundheits|Ersatz|Betriebs|Innungs)\p{L}*kasse|\b(?:AOK|BKK|IKK|KKH|DAK|LKK|TK|HEK|HKK|BARMER|Knappschaft)\b/iu' => 'Krankenkasse',
        '/\p{L}*versicherung(?:s(?:-?AG|gesellschaft|verein))?(?![\p{L}])/iu' => 'Versicherung',
    ];
    private const BITTE = '/Befundbericht|Anfrage|Auskunft|Stellungnahme|Rückantwort|Rückmeldung|Antwort|Unterlagen|Gutachten|Begutachtung|beantwort|ausgefüllt|ausfüllen|auszufüllen|zurück(?:send|schick|fax)|übersend|übermitteln|einreich|vorlegen|Bericht/iu';
    /** Im selben Satz muss auch gebeten werden … */
    private const BITTET = '/(?<![\p{L}])(?:bitte(?:n|t)?|gebeten|erbeten|erbitten|benötigen|erwarten|ersuchen|fordern|Anforderung|Anfrage)(?![\p{L}])/iu';
    /** … und so schreiben Praxen, Kliniken und Labore, nicht Kassen und Ämter (Überschrift bzw. Anfang des Briefs). */
    private const ARZTBRIEF = '/^\s*(?:Endbefund|Teilbefund|Entlass(?:ungs)?(?:bericht|brief)|Arztbrief)(?![\p{L}])|(?:wir|ich)\s+berichten?(?![\p{L}])|berichten?\s+(?:wir|ich)(?![\p{L}])|(?:Zu|Über)weisung\s+(?:Ihrer|Ihres|des|der)(?![\p{L}])/imu';
    /** Zeile im Kopf eines Arztbriefs, die nur sagt, wo der Patient versichert ist. */
    private const VERSICHERT = '/^.*(?:(?:Kasse|Krankenkasse|Kostenträger|Versicherung|Krankenversicherung|versichert)\s*(?::|bei\s)|(?<![\p{L}])geb(?:\.|oren)).*$/imu';
    private const MONATE = ['januar' => 1, 'jänner' => 1, 'februar' => 2, 'märz' => 3, 'april' => 4, 'mai' => 5, 'juni' => 6, 'juli' => 7, 'august' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'dezember' => 12];
    private const ZAHLEN = ['einer' => 1, 'eines' => 1, 'einem' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'zehn' => 10, 'zwölf' => 12, 'vierzehn' => 14];

    // ---- Vorschlag ----------------------------------------------------------------------------------------------------------------

    /** Wer fragt? '' = nach dem Text keine Kasse, kein Amt, kein Gericht, keine Versicherung (gesucht nur im Absender und im Briefkopf). */
    public static function stelle(array $d): string {
        $wo = [$d['absender'] . ' ' . $d['kurz'], (string)preg_replace(self::VERSICHERT, '', mb_substr((string)$d['text'], 0, 500))];
        foreach ($wo as $text) foreach (self::STELLEN as $muster => $name) if (preg_match($muster, $text)) return $name;
        return '';
    }

    /** Sieht das Dokument nach einer Anfrage aus? Bestätigte Art gilt; sonst nur ohne andere Art, bei passendem Absender und einem Satz, der um etwas bittet (kein Arztbrief, der die Kasse des Patienten nennt). */
    public static function anfrage(array $d): bool {
        return $d['art'] === self::ART || (in_array($d['art'], ['', 'sonstiges'], true) && self::stelle($d) !== '' && self::bittet((string)$d['text']));
    }

    private static function bittet(string $text): bool {
        if (preg_match(self::ARZTBRIEF, $text)) return false;
        foreach (Erinnern::saetze($text) as $s) if (preg_match(self::BITTET, $s) && preg_match(self::BITTE, $s)) return true;
        return false;
    }

    /** Tag JJJJ-MM-TT, auch in der Zukunft (Dokumente::datum lässt nur Vergangenes zu); '' = kein Datum oder weiter als zwei Jahre weg. */
    public static function tag(string $roh, ?string $heute = null): string {
        $roh = trim($roh);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $roh, $m)) [$j, $mo, $t] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/^(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4}|\d{2})$/D', $roh, $m)) [$j, $mo, $t] = [(int)$m[3] + (strlen($m[3]) === 2 ? 2000 : 0), (int)$m[2], (int)$m[1]];
        else return '';
        if (!checkdate($mo, $t, $j)) return '';
        $tag = sprintf('%04d-%02d-%02d', $j, $mo, $t);
        $heute ??= date('Y-m-d');
        return $tag < Praxistage::plus($heute, -366) || $tag > Praxistage::plus($heute, 731) ? '' : $tag;
    }

    /**
     * Frist im Text suchen: zuerst in Sätzen, die um etwas bitten. „bis zum …“ gilt nicht für Zeiträume („vom … bis …“, „arbeitsunfähig bis“);
     * „innerhalb von 14 Tagen“ zählt ab Briefdatum, „nach Erhalt“ ab Eingang. @return array{tag:string,stelle:string}|null
     */
    public static function finden(array $d, ?string $heute = null): ?array {
        $eingang = date('Y-m-d', (int)$d['eingang']);
        $ab = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$d['datum']) && $d['datum'] <= $eingang && $d['datum'] >= Praxistage::plus($eingang, -60) ? (string)$d['datum'] : $eingang;
        $treffer = [];
        foreach (Erinnern::saetze((string)$d['text']) as $s) {
            if (!($f = self::imSatz($s, $ab, $eingang, $heute))) continue;
            $treffer[preg_match(self::BITTE, $s) || preg_match('/Frist/iu', $s) ? 0 : 1][] = ['tag' => $f['tag'], 'stelle' => mb_substr(Erinnern::kuerzen($s, $f), 0, self::STELLE_MAX + 20)];
        }
        return $treffer[0][0] ?? $treffer[1][0] ?? null;
    }

    /** @return array{tag:string,wo:int,lang:int}|null */
    private static function imSatz(string $s, string $ab, string $eingang, ?string $heute): ?array {
        $monat = implode('|', array_keys(self::MONATE));
        if (preg_match_all('/(?<![\p{L}\d])(?:bis(?:\s+(?:spätestens|zum|einschließlich))*|spätestens(?:\s+(?:bis|zum|am))*|Frist(?:ende|ablauf)?\s*:?(?:\s+(?:bis|zum|am|ist|der))*)\s+(?:\p{L}{2,10},?\s+)?(?:den\s+)?(\d{1,2})\.\s?(?:(\d{1,2})\.(?:\s?(\d{4}|\d{2})(?!\d))?|(' . $monat . ')(?![\p{L}])(?:\s+(\d{4}))?)/iu', $s, $alle, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($alle as $m) {
                $wo = (int)$m[0][1];
                $davor = mb_substr(substr($s, 0, $wo), -60);
                if (preg_match('/(?<![\p{L}])(?:vom|von|seit|ab|zwischen|zeitraum)(?![\p{L}])[^,;]{0,40}\d[^,;]{0,12}$/iu', $davor) || preg_match('/(?:arbeitsunfähig\p{L}*|gültig|befristet|krankgeschrieben|Aufenthalt|behandelt)[^,;.]{0,30}$/iu', $davor)) continue;
                $wort = (string)($m[4][0] ?? '');
                $jahr = (string)($wort !== '' ? ($m[5][0] ?? '') : ($m[3][0] ?? ''));
                $tm = $m[1][0] . '.' . ($wort !== '' ? self::MONATE[mb_strtolower($wort)] : $m[2][0]) . '.';
                // Ohne Jahr („bis zum 8. Januar“) gilt der nächste solche Tag nach dem Brief
                $tag = self::tag($tm . ($jahr !== '' ? $jahr : substr($ab, 0, 4)), $heute);
                if ($jahr === '' && ($tag === '' || $tag < $ab)) $tag = self::tag($tm . ((int)substr($ab, 0, 4) + 1), $heute);
                if ($tag !== '' && $tag >= $ab) return ['tag' => $tag, 'wo' => $wo, 'lang' => strlen($m[0][0])];
            }
        }
        $zahl = '\d{1,2}|' . implode('|', array_reverse(array_keys(self::ZAHLEN)));
        if (preg_match('/(?<![\p{L}\d])(?:innerhalb|binnen|in\s+den\s+nächsten)\s+(?:einer\s+Frist\s+)?(?:von\s+|der\s+nächsten\s+)?(' . $zahl . ')\s*(Werktag|Arbeitstag|Kalendertag|Tag|Woche|Monat)(?:en|s|n|e)?(?![\p{L}])/iu', $s, $m, PREG_OFFSET_CAPTURE)) {
            $n = self::ZAHLEN[mb_strtolower($m[1][0])] ?? (int)$m[1][0];
            if ($n < 1) return null;
            $von = preg_match('/(?:Erhalt|Zugang|Eingang|Zustellung)/iu', $s) ? $eingang : $ab;
            $e = mb_strtolower($m[2][0]);
            $tag = match (true) { $e === 'werktag', $e === 'arbeitstag' => self::werktage($von, $n), str_ends_with($e, 'tag') => Praxistage::plus($von, $n), $e === 'woche' => Praxistage::plus($von, 7 * $n), default => Erinnern::plus($von, 'm' . $n) };
            return ['tag' => $tag, 'wo' => (int)$m[0][1], 'lang' => strlen($m[0][0])];
        }
        return null;
    }

    /** Werktage ohne Feiertage gerechnet (Montag bis Samstag): eher einen Tag zu früh als zu spät. */
    private static function werktage(string $von, int $n): string {
        for ($t = $von; $n > 0;) if ((int)date('N', (int)strtotime(($t = Praxistage::plus($t, 1)) . ' 12:00')) < 7) $n--;
        return $t;
    }

    /** Nach Texterkennung und KI: Vorschlag merken ($ki = Frist laut KI). Bestätigtes und Abgelehntes bleibt, gespeichert wird nur der Vorschlag. */
    public static function vorschlagen(int $id, string $ki = ''): void {
        $d = Dokumente::eins($id);
        if (!$d || $d['frist'] !== '' || $d['frist_ki'] === '-' || (int)$d['beantwortet'] > 0) return;
        $neu = '';
        if (self::anfrage($d)) {
            $f = self::finden($d);
            $tag = self::tag($ki);
            // Steht der Tag der KI wörtlich im Brief, gehört die Stelle dazu; sonst ist es nur ihre Rechnung und die Stelle bleibt leer („bitte prüfen“)
            if ($tag !== '' && (!$f || $f['tag'] !== $tag)) $f = ['tag' => $tag, 'stelle' => ''];
            $neu = $f ? $f['tag'] . '|' . $f['stelle'] : '?|';
        }
        if ($neu !== $d['frist_ki']) Dokumente::setzen($id, ['frist_ki' => $neu]);
    }

    /** Art von Hand geändert: als Anfrage gleich nach der Frist im Text sehen; ist es etwas anderes, verschwindet ein offener Vorschlag. */
    public static function nachArt(int $id): void {
        $d = Dokumente::eins($id);
        if (!$d || $d['frist'] !== '' || $d['frist_ki'] === '-') return;
        if ($d['art'] !== self::ART && !in_array($d['art'], ['', 'sonstiges'], true)) { if ($d['frist_ki'] !== '') Dokumente::setzen($id, ['frist_ki' => '']); }
        elseif ($d['art'] === self::ART && in_array($d['frist_ki'], ['', '?|'], true)) self::vorschlagen($id);
    }

    /** Offener Vorschlag am Dokument: tag '' = nach einer Anfrage sieht es aus, aber ohne Frist; null = nichts vorzuschlagen. @return array{tag:string,stelle:string}|null */
    public static function vorschlag(array $d): ?array {
        if ($d['frist'] !== '' || (int)$d['beantwortet'] > 0 || $d['frist_ki'] === '-' || in_array($d['status'], ['neu', 'lesen', 'erledigt', 'papierkorb'], true)) return null;
        if ($d['frist_ki'] === '') return $d['art'] === self::ART ? ['tag' => '', 'stelle' => ''] : null;
        [$tag, $stelle] = array_pad(explode('|', (string)$d['frist_ki'], 2), 2, '');
        return ['tag' => $tag === '?' ? '' : $tag, 'stelle' => $stelle];
    }

    // ---- Stand --------------------------------------------------------------------------------------------------------------------

    /** Läuft eine bestätigte Frist? */
    public static function laeuft(array $d): bool { return (string)$d['frist'] !== '' && (int)$d['beantwortet'] === 0 && $d['status'] !== 'papierkorb'; }

    /** '' = noch Zeit, warn = ab drei Praxistagen vorher, err = heute, vorbei oder bis dahin kein Praxistag mehr. */
    public static function stufe(string $tag, ?string $heute = null): string {
        $heute ??= date('Y-m-d');
        if ($tag <= $heute) return 'err';
        $n = Praxistage::seit($heute, $tag);
        return $n < 1 ? 'err' : ($n <= self::GELB ? 'warn' : '');
    }

    /** „heute“, „noch 3 Praxistage“, „seit 2 Tagen vorbei“ */
    public static function rest(string $tag, ?string $heute = null): string {
        $heute ??= date('Y-m-d');
        if ($tag === $heute) return 'heute';
        if ($tag < $heute) { $n = (int)(new \DateTimeImmutable($tag))->diff(new \DateTimeImmutable($heute))->days; return $n === 1 ? 'seit gestern vorbei' : 'seit ' . $n . ' Tagen vorbei'; }
        $n = Praxistage::seit($heute, $tag);
        return $n < 1 ? 'bis dahin ist zu' : 'noch ' . ($n >= 60 ? 'über 60' : $n) . ($n === 1 ? ' Praxistag' : ' Praxistage');
    }

    /** „12.01.“, in einem anderen Jahr „12.01.2027“, sobald es mehr als ein halbes Jahr weg ist. */
    public static function kurz(string $tag): string { return $tag > Praxistage::plus(date('Y-m-d'), 180) ? Dokumente::datumText($tag) : substr(Dokumente::datumText($tag), 0, 6); }

    /** Dokumente mit laufender Frist oder offenem Vorschlag (Reiter „Fristen“, Zähler, Hinweis). */
    public static function sql(): string {
        return "(status NOT IN ('neu','lesen','papierkorb') AND beantwortet = 0 AND (frist != '' OR (status != 'erledigt' AND frist_ki != '-' AND (frist_ki != '' OR art = '" . self::ART . "'))))";
    }

    /** Tag, um den es geht: bestätigt, sonst vorgeschlagen ('' = keiner). */
    public static function gilt(array $d): string {
        if ((int)($d['beantwortet'] ?? 0) > 0 || in_array($d['status'], ['neu', 'lesen', 'papierkorb'], true)) return '';
        return (string)$d['frist'] !== '' ? (string)$d['frist'] : ($d['status'] !== 'erledigt' && preg_match('/^\d{4}-\d{2}-\d{2}\|/', (string)$d['frist_ki']) ? substr((string)$d['frist_ki'], 0, 10) : '');
    }

    /** Ist die Frist gelb oder rot? Solche Dokumente stehen im Posteingang oben (nahSql, gleiche Regel). */
    public static function nah(array $d): bool { return ($t = self::gilt($d)) !== '' && self::stufe($t) !== ''; }

    public static function nahSql(): string {
        $heute = date('Y-m-d');
        for ($bis = $heute, $i = 0; $i < 60 && self::stufe($n = Praxistage::plus($bis, 1), $heute) !== ''; $i++) $bis = $n;
        return "(beantwortet = 0 AND status IN ('offen','vidiert','arzt') AND ((frist != '' AND frist <= '$bis') OR (frist = '' AND frist_ki GLOB '[0-9]*' AND substr(frist_ki, 1, 10) <= '$bis')))";
    }

    /** Sortierung: die nächste Frist zuerst, ohne Datum zuletzt. */
    public const ORDNUNG = "CASE WHEN frist != '' THEN frist WHEN frist_ki = '' THEN '?' ELSE substr(frist_ki, 1, 10) END, eingang DESC";

    /** Zahlen für die Startseite: laufend (gelb), rot, ohne Bestätigung. $nur = nur Dokumente, die diese Person vidieren soll. @return array{warn:int,err:int,offen:int} */
    public static function zahlen(?array $nur = null): array {
        $z = ['warn' => 0, 'err' => 0, 'offen' => 0];
        foreach (Speicher::pdo()->query('SELECT id, frist, frist_ki, art FROM dokumente WHERE ' . self::sql())->fetchAll() as $d) {
            if ($nur !== null && !in_array((int)$d['id'], $nur, true)) continue;
            $tag = $d['frist'] !== '' ? (string)$d['frist'] : (preg_match('/^\d{4}-/', (string)$d['frist_ki']) ? substr((string)$d['frist_ki'], 0, 10) : '');
            $s = $tag !== '' ? self::stufe($tag) : '';
            if ($s !== '') $z[$s]++; elseif ($d['frist'] === '') $z['offen']++;
        }
        return $z;
    }

    // ---- Klicks -------------------------------------------------------------------------------------------------------------------

    /** Frist bestätigen oder ändern: $tag = JJJJ-MM-TT, sonst $wochen ab heute. Das Dokument ist damit eine Anfrage. */
    public static function setzen(int $id, string $tag, int $wochen, array $wer): void {
        $d = self::da($id);
        if ($tag === '' && isset(self::WOCHEN[$wochen])) $tag = Praxistage::plus(date('Y-m-d'), 7 * $wochen);
        $tag = self::tag($tag);
        if ($tag === '') throw new \InvalidArgumentException('Bitte einen gültigen Tag für die Frist wählen (höchstens zwei Jahre voraus).');
        if ($d['frist'] === $tag && $d['art'] === self::ART && (int)$d['beantwortet'] === 0) return;
        Ki::vorHand($d);
        Dokumente::setzen($id, ['art' => self::ART, 'frist' => $tag, 'frist_von' => mb_substr((string)$wer['name'], 0, 80), 'frist_zeit' => time(), 'beantwortet' => 0, 'beantwortet_von' => '']);
        Dokumente::vermerken($id, (string)$wer['name'], 'Frist ' . Dokumente::datumText($tag) . ($d['frist'] !== '' ? ' statt ' . Dokumente::datumText((string)$d['frist']) : '') . ' eingetragen');
    }

    /** „Keine Frist“: Vorschlag weg bzw. eingetragene Frist gestrichen; die Art bleibt. */
    public static function ohne(int $id, array $wer): void {
        $d = self::da($id);
        Dokumente::setzen($id, ['frist' => '', 'frist_ki' => '-', 'frist_von' => '', 'frist_zeit' => 0]);
        Dokumente::vermerken($id, (string)$wer['name'], $d['frist'] !== '' ? 'Frist ' . Dokumente::datumText((string)$d['frist']) . ' gestrichen' : 'Keine Frist');
    }

    /** „Beantwortet“ beendet die Frist; ein zweiter Klick ändert nichts. */
    public static function beantwortet(int $id, array $wer): void {
        $d = self::da($id);
        if (!self::laeuft($d)) return;
        Dokumente::setzen($id, ['beantwortet' => time(), 'beantwortet_von' => mb_substr((string)$wer['name'], 0, 80)]);
        Dokumente::vermerken($id, (string)$wer['name'], 'Beantwortet (Frist ' . Dokumente::datumText((string)$d['frist']) . ')');
    }

    private static function da(int $id): array {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (in_array($d['status'], ['neu', 'papierkorb'], true)) throw new \InvalidArgumentException('Das geht bei diesem Dokument gerade nicht.');
        return $d;
    }

    /** Jüngstes angekommenes Fax zu diesem Dokument (Antwort oder Weiterleitung), solange die Frist läuft: Dann fragt Praxisherz, ob die Anfrage damit beantwortet ist. */
    public static function antwortDa(array $d): ?array {
        if (!self::laeuft($d)) return null;
        foreach (Faxen::zumDokument((int)$d['id']) as $f) if ($f['status'] === 'gesendet') return $f;
        return null;
    }
}
