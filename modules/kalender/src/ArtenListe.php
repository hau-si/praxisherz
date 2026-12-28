<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Einstellungen → Terminzeiten, ganz oben: alle Terminarten mit je einem Schalter für Homepage und Telefon (Aktion art-schalter). Ein Klick genügt, wenn alles erfüllt ist; sonst bleibt der Schalter
 * aus, und die Zeile nennt den einen Schritt, der als Nächstes fehlt (schritt()). Mit welchen Tagen und Anteilen, steht weiter bei „Online buchen“ und „Am Telefon buchen“.
 */
final class ArtenListe extends Ansicht {
    public const WO = ['homepage' => 'Homepage', 'telefon' => 'Telefon'];
    /** Aus der Adresse: Zu diesem Schalter der gewählten Terminart steht der fehlende Schritt da. */
    public static string $schritt = '';
    /** Fehlernummer: Was fehlt, steht schon gelb an der Zeile, eine Meldung darüber sagte dasselbe zweimal */
    public const STEHT_DA = 1;

    /** @param list<array<string,mixed>> $arten */
    public static function html(\PraxisherzModul $k, array $arten, string $wahl): string {
        $o = '<div class="kal-plankopf" id="terminarten"><h3>Terminarten</h3><a class="ib haupt" href="' . self::a('/einstellungen?art=neu') . '#neueart" title="Neue Terminart" aria-label="Neue Terminart">' . self::ico('plus') . '</a></div>'
            . '<p class="muted">Schalten Sie je Terminart ein, wo Patienten selbst buchen können. Alles andere vergibt weiter nur Ihr Team.</p>'
            . '<ul class="kal-artliste"><li class="kopf" aria-hidden="true"><span>Terminart</span><span>Dauer</span><span>Homepage</span><span>Telefon</span><span>Fragebogen geht mit</span><span></span></li>';
        $boegen = Terminbogen::liste();
        foreach ($arten as $a) {
            $art = (string)$a['kennung']; $da = $art === $wahl;
            $o .= '<li' . ($da ? ' class="wahl"' : '') . '><a class="kal-artname" href="' . self::a('/einstellungen?art=' . $art) . '#wann"' . ($da ? ' aria-current="true"' : '') . '>' . self::ico((string)$a['symbol']) . '<span>' . self::h((string)$a['name']) . ((int)$a['aktiv'] ? '' : ' (aus)') . '</span></a>'
                . '<span class="muted kal-artdauer">' . (int)$a['dauer'] . ' Min.</span>' . self::wo($a, 'homepage', self::homepage($a)) . self::wo($a, 'telefon', self::telefon($a)) . BesuchAnsicht::bogen($a, $boegen)
                . '<a class="ib" href="' . self::a('/einstellungen?art=' . $art) . '#wann" title="Ändern" aria-label="' . self::h((string)$a['name']) . ' ändern">' . self::ico('bearbeiten') . '</a>'
                . ($da && isset(self::WO[self::$schritt]) && ($s = self::schritt($k, $a, self::$schritt)) ? self::hinweis($a, self::$schritt, $s) : '') . '</li>';
        }
        return $o . '</ul>' . BesuchAnsicht::bogenHinweis($arten) . BesuchAnsicht::vorschlag() . LaborAnsicht::vorschlag() . (OnlineArten::gekuerzt() ? '<p class="muted">Auf der Homepage stehen so viele Zeiten, wie sie fassen kann. Die spätesten kommen von selbst dazu, sobald Platz ist.</p>' : '');
    }

    /** @return array{0:bool, 1:string} an, Wort daneben */
    private static function homepage(array $a): array { return [($w = OnlineArten::weg($a)) !== 'aus', ['aus' => 'aus', 'link' => 'mit Terminlink', 'alle' => 'für alle'][$w]]; }
    private static function telefon(array $a): array {
        if (!(int)$a['telefon']) return [false, 'aus'];
        return [true, match (true) { Menue::halt() => 'angehalten', Menue::telefon() === '' => 'wartet auf das Telefon', OnlineArten::istWeitere($a) && !Menue::gesprochen($a) => Menue::ansagenHaengen() ? 'Ansagen fehlen' : 'Ansagen entstehen', default => 'buchbar' }];
    }

