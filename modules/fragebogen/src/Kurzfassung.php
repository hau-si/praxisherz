<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Kurzfassung für den Arzt (Wahl des Nutzers 22.12.2026): was die Praxis je Frage „für den Arzt hervorheben“ lässt, steht in Praxisherz, im PDF und im
 * Akteneintrag ganz oben – Allergien und Warnzeichen zuerst, die ganzen Zeilen in Großschrift, das Übrige darunter in normaler Schrift. Die Antworten
 * selbst bleiben darunter im Wortlaut. Ist nichts angegeben, steht hier nichts: Das ist kein Befund und wird nie als solcher formuliert.
 *
 * Felder: am Baustein arzt = Schlüssel aus ARTEN, bei Auswahl und Mehrfachauswahl je Antwort arzt = true, bei Ja/Nein arzt_nein = true, wenn „Nein“ auffällt.
 * Bei Warnzeichen je Antwort dazu höchstens eines: praxis = true (nur die Praxis warnen) oder still = true (nur Hinweis).
 */
final class Kurzfassung {
    public const ARTEN = ['allergie' => 'Allergie (oben, in Großschrift)', 'warnzeichen' => 'Warnzeichen (oben, in Großschrift)', 'hinweis' => 'Hinweis (darunter, normale Schrift)',
        'blutverduenner' => 'Medikamente: nach Blutverdünnern suchen', 'zweifragen' => 'Zwei-Fragen-Test (nur wenn alle mit Ja)'];
    /** Bausteine, die eine Art haben kann. */
    public const TYPEN = ['allergie' => ['janein', 'text', 'textlang', 'auswahl', 'mehrfach'], 'warnzeichen' => ['janein', 'text', 'textlang', 'auswahl', 'mehrfach'],
        'hinweis' => ['janein', 'text', 'textlang', 'auswahl', 'mehrfach'], 'blutverduenner' => ['text', 'textlang'], 'zweifragen' => ['janein']];

    /**
     * Feste Wortliste (Wirkstoffe und Handelsnamen in Deutschland; Gerinnungshemmer und Thrombozytenhemmer). Nur ganze Wörter; ein Treffer heißt immer „möglicher“
     * Blutverdünner – der Text kann auch „früher Marcumar“ sagen. Schreibfehler findet die Liste nicht.
     */
    public const BLUTVERDUENNER = ['Marcumar', 'Falithrom', 'Phenprocoumon', 'Phenprogamma', 'Warfarin', 'Coumadin', 'Eliquis', 'Apixaban', 'Xarelto', 'Rivaroxaban', 'Pradaxa', 'Dabigatran', 'Lixiana', 'Edoxaban',
        'Heparin', 'Clexane', 'Enoxaparin', 'Inhixa', 'Fragmin', 'Dalteparin', 'Fraxiparin', 'Fraxiparine', 'Nadroparin', 'Mono-Embolex', 'Certoparin', 'Innohep', 'Tinzaparin', 'Arixtra', 'Fondaparinux',
        'ASS', 'Aspirin', 'Acetylsalicylsäure', 'Godamed', 'Clopidogrel', 'Plavix', 'Iscover', 'DuoPlavin', 'Prasugrel', 'Efient', 'Ticagrelor', 'Brilique', 'Blutverdünner', 'Gerinnungshemmer'];

