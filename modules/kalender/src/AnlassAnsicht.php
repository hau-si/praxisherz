<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Suche „Worum geht es?“ auf „Termin vergeben“ und was daraus folgt: Terminart, Dauer, Fragebogen. Dazu der Fragebogen am Termin in der Tagesliste. */
final class AnlassAnsicht extends Ansicht {
    /** Eingeschaltete Anlässe, die sich gerade vergeben lassen; ein Anlass für alle Terminarten steht einmal da, mit der gerade gewählten. @return list<array{id:int, name:string, symbol:string, art:string, art_name:string, dauer:int, bogen:string, woerter:list<string>}> */
    public static function daten(string $gewaehlt = ''): array {
        $arten = [];
        foreach (Terminarten::liste() as $a) if (Zeitplan::hatZeiten((string)$a['kennung'])) $arten[(string)$a['kennung']] = $a;
        if (!$arten) return [];
        if (!isset($arten[$gewaehlt])) $gewaehlt = array_key_first($arten);
        $w = Woerter::anlaesse(); $boegen = Terminbogen::liste(); $o = [];
        foreach (Terminarten::anliegen() as $x) {
            $art = $arten[(string)($x['terminart'] ?? $gewaehlt)] ?? null;
            if ($art) $o[] = ['id' => (int)$x['id'], 'name' => (string)$x['name'], 'symbol' => (string)$x['symbol'], 'art' => (string)$art['kennung'], 'art_name' => (string)$art['name'], 'dauer' => (int)($x['dauer'] ?: $art['dauer']), 'bogen' => (string)($boegen[(int)$x['bogen']]['titel'] ?? ''), 'woerter' => $w[(int)$x['id']] ?? []];
        }
        return $o;
    }

