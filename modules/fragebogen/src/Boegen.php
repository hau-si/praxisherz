<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Fragebögen (Vorlagen) aus Bausteinen und die Prüfung der Antworten. Derselbe Aufbau geht an den Briefkasten (formular.js zeigt ihn an).
 * Bausteine: info (nur Text), janein, auswahl, mehrfach, skala (Zahlen, z. B. 0–5), text, textlang, datum, zahl, unterschrift.
 * „wenn“ zeigt einen Baustein nur, wenn die Antwort auf einen früheren passt. Wertung: Summe der Punkte (Skala-Wert, Punkte der Optionen)
 * mit Stufen („ab 10: mittlere Belastung“).
 */
final class Boegen {
    public const TYPEN = ['info' => 'Hinweistext', 'janein' => 'Ja/Nein', 'auswahl' => 'Auswahl (eine)', 'mehrfach' => 'Mehrfachauswahl', 'skala' => 'Skala (Zahlen)',
        'text' => 'Kurzer Text', 'textlang' => 'Langer Text', 'datum' => 'Datum', 'zahl' => 'Zahl', 'telefon' => 'Telefonnummer', 'email' => 'E-Mail-Adresse',
        'unterschrift' => 'Unterschrift', 'ergebnis' => 'Rechenfeld (nur für die Praxis)'] + Fachbaustein::TYPEN;
    /** Freie Eingaben und Zeichnung: Bedingungen darauf heißen „ausgefüllt“ (op gefuellt) oder „leer“ (formular.js rechnet gleich). */
    public const FREI = ['text', 'textlang', 'datum', 'zahl', 'telefon', 'email', 'zeichnung'];
    /** Geschlecht für Bedingungen (aus T2med: female, male, other, unknown). */
    public const GESCHLECHTER = ['w' => 'weiblich', 'm' => 'männlich', 'd' => 'divers'];
    /** Rechenfelder: Summe der Punkte gewählter Fragen (z. B. CAT), BMI aus Größe (cm) und Gewicht (kg), Packungsjahre aus Zigaretten je Tag und Jahren. */
    public const RECHNUNGEN = ['summe' => 'Summe der Punkte', 'bmi' => 'BMI aus Größe und Gewicht', 'packyears' => 'Packungsjahre (Zigaretten pro Tag ÷ 20 × Jahre)'];
    /** Eigener Eintrag in T2med für einzelne Fragen (sonst stehen sie im gemeinsamen Eintrag des Fragebogens); nur dokumentierte Eintragsarten. */
    public const EINTRAGSARTEN = ['freitext' => 'Eigener Freitext mit Überschrift', 'anamnese' => 'Anamnese', 'befund' => 'Befund'];
    /** Zahl-Fragen, aus denen ein Rechenfeld rechnet (je Rechnung zwei Felder des Bausteins). */
    public const RECHENFELDER = ['bmi' => ['groesse', 'gewicht'], 'packyears' => ['zig', 'jahre']];
    /** Felder, die übersetzt werden (Sprachfassungen). */
    public const UEBERSETZBAR = ['frage', 'hilfe', 'text', 'links', 'rechts', 'einheit', 'abschnitt'];
    public const MAX_BAUSTEINE = 80;
    /** Bedeutung einer Antwort für den Rechnungsversand der Kasse (Auswahlfrage, Feld versand = Liste je Antwort). */
/** Eintragstypen von T2med, die eine Frage bekommen kann (Angabe des Nutzers; nur diese, keine weiteren erfinden). */
    public const EINTRAEGE = ['familie' => 'Familienanamnese', 'sozial' => 'Sozialanamnese', 'alkohol' => 'Alkohol'];
    /** Kürzel dieser Karteikartentypen in T2med (Liste des Nutzers); gilt, solange die Praxis in den Einstellungen nichts gespeichert hat. */
    public const EINTRAG_VORGABE = ['familie' => 'fa', 'sozial' => 'soz', 'alkohol' => 'alc'];
    /** Kürzel eines Eintragstyps (Zeilenart) in T2med; Groß- und Kleinschreibung bleibt, wie die Praxis es eingibt. */
    public const EINTRAG = '/^[A-Za-z0-9ÄÖÜäöü]{1,10}$/uD';
    /** Steht vor jeder Antwort, die als eigener Eintragstyp in die Akte geht: Angabe des Patienten, nicht der Praxis. */
    public const VON_PATIENT = 'Pat: ';
    public const VERSAND = ['post' => 'Brief', 'postdup' => 'Brief mit Duplikat', 'emailsms' => 'E-Mail, Passwort per SMS', 'emailgeb' => 'E-Mail, Passwort ist das Geburtsdatum (schützt nicht vor Personen, die es kennen)',
        'email' => 'E-Mail, Passwort wie in der Kasse eingestellt'];
    /** Bedeutung einer Antwort für den Versand von Dokumenten (Befunde, Atteste; Feld dokversand = Liste je Antwort), geht ins Verzeichnis. */
    public const DOKVERSAND = ['mail' => 'Dokumente per E-Mail', 'nein' => 'Dokumente nur in der Praxis'];
    /** Bedeutung einer Antwort für die Einwilligung in den Versand per E-Mail (Feld einwilligung = Liste je Antwort), geht ins Verzeichnis. */
    public const EINWILLIGUNG = ['ja' => 'Willigt ein', 'nein' => 'Willigt nicht ein'];
    /** Felder der Einwilligungen (Liste je Antwort wie einwilligung) → Schlüssel in \PraxisherzDaten::FRAGEN. */
    public const EINW_FELDER = ['einwilligung' => 'email', 'einwilligung_sms' => 'sms', 'einwilligung_erinnerung' => 'erinnerung'];
    /** Für wen der Bogen ist (Feld versicherung des Bogens); mit einem ausgefüllten Bogen geht es ins Verzeichnis der Basis. */
    public const VERSICHERUNG = ['' => 'Alle Patienten', 'privat' => 'Privatpatienten', 'gesetzlich' => 'gesetzlich Versicherte'];
    /** Mitgelieferte Aufnahmebögen, in denen die Praxis noch nichts festgelegt hat. */
    public const MUSTER_VERSICHERUNG = ['privat' => 'privat', 'aufnahme' => 'gesetzlich', 'aufnahmelang' => 'gesetzlich'];

    /** Für wen ist der Bogen (Zeile aus alle()/eins())? '' = alle, null = noch nicht festgelegt. */
    public static function versicherung(array $b): ?string {
        $v = $b['daten']['versicherung'] ?? null;
        return is_string($v) && isset(self::VERSICHERUNG[$v]) ? $v : (self::MUSTER_VERSICHERUNG[(string)($b['muster'] ?? '')] ?? null);
    }

    /**
     * Fragt der Baustein nach Telefon oder E-Mail einer anderen Person (Notfallkontakt, Angehörige, Betreuer …)? Maßgeblich sind Frage, Kurztext und Kennung,
     * nicht der Hinweis darunter. Solche Angaben gehen nie als Kontakt des Patienten hinaus.
     */
    public static function fremderKontakt(array $b): bool {
        return preg_match('/notfall|dieser person|angehörig|kontaktperson|vertrauensperson|betreuer|bevollmächtig|ansprechpartner|hausarzt|hausärzt/iu', ($b['frage'] ?? '') . ' ' . ($b['kurz'] ?? '') . ' ' . ($b['id'] ?? '')) === 1;
    }

    /** Zählt dieser Baustein als Datenschutz-Unterschrift? Im Editor festgelegt (Feld datenschutz), sonst wenn die Frage „Datenschutz“ enthält. */
    public static function zaehltDatenschutz(array $b): bool {
        return ($b['typ'] ?? '') === 'unterschrift' && (is_bool($b['datenschutz'] ?? null) ? $b['datenschutz'] : preg_match('/datenschutz/iu', (string)($b['frage'] ?? '')) === 1);
    }