    /**
     * Wörter, die verneinen, und Füllwörter daneben (Deutsch und die zehn weiteren Sprachen des Briefkastens). „Nichts“ heißt ein Text nur, wenn er allein aus diesen
     * Wörtern besteht und mindestens eines verneint: „Allergien bekannt“ oder „keine Nüsse“ bleibt stehen.
     */
    private const VERNEINT = ['nein', 'nichts', 'nix', 'nicht', 'nö', 'nee', 'ne', 'unbekannt', 'kein', 'keine', 'keinen', 'keiner', 'keinerlei', 'keins', 'keines', '0', 'no', 'none', 'nothing', 'not', 'hayır', 'hayir', 'yok', 'hiç', 'hiçbir',
        'لا', 'لاشيء', 'ليس', 'нет', 'нету', 'ничего', 'не', 'неизвестно', 'никаких', 'ні', 'немає', 'нема', 'нічого', 'невідомо', 'жодних', 'nie', 'brak', 'żadne', 'żadna', 'żadnych', 'nic', 'nu', 'niciuna', 'nicio', 'nimic',
        'non', 'aucune', 'aucun', 'rien', 'pas', 'nessuna', 'nessuno', 'niente', 'ninguna', 'ninguno', 'nada'];
    private const FUELLWORT = ['danke', 'bekannt', 'bekannte', 'bekannten', 'allergie', 'allergien', 'unverträglichkeit', 'unverträglichkeiten', 'davon', 'angabe', 'angaben', 'mir', 'uns', 'ist', 'sind', 'ich', 'wir', 'habe', 'hab', 'haben', 'es', 'gibt',
        'weiß', 'weiss', 'wissen', 'wüsste', 'das', 'dass', 'soweit', 'so', 'weit', 'bisher', 'bislang', 'derzeit', 'aktuell', 'zurzeit', 'vorhanden', 'known', 'allergy', 'allergies', 'thanks', 'thank', 'you', 'i', 'have',
        'alerji', 'alerjim', 'bilinen', 'teşekkürler', 'يوجد', 'توجد', 'شيء', 'لدي', 'أي', 'حساسية', 'معروفة', 'شكرا', 'شكراً', 'аллергия', 'аллергии', 'известно', 'известных', 'спасибо', 'у', 'меня', 'алергія', 'алергії', 'відомо', 'відомих', 'дякую', 'мене',
        'mam', 'alergia', 'alergii', 'alergie', 'znanych', 'dziękuję', 'am', 'cunoscute', 'cunoscută', 'mulțumesc', 'connue', 'connues', 'merci', 'je', 'n', 'ai', 'd', 'de', 'allergia', 'nota', 'note', 'grazie', 'ho', 'alergias', 'conocida', 'conocidas', 'tengo', 'gracias'];

    /** Felder des Bausteins prüfen (Boegen::pruefen, nach den Antwortmöglichkeiten). */
    public static function felder(array $b, array $n): array {
        $art = is_string($b['arzt'] ?? null) ? $b['arzt'] : '';
        if (!isset(self::ARTEN[$art]) || !in_array($n['typ'], self::TYPEN[$art], true)) return $n;
        if (isset($n['optionen'])) {
            $an = 0;
            // Antwortmöglichkeiten ohne Text fallen in Boegen::pruefen weg: über den Text zuordnen, nicht über die Stelle
            $roh = array_values(array_filter(is_array($b['optionen'] ?? null) ? $b['optionen'] : [], static fn($o) => is_array($o) && trim((string)($o['text'] ?? '')) !== ''));
            foreach ($n['optionen'] as $i => $o) if (($roh[$i]['arzt'] ?? false) === true) {
                $n['optionen'][$i]['arzt'] = true; $an++;
                // Stufen eines Warnzeichens (Warnzeichen::stopp): ohne Angabe Patient und Praxis, „praxis“ nur die Praxis, „still“ nur als Hinweis. Beides zugleich: die Praxis wird gewarnt
                if ($art === 'warnzeichen') foreach (['praxis', 'still'] as $stufe) if (($roh[$i][$stufe] ?? false) === true) { $n['optionen'][$i][$stufe] = true; break; }
            }
            if (!$an && empty($n['sonstiges'])) return $n;       // keine Antwort gewählt: nichts hervorzuheben
        }
        $n['arzt'] = $art;
        if ($n['typ'] === 'janein' && $art !== 'zweifragen' && ($b['arzt_nein'] ?? false) === true) $n['arzt_nein'] = true;
        return $n;
    }