    /** Suchfeld oben auf „Termin vergeben“; gesucht wird im Browser, der Text geht nirgends hin (mit KI erst auf Knopfdruck). $mit = weitere Angaben der Adresse */
    public static function suche(\PraxisherzModul $k, string $art, string $mit): string {
        $d = self::daten($art);
        if (!$d) return '';
        $felder = array_map(static fn(array $x): array => ['id' => $x['id'], 'name' => $x['name'], 'woerter' => $x['woerter'], 'dazu' => implode(' · ', array_filter([$x['art_name'], $x['dauer'] . ' Min.', $x['bogen'] !== '' ? 'Fragebogen' : ''])), 'link' => self::u('/vergeben?art=' . $x['art'] . '&anlass=' . $x['id'] . $mit)], $d);
        $ki = AnlassKi::anbieter($k) ? ' data-ki="' . self::a('/anlass-ki') . '" data-csrf="' . self::h(self::$csrf) . '" data-warten="' . AnlassKi::WARTEN . '"' : '';
        return '<div class="kal-suche" data-kal-anlass-suche' . $ki . '><label for="kal-worum">Was braucht der Patient? <small class="muted" data-kal-p>Stichwort, zum Beispiel „' . self::h((string)$d[0]['name']) . '“</small></label><input type="search" id="kal-worum" maxlength="' . AnlassKi::SATZ_MAX . '" autocomplete="off" placeholder="Anliegen suchen" form="" data-nicht-merken><div class="kal-suche-aus" aria-live="polite" hidden></div>'
            . '<script type="application/json">' . json_encode($felder, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script></div>';
    }

    /** Haken „Fragebogen schicken“ für den gewählten Anlass, sonst für die Terminart; '' = beide haben keinen. Beim Anlass ist er vorgewählt, bei der Terminart nur mit „geht von selbst mit“. */
    public static function haken(\PraxisherzModul $k, array $art, int $anlass): string {
        $b = ($zu = $anlass ? Terminbogen::zu([$anlass]) : null) ?? Terminbogen::derArt($art);
        $vor = $zu || (int)$art['bogen_auto'];
        return !$b || !$k->nachrichtenBereit()['sms'] ? '' : '<label class="check kal-bogen"><input type="checkbox" name="bogen" value="1" form="kal-form"' . ($vor ? ' checked' : '') . '> Fragebogen „' . self::h($b['titel']) . '“ per SMS schicken <small class="muted">' . (Terminbogen::kann('neutral') ? 'an eine neue Nummer ohne Namen und Grund' : 'nur an eine hinterlegte Handynummer') . '</small></label><input type="hidden" name="bogen_frage" value="1" form="kal-form">' . ($vor ? '<input type="hidden" name="bogen_vor" value="1" form="kal-form">' : '');
    }

    /** Fragebögen am Termin: eine Zeile, aufgeklappt die Antworten; Warnzeichen stehen immer offen da. */
    public static function boegen(\PraxisherzModul $k, array $t): string {
        $o = $offen = '';
        if (in_array($t['stand'], ['gebucht', 'vorgemerkt'], true) && $t['ende'] > Zeit::jetzt() && ($grund = Terminbogen::offen($t['id'])) !== '') $offen = '<small class="kal-bogen-offen" data-kal-p>' . self::ico('dokument') . '<span>Fragebogen noch nicht verschickt: ' . self::h($grund) . '</span>' . (empty(self::$r['kalender']) || !self::menue($t) ? '' : self::form('bogen-schicken', ['id' => $t['id'], 'von_tag' => $t['tag']], '<button class="secondary small">Fragebogen schicken</button>', 'inline')) . '</small>';
        foreach (Terminbogen::am($k, $t['id']) as $b) {
            $text = Terminbogen::STAENDE[$b['stand']] ?? '';
            if ($b['stand'] !== 'da') { $o .= '<small class="' . ($b['stand'] === 'fehler' ? 'kal-fehler' : 'muted') . '">' . self::h($text) . ($b['grund'] !== '' ? '<span data-kal-p>: ' . self::h($b['grund']) . '</span>' : '') . '</small>'; continue; }
            $zeilen = '';
            foreach ($b['zeilen'] as $z) $zeilen .= '<dt>' . self::h((string)$z['frage']) . '</dt><dd' . (empty($z['hinweis']) ? '' : ' class="hinweis"') . '>' . nl2br(self::h((string)$z['text'])) . '</dd>';
            $warn = $b['warn'] ? '<div class="kal-bogen-warn" role="note">' . self::ico('warnung') . '<div><strong>Warnzeichen im Fragebogen</strong> ' . self::h(implode(' · ', $b['warn'])) . '</div>' . ($b['gesehen'] || empty(self::$r['kalender']) ? '' : self::form('bogen-gesehen', ['auftrag' => $b['auftrag'], 'id' => $t['id'], 'von_tag' => $t['tag']], '<button class="secondary small">Gesehen</button>', 'inline')) . '</div>' : '';
            $o .= '<div class="kal-bogen-da" data-kal-p>' . $warn . '<details><summary>' . self::ico('dokument') . self::h($text) . ' <span class="muted">' . self::h($b['titel']) . '</span></summary><dl>' . ($zeilen ?: '<dt>Keine Antworten</dt>') . '</dl>' . self::sprung($k, $b['einladung']) . '</details></div>';
        }
        return $offen . $o;
    }

    /** Zum ganzen Bogen mit Unterschrift und Ablage im Modul Fragebogen; '' = diese Person öffnet es nicht */
    private static function sprung(\PraxisherzModul $k, string $einladung): string {
        if ($einladung !== '') foreach ((array)($k->menue()['ids'] ?? []) as $href => $id) if ($id === 'fragebogen') return '<p><a href="' . self::h(rtrim((string)$href, '/')) . '/?id=' . rawurlencode($einladung) . '">Im Fragebogen öffnen</a></p>';
        return '';
    }

    /** Eintrag im Menü „…“ des Termins, solange noch kein Bogen unterwegs ist */
    public static function menue(array $t): string {
        $b = in_array($t['stand'], ['gebucht', 'vorgemerkt'], true) && $t['ende'] > Zeit::jetzt() && !array_filter(Terminbogen::am(\kal_modul(), $t['id']), static fn(array $x): bool => in_array($x['stand'], ['unterwegs', 'pruefen', 'da'], true)) ? Terminbogen::fuerTermin($t) : null;
        return $b ? self::form('bogen-schicken', ['id' => $t['id'], 'von_tag' => $t['tag']], '<button class="kal-eintrag">Fragebogen schicken<small data-kal-p>' . self::h($b['titel']) . '</small></button>') : '';
    }

    /** Einstellungen → Anlässe: Fragebogen bei Online-Buchungen und KI-Suche */
    public static function einstellungen(\PraxisherzModul $k): string {
        $o = Terminbogen::liste() ? self::schalter('bogen_online', Terminbogen::online(), 'Fragebogen auch nach einer Online-Buchung schicken', 'Wählt der Patient auf der Homepage einen Anlass mit Fragebogen, geht der Fragebogen von selbst per SMS hinaus. Nur, wenn Name, Geburtsdatum und Handynummer zum Verzeichnis passen.') : '';
        $e = AnlassKi::einstellung();
        $alle = $k->kiAnbieter();
        $o .= '<h3 id="anlass-ki">KI-Suche, wenn die Liste nichts findet</h3><p>Nur für das Team. Die KI bekommt die Namen der Anlässe und das getippte Stichwort, nie den Patienten. Bitte dort keinen Namen eintippen.</p>';
        if (!$alle) return $o . '<p class="muted">Dafür braucht es einen KI-Anbieter (Einrichtung → Verbindungen → KI).</p>';
        $wahl = '<option value="">aus</option>'; $extern = false;
        foreach ($alle as $a) { $wahl .= '<option value="' . self::h($a['id']) . '"' . ($a['id'] === $e['anbieter'] ? ' selected' : '') . '>' . self::h($a['name']) . ($a['extern'] ? ' (extern)' : '') . '</option>'; $extern = $extern || $a['extern']; }
        $z = $e['zugestimmt'];
        return $o . self::form('anlass-ki', [], '<label>KI-Anbieter<select name="anbieter">' . $wahl . '</select></label>' . ($extern ? '<label class="check"><input type="checkbox" name="ja" value="1"' . ($z ? ' checked' : '') . '> Ich stimme für die Praxis zu, dass das Stichwort an den externen Dienst geht.</label>' . ($z ? '<p class="muted">Zugestimmt von ' . self::h((string)$z['name']) . ' am ' . Zeit::datum(Zeit::tagVon((int)$z['zeit'])) . '</p>' : '') : '') . '<button>Speichern</button>', 'kal-schmal');
    }
}
