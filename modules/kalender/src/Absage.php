<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Nachrichten zu Absagen durch die Praxis: Weg, Wortlaut und Versand (nachrichten.takt = absage). Den Takt der Homepage bedient weiter Nachricht::online.
 * Je Patient gilt der erste Weg, der geht: SMS, E-Mail (nur mit seinem Ja), Telefonliste. Scheitert einer, kommt der nächste; niemand bleibt ohne Nachricht und ohne Zeile in der Telefonliste.
 * Nachricht und Telefonliste nennen nie einen Grund, die Nachricht nie Name, Terminart oder Anlass.
 */
final class Absage {
    /** So lange (Sekunden) wartet jede Nachricht: Bis dahin nimmt „Rückgängig“ alles zurück. */
    public const WARTEN = 180;
    /** Liegt so kurz vor dem Termin noch keine bestätigte Nachricht vor, soll jemand anrufen; frühestens so lange nach dem Absagen. */
    public const KNAPP = 3600;
    private const FRUEHESTENS = 300;
    /** Beansprucht, aber nie abgelegt: Nach so vielen Sekunden gilt als unklar, ob sie ankam. */
    private const UNKLAR_NACH = 600;
    /** Die Basis verschickt 120 E-Mails je Modul und Stunde. */
    private const MAILS = 100;
    /** So viele SMS in 60 Minuten zu Terminen, die noch mehr als einen Tag hin sind (sonst Nachricht::JE_STUNDE): Wer online neu wählt oder bucht, wartet sonst eine Stunde auf seine Bestätigung. */
    private const SPAETER = 40;
    private const ABGELEGT = 'abgelegt';
    public const UNKLAR = 'Nicht bekannt, ob die SMS verschickt wurde.';
    /** Was die Nachricht anbietet (ausfaelle.weiter) */
    public const WEITER = ['link' => 'Neuer Termin per Link', 'anruf' => 'Bitte anrufen', 'vertretung' => 'Vertretung nennen', 'wir' => 'Wir rufen an'];
    /** Stehen als Grund in der Telefonliste, bis die Nachricht doch noch hinausgeht. */
    private const NOCH = ['sms' => 'SMS ist noch nicht hinaus', 'mail' => 'E-Mail ist noch nicht hinaus'];
    private const HINAUS = ['sms' => 'SMS ist inzwischen hinaus', 'mail' => 'E-Mail ist inzwischen hinaus'];
    private const GESCHEITERT = ['sms' => 'SMS ging nicht hinaus', 'mail' => 'E-Mail ging nicht hinaus'];
    /** Längster Tag, damit der Wortlaut nicht je nach Datum wechselt (wie Nachricht::TAG_LAENGE) */
    private const LANG = 'Donnerstag, 24. September um 10:20 Uhr';
    private const KURZ = '24. September um 10:20 Uhr';

    // ---- Weg --------------------------------------------------------------------------------------------------------

    /**
     * Wie erfährt es dieser Patient? Selbst online gebucht und die Nummer nicht hinterlegt: immer eine SMS an die Nummer, an die schon die Bestätigung ging, ohne Blick ins
     * Verzeichnis. Sonst ließe sich mit einer Buchung auf fremden Namen herausfinden, wer hier Patient ist. @param array<string,mixed> $t Termine::eins()
     * @return array{weg:string, an:string, grund:string} weg = sms | mail | liste, grund = warum nur anrufen geht
     */
    public static function weg(\PraxisherzModul $k, array $t): array {
        $bereit = $k->nachrichtenBereit();
        $liste = static fn(string $grund): array => ['weg' => 'liste', 'an' => '', 'grund' => $grund];
        if (self::selbst($t)) return $bereit['sms'] ? ['weg' => 'sms', 'an' => $t['handy'], 'grund' => ''] : $liste('SMS ist nicht eingerichtet');
        $grund = 'SMS ist nicht eingerichtet';
        if ($bereit['sms']) {
            $s = Kontakt::sms(self::mitNummer($t));
            if (Kontakt::vonSelbst($s)) return ['weg' => 'sms', 'an' => $s['handy'], 'grund' => ''];
            $grund = match (true) {
                $s['keine'] => 'möchte keine SMS', $s['handy'] === '' => 'keine Handynummer', $s['anders'] !== '' => 'beim Patienten steht eine andere Nummer',
                (bool)array_filter($s['fremd'], static fn(array $f): bool => !empty($f['fest'])) => 'Nummer gehört einem Heim', $s['fremd'] !== [] => 'Nummer gehört jemand anderem', default => 'Nummer noch nicht geprüft',
            };
        }
        $m = $bereit['mail'] ? Kontakt::mail($t, true)['mail'] : '';
        return $m !== '' ? ['weg' => 'mail', 'an' => $m, 'grund' => ''] : $liste($grund);
    }