    public static function text(mixed $w, int $max, bool $zeilen = false): string {
        $w = is_string($w) ? trim($w) : (is_int($w) || is_float($w) ? (string)$w : '');
        if (!mb_check_encoding($w, 'UTF-8')) throw new \InvalidArgumentException('Ungültige Zeichen im Text.');
        $w = (string)preg_replace($zeilen ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', $zeilen ? '' : ' ', str_replace("\r\n", "\n", $w));
        if (mb_strlen($w) > $max) throw new \InvalidArgumentException('Ein Text ist zu lang (höchstens ' . $max . ' Zeichen).');
        return $w;
    }

    /** Fragebogen prüfen und vereinheitlichen. Wirft InvalidArgumentException mit verständlicher Meldung. */
    public static function pruefen(array $d): array {
        $roh = is_array($d['bausteine'] ?? null) ? array_values($d['bausteine']) : [];
        if (!$roh) throw new \InvalidArgumentException('Der Fragebogen braucht mindestens einen Baustein.');
        if (count($roh) > self::MAX_BAUSTEINE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_BAUSTEINE . ' Bausteine je Fragebogen.');
        $aus = [];
        $ids = [];
        foreach ($roh as $i => $b) {
            if (!is_array($b)) throw new \InvalidArgumentException('Baustein ' . ($i + 1) . ' ist ungültig.');
            $nr = 'Baustein ' . ($i + 1);
            $typ = (string)($b['typ'] ?? '');
            if (!isset(self::TYPEN[$typ])) throw new \InvalidArgumentException($nr . ': unbekannte Art.');
            $id = (string)($b['id'] ?? '');
            if (!preg_match('/^[a-z][a-z0-9]{0,11}$/D', $id) || isset($ids[$id])) $id = 'b' . ($i + 1) . substr(bin2hex(random_bytes(2)), 0, 3);
            $n = ['id' => $id, 'typ' => $typ, 'frage' => self::text($b['frage'] ?? '', 300)];
            if ($typ === 'info') {
                $n['text'] = self::text($b['text'] ?? '', 6000, true);
                if ($n['frage'] === '' && $n['text'] === '') throw new \InvalidArgumentException($nr . ': Text fehlt.');
            } elseif ($n['frage'] === '') {
                throw new \InvalidArgumentException($nr . ': Die Frage fehlt.');
            }
            $hilfe = self::text($b['hilfe'] ?? '', 300);
            if ($hilfe !== '') $n['hilfe'] = $hilfe;
            if ($typ !== 'info' && $typ !== 'ergebnis') $n['pflicht'] = ($b['pflicht'] ?? false) === true || ($b['pflicht'] ?? '') === '1';
            // Datenschutz-Unterschrift nur, wenn jemand den Haken gesetzt oder entfernt hat; sonst entscheidet der Wortlaut (zaehltDatenschutz)
            if ($typ === 'unterschrift' && is_bool($b['datenschutz'] ?? null)) $n['datenschutz'] = $b['datenschutz'];
            // Vertrag über Leistungen aus der Liste der Kasse, freiwillig mit Betrag und Zeitraum (Vertrag.php)
            if ($typ === 'unterschrift') $n += Vertrag::pruefen($b, $nr);
            // Abrechnung über die Verrechnungsstelle an Ja/Nein-Fragen ebenso (Abrechnung::zaehlt); an Auswahlfragen siehe unten
            if ($typ === 'janein' && is_bool($b[Abrechnung::FELD] ?? null)) $n[Abrechnung::FELD] = $b[Abrechnung::FELD];
            $ein = is_array($b['eintrag'] ?? null) ? $b['eintrag'] : [];
            if ($typ !== 'info' && $typ !== 'unterschrift' && isset(self::EINTRAGSARTEN[(string)($ein['art'] ?? '')])) {
                $ueber = self::text($ein['titel'] ?? '', 21);
                if ($ueber !== '' && !preg_match('/^[\p{L}\p{N} ._\/-]{1,20}$/uD', $ueber)) throw new \InvalidArgumentException($nr . ': Überschrift des Eintrags: höchstens 20 Buchstaben, Ziffern oder Leerzeichen.');
                if ($ueber === '' && $ein['art'] === 'freitext') throw new \InvalidArgumentException($nr . ': Für einen eigenen Freitext-Eintrag bitte die Überschrift eintragen (z. B. Rauchen).');
                $n['eintrag'] = ['art' => (string)$ein['art'], 'titel' => $ueber];
            }
            if ($typ !== 'info') {
                // Akteneintrag: kurzer Text statt der Frage; „akte“ = false lässt die Antwort im Eintrag weg (Unterschriften nie).
                $kurz = self::text($b['kurz'] ?? '', 60);
                if ($kurz !== '') $n['kurz'] = $kurz;
                $n['akte'] = $typ !== 'unterschrift' && ($b['akte'] ?? true) !== false && ($b['akte'] ?? '') !== '0';
                // Eigener Eintragstyp in T2med (nur die festen Arten aus EINTRAEGE): Die Antwort wird ein eigener Eintrag mit „Pat:“ davor.
                $eintrag = is_string($b['eintrag'] ?? null) ? $b['eintrag'] : '';
                if ($eintrag !== '' && $typ !== 'unterschrift' && $typ !== 'ergebnis') {
                    if (!isset(self::EINTRAEGE[$eintrag])) throw new \InvalidArgumentException('Baustein ' . ($i + 1) . ': unbekannter Eintragstyp für T2med.');
                    $n['eintrag'] = $eintrag;
                }
            }
            // Nur für bestimmte Patienten (Geschlecht, Alter aus T2med): wird beim Einladen auf dem Praxisserver entschieden.
            $nur = is_array($b['nur'] ?? null) ? $b['nur'] : [];
            $g = array_values(array_intersect(array_keys(self::GESCHLECHTER), array_map('strval', is_array($nur['geschlecht'] ?? null) ? $nur['geschlecht'] : [])));
            $amin = is_numeric($nur['alter_min'] ?? null) ? max(0, min(120, (int)$nur['alter_min'])) : null;
            $amax = is_numeric($nur['alter_max'] ?? null) ? max(0, min(120, (int)$nur['alter_max'])) : null;
            if ($amin !== null && $amax !== null && $amin > $amax) throw new \InvalidArgumentException($nr . ': Das Mindestalter ist größer als das Höchstalter.');
            if ($g && count($g) < 3 || $amin !== null || $amax !== null) $n['nur'] = array_filter(['geschlecht' => $g ?: null, 'alter_min' => $amin, 'alter_max' => $amax], static fn($x) => $x !== null);
            // Versicherung und Vertretung (Wege): ebenso beim Einladen entschieden; „immer bei Privat“ warnt nur, wenn jemand die Frage dort abschaltet.
            if ($weg = Wege::nur($nur)) $n['nur'] = ($n['nur'] ?? []) + $weg;
            if (($b['immer_privat'] ?? false) === true) $n['immer_privat'] = true;
            // Mit dieser Frage beginnt ein Abschnitt; der Patient sieht seinen Namen über den Fragen (Gliederung::fuerPatient).
            if (($abschnitt = trim(self::text($b['abschnitt'] ?? '', 40))) !== '') $n['abschnitt'] = $abschnitt;
            if ($typ === 'auswahl' || $typ === 'mehrfach') {
                $opt = [];
                foreach (array_slice(is_array($b['optionen'] ?? null) ? $b['optionen'] : [], 0, 31) as $o) {
                    $t = self::text(is_array($o) ? ($o['text'] ?? '') : $o, 120);
                    if ($t === '') continue;
                    $p = is_array($o) && is_numeric($o['punkte'] ?? null) ? max(-99, min(99, (int)$o['punkte'])) : 0;
                    $kurzOpt = is_array($o) ? self::text($o['kurz'] ?? '', 40) : '';
                    // „allein“ (z. B. „Nichts davon“): wählt bei Mehrfachauswahl die anderen Antworten ab und umgekehrt
                    $opt[] = ['text' => $t, 'punkte' => $p] + ($kurzOpt !== '' ? ['kurz' => $kurzOpt] : []) + ($typ === 'mehrfach' && is_array($o) && ($o['allein'] ?? false) === true ? ['allein' => true] : []);
                }
                if (count($opt) < ($typ === 'mehrfach' ? 1 : 2) || count($opt) > 30) throw new \InvalidArgumentException($nr . ': ' . ($typ === 'mehrfach' ? '1' : '2') . ' bis 30 Antwortmöglichkeiten nötig.');
                $n['optionen'] = $opt;
                // „Sonstiges“ mit Textfeld: Die Antwort ist dann ein Text (Auswahl) bzw. ein Text am Ende der Liste (Mehrfachauswahl).
                if (!empty($b['sonstiges'])) $n['sonstiges'] = true;
                // Freie Wochen der Lehrpraxis: die Antwortmöglichkeiten setzt Lehranmeldung::einsetzen beim Anlegen der Einladung ein.
                // Zusatzwerte zur Blutabnahme: Den ganzen Baustein ersetzt Laborwahl::einsetzen beim Anlegen der Einladung.
                if ($typ === 'mehrfach' && in_array($b['quelle'] ?? '', [Lehranmeldung::QUELLE, Laborwahl::QUELLE], true)) $n['quelle'] = $b['quelle'];
                // Rechnungsversand: je Antwort '' | post | postdup | email; die Wahl des Patienten geht an die Kasse.
                if ($typ === 'auswahl' && is_array($b['versand'] ?? null)) {
                    $vs = [];
                    foreach (array_keys($opt) as $oi) $vs[] = isset(self::VERSAND[(string)($b['versand'][$oi] ?? '')]) ? (string)$b['versand'][$oi] : '';
                    if (array_filter($vs)) $n['versand'] = $vs;
                }
                // Dokumentenversand und Einwilligung in den Versand per E-Mail: je Antwort eine Bedeutung, geht ins Verzeichnis der Basis.
                foreach (['dokversand' => self::DOKVERSAND] + array_fill_keys([...array_keys(self::EINW_FELDER), Abrechnung::FELD], self::EINWILLIGUNG) as $feld => $erlaubt) {
                    if ($typ !== 'auswahl' || !is_array($b[$feld] ?? null)) continue;
                    $vs = [];
                    foreach (array_keys($opt) as $oi) $vs[] = isset($erlaubt[(string)($b[$feld][$oi] ?? '')]) ? (string)$b[$feld][$oi] : '';
                    if (array_filter($vs)) $n[$feld] = $vs;
                }
                // Vorbelegte Antwort (der Patient kann sie ändern); geht mit an den Briefkasten.
                if ($typ === 'auswahl' && is_numeric($b['vorwahl'] ?? null) && (int)$b['vorwahl'] >= 0 && (int)$b['vorwahl'] < count($opt)) $n['vorwahl'] = (int)$b['vorwahl'];
            }
            $n = Kurzfassung::felder($b, $n);      // für den Arzt hervorheben
            // Sofortiger Stopp-Hinweis beim Patienten, sobald er ein Warnzeichen der Stufe „Patient und Praxis“ antippt (Warnzeichen::stopp)
            if (($n['arzt'] ?? '') === 'warnzeichen' && in_array($typ, Warnzeichen::STOPP_TYPEN, true) && isset(Warnzeichen::STOPP[(string)($b['stopp'] ?? '')])) $n['stopp'] = (string)$b['stopp'];
            if ($typ === 'skala') {
                $min = is_numeric($b['min'] ?? null) ? (int)$b['min'] : 0;
                $max = is_numeric($b['max'] ?? null) ? (int)$b['max'] : 5;
                if ($min < 0 || $max > 10 || $max - $min < 1) throw new \InvalidArgumentException($nr . ': Skala von 0 bis höchstens 10.');
                $n += ['min' => $min, 'max' => $max, 'links' => self::text($b['links'] ?? '', 80), 'rechts' => self::text($b['rechts'] ?? '', 80)];
            }
            if (Fachbaustein::ist($typ)) $n = Fachbaustein::felder($b, $n, $nr);
            if ($typ === 'ergebnis') {
                $art = (string)($b['rechnung'] ?? 'summe');
                if (!isset(self::RECHNUNGEN[$art])) throw new \InvalidArgumentException($nr . ': unbekannte Rechnung.');
                $n['rechnung'] = $art;
                $vorher = [];
                foreach ($aus as $vor) $vorher[$vor['id']] = $vor;
                if ($art === 'summe') {
                    $ids = array_values(array_filter(array_map('strval', is_array($b['felder'] ?? null) ? $b['felder'] : []), static fn($x) => isset($vorher[$x]) && in_array($vorher[$x]['typ'], ['skala', 'auswahl', 'mehrfach', 'zahl', 'janein'], true)));
                    if (!$ids) throw new \InvalidArgumentException($nr . ': Bitte die Fragen wählen, deren Punkte zusammengezählt werden.');
                    $n['felder'] = $ids;
                } else {
                    foreach (self::RECHENFELDER[$art] as $f) {
                        $id = (string)($b[$f] ?? '');
                        if (!isset($vorher[$id]) || $vorher[$id]['typ'] !== 'zahl') throw new \InvalidArgumentException($nr . ($art === 'bmi' ? ': Für den BMI bitte die Zahl-Fragen für Größe (cm) und Gewicht (kg) wählen.'
                            : ': Für die Packungsjahre bitte die Zahl-Fragen für Zigaretten pro Tag und Jahre wählen.'));
                        $n[$f] = $id;
                    }
                }
                $stufen = [];
                foreach (array_slice(is_array($b['stufen'] ?? null) ? $b['stufen'] : [], 0, 10) as $st) {
                    if (!is_array($st) || !is_numeric($st['ab'] ?? null)) continue;
                    $t = self::text($st['text'] ?? '', 80);
                    if ($t !== '') $stufen[] = ['ab' => (float)$st['ab'] == (int)$st['ab'] ? (int)$st['ab'] : (float)$st['ab'], 'text' => $t];
                }
                usort($stufen, static fn($x, $y) => $x['ab'] <=> $y['ab']);
                $n['stufen'] = $stufen;
            }
            if ($typ === 'zahl') {
                foreach (['min', 'max'] as $g) if (is_numeric($b[$g] ?? null) && ($b[$g] ?? '') !== '') $n[$g] = (float)$b[$g] == (int)$b[$g] ? (int)$b[$g] : (float)$b[$g];
                $e = self::text($b['einheit'] ?? '', 20);
                if ($e !== '') $n['einheit'] = $e;
                // Bedeutung für T2med (Vorbereitung): Körpergröße in cm bzw. Gewicht in kg; später als Messwert übertragbar.
                $t2 = (string)($b['t2med'] ?? '');
                if ($t2 !== '' && !isset(self::T2MED[$t2])) throw new \InvalidArgumentException($nr . ': Unbekannte Angabe „In T2med als“.');
                if ($t2 !== '') $n['t2med'] = $t2;
            }
            $wenn = $b['wenn'] ?? null;
            if (is_array($wenn) && (string)($wenn['id'] ?? '') !== '') {
                $ziel = null;
                foreach ($aus as $vor) if ($vor['id'] === (string)$wenn['id']) $ziel = $vor;
                if (!$ziel) throw new \InvalidArgumentException($nr . ': Die Bedingung muss sich auf eine frühere Frage beziehen.');
                $wert = $wenn['wert'] ?? '';
                if (in_array($ziel['typ'], self::FREI, true)) {
                    // Freie Eingaben (Text, Zahl, Datum …): Bedingung „ausgefüllt“ oder „leer“ statt eines Werts.
                    $op = (string)($wenn['op'] ?? '');
                    if (!in_array($op, ['gefuellt', 'leer'], true)) throw new \InvalidArgumentException($nr . ': Bedingungen gehen nur nach Ja/Nein, Auswahl oder Skala – bei freien Eingaben nur „nicht leer“ oder „leer“.');
                    $n['wenn'] = ['id' => $ziel['id'], 'op' => $op];
                    $ids[$id] = true;
                    $aus[] = $n;
                    continue;
                }
                if ($ziel['typ'] === 'janein') {
                    if (!in_array($wert, ['ja', 'nein'], true)) throw new \InvalidArgumentException($nr . ': Bedingung „ja“ oder „nein“.');
                } elseif (in_array($ziel['typ'], ['auswahl', 'mehrfach'], true)) {
                    if (!is_numeric($wert) || (int)$wert < 0 || (int)$wert >= count($ziel['optionen'])) throw new \InvalidArgumentException($nr . ': Bedingung passt zu keiner Antwort.');
                    $wert = (int)$wert;
                } elseif ($ziel['typ'] === 'skala') {
                    if (!is_numeric($wert)) throw new \InvalidArgumentException($nr . ': Bedingung braucht eine Zahl.');
                    $wert = (int)$wert;
                } elseif ($ziel['typ'] === 'rauchen') {
                    $wert = Fachbaustein::bedingung($ziel, $wert) ?? throw new \InvalidArgumentException($nr . ': Bedingung passt zu keiner Antwort.');
                } else {
                    throw new \InvalidArgumentException($nr . ': Bedingungen gehen nur nach Ja/Nein, Auswahl oder Skala.');
                }
                $n['wenn'] = ['id' => $ziel['id'], 'wert' => $wert];
            }
            $ids[$id] = true;
            $aus[] = $n;
        }
        $stufen = [];
        foreach (array_slice(is_array($d['wertung']['stufen'] ?? null) ? $d['wertung']['stufen'] : [], 0, 10) as $s) {
            if (!is_array($s) || !is_numeric($s['ab'] ?? null)) continue;
            $t = self::text($s['text'] ?? '', 80);
            if ($t !== '') $stufen[] = ['ab' => (int)$s['ab'], 'text' => $t];
        }
        usort($stufen, static fn($a, $b) => $a['ab'] <=> $b['ab']);
        $wertung = ($d['wertung']['aktiv'] ?? false) === true || ($d['wertung']['aktiv'] ?? '') === '1' ? ['aktiv' => true, 'stufen' => $stufen] : ['aktiv' => false, 'stufen' => $stufen];
        $kuerzel = strtoupper(self::text($d['kuerzel'] ?? 'FB', 10));
        if (!preg_match('/^[A-Z0-9ÄÖÜ]{1,10}$/uD', $kuerzel)) throw new \InvalidArgumentException('Das Kürzel für die Akte: 1 bis 10 Buchstaben oder Ziffern.');
        $bogen = ['einleitung' => self::text($d['einleitung'] ?? '', 3000, true), 'bausteine' => $aus, 'wertung' => $wertung, 'kuerzel' => $kuerzel,
            'akte' => ($d['akte'] ?? true) !== false && ($d['akte'] ?? '') !== '0'];
        $bogen['symbol'] = self::symbolGueltig($d['symbol'] ?? null) ? $d['symbol'] : self::SYMBOL_VORGABE;
        $farbe = $d['farbe'] ?? 0;
        $bogen['farbe'] = (is_int($farbe) || (is_string($farbe) && ctype_digit($farbe))) && (int)$farbe >= 0 && (int)$farbe <= self::FARBEN ? (int)$farbe : 0;
        $kategorie = Auswahl::kategorieText($d['kategorie'] ?? '');
        if ($kategorie !== '') $bogen['kategorie'] = $kategorie;      // Ordnung der Kacheln beim Einladen; leer = Kategorie des Musters bzw. „Weitere“
        if (is_string($d['versicherung'] ?? null) && isset(self::VERSICHERUNG[$d['versicherung']])) $bogen['versicherung'] = $d['versicherung'];   // fehlt = noch nicht festgelegt
        if (($d['anrede'] ?? '') === 'du') $bogen['anrede'] = 'du';      // E-Mail, SMS und feste Hinweise in Du-Form (Lehrpraxis); fehlt = Sie
        // Kurzfragebogen vor Rückruf oder Termin: am Anliegen im Telefon wählbar, mit eigenem SMS-Text; link_tage = so lange gilt der Link (fehlt = Einstellung)
        if (in_array($d['kurzbogen'] ?? false, [true, '1'], true)) $bogen['kurzbogen'] = true;
        if (is_numeric($d['link_tage'] ?? null) && (int)$d['link_tage'] >= 1 && (int)$d['link_tage'] <= 90) $bogen['link_tage'] = (int)$d['link_tage'];
        if ($faelle = Wege::faelle($d['faelle'] ?? null)) $bogen['faelle'] = $faelle;      // Titel und Einleitung je Fall
        $bogen['sprachen'] = self::sprachenPruefen(is_array($d['sprachen'] ?? null) ? $d['sprachen'] : [], $bogen);
        return $bogen;
    }

    /**
     * Symbole zur Wahl im Editor (Entwurf C, Wahl des Nutzers 10.12.2026): aus den Symbolen der Basis; ein Symbol, das eine ältere Basis noch nicht kennt,
     * bietet der Editor nicht an. Farbe 1–20 = Farben der Basis (pf-1 … pf-20), 0 = Vorgabe.
     */
    public const SYMBOLE = ['Medizin' => ['herz', 'puls', 'lunge', 'magen', 'niere', 'gehirn', 'knochen', 'tropfen', 'spritze', 'tablette', 'virus', 'thermometer', 'schmerz',
            'waage', 'ernaehrung', 'bewegung', 'schlaf', 'rauchen', 'glas', 'stimmung', 'kind', 'reise', 'schutz', 'arzt'],
        'Sonographie' => ['sono-abdomen', 'sono-schilddruese', 'sono-echo', 'sono-carotis', 'sono-venen'],
        'Allgemein' => ['dokument', 'checkliste', 'unterschrift', 'person', 'team', 'kalender', 'sprache', 'stern', 'info', 'euro']];
    public const SYMBOL_VORGABE = 'dokument';
    public const FARBEN = 20;

    /** Symbol der mitgelieferten Muster, solange im Bogen keines gewählt ist (auch für vorhandene Installationen). */
    public const MUSTER_SYMBOL = ['aufnahme' => 'checkliste', 'aufnahmelang' => 'checkliste', 'datenschutz' => 'schutz', 'checkup' => 'puls', 'cat' => 'lunge',
        'privat' => 'euro', 'rgversand' => 'euro', 'lehrpraxis' => 'kalender', 'reise' => 'reise', 'kopfschmerz' => 'schmerz', 'act' => 'lunge', 'dmpasthma' => 'lunge', 'dmpcopd' => 'lunge',
        'dmpkhk' => 'herz', 'dmpdm2' => 'tropfen', 'dmposteo' => 'knochen', 'vertretung' => 'checkliste', 'einwilligung' => 'unterschrift', 'blutabnahme' => 'tropfen',
        'kurzatem' => 'thermometer', 'kurzharn' => 'niere', 'kurzruecken' => 'knochen', 'kurzmagen' => 'magen', 'kurzdruck' => 'puls', 'kurzandere' => 'arzt'];

    /** Gewähltes Symbol und Farbe eines Bogens (Zeile aus alle()/eins()). */
    public static function aussehen(array $b): array {
        $d = $b['daten'] ?? [];
        $sym = self::symbolGueltig($d['symbol'] ?? null) ? $d['symbol'] : (self::MUSTER_SYMBOL[(string)($b['muster'] ?? '')] ?? self::SYMBOL_VORGABE);
        return ['symbol' => $sym, 'farbe' => max(0, min(self::FARBEN, (int)($d['farbe'] ?? 0)))];
    }

    public static function symbolGueltig(mixed $s): bool {
        if (!is_string($s)) return false;
        foreach (self::SYMBOLE as $liste) if (in_array($s, $liste, true)) return true;
        return false;
    }

    /** Sprachen der Sprachfassungen (Bedienwörter dazu stehen in formular.js). */
    public const SPRACHEN = ['en' => 'English', 'tr' => 'Türkçe', 'ar' => 'العربية', 'ru' => 'Русский', 'uk' => 'Українська', 'pl' => 'Polski', 'ro' => 'Română',
        'fr' => 'Français', 'it' => 'Italiano', 'es' => 'Español'];

    public const SPRACHEN_DE = ['en' => 'Englisch', 'tr' => 'Türkisch', 'ar' => 'Arabisch', 'ru' => 'Russisch', 'uk' => 'Ukrainisch', 'pl' => 'Polnisch', 'ro' => 'Rumänisch',
        'fr' => 'Französisch', 'it' => 'Italienisch', 'es' => 'Spanisch', 'de' => 'Deutsch'];

    /**
     * Sprachfassungen prüfen: je Sprache Einleitung und je Baustein die übersetzbaren Felder und Optionen; unbekannte Bausteine fallen weg.
     * @return array<string, array{einleitung:string, bausteine:array<string,array>}>
     */
    public static function sprachenPruefen(array $roh, array $bogen): array {
        $aus = [];
        $ids = [];
        foreach ($bogen['bausteine'] as $b) $ids[$b['id']] = $b;
        $pvs = Abrechnung::hinweise($bogen['bausteine']);
        foreach ($roh as $code => $sp) {
            if (!isset(self::SPRACHEN[$code]) || !is_array($sp)) continue;
            $bs = [];
            foreach (is_array($sp['bausteine'] ?? null) ? $sp['bausteine'] : [] as $id => $t) {
                if (!isset($ids[$id]) || !is_array($t)) continue;
                $x = [];
                foreach (self::UEBERSETZBAR as $f) {
                    $w = self::text($t[$f] ?? '', $f === 'text' ? 6000 : 300, $f === 'text');
                    if ($w !== '' && !Abrechnung::luecke($w) && !($f === 'text' && isset($pvs[$id]) && Abrechnung::leer($w))) $x[$f] = $w;      // ohne eigenen Text gilt der deutsche
                }
                if (($namen = count(Fachbaustein::bezeichnungen($ids[$id]))) > 0 && is_array($t['optionen'] ?? null)) {
                    $x['optionen'] = array_map(static fn($o) => self::text($o, 120), array_slice(array_values($t['optionen']), 0, $namen));
                }
                if ($x) $bs[$id] = $x;
            }
            $aus[$code] = ['titel' => self::text($sp['titel'] ?? '', 80), 'einleitung' => self::text($sp['einleitung'] ?? '', 3000, true), 'bausteine' => $bs];
            if ($faelle = array_intersect_key(Wege::faelle($sp['faelle'] ?? null), $bogen['faelle'] ?? [])) $aus[$code]['faelle'] = $faelle;
        }
        return $aus;
    }

    // ---- Antworten -----------------------------------------------------------------------------------------------------------

    /** Beide Bedingungen müssen passen: „wenn“ aus dem Editor und „und“ (setzt nur Wege bei „Patient fragen“). */
    public static function sichtbar(array $b, array $antworten): bool {
        return (!isset($b['wenn']) || self::bedingung($b['wenn'], $antworten)) && (!isset($b['und']) || self::bedingung($b['und'], $antworten));
    }

    private static function bedingung(array $wenn, array $antworten): bool {
        $w = $antworten[$wenn['id']] ?? null;
        if (isset($wenn['op'])) {
            $voll = is_array($w) ? !empty($w['striche']) : $w !== null && trim((string)$w) !== '';
            return $wenn['op'] === 'leer' ? !$voll : $voll;
        }
        if ($w === null) return false;
        if (is_array($w) && isset($w['status'])) return $w['status'] === $wenn['wert'];      // Rauchen
        if (is_string($w) && is_int($wenn['wert'])) return false;     // eigener Text bei „Sonstiges“ ist keine Antwortnummer
        return is_array($w) ? in_array($wenn['wert'], $w, true) : (string)$w === (string)$wenn['wert'];
    }

    /** Freie Eingaben: Eine ungültige Eingabe hier ist ein Tippfehler des Patienten, kein Zeichen für ein verändertes Paket. */
    private const FREIFELDER = ['text', 'textlang', 'datum', 'zahl', 'telefon', 'email'];

    /**
     * Antworten des Patienten gegen den Fragebogen prüfen (alles, was nicht passt, wird verworfen bzw. führt zur Ablehnung).
     * Unterschriften: PNG als data:-Adresse, höchstens 200 KB. @return array<string,mixed>
     */
    public static function antwortenPruefen(array $bogen, mixed $roh, ?array &$unklar = null): array {
        // Mit $unklar (als Feld übergeben) verwirft eine einzelne ungültige Eingabe in einem Freifeld nicht den ganzen Bogen:
        // Sie wird nicht übernommen und steht mit dem eingegebenen Text in $unklar („bitte prüfen“). Ohne $unklar wie bisher streng.
        $nachsichtig = is_array($unklar);
        if (!is_array($roh)) throw new \InvalidArgumentException('Antworten fehlen.');
        $aus = [];
        foreach ($bogen['bausteine'] as $b) {
            if ($b['typ'] === 'info' || $b['typ'] === 'ergebnis' || !self::sichtbar($b, $aus)) continue;
            $w = $roh[$b['id']] ?? null;
            if ($w === null || $w === '' || $w === []) continue;
            if (Fachbaustein::ist($b['typ'])) {
                $f = Fachbaustein::antwort($b, $w);
                if ($f === null && !$nachsichtig) throw new \InvalidArgumentException('Antwort auf „' . mb_substr($b['frage'], 0, 40) . '“ ist ungültig.');
                if ($f === null) $unklar[$b['id']] = Fachbaustein::roh($w); elseif ($f) $aus[$b['id']] = $f;
                continue;
            }
            $ok = match ($b['typ']) {
                'janein' => in_array($w, ['ja', 'nein'], true),
                'auswahl' => is_int($w) && $w >= 0 && $w < count($b['optionen']) || is_string($w) && self::sonstigesGueltig($b, $w),
                'mehrfach' => is_array($w) && array_is_list($w) && count($w) === count(array_unique($w, SORT_REGULAR))
                    && count(array_filter($w, 'is_string')) <= 1
                    && !array_filter($w, static fn($x) => is_string($x) ? !self::sonstigesGueltig($b, $x) : !is_int($x) || $x < 0 || $x >= count($b['optionen'])),
                'skala' => is_int($w) && $w >= $b['min'] && $w <= $b['max'],
                'text' => is_string($w) && mb_check_encoding($w, 'UTF-8') && mb_strlen($w) <= 300,
                'textlang' => is_string($w) && mb_check_encoding($w, 'UTF-8') && mb_strlen($w) <= 3000,
                'datum' => is_string($w) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $w) && checkdate((int)substr($w, 5, 2), (int)substr($w, 8, 2), (int)substr($w, 0, 4)),
                'zahl' => is_string($w) && preg_match('/^-?\d{1,7}([.,]\d{1,3})?$/D', $w),
                'telefon' => is_string($w) && preg_match('/^\+?[0-9 ()\/.-]{6,30}$/D', $w) && strlen((string)preg_replace('/\D/', '', $w)) >= 6,
                'email' => is_string($w) && strlen($w) <= 254 && filter_var($w, FILTER_VALIDATE_EMAIL) !== false,
                'unterschrift' => is_string($w) && strlen($w) <= 280000 && str_starts_with($w, 'data:image/png;base64,') && self::png($w) !== null,
                default => false,
            };
            if (!$ok && $nachsichtig && is_string($w) && in_array($b['typ'], self::FREIFELDER, true)) {
                $text = mb_check_encoding($w, 'UTF-8') ? $w : '';
                $unklar[$b['id']] = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text)), 0, 200);
                continue;
            }
            if (!$ok) throw new \InvalidArgumentException('Antwort auf „' . mb_substr($b['frage'], 0, 40) . '“ ist ungültig.');
            if (is_string($w) && in_array($b['typ'], ['text', 'textlang', 'telefon', 'email'], true)) $w = trim((string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $w));
            if (is_string($w) && $b['typ'] === 'auswahl') $w = self::sonstigesSauber($w);
            if ($b['typ'] === 'mehrfach') {
                $text = array_values(array_filter($w, 'is_string'));
                $w = array_values(array_filter($w, 'is_int'));
                sort($w);
                // „Nichts davon“ neben anderen Antworten (älterer Briefkasten): Die anderen gelten, ein Warnzeichen geht nie verloren
                $andere = array_values(array_filter($w, static fn($x) => !isset($b['optionen'][$x]['allein'])));
                if ($andere || $text) $w = $andere;
                elseif (count($w) > 1) $w = [$w[0]];
                if ($text) $w[] = self::sonstigesSauber($text[0]);
            }
            $aus[$b['id']] = $w;
        }
        foreach ($bogen['bausteine'] as $b) {
            if (($b['pflicht'] ?? false) && self::sichtbar($b, $aus) && (!array_key_exists($b['id'], $aus) || Fachbaustein::ist($b['typ']) && !Fachbaustein::vollstaendig($b, $aus[$b['id']])) && !isset($unklar[$b['id']])) throw new \InvalidArgumentException('Pflichtfrage „' . mb_substr($b['frage'], 0, 40) . '“ fehlt.');
        }
        return $aus;
    }

    /** Wort vor dem eigenen Text des Patienten bei „Sonstiges“ (Ansicht, PDF, Akte). */
    public const SONSTIGES = 'Sonstiges';
    public const SONSTIGES_MAX = 300;

    /** Eigener Text bei „Sonstiges“: nur, wenn der Baustein es anbietet; nicht leer, höchstens SONSTIGES_MAX Zeichen. */
    private static function sonstigesGueltig(array $b, string $w): bool {
        return !empty($b['sonstiges']) && mb_check_encoding($w, 'UTF-8') && trim($w) !== '' && mb_strlen($w) <= self::SONSTIGES_MAX;
    }

    private static function sonstigesSauber(string $w): string {
        return trim((string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', $w));
    }

    /** Text einer gewählten Antwort: Nummer = Antwortmöglichkeit (Text oder Kurztext), Text = „Sonstiges: …“. */
    private static function optionText(array $b, mixed $i, bool $kurz = false): string {
        if (is_string($i)) return self::SONSTIGES . ': ' . $i;
        $o = is_int($i) ? ($b['optionen'][$i] ?? null) : null;
        return $o === null ? '' : strtr((string)($kurz ? ($o['kurz'] ?? $o['text']) : $o['text']), "\n", ' ');
    }

    /** Grenzen für das Bild einer Unterschrift. Das Formular liefert höchstens 600 Pixel Breite; die Datei ist klein, weil fast alles weiß ist. */
    public const PNG_MAX_BYTES = 200000;
    public const PNG_MAX_BREITE = 2000;
    public const PNG_MAX_HOEHE = 1000;

    /**
     * Breite und Höhe eines PNG aus seinem Kopf (IHDR), ohne das Bild zu entpacken; null, wenn der Kopf nicht stimmt.
     * Wichtig vor jedem Dekodieren: Ein PNG von wenigen Kilobyte kann Maße angeben, für die das Entpacken Hunderte Megabyte braucht.
     * @return array{0:int,1:int}|null
     */
    public static function pngMasse(string $bin): ?array {
        if (strlen($bin) < 33 || !str_starts_with($bin, "\x89PNG\r\n\x1a\n") || substr($bin, 8, 8) !== "\x00\x00\x00\x0DIHDR") return null;
        $m = unpack('Nw/Nh', substr($bin, 16, 8));
        return $m && $m['w'] >= 1 && $m['h'] >= 1 ? [(int)$m['w'], (int)$m['h']] : null;
    }

    /** Ob sich das PNG gefahrlos dekodieren lässt: Kopf stimmt, Datei und Maße innerhalb der Grenzen. */
    public static function pngZulaessig(string $bin): bool {
        $m = strlen($bin) <= self::PNG_MAX_BYTES ? self::pngMasse($bin) : null;
        return $m !== null && $m[0] <= self::PNG_MAX_BREITE && $m[1] <= self::PNG_MAX_HOEHE;
    }

    /** PNG-Daten aus einer data:-Adresse (geprüfter Kopf, Dateigröße und Bildmaße innerhalb der Grenzen), sonst null. */
    public static function png(string $dataUrl): ?string {
        if (strlen($dataUrl) > 280000 || !str_starts_with($dataUrl, 'data:image/png;base64,')) return null;
        $bin = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        return $bin !== false && self::pngZulaessig($bin) ? $bin : null;
    }

    /** Summe der Punkte, oder null ohne Wertung. */
    public static function punkte(array $bogen, array $antworten): ?int {
        if (!($bogen['wertung']['aktiv'] ?? false)) return null;
        $s = 0;
        foreach ($bogen['bausteine'] as $b) {
            $w = $antworten[$b['id']] ?? null;
            if ($w === null) continue;
            if ($b['typ'] === 'skala') $s += (int)$w;
            if ($b['typ'] === 'auswahl' && is_int($w)) $s += (int)($b['optionen'][$w]['punkte'] ?? 0);
            if ($b['typ'] === 'mehrfach') foreach ($w as $i) if (is_int($i)) $s += (int)($b['optionen'][$i]['punkte'] ?? 0);
        }
        return $s;
    }

    public static function stufe(array $bogen, ?int $punkte): string {
        if ($punkte === null) return '';
        $t = '';
        foreach ($bogen['wertung']['stufen'] ?? [] as $s) if ($punkte >= $s['ab']) $t = $s['text'];
        return $t;
    }

    /** Höchste erreichbare Punktzahl (für „18 von 40“). */
    public static function hoechstens(array $bogen): int {
        $s = 0;
        foreach ($bogen['bausteine'] as $b) {
            if ($b['typ'] === 'skala') $s += $b['max'];
            if ($b['typ'] === 'auswahl') $s += max(0, ...array_column($b['optionen'], 'punkte'));
            if ($b['typ'] === 'mehrfach') foreach ($b['optionen'] as $o) $s += max(0, $o['punkte']);
        }
        return $s;
    }

    /** Einheiten, die bei der Zahl 1 anders heißen: Mehrzahl => Einzahl. Alle anderen (kg, mg/dl, mal …) bleiben, wie sie sind. */
    private const EINZAHL = ['Punkte' => 'Punkt', 'Punkten' => 'Punkt', 'Tage' => 'Tag', 'Tagen' => 'Tag', 'Wochen' => 'Woche', 'Monate' => 'Monat', 'Monaten' => 'Monat',
        'Jahre' => 'Jahr', 'Jahren' => 'Jahr', 'Stunden' => 'Stunde', 'Minuten' => 'Minute', 'Zigaretten' => 'Zigarette'];

    /** Zahl mit Einheit, wie man sie sagt: „1 Punkt“, „2 Punkte“, „1 Stunde/Woche“. Die Mehrzahl bleibt, wie sie eingetragen ist („Raucher seit: 15 Jahren“). $zahl = fertiger Text der Zahl. */
    public static function mitEinheit(string $zahl, string $einheit): string {
        if ($einheit === '') return $zahl;
        return $zahl . ' ' . ($zahl === '1' ? preg_replace_callback('/^\p{L}+(?=$|[ \/])/u', static fn(array $m): string => self::EINZAHL[$m[0]] ?? $m[0], $einheit) : $einheit);
    }

    /** Antwort als Text (Ansicht und PDF). */
    public static function antwortText(array $b, mixed $w): string {
        if ($w === null || $w === '' || $w === []) return '–';
        if (Fachbaustein::ist($b['typ'])) return Fachbaustein::text($b, $w);
        return match ($b['typ']) {
            'janein' => $w === 'ja' ? 'Ja' : 'Nein',
            'auswahl' => self::optionText($b, $w) ?: '–',
            'mehrfach' => implode(', ', array_map(static fn($i) => self::optionText($b, $i), (array)$w)),
            'skala' => (string)$w . ($w === $b['min'] && $b['links'] !== '' ? ' – ' . $b['links'] : ($w === $b['max'] && $b['rechts'] !== '' ? ' – ' . $b['rechts'] : '')),
            'datum' => substr($w, 8, 2) . '.' . substr($w, 5, 2) . '.' . substr($w, 0, 4),
            'zahl' => self::mitEinheit(str_replace('.', ',', (string)$w), (string)($b['einheit'] ?? '')),
            'unterschrift' => 'unterschrieben',
            default => (string)$w,
        };
    }

    // ---- Patient, Rechenfelder, Akteneintrag ----------------------------------------------------------------------------------

    /** Geschlecht aus T2med (female/male/other/unknown) bzw. dem Formular in w/m/d/''. */
    public static function geschlecht(string $g): string {
        return ['female' => 'w', 'male' => 'm', 'other' => 'd', 'w' => 'w', 'm' => 'm', 'd' => 'd'][$g] ?? '';
    }

    public static function alter(string $geburtsdatum, int $jetzt): ?int {
        $g = \DateTimeImmutable::createFromFormat('!Y-m-d', $geburtsdatum);
        return $g ? (int)$g->diff((new \DateTimeImmutable('@' . $jetzt))->setTimezone(new \DateTimeZone('Europe/Berlin')))->y : null;
    }

    /**
     * Fragebogen für diesen Patienten: Bausteine mit „nur“ (Geschlecht, Alter), die nicht passen, fallen weg, ebenso Folgefragen und
     * Rechenfelder, die sich auf weggefallene beziehen. Unbekanntes Geschlecht bzw. Alter schließt nichts aus. Geschlecht und Alter selbst
     * gehen so nie in den Briefkasten. $wahl = Versicherung und Vertretung (Wege::pruefen); ohne $wahl bleibt der Bogen in diesem Punkt, wie er ist.
     */
    public static function fuerPatient(array $bogen, string $geschlecht, ?int $alter, ?array $wahl = null): array {
        $bogen = Gliederung::fuerPatient($bogen);
        $weg = Abrechnung::ohneText($bogen['bausteine']);      // Einwilligung, deren Text noch fehlt, nie vorlegen
        $aus = [];
        foreach ($bogen['bausteine'] as $b) {
            $nur = $b['nur'] ?? [];
            $passt = !(isset($weg[$b['id']]) || ($geschlecht !== '' && isset($nur['geschlecht']) && !in_array($geschlecht, $nur['geschlecht'], true))
                || ($alter !== null && isset($nur['alter_min']) && $alter < $nur['alter_min'])
                || ($alter !== null && isset($nur['alter_max']) && $alter > $nur['alter_max'])
                || ($wahl !== null && !Wege::passt($nur, $wahl))
                || (isset($b['wenn']) && isset($weg[$b['wenn']['id']]))
                || ($b['typ'] === 'ergebnis' && isset(self::RECHENFELDER[$b['rechnung'] ?? '']) && array_intersect(array_map(static fn($f) => $b[$f] ?? '', self::RECHENFELDER[$b['rechnung']]), array_keys($weg))));
            if (!$passt) { $weg[$b['id']] = true; continue; }
            if ($b['typ'] === 'ergebnis' && isset($b['felder'])) $b['felder'] = array_values(array_diff($b['felder'], array_keys($weg)));
            $aus[] = Fachbaustein::ist($b['typ']) ? Fachbaustein::fuerPatient($b, $alter) : $b;
        }
        $bogen['bausteine'] = $aus;
        foreach ($bogen['sprachen'] ?? [] as $code => $sp) $bogen['sprachen'][$code]['bausteine'] = array_diff_key($sp['bausteine'], $weg);
        return Kontaktseite::ordnen(Warnzeichen::einsetzen(Vertrag::einsetzen($wahl !== null ? Wege::anwenden($bogen, $wahl) : $bogen)));
    }

    /** Was der Briefkasten bekommt: ohne Rechenfelder, Akte-Angaben und Bedingungen nach Geschlecht/Alter (schon angewandt). */
    /** Zahl-Fragen mit fester Bedeutung für T2med (Vorbereitung: T2med hat dafür noch keine dokumentierte Schnittstelle). */
    public const T2MED = ['groesse' => ['Körpergröße', 'cm'], 'gewicht' => ['Gewicht', 'kg']];

    /**
     * Körpergröße (cm) und Gewicht (kg) aus den Antworten: Fragen mit „In T2med als“, sonst die Felder eines BMI-Rechenfelds.
     * Größe in Metern (unter 3) wird in cm umgerechnet. @return array{groesse?:float,gewicht?:float}
     */
    public static function messwerte(array $bogen, array $antworten): array {
        $zuordnung = [];
        foreach ($bogen['bausteine'] ?? [] as $b) {
            if (($b['typ'] ?? '') === 'zahl' && isset($b['t2med'])) $zuordnung[$b['t2med']] ??= $b['id'];
            if (($b['typ'] ?? '') === 'ergebnis' && ($b['rechnung'] ?? '') === 'bmi') foreach (['groesse', 'gewicht'] as $f) if (isset($b[$f])) $zuordnung[$f] ??= $b[$f];
        }
        $o = [];
        foreach ($zuordnung as $art => $id) {
            $w = self::zahl($antworten[$id] ?? null);
            if ($w === null || $w <= 0) continue;
            if ($art === 'groesse' && $w < 3) $w *= 100;
            $o[$art] = round($w, 1);
        }
        foreach ($bogen['bausteine'] ?? [] as $b) if (Fachbaustein::ist($b['typ'] ?? '')) $o += Fachbaustein::messwerte($b, $antworten[$b['id']] ?? null);
        return $o;
    }

    public static function fuerBriefkasten(array $bogen): array {
        $aus = [];
        foreach ($bogen['bausteine'] as $b) {
            if ($b['typ'] === 'ergebnis') continue;
            $stopp = Warnzeichen::stopp($b);
            unset($b['stopp'], $b['kurz'], $b['akte'], $b['eintrag'], $b['nur'], $b['t2med'], $b['versand'], $b['dokversand'], $b['einwilligung'], $b['einwilligung_sms'], $b['einwilligung_erinnerung'], $b[Abrechnung::FELD], $b['quelle'], $b['labor'], $b['laborstand'], $b['ohne_stufe'],
                $b['immer_privat'], $b['arzt'], $b['arzt_nein'], $b['versfrage'], $b['abschnitt'], $b['datenschutz'], $b['leistungen'], $b['betrag'], $b['gilt']);
            if (isset($b['optionen'])) $b['optionen'] = array_map(static fn($o) => ['text' => $o['text']] + (isset($o['allein']) ? ['allein' => true] : []), $b['optionen']);
            if ($stopp) $b['stopp'] = $stopp;
            $aus[] = Fachbaustein::fuerBriefkasten($b);
        }
        return ['einleitung' => $bogen['einleitung'] ?? '', 'bausteine' => $aus, 'sprachen' => $bogen['sprachen'] ?? []] + (($bogen['anrede'] ?? '') === 'du' ? ['anrede' => 'du'] : []);
    }

    private static function zahl(mixed $w): ?float {
        return is_string($w) && preg_match('/^-?\d{1,7}([.,]\d{1,3})?$/D', $w) ? (float)str_replace(',', '.', $w) : (is_int($w) ? (float)$w : null);
    }

    /** Punkte einer Antwort (Skala = Wert, Auswahl/Mehrfach = Punkte der Optionen, Zahl = Zahl, Ja = 1). */
    private static function punkteVon(array $b, mixed $w): ?float {
        if ($w === null) return null;
        return match ($b['typ']) {
            'skala' => (float)$w,
            'auswahl' => is_int($w) ? (float)($b['optionen'][$w]['punkte'] ?? 0) : 0.0,
            'mehrfach' => (float)array_sum(array_map(static fn($i) => is_int($i) ? ($b['optionen'][$i]['punkte'] ?? 0) : 0, $w)),
            'zahl' => self::zahl($w),
            'janein' => $w === 'ja' ? 1.0 : 0.0,
            default => null,
        };
    }

    /**
     * Rechenfelder auswerten. @return list<array{id:string, titel:string, kurz:string, wert:?float, text:string, stufe:string}>
     * Fehlt eine nötige Antwort, ist der Wert null („nicht berechenbar“).
     */
    public static function ergebnisse(array $bogen, array $antworten): array {
        $ids = [];
        foreach ($bogen['bausteine'] as $b) $ids[$b['id']] = $b;
        $o = [];
        foreach ($bogen['bausteine'] as $b) {
            if ($b['typ'] !== 'ergebnis') continue;
            $wert = null;
            if ($b['rechnung'] === 'summe') {
                $summe = 0.0;
                $teile = 0;
                foreach ($b['felder'] as $f) {
                    if (!isset($ids[$f])) continue;
                    $p = self::punkteVon($ids[$f], $antworten[$f] ?? null);
                    if ($p !== null) { $summe += $p; $teile++; }
                }
                $wert = $teile > 0 ? $summe : null;
            } elseif ($b['rechnung'] === 'packyears') {
                // Packungsjahre = Zigaretten je Tag ÷ 20 × Jahre. Ohne beide Angaben (z. B. Nichtraucher) erscheint das Feld gar nicht.
                $zig = self::zahl($antworten[$b['zig']] ?? null);
                $jahre = self::zahl($antworten[$b['jahre']] ?? null);
                if ($zig === null || $jahre === null || $zig < 0 || $jahre < 0) continue;
                $wert = round($zig / 20 * $jahre, 1);
            } else {
                $cm = self::zahl($antworten[$b['groesse']] ?? null);
                $kg = self::zahl($antworten[$b['gewicht']] ?? null);
                $wert = $cm !== null && $kg !== null && $cm >= 50 && $kg > 0 ? round($kg / (($cm / 100) ** 2), 1) : null;
            }
            $stufe = '';
            if ($wert !== null) foreach ($b['stufen'] as $st) if ($wert >= $st['ab']) $stufe = $st['text'];
            $text = $wert === null ? 'nicht berechenbar' : str_replace('.', ',', (string)($wert == (int)$wert ? (int)$wert : $wert));
            $o[] = ['id' => $b['id'], 'titel' => $b['frage'], 'kurz' => $b['kurz'] ?? $b['frage'], 'wert' => $wert, 'text' => $text, 'stufe' => $stufe, 'akte' => $b['akte'] ?? true, 'eintrag' => $b['eintrag'] ?? null];
        }
        return $o;
    }

    /** Antwort kurz für die Akte: Kurztext der Option, sonst wie antwortText. */
    public static function antwortKurz(array $b, mixed $w): string {
        if ($b['typ'] === 'auswahl' && (is_int($w) || is_string($w))) return self::optionText($b, $w, true) ?: '–';
        if ($b['typ'] === 'mehrfach' && is_array($w)) return implode(', ', array_map(static fn($i) => self::optionText($b, $i, true), $w));
        return self::antwortText($b, $w);
    }

    /**
     * Text für den Akteneintrag in T2med (Freitext mit Kürzel): „Titel: Kurz: Antwort; …; Rechenfeld: Wert (Stufe)“, höchstens 4000 Zeichen.
     * Übersetzte Freitexte stehen in eckigen Klammern dahinter. $inhalt['tag'] (JJJJ-MM-TT, freiwillig) = Tag des Ausfüllens, für „Letztes Jahr“ (Vorsorge::jahr).
     */
    private static function akteZeilen(array $bogen, array $inhalt): array {
        $antworten = (array)($inhalt['antworten'] ?? []);
        $uebersetzt = (array)($inhalt['uebersetzt'] ?? []);
        $teile = [];
        $eigen = [];                                      // Fragen mit eigenem Eintrag: Schlüssel „art|Überschrift“ → Zeilen
        $dazu = static function (mixed $ein, string $zeile) use (&$teile, &$eigen): void {
            if (!is_array($ein)) $teile[] = $zeile; else $eigen[$ein['art'] . '|' . $ein['titel']][] = $zeile;     // Eintragstyp ohne Kürzel (Text): bleibt im gemeinsamen Eintrag
        };
        $mess = self::messwerte($bogen, $antworten);
        foreach ($bogen['bausteine'] as $b) {
            if (in_array($b['typ'], ['info', 'ergebnis', 'unterschrift'], true) || !($b['akte'] ?? true) || !array_key_exists($b['id'], $antworten)) continue;
            if (self::eintragTyp($b) !== '') continue;   // steht als eigener Eintrag in der Akte (akteEintraegeTyp)
            // Größe und Gewicht immer gleich benannt und in cm/kg (damit sie später als Messwert nach T2med passen).
            if (isset($b['t2med'], $mess[$b['t2med']])) { $dazu($b['eintrag'] ?? null, self::T2MED[$b['t2med']][0] . ': ' . str_replace('.', ',', (string)$mess[$b['t2med']]) . ' ' . self::T2MED[$b['t2med']][1]); continue; }
            if (Fachbaustein::ist($b['typ'])) { $dazu($b['eintrag'] ?? null, Fachbaustein::zeile($b, $antworten[$b['id']])); continue; }
            $t = (Vorsorge::jahr($bogen, $antworten, (string)$b['id'], (string)($inhalt['tag'] ?? '')) ?? self::antwortKurz($b, $antworten[$b['id']])) . Bekannt::zusatz($inhalt, $b['id']);
            if (isset($uebersetzt[$b['id']]) && is_string($uebersetzt[$b['id']])) $t .= ' [Übersetzung: ' . $uebersetzt[$b['id']] . ']';
            $zeile = ($b['kurz'] ?? $b['frage']) . ': ' . str_replace("\n", ' / ', $t);
            // Vorarzt und Vorsorge knapp: eine Zeile je Thema, an der Stelle der ersten Antwort
            if (!isset($b['eintrag']) && ($n = Vorsorge::zeile($b)) !== null) { $teile["v$n"] = isset($teile["v$n"]) ? $teile["v$n"] . '; ' . $zeile : self::VON_PATIENT . $zeile; continue; }
            $dazu($b['eintrag'] ?? null, $zeile);
        }
        foreach (self::ergebnisse($bogen, $antworten) as $e) {
            if ($e['akte']) $dazu($e['eintrag'], $e['kurz'] . ': ' . $e['text'] . ($e['stufe'] !== '' ? ' (' . $e['stufe'] . ')' : ''));
        }
        if (($bogen['wertung']['aktiv'] ?? false) && ($p = self::punkte($bogen, $antworten)) !== null) {
            $st = self::stufe($bogen, $p);
            $teile[] = 'Punkte: ' . $p . ' von ' . self::hoechstens($bogen) . ($st !== '' ? ' (' . $st . ')' : '');
        }
        // Je Frage eine eigene Zeile (Wunsch des Nutzers); der Titel steht in der ersten Zeile.
        return [$teile, $eigen];
    }

    public static function akteText(array $bogen, array $inhalt, string $titel): string {
        $unten = $titel . "\n" . implode("\n", self::akteZeilen($bogen, $inhalt)[0]);
        // Kurzfassung für den Arzt: immer die ersten Zeilen. Passt nicht alles hinein, wird zuerst sie gekürzt (die Antworten stehen darunter noch einmal);
        // was dann noch fehlt, steht als Hinweis am Ende – das PDF enthält immer alles.
        foreach ([0, 300, 120] as $je) {
            $oben = Kurzfassung::text($bogen, $inhalt, $je);
            $text = ($oben !== '' ? $oben . "\n" : '') . $unten;
            if (mb_strlen($text) <= 4000) return $text;
        }
        $ende = "\n… gekürzt, alle Antworten im PDF";
        return mb_substr($text, 0, 4000 - mb_strlen($ende)) . $ende;
    }

    /**
     * Eigene Einträge einzelner Fragen (Feld „eintrag“ am Baustein als {art aus EINTRAGSARTEN, titel}): Fragen mit gleicher Art und Überschrift stehen zusammen in einem Eintrag.
     * Freitext: die Überschrift ist das Kürzel des Eintrags; Anamnese und Befund: die Überschrift steht als erste Zeile im Text.
     * @return list<array{art:string,titel:string,text:string}>
     */
    public static function akteEintraege(array $bogen, array $inhalt): array {
        $aus = [];
        foreach (self::akteZeilen($bogen, $inhalt)[1] as $schluessel => $zeilen) {
            [$art, $ueber] = explode('|', (string)$schluessel, 2);
            $aus[] = ['art' => $art, 'titel' => $ueber, 'text' => mb_substr(($art !== 'freitext' && $ueber !== '' ? $ueber . "\n" : '') . implode("\n", $zeilen), 0, 4000)];
        }
        return $aus;
    }

    /**
     * Antworten mit eigenem Eintragstyp in T2med (Baustein-Feld „eintrag“ = Schlüssel aus EINTRAEGE als Text; das Kürzel der Zeilenart trägt die Praxis in den
     * Einstellungen ein – ohne Kürzel bleibt die Antwort im Eintrag des Fragebogens): je Art ein Eintrag, jede Zeile beginnt mit „Pat:“. Leere Antworten entfallen.
     * @return list<array{kuerzel:string,text:string}>
     */
    public static function akteEintraegeTyp(array $bogen, array $inhalt): array {
        $antworten = (array)($inhalt['antworten'] ?? []);
        $uebersetzt = (array)($inhalt['uebersetzt'] ?? []);
        $je = [];
        foreach ($bogen['bausteine'] as $b) {
            $kz = self::eintragTyp($b);
            if ($kz === '' || !($b['akte'] ?? true) || !array_key_exists($b['id'], $antworten)) continue;
            if (Fachbaustein::ist($b['typ'])) { $je[$kz][] = self::VON_PATIENT . Fachbaustein::zeile($b, $antworten[$b['id']]); continue; }
            $t = trim(str_replace("\n", ' / ', self::antwortKurz($b, $antworten[$b['id']])));
            if ($t === '' || $t === '–' || $antworten[$b['id']] === '' || $antworten[$b['id']] === []) continue;   // leer = kein eigener Eintrag
            $t .= Bekannt::zusatz($inhalt, $b['id']);
            if (isset($uebersetzt[$b['id']]) && is_string($uebersetzt[$b['id']])) $t .= ' [Übersetzung: ' . $uebersetzt[$b['id']] . ']';
            $je[$kz][] = self::VON_PATIENT . (($b['kurz'] ?? '') !== '' ? $b['kurz'] . ': ' : '') . $t;
        }
        $o = [];
        foreach ($je as $kz => $zeilen) $o[] = ['kuerzel' => (string)$kz, 'text' => mb_substr(implode("\n", $zeilen), 0, 4000)];
        return $o;
    }

    /**
     * Kürzel des Eintragstyps einer Frage ('' = keiner oder kein Kürzel eingetragen). Das Feld „eintrag“ ist entweder ein Schlüssel aus EINTRAEGE
     * (Text: Familienanamnese, Sozialanamnese, Alkohol) oder eine Art aus EINTRAGSARTEN mit Überschrift (Feld: art, titel – siehe akteEintraege).
     */
    private static function eintragTyp(array $b): string {
        return is_string($b['eintrag'] ?? null) ? (self::eintragKuerzel()[$b['eintrag']] ?? '') : '';
    }

    /** Kürzel der Zeilenarten in T2med, wie die Praxis sie eingetragen hat (nur ausgefüllte; ohne gespeicherte Angabe die Vorgabe). @return array<string,string> Schlüssel aus EINTRAEGE → Kürzel */
    public static function eintragKuerzel(): array {
        $roh = Speicher::wert('eintragstypen');
        if ($roh === '') return self::EINTRAG_VORGABE;   // noch nie gespeichert: Kürzel wie in T2med üblich
        $d = json_decode($roh, true);
        $o = [];
        foreach (self::EINTRAEGE as $s => $_) if (is_string($d[$s] ?? null) && preg_match(self::EINTRAG, $d[$s])) $o[$s] = $d[$s];
        return $o;
    }

    /** Formularfelder eintrag_<schlüssel>; leer = Antworten dieser Art bleiben im Eintrag des Fragebogens. */
    public static function eintragKuerzelSpeichern(array $p): void {
        $o = [];
        foreach (self::EINTRAEGE as $s => $name) {
            $w = trim((string)($p['eintrag_' . $s] ?? ''));
            if ($w === '') continue;
            if (!preg_match(self::EINTRAG, $w)) throw new \InvalidArgumentException('Kürzel für „' . $name . '“: 1 bis 10 Buchstaben oder Ziffern.');
            $o[$s] = $w;
        }
        Speicher::setzen('eintragstypen', (string)json_encode($o));
    }

    // ---- Vorlagen in der Datenbank -------------------------------------------------------------------------------------------

    /** @return list<array{id:int,titel:string,kurz:string,aktiv:bool,muster:string,version:int,geaendert:int,daten:array}> */
    public static function alle(bool $nurAktiv = false): array {
        self::musterAnlegen();
        $o = [];
        foreach (Speicher::pdo()->query('SELECT * FROM boegen ORDER BY titel COLLATE NOCASE') as $z) {
            if ($nurAktiv && !(int)$z['aktiv']) continue;
            $o[] = ['id' => (int)$z['id'], 'titel' => $z['titel'], 'kurz' => $z['kurz'], 'aktiv' => (bool)$z['aktiv'], 'muster' => $z['muster'], 'version' => (int)$z['version'],
                'geaendert' => (int)$z['geaendert'], 'daten' => (array)json_decode($z['daten'], true)];
        }
        return $o;
    }

    public static function eins(int $id): ?array {
        foreach (self::alle() as $b) if ($b['id'] === $id) return $b;
        return null;
    }

    public static function speichern(int $id, string $titel, string $kurz, bool $aktiv, array $daten, string $wer): int {
        $titel = self::text($titel, 80);
        if ($titel === '') throw new \InvalidArgumentException('Bitte einen Titel eintragen.');
        $kurz = self::text($kurz, 120);
        $daten = Vorsorge::uebersetzen($daten);      // fertige Gruppe eingesetzt: die mitgelieferten Übersetzungen dazu
        $roh = is_array($daten['sprachen'] ?? null) ? $daten['sprachen'] : [];
        $daten = self::pruefen($daten);
        if ($id > 0 && $roh) $daten = Zeichenbild::sprachenNachziehen($daten, self::eins($id)['daten'] ?? [], $roh);
        $json = (string)json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 150000 + Zeichenbild::laenge($daten)) throw new \InvalidArgumentException('Der Fragebogen ist zu groß.');
        $pdo = Speicher::pdo();
        if ($id > 0) {
            $s = $pdo->prepare('UPDATE boegen SET titel = ?, kurz = ?, aktiv = ?, daten = ?, version = version + 1, geaendert = ?, geaendert_von = ? WHERE id = ?');
            $s->execute([$titel, $kurz, $aktiv ? 1 : 0, $json, time(), $wer, $id]);
            if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
            Kurzbogen::auswertungMelden();
            return $id;
        }
        $pdo->prepare('INSERT INTO boegen (titel, kurz, daten, aktiv, geaendert, geaendert_von) VALUES (?, ?, ?, ?, ?, ?)')->execute([$titel, $kurz, $json, $aktiv ? 1 : 0, time(), $wer]);
        $neu = (int)$pdo->lastInsertId();
        Kurzbogen::auswertungMelden();
        return $neu;
    }

    public static function loeschen(int $id): void {
        self::weg($id);
        Kurzbogen::auswertungMelden();
    }

    private static function weg(int $id): void {
        Speicher::pdo()->prepare('DELETE FROM boegen WHERE id = ?')->execute([$id]);   // verschickte Einladungen behalten ihre eigene Kopie
        Auswahl::bogenWeg($id);
        Entwurf::bogenWeg($id);
    }

    /** Fragebogen ein- oder ausschalten (Schalter in der Vorlagenliste); der Inhalt bleibt unverändert. */
    public static function einschalten(int $id, bool $an, string $wer): void {
        Speicher::pdo()->prepare('UPDATE boegen SET aktiv = ?, geaendert = ?, geaendert_von = ? WHERE id = ?')->execute([$an ? 1 : 0, time(), mb_substr($wer, 0, 80), $id]);
        Entwurf::einschalten($id, $an);
        Kurzbogen::auswertungMelden();
    }

    /** Kopie eines Bogens samt Sprachfassungen: ausgeschaltet, ohne festen Link. @return int neue Nummer */
    public static function kopieren(int $id, string $wer): int {
        $b = self::eins($id) ?? throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
        $daten = $b['daten'] + ['versicherung' => self::versicherung($b)];
        $daten['symbol'] = self::aussehen($b)['symbol'];
        $daten['kategorie'] = Auswahl::kategorie($b);
        return self::speichern(0, mb_substr($b['titel'], 0, 72) . ' (Kopie)', $b['kurz'], false, $daten, $wer);
    }

    /** Zusatz im Titel der Muster aus „Muster neu hinzufügen“ */
    private const NEU = ' (neues Muster)';

    /**
     * Mitgelieferte Muster in der aktuellen Fassung hinzufügen, z. B. nach einem Update; vorhandene Bögen bleiben. Nie doppelt: Was es mit gleichem Inhalt schon gibt,
     * kommt nicht noch einmal, und ein früher hinzugefügtes, unbenutztes Muster wird durch die neue Fassung ersetzt. @return int Anzahl
     */
    public static function musterHinzufuegen(string $wer): int {
        $muster = Muster::alle();
        self::alle();       // legt beim ersten Mal die Muster an, vor der Sperre
        $n = 0;
        self::allein(static function () use ($muster, $wer, &$n): void {
            $da = self::alle();
            $frei = array_flip(self::unbenutzteMuster());
            $rund = static fn(array $d): array => (array)json_decode((string)json_encode(self::pruefen($d), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true);
            foreach ($muster as $m) {
                $fassungen = [$rund($m), $rund(Vorsorge::uebersetzen($m))];
                foreach ($da as $b) if (in_array($b['daten'], $fassungen)) continue 2;
                $titel = self::text($m['titel'] . self::NEU, 80);
                foreach ($da as $b) if ($b['titel'] === $titel && isset($frei[$b['id']])) self::weg($b['id']);
                self::speichern(0, $titel, $m['kurz'], false, $m, $wer);
                $n++;
            }
        });
        return $n;
    }

    /**
     * Hinzugefügte Muster, die niemand benutzt: ausgeschaltet, nie geändert, nie verschickt und nirgends hinterlegt. Sie lassen sich jederzeit neu hinzufügen.
     * @return list<int>
     */
    public static function unbenutzteMuster(): array {
        $pdo = Speicher::pdo();
        $q = $pdo->prepare("SELECT id FROM boegen WHERE aktiv = 0 AND version = 1 AND muster = '' AND substr(titel, -length(?)) = ? AND id NOT IN (SELECT bogen_id FROM einladungen)
            AND id NOT IN (SELECT bogen_id FROM feste_links) AND id NOT IN (SELECT bogen_id FROM entwuerfe) AND id NOT IN (SELECT bogen_id FROM bogen_wahl WHERE favorit = 1) ORDER BY id");
        $q->execute([self::NEU, self::NEU]);
        $fest = [(int)Speicher::wert('einw_bogen'), (int)Speicher::wert('pvs_bogen')];
        foreach ($pdo->query('SELECT boegen FROM gruppen')->fetchAll(\PDO::FETCH_COLUMN) as $g) array_push($fest, ...array_map('intval', array_filter((array)json_decode((string)$g, true), 'is_scalar')));
        return array_values(array_diff(array_map('intval', $q->fetchAll(\PDO::FETCH_COLUMN)), $fest));
    }

    /** Alle unbenutzten hinzugefügten Muster auf einmal löschen. @return int Anzahl */
    public static function musterAufraeumen(): int {
        $n = 0;
        self::allein(static function () use (&$n): void { foreach (self::unbenutzteMuster() as $id) { self::weg($id); $n++; } });
        if ($n) Kurzbogen::auswertungMelden();
        return $n;
    }

    /** Nachsehen und Ändern in einem Schritt, auch wenn zwei PCs gleichzeitig klicken */
    private static function allein(\Closure $tun): void {
        Speicher::zusammen(static function () use ($tun): void {
            Speicher::pdo()->exec('UPDATE boegen SET id = id WHERE 0');     // gleich zum Schreiben sperren
            $tun();
        });
    }

    private static function datenSetzen(int $id, array $daten, string $wer): void {
        $json = (string)json_encode(self::pruefen($daten), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 400000) throw new \InvalidArgumentException('Der Fragebogen ist mit den Sprachfassungen zu groß.');
        Speicher::pdo()->prepare('UPDATE boegen SET daten = ?, version = version + 1, geaendert = ?, geaendert_von = ? WHERE id = ?')->execute([$json, time(), $wer, $id]);
    }

    /** Sprachfassung mit DeepL erzeugen (ersetzt eine vorhandene dieser Sprache). */
    public static function spracheUebersetzen(int $id, string $sprache, Deepl $deepl, string $wer): void {
        $b = self::eins($id);
        if (!$b) throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
        if (!isset(self::SPRACHEN[$sprache], Deepl::ZIEL[$sprache])) throw new \InvalidArgumentException('Diese Sprache wird nicht angeboten.');
        $daten = $b['daten'];
        $daten['sprachen'][$sprache] = $deepl->bogen($daten, $b['titel'], $sprache);
        self::datenSetzen($id, $daten, $wer);
    }

    /** Sprachfassung von Hand ändern ($t: Baustein-ID → Feld → Text, Optionen als Liste). */
    public static function spracheSpeichern(int $id, string $sprache, array $t, string $titel, string $einleitung, string $wer, array $faelle = []): void {
        $b = self::eins($id);
        if (!$b || !isset(self::SPRACHEN[$sprache])) throw new \InvalidArgumentException('Fragebogen oder Sprache nicht gefunden.');
        $daten = $b['daten'];
        $daten['sprachen'][$sprache] = ['titel' => $titel, 'einleitung' => $einleitung, 'bausteine' => $t, 'faelle' => $faelle];
        self::datenSetzen($id, $daten, $wer);
    }

    public static function spracheLoeschen(int $id, string $sprache, string $wer): void {
        $b = self::eins($id);
        if (!$b) return;
        $daten = $b['daten'];
        unset($daten['sprachen'][$sprache]);
        self::datenSetzen($id, $daten, $wer);
    }

    /** Mitgelieferte Muster einmal anlegen (gelöschte Muster kommen nicht wieder). */
    public static function musterAnlegen(): void {
        $pdo = Speicher::pdo();
        $anlegen = static function (string $schluessel, array $m) use ($pdo): void {
            $pdo->prepare('INSERT INTO boegen (titel, kurz, daten, aktiv, muster, geaendert, geaendert_von) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$m['titel'], $m['kurz'], (string)json_encode(self::pruefen($m), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $m['aktiv'] ? 1 : 0, $schluessel, time(), '']);
        };
        $dateien = Muster::dateien();
        if (Speicher::wert('muster') !== '1') {
            foreach (Muster::alle() as $schluessel => $m) $anlegen($schluessel, $m);
            Speicher::setzen('muster', '1');
            Speicher::setzen('muster_dateien', (string)json_encode(array_keys($dateien)));
            return;
        }
        // Später mitgelieferte Muster aus Dateien kommen auch in vorhandene Installationen – jede Kennung genau einmal (Merkliste), ausgeschaltet,
        // und nie, wenn es den Bogen (gleiche Kennung oder gleicher Titel) schon gibt. Gelöschte kommen so nicht wieder.
        $gemerkt = json_decode((string)Speicher::wert('muster_dateien'), true);
        $gemerkt = is_array($gemerkt) ? array_map('strval', $gemerkt) : [];
        $fehlt = array_diff(array_keys($dateien), $gemerkt);
        if (!$fehlt) return;
        $da = $pdo->query('SELECT muster, titel FROM boegen')->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($fehlt as $schluessel) {
            if (in_array($schluessel, array_column($da, 'muster'), true) || in_array($dateien[$schluessel]['titel'], array_column($da, 'titel'), true)) continue;
            try { $anlegen($schluessel, $dateien[$schluessel]); } catch (\Throwable) { continue; }
        }
        Speicher::setzen('muster_dateien', (string)json_encode(array_values(array_unique(array_merge($gemerkt, array_keys($dateien))))));
    }
}