    /** Blutverdünner aus einem Freitext (Schreibweise der Liste, ohne Doppelte). @return list<string> */
    public static function blutverduenner(string $text): array {
        return array_values(array_filter(self::BLUTVERDUENNER, static fn($w) => preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?!\p{L})/iu', $text) === 1));
    }

    /** Gibt es auf eine Folgefrage dieses Bausteins eine Antwort (auch wenn sie selbst nicht hervorgehoben wird)? */
    private static function folge(array $bogen, array $antworten, array $unklar, string $id): bool {
        foreach ($bogen['bausteine'] ?? [] as $b) {
            if (($b['wenn']['id'] ?? '') !== $id || $b['typ'] === 'janein') continue;         // „Ja“ sagt nicht, wogegen
            $w = $unklar[$b['id']] ?? $antworten[$b['id']] ?? null;
            if ($w !== null && !(is_string($w) && self::nichts($w))) return true;
        }
        return false;
    }

    /** Heißt dieser Text „nichts“ (oder ist er leer)? $de = Übersetzung, falls es eine gibt. Ein Fragezeichen bleibt immer stehen. */
    public static function nichts(string $text, string $de = ''): bool {
        if ($de !== '' && self::nichts($de)) return true;
        $t = mb_strtolower(trim($text), 'UTF-8');
        if (in_array($t, ['n.a.', 'n.a', 'n. a.', 'n/a', 'na', 'k.a.', 'k.a', 'k. a.', 'k/a', 'ka'], true)) return true;
        $worte = preg_split('/[-–—.,!;:\/()"„“”\'’،\s]+/u', $t, -1, PREG_SPLIT_NO_EMPTY);
        if ($worte === false) return false;
        return !array_diff($worte, self::VERNEINT, self::FUELLWORT) && (!$worte || array_intersect($worte, self::VERNEINT));
    }

    private static function einzeilig(string $t): string { return trim((string)preg_replace('/\s*\n\s*/u', ' / ', trim($t))); }

    /**
     * Zeilen der Kurzfassung. gross = Allergien und Warnzeichen (schon in Großschrift), normal = Übriges. Beides leer: nichts Hervorgehobenes.
     * warn = die Warnzeichen einzeln, wie geschrieben.
     * @return array{gross:list<string>, normal:list<string>, warn:list<string>}
     */
    public static function zeilen(array $bogen, array $inhalt): array {
        $antworten = (array)($inhalt['antworten'] ?? []);
        $unklar = (array)($inhalt['unklar'] ?? []);
        $uebersetzt = (array)($inhalt['uebersetzt'] ?? []);
        $oben = ['allergie' => [], 'warnzeichen' => []];
        $offen = [];                                     // „Haben Sie Allergien? Ja“ ohne nähere Angabe: Kennung → Text; fällt weg, sobald die Folgefrage etwas sagt
        $normal = $blut = [];
        $zwei = [0, 0];
        $davor = [];                                     // Kennung → Kennung der Frage, an der sie hängt
        foreach ($bogen['bausteine'] ?? [] as $b) if (is_string($b['wenn']['id'] ?? null)) $davor[$b['id']] = $b['wenn']['id'];
        foreach ($bogen['bausteine'] ?? [] as $b) {
            $art = (string)($b['arzt'] ?? '');
            if (!isset(self::ARTEN[$art])) continue;
            $w = $antworten[$b['id']] ?? null;
            $name = rtrim((string)($b['kurz'] ?? '') !== '' ? (string)$b['kurz'] : (string)$b['frage'], ' :');
            if ($art === 'zweifragen') { $zwei[0]++; if ($w === 'ja') $zwei[1]++; continue; }
            $texte = [];
            if ($b['typ'] === 'janein') {
                if ($w !== (($b['arzt_nein'] ?? false) ? 'nein' : 'ja')) continue;
                if ($art === 'allergie') { $offen[$b['id']] = self::folge($bogen, $antworten, $unklar, $b['id']) ? 'ja, Angabe siehe unten' : 'ja, ohne nähere Angabe'; continue; }
                $texte[] = $art === 'warnzeichen' ? $name . ($w === 'nein' ? ': nein' : '') : ucfirst((string)$w);
            } elseif (in_array($b['typ'], ['auswahl', 'mehrfach'], true)) {
                foreach (is_array($w) ? $w : ($w === null ? [] : [$w]) as $i) {
                    if (is_int($i) && $art === 'warnzeichen' && ($b['optionen'][$i]['still'] ?? false)) $normal[] = $name . ': ' . $b['optionen'][$i]['text'];
                    elseif (is_int($i) && ($b['optionen'][$i]['arzt'] ?? false)) $texte[] = $b['optionen'][$i]['text'] . Bekannt::zusatz($inhalt, $b['id']);
                    elseif (is_string($i) && !self::nichts($i)) $texte[] = self::einzeilig($i);
                }
                if ($texte && $art === 'warnzeichen' && $b['typ'] === 'auswahl') $texte = [$name . ': ' . $texte[0]];
            } else {
                $offenText = is_string($unklar[$b['id']] ?? null);
                $t = $offenText ? $unklar[$b['id']] : (is_string($w) ? $w : '');
                $de = is_string($uebersetzt[$b['id']] ?? null) ? (string)$uebersetzt[$b['id']] : '';
                if ($art === 'blutverduenner') { $blut = array_merge($blut, self::blutverduenner($t . "\n" . $de)); continue; }
                if (!self::nichts($t, $de)) $texte[] = self::einzeilig($t) . ($de !== '' && $de !== $t ? ' [Übersetzung: ' . self::einzeilig($de) . ']' : '') . ($offenText ? ' (bitte prüfen)' : '');
            }
            if (!$texte) continue;
            // Nur eine genannte Allergie ersetzt „ja, ohne nähere Angabe“ der Fragen davor – ein Warnzeichen oder Hinweis nie
            if ($art === 'allergie') for ($v = $davor[$b['id']] ?? '', $n = 0; $v !== '' && $n < 80; $v = $davor[$v] ?? '', $n++) unset($offen[$v]);
            if (isset($oben[$art])) array_push($oben[$art], ...$texte); else $normal[] = $name . ': ' . implode(', ', $texte);
        }
        array_push($oben['allergie'], ...array_values($offen));
        $gross = [];
        foreach (['allergie' => 'Allergien', 'warnzeichen' => 'Warnzeichen'] as $art => $wort) if ($oben[$art]) $gross[] = mb_strtoupper($wort . ': ' . implode('; ', array_unique($oben[$art])), 'UTF-8');
        if ($blut) array_unshift($normal, 'Mögliche Blutverdünner (aus der Medikamentenangabe): ' . implode(', ', array_unique($blut)));
        if ($zwei[0] >= 2 && $zwei[0] === $zwei[1]) $normal[] = 'Zwei-Fragen-Test (Stimmung): ' . ($zwei[0] === 2 ? 'beide' : 'alle') . ' Fragen mit Ja beantwortet';
        return ['gross' => $gross, 'normal' => $normal, 'warn' => array_values(array_unique($oben['warnzeichen']))];
    }

    /** Nur die Warnzeichen (Warnzeichen.php). @return list<string> */
    public static function warnzeichen(array $bogen, array $inhalt): array {
        foreach ($bogen['bausteine'] ?? [] as $b) if (($b['arzt'] ?? '') === 'warnzeichen') return self::zeilen($bogen, $inhalt)['warn'];
        return [];
    }

    /** Erste Zeilen des Akteneintrags, '' = nichts Hervorgehobenes. $je > 0: jede Zeile höchstens so lang, mit Vermerk. */
    public static function text(array $bogen, array $inhalt, int $je = 0): string {
        $z = self::zeilen($bogen, $inhalt);
        return implode("\n", array_map(static fn($t) => $je > 0 && mb_strlen($t) > $je ? mb_substr($t, 0, $je) . ' … (gekürzt, ganz im PDF)' : $t, [...$z['gross'], ...$z['normal']]));
    }

    /** Kasten oben in der ausgefüllten Einladung. */
    public static function html(array $bogen, array $inhalt): string {
        $z = self::zeilen($bogen, $inhalt);
        if (!$z['gross'] && !$z['normal']) return '';
        return '<div class="fb-arzt' . ($z['gross'] ? ' oben' : '') . '" role="note" aria-label="Kurzfassung für den Arzt">' . implode('', array_map(static fn($t) => '<p class="gross">' . fb_h($t) . '</p>', $z['gross']))
            . implode('', array_map(static fn($t) => '<p>' . fb_h($t) . '</p>', $z['normal'])) . '</div>';
    }
}