    /** Einzeln abgesagt: Das Team kann den Weg selbst wählen; '' = automatisch wie weg(). Geht der gewählte nicht, steht der Patient mit dem Grund in der Telefonliste. @return array{weg:string, an:string, grund:string} */
    public static function gewaehlt(\PraxisherzModul $k, array $t, string $wunsch): array {
        $liste = static fn(string $grund): array => ['weg' => 'liste', 'an' => '', 'grund' => $grund];
        if ($wunsch === 'anruf') return $liste('Sie rufen selbst an');
        if ($wunsch === 'mail') {
            $m = $k->nachrichtenBereit()['mail'] && !self::selbst($t) ? Kontakt::mail($t)['mail'] : '';
            return $m !== '' ? ['weg' => 'mail', 'an' => $m, 'grund' => ''] : $liste('keine geprüfte E-Mail-Adresse');
        }
        $w = self::weg($k, $t);
        return $wunsch === 'sms' && $w['weg'] === 'mail' ? $liste('SMS geht nicht') : $w;
    }

    /**
     * Fallen mehrere Termine desselben Patienten auf einmal aus, bekommt er eine Nachricht und nicht zwei: Geht zu einem davon eine SMS, stehen die anderen mit darin, auch wenn an ihnen keine Nummer steht.
     * Nicht, wenn er die Nummer nur selbst eingetippt hat. @param array<int,array<string,mixed>> $termine Termine::eins() @param array<int,array{weg:string, an:string, grund:string}> $wege dieselben Schlüssel @return array<int,array{weg:string, an:string, grund:string}>
     */
    public static function einWeg(array $termine, array $wege): array {
        $sms = $wer = [];
        foreach ($wege as $i => $w) if (!self::selbst($termine[$i])) { $wer[$i] = (string)json_encode($termine[$i]['patient']); if ($w['weg'] === 'sms') $sms[$wer[$i]] ??= $w; }
        foreach ($wer as $i => $p) $wege[$i] = $sms[$p] ?? $wege[$i];
        return $wege;
    }

    /** Selbst gebucht (Homepage, Telefonmenü), und die Nummer steht nicht beim Patienten: Wer das ist, steht nicht fest. */
    public static function selbst(array $t): bool { return Termine::selbstGebucht($t) && $t['handy_von'] === 'patient' && $t['handy'] !== ''; }

    /** Steht am Termin keine Nummer oder eine, die im Verzeichnis nicht mehr gilt, zählt die dort hinterlegte. */
    private static function mitNummer(array $t): array {
        if ($t['handy'] !== '' && $t['handy_von'] !== 'verzeichnis') return $t;
        $e = Kontakt::eintrag($t['patient']);
        return !$e || ($t['handy'] !== '' && \PraxisherzPatienten::seine($e, $t['handy'])) ? $t : ['handy' => (string)\Praxisherz\Core\Verzeichnis::eigenerKontakt($e)['handy'], 'handy_von' => 'verzeichnis'] + $t;
    }

    // ---- Wortlaut ---------------------------------------------------------------------------------------------------

    /** Führt die Nachricht zu freien Zeiten? Der eigene Link des Termins (Aenderlink, „n“) geht für jede Terminart, deren Zeiten für alle auf der Homepage stehen. */
    public static function mitLink(\PraxisherzModul $k, array $t): bool { return Absagelink::neueZeit($k, $t); }

    /** Terminart „nur mit Terminlink“: Der eigene Link führt dort zu nichts, ein Terminlink schon. Nie, wenn der Patient die Nummer nur selbst eingetippt hat: Wer das ist, steht nicht fest. */
    private static function mitTerminlink(\PraxisherzModul $k, array $t): bool {
        $a = Terminarten::eine((string)$t['terminart']);
        return $a && OnlineArten::istWeitere($a) && OnlineArten::weg($a) === 'link' && !self::selbst($t) && Terminlink::grund($k, $a) === '';
    }

    /**
     * Welche dieser Termine bekommen in ihrer Absage einen Terminlink? Nur, wo es genug freie Zeiten für alle offenen Links gibt; reicht es nicht, die frühesten. Rechnet lange, deshalb immer
     * vor der Schreibsperre. Wer mehrere Termine verliert, bekommt eine Nachricht ohne Link. @param list<array{termin:array<string,mixed>, weg:array{weg:string, an:string, grund:string}}> $liste
     * @param string $ab gezählt wird ab diesem Tag, '' = heute @return array{links:array<int,true>, knapp:int} Nummern der Termine; knapp = so viele gehen wegen zu weniger Zeiten leer aus
     */
    public static function terminlinks(\PraxisherzModul $k, array $liste, string $ab = ''): array {
        usort($liste, static fn(array $a, array $b): int => [$a['termin']['beginn'], $a['termin']['id']] <=> [$b['termin']['beginn'], $b['termin']['id']]);
        $wer = static fn(array $x): string => json_encode($x['termin']['patient']) . '|' . $x['weg']['weg'] . '|' . $x['weg']['an'];
        $zahl = array_count_values(array_map($wer, $liste));
        $o = ['links' => [], 'knapp' => 0]; $geht = $platz = [];
        foreach ($liste as $x) {
            $t = $x['termin']; $art = (string)$t['terminart'];
            if ($x['weg']['weg'] === 'liste' || $zahl[$wer($x)] > 1 || !(self::selbst($t) ? false : $geht[$art] ??= self::mitTerminlink($k, $t))) continue;
            if (!Terminlink::unterwegs($k, $t['patient'], $art)) {
                $platz[$art] ??= Terminlink::platz($k, (array)Terminarten::eine($art), $ab, count($liste));
                if ($platz[$art]-- < 1) { $o['knapp']++; continue; }
            }
            $o['links'][$t['id']] = true;
        }
        return $o;
    }