    /** @param array{0:bool, 1:string} $z */
    private static function wo(array $a, string $wo, array $z): string {
        $text = $a['name'] . ' ' . ($wo === 'homepage' ? 'auf der Homepage' : 'am Telefon') . ($z[0] ? ' ausschalten' : ' einschalten');
        return self::form('art-schalter', ['art' => $a['kennung'], 'wo' => $wo, 'an' => $z[0] ? 0 : 1], '<b>' . self::WO[$wo] . '</b><button class="schalter' . ($z[0] ? ' an' : '') . '" title="' . ($z[0] ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . self::h($text) . '"></button><small>' . $z[1] . '</small>', 'kal-artwo');
    }

    // ---- Was fehlt noch? ------------------------------------------------------------------------------------------------

    /**
     * Der eine Schritt, der vor dem Einschalten fehlt; null = nichts. ziel = Adresse in den Einstellungen ('' = es gibt keine), sperre = Zeiten, die nur noch als in T2med gesperrt zu bestätigen sind
     * @return array{satz:string, ziel:string, sperre:string}|null
     */
    public static function schritt(\PraxisherzModul $k, array $a, string $wo): ?array {
        $art = (string)$a['kennung']; $weitere = OnlineArten::istWeitere($a); $online = $wo === 'homepage';
        $o = static fn(string $satz, string $ziel = '', string $sperre = ''): array => ['satz' => $satz, 'ziel' => $ziel, 'sperre' => $sperre];
        $hier = '?art=' . $art;
        if (!(int)$a['aktiv']) return $o('Diese Terminart ist ausgeschaltet. Bitte zuerst bei „Vergeben“ auf „ja“ stellen.', $hier . '&mehr=name#name');
        if (!$online && Anruf::istAnruf($a)) return $o(Menue::geht($art), $hier . '&mehr=name#name');
        if (!Zeitplan::hatZeiten($art)) return $o('Bitte zuerst Terminzeiten eintragen.', $hier . '#wann');
        if (($g = !$online ? Menue::geht($art) : ($weitere ? OnlineArten::geht($k, $a) : Online::geht($k, $art))) !== '') return $o($g);
        if (!$online && !(int)$a['telefon'] && Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE telefon = 1') >= Menue::ARTEN_MAX) return $o(Menue::ZU_VIELE);
        if ($online && $weitere && $a['online_weg'] !== 'link' && mb_strlen(OnlineArten::name($a)) > OnlineArten::NAME_MAX) return $o('Der Name ist für die Homepage zu lang. Bitte dort einen kürzeren eintragen.', $hier . '&mehr=absagen#absagen');
        if (!$online && $weitere && mb_strlen(Menue::ansagename($a)) > Menue::NAME_MAX) return $o('Der Name ist für die Ansage zu lang. Bitte einen kürzeren eintragen.', '#tel-' . $art);
        if ($online && !($weitere && $a['online_weg'] === 'link') && !Online::woerterHaken()) return $o('Die Notfall- und Krisenwörter müssen einmal ärztlich geprüft sein. Danach unter „Online buchen“ den Haken setzen.', '#woerter');
        if (($z = T2medSperre::unbestaetigt($art, Oeffnung::paket($k))) !== '') return $o('Sind diese Zeiten in T2med gesperrt? Sonst gibt es Termine doppelt: ' . $z . '.', '', $z);
        return null;
    }

    private static function hinweis(array $a, string $wo, array $s): string {
        return '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . self::h($s['satz']) . ' '
            . ($s['sperre'] !== '' ? self::form('art-schalter', ['art' => $a['kennung'], 'wo' => $wo, 'an' => 1, 'gesperrt' => 1], '<button class="small">Ja, sind gesperrt: einschalten</button>', 'inline') : '')
            . ($s['ziel'] !== '' ? '<a href="' . (str_starts_with($s['ziel'], '#') ? $s['ziel'] : self::a('/einstellungen' . $s['ziel'])) . '">Dorthin</a>' : '') . '</div></div>';
    }

    /** Aktion art-schalter: art, wo, an, gesperrt = Haken „in T2med gesperrt“. Tage, Anteil und Namen bleiben, wie sie zuletzt waren. @return string Meldung */
    public static function schalten(\PraxisherzModul $k, array $in, string $wer): string {
        $a = Terminarten::eine(is_string($in['art'] ?? null) ? $in['art'] : '') ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $wo = is_string($in['wo'] ?? null) && isset(self::WO[$in['wo']]) ? $in['wo'] : throw new \InvalidArgumentException('Unbekannte Aktion.');
        $art = (string)$a['kennung']; $an = !empty($in['an']); $gesperrt = empty($in['gesperrt']) ? [] : ['gesperrt' => 1];
        if ($an && ($s = self::schritt($k, $a, $wo)) && ($s['sperre'] === '' || !$gesperrt)) throw new \InvalidArgumentException($s['satz'], self::STEHT_DA);
        if ($wo === 'telefon') return Menue::speichern($k, ['telefon' => $an ? 1 : 0] + $gesperrt, $wer, $art);
        if (OnlineArten::istWeitere($a)) return OnlineArten::speichern($k, $art, ['online' => $an ? (string)$a['online_weg'] : 'aus'] + $gesperrt, $wer);
        return Online::speichern($k, $art, ['online' => $an ? 1 : 0] + $gesperrt + array_map('strval', array_intersect_key($a, ['vorlauf_tage' => 1, 'vorlauf_min' => 1, 'homepage_anteil' => 1])), $wer);
    }
}