    /** Terminlink für diese Absage anlegen (in der Schreibsperre); ist schon einer unterwegs, gilt der. 0 = es geht gerade keiner: Eine Absage scheitert nie am Link. @return int Nummer des Links */
    private static function terminlink(\PraxisherzModul $k, array $t, array $weg, string $wer): int {
        try {
            return Terminlink::anlegen($k, ['terminart' => $t['terminart'], 'patient' => $t['patient'], 'handy' => $weg['weg'] === 'sms' ? $weg['an'] : $t['handy'], 'handy_von' => $t['handy'] !== '' ? $t['handy_von'] : 'verzeichnis',
                'anlass' => $t['anlass'], 'quelle' => 'absage', 'ohne_sms' => true, 'geprueft' => true], $wer);
        } catch (\InvalidArgumentException) { return 0; }
    }

    /** Adresse hinter „Neue Zeit wählen:“. $code = Code des eigenen Links samt Zusatz (Aenderlink::code) oder schon die ganze Adresse eines Terminlinks; '' = kein Link */
    public static function adresse(string $code): string { return str_contains($code, '#') ? $code : Aenderlink::mitCode($code); }

    /** Vertretungspraxen der Basis mit Telefon. @return array<string, array{name:string, anschrift:string, telefon:string}> */
    public static function praxen(array $paket): array {
        $o = [];
        foreach (is_array($paket['praxen'] ?? null) ? $paket['praxen'] : [] as $p) {
            if (!is_array($p) || !is_string($p['id'] ?? null) || !is_string($p['name'] ?? null) || trim($p['name']) === '' || !is_string($p['telefon'] ?? null) || !preg_match('~^[0-9+][0-9 ()/-]{2,29}$~D', trim($p['telefon']))) continue;
            $o[$p['id']] = ['name' => mb_substr(trim($p['name']), 0, 80), 'telefon' => trim($p['telefon']), 'anschrift' => mb_substr(implode(', ', array_filter([trim((string)($p['strasse'] ?? '')), trim((string)($p['ort'] ?? ''))])), 0, 120)];
        }
        return $o;
    }

    /** Vertretung, die unter Praxis → Öffnungszeiten für diesen Tag eingetragen ist, '' = keine */
    public static function vertretungAm(array $paket, string $tag): string {
        $da = self::praxen($paket);
        foreach (is_array($paket['ereignisse'] ?? null) ? $paket['ereignisse'] : [] as $e) foreach (is_array($e['vertretung'] ?? null) ? $e['vertretung'] : [] as $v)
            if (is_array($v) && $tag >= ($v['von'] ?? '~') && $tag <= ($v['bis'] ?? '')) foreach ((array)($v['praxen'] ?? []) as $id) if (is_string($id) && isset($da[$id])) return $id;
        return '';
    }

    /** „die Praxis Dr. Muster“, bei anderen Namen nur der Name */
    private static function hilft(array $praxis): string { return (preg_match('/^Praxis\b/iu', $praxis['name']) ? 'die ' : '') . $praxis['name']; }

    /** Tage und Uhrzeiten als Satzteil. $fest = statt der echten Tage der längste (zum Rechnen) */
    private static function satz(array $termine, bool $lang, bool $fest = false): string {
        $wann = static function (array $t) use ($lang, $fest): string {
            $s = $fest ? ($lang ? self::LANG : self::KURZ) : ($lang ? Zeit::satz($t['tag'], $t['uhr']) : Zeit::tagMonat($t['tag']) . ' um ' . $t['uhr'] . ' Uhr');
            return !empty($t['anruf']) ? str_replace(' um ', ' ab ', $s) : $s;
        };
        if (count($termine) === 1) return (!empty($termine[0]['anruf']) ? 'Unser Anruf' : 'Ihr Termin') . ' am ' . $wann($termine[0]) . ' entfällt leider.';
        return 'Ihre Termine am ' . $wann($termine[0]) . ' und am ' . $wann($termine[1]) . ' entfallen leider.';
    }

    private static function viele(array $termine, bool $fest = false): string {
        $a = $fest ? '24. September' : Zeit::tagMonat($termine[0]['tag']); $b = $fest ? '30. September' : Zeit::tagMonat($termine[count($termine) - 1]['tag']);
        return 'Ihre ' . count($termine) . ' Termine ' . ($a === $b ? 'am ' . $a : 'vom ' . $a . ' bis ' . $b) . ' entfallen leider.';
    }

    /**
     * Wortlaut der SMS, einzige Stelle, auch für die Vorschau: immer eine SMS, ganze Sätze. Passt sie nicht, fällt zuerst der Wochentag weg, dann „Guten Tag, “, dann wird aus Link
     * oder Vertretung „Bitte rufen Sie uns an.“, zuletzt wird der Name der Praxis an einer Wortgrenze gekürzt. Ganz weg fällt er nie: Ohne Absender sieht sie nach Betrug aus.
     * @param non-empty-list<array<string,mixed>> $termine Termine::eins(), frühester zuerst @param string $weiter Schlüssel aus WEITER @param string $code siehe adresse()
     */
    public static function text(\PraxisherzModul $k, array $termine, string $weiter, string $code = '', ?array $praxis = null): string {
        if ($code !== '' && count($termine) === 1 && empty($termine[0]['anruf']) && ($text = Nachricht::text($k, $termine[0], 'absage', false, '', $code)) !== '' && str_contains($text, $code)) return $text;
        $link = $code !== '' && count($termine) === 1 ? self::adresse($code) : '';
        $anruf = [' Bitte rufen Sie uns an.', '', ''];
        $dann = match (true) {
            $weiter === 'wir' => [' Wir rufen Sie an.', '', ''],
            $link !== '' => [' Neue Zeit wählen: ', $link, ''],
            $weiter === 'vertretung' && $praxis !== null => [' In dringenden Fällen hilft ' . self::hilft($praxis) . ', Tel. ' . $praxis['telefon'] . '.', '', ''],
            default => $anruf,
        };
        $zwei = count($termine) > 2;
        $f = [];
        foreach ($dann === $anruf ? [$anruf] : [$dann, $weiter === 'wir' ? $dann : $anruf] as $d) {
            if ($zwei) { array_push($f, ['Guten Tag, ', 'viele', $d], ['', 'viele', $d]); continue; }
            array_push($f, ['Guten Tag, ', true, $d], ['Guten Tag, ', false, $d], ['', false, $d]);
        }
        if (count($termine) === 2) $f[] = ['', 'viele', $dann === $anruf || $weiter !== 'wir' ? $anruf : $dann];
        $gruss = Nachricht::gruss($k);
        $bauen = static function (array $x, bool $fest, string $gruss) use ($termine): string {
            $satz = $x[1] === 'viele' ? self::viele($termine, $fest) : self::satz($termine, $x[1], $fest);
            return Nachricht::kuerzen([[$x[0] . $satz . $x[2][0], $x[2][1], ' ' . $gruss]]);
        };
        // Gerechnet wird mit dem längsten Tag; steht das Jahr dabei, kann der echte noch länger sein
        $laenge = static fn(array $x, string $gruss): int => max(mb_strlen($bauen($x, true, $gruss)), mb_strlen($bauen($x, false, $gruss)));
        foreach ($f as $x) if ($laenge($x, $gruss) <= Nachricht::EINE) return $bauen($x, false, $gruss);
        $x = $f[count($f) - 1];
        $rest = Nachricht::EINE - $laenge($x, '');
        $kurz = mb_substr($gruss, 0, $rest + 1);
        $kurz = mb_strlen($gruss) > $rest ? rtrim(mb_strrpos($kurz, ' ') ? mb_substr($kurz, 0, (int)mb_strrpos($kurz, ' ')) : mb_substr($kurz, 0, $rest), ' ,-') : $gruss;
        return $bauen($x, false, $kurz);
    }

    /** E-Mail: mehr Platz, sonst dieselben Angaben. $bis = so lange gilt ein Terminlink, '' = eigener Link des Termins. @return array{betreff:string, text:string} */
    public static function mail(\PraxisherzModul $k, array $termine, string $weiter, string $code = '', ?array $praxis = null, string $bis = ''): array {
        $telefon = Woerter::praxis($k)[1];
        $t = $termine[0]; $link = $code !== '' && count($termine) === 1 ? self::adresse($code) : '';
        $o = ['Guten Tag,'];
        if (count($termine) === 1) $o[] = self::satz($termine, true);
        else $o[] = "diese Termine entfallen leider:\n" . implode("\n", array_map(static fn(array $x): string => '- ' . Zeit::satz($x['tag'], $x['uhr'], !empty($x['anruf'])), $termine));
        if ($weiter === 'wir') $o[] = 'Wir rufen Sie an.';
        elseif ($link !== '') $o[] = 'Hier können Sie eine neue Zeit wählen. Der Link gilt bis zum ' . Zeit::tagMonat($bis !== '' ? $bis : Zeit::plus($t['link_tag'] ?? $t['tag'], Aenderlink::neuTage())) . ":\n" . $link;
        else $o[] = $telefon !== '' ? 'Bitte rufen Sie uns für einen neuen Termin an: ' . $telefon : 'Bitte rufen Sie uns für einen neuen Termin an.';
        if ($praxis !== null && $weiter === 'vertretung') $o[] = 'In dringenden Fällen hilft Ihnen ' . self::hilft($praxis) . ', ' . ($praxis['anschrift'] !== '' ? $praxis['anschrift'] . ', ' : '') . 'Tel. ' . $praxis['telefon'] . '.';
        $o[] = $k->signatur();
        return ['betreff' => count($termine) > 1 ? 'Ihre Termine entfallen' : (!empty($t['anruf']) ? 'Unser Anruf' : 'Ihr Termin') . ' am ' . Zeit::tagMonat($t['tag']) . ' entfällt', 'text' => implode("\n\n", $o)];
    }

    /** Was bekommt dieser Patient zu lesen? Mit gewählter Vertretung nur bei dringenden Terminarten; alle anderen bekommen den Link, wo es ihn gibt. */
    public static function weiterFuer(array $t, string $weiter): string {
        if ($weiter !== 'vertretung') return $weiter;
        return (int)(Terminarten::eine((string)$t['terminart'])['dringend'] ?? 0) === 1 ? 'vertretung' : 'link';
    }

    // ---- Vormerken, verschicken, nachsehen --------------------------------------------------------------------------

    /** Marke für den Dienst praxisherz-kalender-absagen: Er läuft nur, solange Nachrichten warten. */
    public static function marke(): string { return Speicher::$data . '/absagen.an'; }
    public static function markeSetzen(): void { if (!is_file(self::marke())) { @file_put_contents(self::marke(), "1\n"); @chmod(self::marke(), 0600); } }

    /** Warten noch Absagen auf den Versand? Dann pausieren die Erinnerungen. */
    public static function wartet(): bool { return Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE takt = 'absage' AND stand = 'wartet' AND job = '' AND ab > 0") > 0; }

    /**
     * Nach „Absagen“ am einzelnen Termin. Sagt der Patient ab, null: Er weiß es, mehr als eine Bestätigung braucht er nicht (Aktionen::sms).
     * @param array<string,mixed> $in @return array{0:list<int>, 1:string}|null Nummern in nachrichten, Zusatz zur Meldung
     */
    public static function einzeln(\PraxisherzModul $k, array $in, int $termin, string $wer): ?array { return Aktionen::vonPraxis($in) ? self::praxis($k, [$termin], $wer, $in['weg'] ?? '') : null; }

    /**
     * Die Praxis hat gerade diese Termine eines Patienten abgesagt: Er erfährt es auf dem ersten Weg, der geht, sonst steht er in der Telefonliste. Gilt die Nummer am Termin, ist es dieselbe SMS
     * wie immer (Nachricht::senden, mit den Freigaben der Praxis). @param non-empty-list<int> $ids frühester zuerst @return array{0:list<int>, 1:string} wie einzeln()
     */
    public static function praxis(\PraxisherzModul $k, array $ids, string $wer, mixed $wunsch = ''): array {
        $termine = array_values(array_filter(array_map(static fn(int $i): ?array => Termine::eins($k, $i), $ids), static fn(?array $t): bool => $t !== null && $t['beginn'] > Zeit::jetzt()));
        if (!$termine) return [[], ''];                                                               // schon vorbei: Es gibt nichts mehr zu sagen
        $ids = array_column($termine, 'id'); $t = $termine[0];
        $weg = self::gewaehlt($k, $t, is_string($wunsch) ? $wunsch : '');
        $links = self::terminlinks($k, array_map(static fn(array $x): array => ['termin' => $x, 'weg' => $weg], $termine))['links'];
        $n = 0;
        if ($weg['weg'] === 'sms' && !$links && Kontakt::vonSelbst(Kontakt::sms($t))) try { $n = Nachricht::senden($k, $t['id'], 'absage', $wer, '', false, true, '', count($termine) > 1 ? Mehrere::absageText($k, Klaerung::gesagtAlle($termine)) : null); } catch (\InvalidArgumentException) { }
        $n = Ausfall::einzeln($k, $termine, $weg, $links, $n, $wer);
        return [$n ? [$n] : [], match ($weg['weg']) { 'liste' => 'Bitte anrufen: ' . $weg['grund'] . '. Der Patient steht in der Telefonliste.', 'mail' => 'Der Patient bekommt eine E-Mail.', default => '' }];
    }

    /**
     * Nachrichten und Zeilen für frisch abgesagte Termine (in der Schreibsperre; ausfall_termine steht schon). Mehrere Termine eines Patienten mit demselben Weg ergeben eine Nachricht.
     * @param list<array{termin:array<string,mixed>, person:int, weg:array{weg:string, an:string, grund:string}}> $liste @param array<int,true> $links aus terminlinks()
     * @param int $warten so lange (Sekunden) wartet eine Nachricht ohne Terminlink; mit ihm immer WARTEN, bis dahin soll ihn die Homepage bestätigt haben
     */
    public static function vormerken(\PraxisherzModul $k, int $ausfall, array $liste, string $weiter, string $wer, array $links = [], int $warten = self::WARTEN): void {
        usort($liste, static fn(array $a, array $b): int => [$a['termin']['beginn'], $a['termin']['id']] <=> [$b['termin']['beginn'], $b['termin']['id']]);
        $gruppen = [];
        foreach ($liste as $x) $gruppen[$x['person'] . '|' . $x['weg']['weg'] . '|' . $x['weg']['an']][] = $x;
        foreach ($gruppen as $g) {
            $ids = array_map(static fn(array $x): int => $x['termin']['id'], $g);
            $link = count($ids) === 1 && isset($links[$ids[0]]) && self::weiterFuer($g[0]['termin'], $weiter) === 'link' ? self::terminlink($k, $g[0]['termin'], $g[0]['weg'], $wer) : 0;
            if ($g[0]['weg']['weg'] !== 'liste') self::eintragen($k, $ids, $g[0]['weg']['weg'], $g[0]['weg']['an'], $wer, Zeit::jetzt() + ($link ? self::WARTEN : $warten), $link);
            if ($g[0]['weg']['weg'] === 'liste' || $weiter === 'wir') Telefonliste::setzen($ausfall, $g[0]['person'], $ids, $weiter === 'wir' ? 'Wir rufen an' : $g[0]['weg']['grund']);
        }
    }

    /** @param non-empty-list<int> $ids Termine, die sich diese Nachricht teilen, frühester zuerst */
    private static function eintragen(\PraxisherzModul $k, array $ids, string $weg, string $an, string $wer, int $ab, int $link = 0): void {
        Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, wer, ab, nummer, weg, takt, link) SELECT id, 'absage', fassung, 'wartet', CAST(? AS INTEGER), ?, CAST(? AS INTEGER), ?, ?, 'absage', CAST(? AS INTEGER) FROM termine WHERE id = ?",
            [Zeit::jetzt(), mb_substr($wer, 0, 120), $ab, $weg === 'sms' ? Nachricht::nummer($k, $an) : '', $weg, $link, $ids[0]]);
        $n = (int)Speicher::pdo()->lastInsertId();
        foreach ($ids as $id) Speicher::tun('UPDATE ausfall_termine SET nachricht = ? WHERE termin = ?', [$n, $id]);
        self::markeSetzen();
    }

    /** Termine, die diese Nachricht noch betrifft: weiter abgesagt, kein neuer Termin, und niemand hat es dem Patienten schon gesagt. @return list<int> frühester zuerst */
    private static function gilt(int $nachricht): array {
        return array_map('intval', array_column(Speicher::zeilen("SELECT t.id FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN telefonliste l ON l.id = x.zeile
            WHERE x.nachricht = ? AND x.behalten = 0 AND x.neu IS NULL AND t.stand = 'abgesagt' AND t.beginn > CAST(? AS INTEGER) AND (l.id IS NULL OR l.stand = 'offen') ORDER BY t.beginn, t.id", [$nachricht, Zeit::jetzt()]), 'id'));
    }

    /** So viele E-Mails dürfen in dieser Stunde noch in den Ausgang. */
    public static function mailPlatz(): int {
        $ab = [Zeit::jetzt() - 3600];
        return max(0, self::MAILS - Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE weg = 'mail' AND job <> '' AND stand <> 'zurueck' AND zeit > CAST(? AS INTEGER)", $ab) - Speicher::zahl("SELECT COUNT(*) FROM erinnerungen WHERE weg = 'mail' AND job <> '' AND stand <> 'zurueck' AND zeit > CAST(? AS INTEGER)", $ab));
    }

    /** Fällige Nachrichten in den Ausgang legen, frühester Termin zuerst, jede höchstens einmal: erst beansprucht, dann abgelegt. @return int so viele */
    public static function versenden(\PraxisherzModul $k): int {
        $o = 0; $voll = [];
        foreach (Speicher::zeilen("SELECT n.id, n.weg, n.link, MIN(t.beginn) AS beginn FROM nachrichten n JOIN ausfall_termine x ON x.nachricht = n.id JOIN termine t ON t.id = x.termin WHERE n.takt = 'absage' AND n.stand = 'wartet' AND n.job = '' AND n.ab > 0 AND n.ab <= CAST(? AS INTEGER) AND n.zeit > CAST(? AS INTEGER)
            GROUP BY n.id ORDER BY beginn, n.id", [Zeit::jetzt(), Sicherungshalt::bis()]) as $n) {
            if (isset($voll[$n['weg']])) continue;
            $id = (int)$n['id'];
            $ids = Speicher::schreiben(static function () use ($k, $id, $n): ?array {
                if (($n['weg'] === 'mail' ? self::mailPlatz() : ((int)$n['beginn'] > Zeit::jetzt() + 86400 ? Nachricht::platz(self::SPAETER) : Nachricht::platz())) < 1) return null;
                $ids = self::gilt($id);
                if (!$ids) { Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE id = ? AND job = '' AND stand = 'wartet'", [$id]); Terminlink::absageEndet($id); return []; }
                if (!Speicher::tun("UPDATE nachrichten SET job = ?, zeit = ? WHERE id = ? AND job = '' AND stand = 'wartet'", [self::ABGELEGT, Zeit::jetzt(), $id])) return [];
                if (count($ids) === 1) Termine::linkGeben($k, $ids[0], true);
                if ((int)$n['link'] && !Terminlink::inAbsage($k, (int)$n['link'])) Terminlink::absageEndet($id);      // die Homepage hat ihn nicht bestätigt: ohne ihn, und auch später gilt er nicht
                return $ids;
            });
            if ($ids === null) { $voll[$n['weg']] = true; continue; }
            if ($ids && self::ablegen($k, $id, (string)$n['weg'], $ids, (int)$n['link'])) $o++;
        }
        return $o;
    }

    /** @param non-empty-list<int> $ids */
    private static function ablegen(\PraxisherzModul $k, int $id, string $weg, array $ids, int $link): bool {
        try {
            $termine = array_map(static fn(int $t): array => (array)Termine::eins($k, $t), $ids);
            $w = $weg === 'mail' ? ['weg' => 'mail', 'an' => Kontakt::mail($termine[0], true)['mail'], 'grund' => ''] : self::weg($k, $termine[0]);
            if ($weg === 'sms') foreach (array_slice($termine, 1) as $t) if ($w['weg'] !== 'sms') $w = self::weg($k, $t);      // die Nummer steht vielleicht nur an einem der Termine (einWeg)
            if ($w['weg'] !== $weg || $w['an'] === '') throw new \RuntimeException('Der Weg gilt nicht mehr.');      // inzwischen geändert: abgleichen() nimmt den nächsten
            $a = Speicher::zeile('SELECT a.weiter, a.vertretung FROM ausfall_termine x JOIN ausfaelle a ON a.id = x.ausfall WHERE x.termin = ?', [$ids[0]]) ?? ['weiter' => 'anruf', 'vertretung' => ''];
            $weiter = self::weiterFuer($termine[0], (string)$a['weiter']);
            $eigen = $weiter === 'link' && count($ids) === 1 && self::mitLink($k, $termine[0]);
            $l = $weiter === 'link' && count($ids) === 1 && !$eigen ? Terminlink::inAbsage($k, $link) : null;
            $code = $eigen ? Aenderlink::code($k, $termine[0], true) : $l['adresse'] ?? '';
            $praxis = self::praxen(Oeffnung::paket($k))[$a['vertretung']] ?? null;
            $termine = Klaerung::gesagtAlle($termine);                                               // verlegt, ohne dass er es erfuhr: Es entfällt die Zeit, die er kennt
            if ($weg === 'mail') { $m = self::mail($k, $termine, $weiter, $code, $praxis, $l['bis'] ?? ''); $job = $k->mailSenden($w['an'], $m['betreff'], $m['text']); }
            else $job = $k->smsSenden($w['an'], self::text($k, $termine, $weiter, $code, $praxis), 0, max(300, min(14400, $termine[0]['beginn'] - Zeit::jetzt())));
            Speicher::tun('UPDATE nachrichten SET job = ?, nummer = ? WHERE id = ?', [$job, $weg === 'sms' ? Nachricht::nummer($k, $w['an']) : '', $id]);
            return true;
        } catch (\Throwable $e) {
            Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE id = ?", [$e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? mb_substr($e->getMessage(), 0, 300) : 'Nicht verschickt.', $id]);
            return false;
        }
    }

    /**
     * Was aus den Nachrichten wurde (stündliche Pflege und eigener Dienst): Scheitert ein Weg, der nächste. Kurz vor dem Termin ohne bestätigte Nachricht: Telefonliste. Geht sie dann doch
     * hinaus, bevor jemand anrief, verschwindet die Zeile wieder.
     */
    public static function abgleichen(\PraxisherzModul $k): void {
        $jetzt = Zeit::jetzt();
        if (!Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine')) return;
        Speicher::schreiben(static function () use ($k, $jetzt): void {
            Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE takt = 'absage' AND stand = 'wartet' AND job = ? AND zeit < CAST(? AS INTEGER)", [self::UNKLAR, self::ABGELEGT, $jetzt - self::UNKLAR_NACH]);
            $gruppen = [];
            foreach (Speicher::zeilen("SELECT x.termin, x.ausfall, x.nachricht, t.person, t.beginn, n.stand, n.weg, n.meldung, n.ab, n.wer, n.link, COALESCE(n.job, '') AS job FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN nachrichten n ON n.id = x.nachricht
                WHERE x.behalten = 0 AND x.neu IS NULL AND x.zeile IS NULL AND t.stand = 'abgesagt' AND COALESCE(n.stand, '') <> 'gesendet' ORDER BY t.beginn, t.id") as $z) $gruppen[$z['ausfall'] . '.' . $z['person'] . '.' . $z['nachricht']][] = $z;
            foreach ($gruppen as $g) {
                $z = $g[0]; $ids = array_map('intval', array_column($g, 'termin')); $weg = (string)($z['weg'] ?? 'sms');
                if ($z['stand'] === 'wartet') {
                    if ((int)$z['beginn'] - $jetzt > self::KNAPP || $jetzt < (int)$z['ab'] - self::WARTEN + self::FRUEHESTENS) continue;
                    $grund = self::NOCH[$weg];
                } elseif ($z['stand'] === 'fehler' && $z['meldung'] !== self::UNKLAR && $weg === 'sms' && $k->nachrichtenBereit()['mail'] && ($t = Termine::eins($k, $ids[0])) && !self::selbst($t) && ($m = Kontakt::mail($t, true)['mail']) !== '') {
                    self::eintragen($k, $ids, 'mail', $m, (string)$z['wer'], $jetzt, (int)$z['link']);
                    continue;
                } else $grund = $z['stand'] === 'fehler' || $z['job'] !== '' ? ($z['meldung'] === self::UNKLAR || $z['stand'] === 'zurueck' ? self::unklar($weg) : self::GESCHEITERT[$weg]) : self::NOCH[$weg];
                Telefonliste::setzen((int)$z['ausfall'], (int)$z['person'], $ids, $grund);
                if ($z['stand'] === 'fehler' && $z['meldung'] !== self::UNKLAR) Terminlink::absageEndet((int)$z['nachricht']);      // er hat den Link nie bekommen: Die Zeiten dafür sind wieder frei
            }
            foreach (Speicher::zeilen("SELECT l.id FROM telefonliste l WHERE l.stand = 'offen' AND l.grund IN (?, ?) AND l.versuche = 0 AND l.notiz = '' AND (l.ruft_login = '' OR l.ruft_seit < CAST(? AS INTEGER))
                AND NOT EXISTS(SELECT 1 FROM ausfall_termine x LEFT JOIN nachrichten n ON n.id = x.nachricht WHERE x.zeile = l.id AND COALESCE(n.stand, '') <> 'gesendet')", [...array_values(self::NOCH), $jetzt - Telefonliste::RUFT]) as $l) {
                Speicher::tun('UPDATE ausfall_termine SET zeile = NULL WHERE zeile = ?', [$l['id']]);
                Speicher::tun('DELETE FROM telefonliste WHERE id = ?', [$l['id']]);
            }
            // Hat schon jemand angerufen oder etwas notiert, bleibt die Zeile, mit dem Stand von jetzt
            foreach (Speicher::zeilen("SELECT l.id, MIN(n.stand) AS erster, MAX(n.stand) AS letzter, MIN(n.weg) AS weg, MAX(n.meldung) AS meldung FROM telefonliste l JOIN ausfall_termine x ON x.zeile = l.id JOIN nachrichten n ON n.id = x.nachricht WHERE l.stand = 'offen' AND l.grund IN (?, ?) GROUP BY l.id", array_values(self::NOCH)) as $l)
                if ($l['erster'] === $l['letzter'] && in_array($l['erster'], ['gesendet', 'fehler'], true)) Speicher::tun('UPDATE telefonliste SET grund = ? WHERE id = ?', [$l['erster'] === 'gesendet' ? self::HINAUS[$l['weg']] : ($l['meldung'] === self::UNKLAR ? self::unklar((string)$l['weg']) : self::GESCHEITERT[$l['weg']]), $l['id']]);
            if (self::wartet()) self::markeSetzen();                                                    // fehlt die Marke nach einem Absturz, setzt die stündliche Pflege sie nach
        });
    }

    private static function unklar(string $weg): string { return 'Nicht sicher, ob die ' . ($weg === 'mail' ? 'E-Mail' : 'SMS') . ' ankam'; }

    /** Dienst, jede Minute: Ergebnisse holen, verschicken, nachsehen. Wartet nichts mehr, legt er sich schlafen. @return int verschickt */
    public static function lauf(\PraxisherzModul $k): int {
        Nachricht::abgleichen($k);
        self::abgleichen($k);
        $n = self::versenden($k) + Klaerung::versenden($k);
        self::abgleichen($k);
        Anliegen::abgleichen($k);
        Speicher::schreiben(static function (): void {
            if (!Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE (takt = 'absage' AND stand = 'wartet') OR (klaerung = 1 AND stand IN ('wartet', 'fehler'))")) @unlink(self::marke());
        });
        return $n;
    }

    /** Eine angehaltene Nachricht, die nie im Ausgang lag, gilt doch wieder (in der Schreibsperre). Für wen, prüft gilt() beim Versand. Lag sie schon dort, nie noch einmal: Dann steht der Patient in der Telefonliste. */
    public static function doch(int $nachricht): void {
        if (Speicher::tun("UPDATE nachrichten SET stand = 'wartet', ab = MAX(ab, CAST(? AS INTEGER)), zeit = ? WHERE id = ? AND takt = 'absage' AND stand = 'zurueck' AND job = ''", [Zeit::jetzt(), Zeit::jetzt(), $nachricht])) self::markeSetzen();
    }

    /** Wartende Nachrichten, die für niemanden mehr gelten (Termin steht wieder, neuer Termin, Patient weiß Bescheid), anhalten; in der Schreibsperre. Was schon hinausgeht, bleibt. */
    public static function anhalten(\PraxisherzModul $k): void {
        foreach (Speicher::zeilen("SELECT id, job FROM nachrichten WHERE takt = 'absage' AND stand = 'wartet' AND job <> ?", [self::ABGELEGT]) as $n) if (!self::gilt((int)$n['id'])) {
            if ($n['job'] === '') $weg = Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE id = ? AND job = '' AND stand = 'wartet'", [$n['id']]);
            elseif ($weg = $k->nachrichtZurueck((string)$n['job'], true)) Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE id = ?", [$n['id']]);
            if ($weg) Terminlink::absageEndet((int)$n['id']);
        }
    }
}
