<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Mehrere Termine auf den Seiten: „Mehrere Termine“ unter den Zeiten, Einstellung „Zweiter Termin danach“, Zugehörigkeit in der Tagesliste. Eingehängt über BuchungAnsicht. */
final class MehrereAnsicht extends Ansicht {
    /** Terminarten, die nach dieser kommen können. @return array<string,string> Kennung → Name */
    private static function andere(string $art): array {
        $o = [];
        foreach (Terminarten::liste() as $a) if ($a['kennung'] !== $art && Zeitplan::hatZeiten((string)$a['kennung'])) $o[(string)$a['kennung']] = (string)$a['name'];
        return $o;
    }

    private static function wahl(array $werte, string $gewaehlt, string $attr): string {
        $o = '<select' . $attr . '>';
        foreach ($werte as $w => $text) $o .= '<option value="' . self::h((string)$w) . '"' . ((string)$w === $gewaehlt ? ' selected' : '') . '>' . self::h($text) . '</option>';
        return $o . '</select>';
    }

    private static function einheiten(): array { return array_map(static fn(array $e): string => $e[1], Mehrere::EINHEITEN); }

    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    /** Erst ab zwei Terminarten; ohne die Zeile fehlt sie ganz */
    public static function zweiter(array $a): string {
        $art = (string)$a['kennung'];
        $f = Mehrere::folge($art);
        $arten = self::andere($art) + ($f ? [$f['folge'] => $f['name']] : []);
        if (!$arten) return '';
        $n = $f['mindestens'] ?? 3; $einheit = $f['einheit'] ?? 'werktage';
        return self::form('folge-speichern', ['art' => $art, 'mehr' => 'zweiter'], '<p>Kommt der Patient danach noch einmal, zum Beispiel zur Besprechung? Beim Vergeben schlägt der Kalender den zweiten Termin gleich mit vor.</p>'
            . '<label>Terminart' . self::wahl(['' => 'nein'] + $arten, $f['folge'] ?? '', ' name="folge" data-kal-folge') . '</label>'
            . '<div class="kal-nur-folge"><label class="kal-luft-zahl">frühestens <input type="number" name="mindestens" min="1" max="' . Mehrere::DANACH . '" value="' . $n . '">' . self::wahl(self::einheiten(), $einheit, ' name="einheit" aria-label="Tage oder Werktage"') . ' später</label>'
            . '<div class="kal-probe" data-kal-probetext="folge" aria-live="polite">' . self::beispiel($a, ['folge' => $f['folge'] ?? '', 'mindestens' => (string)$n, 'einheit' => $einheit]) . '</div><small class="muted">Werktage sind die Tage, an denen Ihre Praxis laut Öffnungszeiten offen ist.</small></div>'
            . '<button class="secondary">Speichern</button>', 'kal-einst kal-schmal', ZeitenAnsicht::probeAttr());
    }

    public static function zweiterWert(array $a): string { return Mehrere::folge((string)$a['kennung'])['name'] ?? 'nein'; }

    /** „Beispiel: Blutabnahme am Mo 11.01., Besprechung frühestens am Do 14.01.“ $in = Felder des Formulars */
    public static function beispiel(array $a, array $in): string {
        $f = is_string($in['folge'] ?? null) && $in['folge'] !== '' ? Terminarten::eine($in['folge']) : null;
        $n = is_string($in['mindestens'] ?? null) && ctype_digit($in['mindestens']) && strlen($in['mindestens']) < 4 ? (int)$in['mindestens'] : 0;
        if (!$f) return '';
        if ($n < 1 || $n > Mehrere::DANACH) return '<p class="kal-probefehler">Bitte 1 bis ' . Mehrere::DANACH . ' eintragen.</p>';
        $paket = Oeffnung::paket(\kal_modul());
        $tag = Mehrere::fruehestens($paket, Zeit::plus(Zeit::montag(Zeit::heute()), 6), 1, 'werktage');      // nächste Woche, der erste Tag, an dem offen ist
        return '<p>Beispiel: ' . self::h((string)$a['name']) . ' am ' . Zeit::kurz($tag) . ', ' . self::h((string)$f['name']) . ' frühestens am <strong>' . Zeit::kurz(Mehrere::fruehestens($paket, $tag, $n, ($in['einheit'] ?? '') === 'tage' ? 'tage' : 'werktage')) . '</strong></p>';
    }

    // ---- Termin vergeben --------------------------------------------------------------------------------------------

    /** Unter den Zeiten: der übliche zweite Termin als offene Zeile, „Mehrere Termine“ zugeklappt, darunter die Liste (buchung.js). Die Felder gehören bewusst zu keinem Formular: Sie suchen nur. */
    public static function unterZeiten(string $art): string {
        if (!Zeitplan::hatZeiten($art)) return '';
        $f = Mehrere::folge($art);
        if ($f && !Zeitplan::hatZeiten($f['folge'])) $f = null;
        $arten = self::andere($art);
        if (!$arten && $art === Online::art()) return '';      // eine Praxis nur mit Akutterminen sieht davon nichts
        $zahl = static fn(string $was, int $wert, int $min, int $max, string $name): string => '<input type="number" form="" min="' . $min . '" max="' . $max . '" value="' . $wert . '" data-kal-reihe="' . $was . '" aria-label="' . $name . '">';
        $knopf = static fn(string $weg): string => '<button type="button" class="secondary small" data-kal-vorschlagen="' . $weg . '">Vorschlagen</button>';
        $o = $f ? '<p class="kal-danach" data-kal-wege>' . self::ico('kalender') . '<span>Danach: <strong>' . self::h($f['name']) . '</strong>, frühestens ' . Mehrere::abstandText($f['mindestens'], $f['einheit']) . ' später</span>' . $knopf('fest') . '</p>' : '';
        $o .= '<p class="kal-einladung" data-kal-wege data-kal-einladung hidden>' . self::ico('kalender') . '<span></span>' . $knopf('') . '</p>'      // füllt buchung.js, wenn der gewählte Patient eingeladen ist
            . '<details class="kal-andere kal-mehrere" data-kal-wege><summary>' . self::ico('plus') . 'Mehrere Termine</summary><div class="kal-andere-innen">'
            . '<div class="kal-weg"><h3>Wiederholen</h3><label class="kal-luft-zahl">alle ' . $zahl('abstand', 1, 1, Mehrere::ABSTAND, 'Abstand') . self::wahl(['wochen' => 'Wochen', 'monate' => 'Monate', 'tage' => 'Tage'], 'wochen', ' form="" data-kal-reihe="einheit" aria-label="Wochen, Monate oder Tage"') . '</label><label class="kal-luft-zahl">insgesamt ' . $zahl('anzahl', 6, 2, Mehrere::MAX, 'Zahl der Termine') . ' Termine</label>' . $knopf('reihe') . '</div>'
            . ($arten ? '<div class="kal-weg"><h3>Zweiter Termin danach</h3><label class="kal-luft-zahl">' . self::wahl($arten, $f['folge'] ?? '', ' form="" data-kal-folge="folge" aria-label="Terminart"') . '</label><label class="kal-luft-zahl">frühestens ' . str_replace('data-kal-reihe', 'data-kal-folge', $zahl('mindestens', $f['mindestens'] ?? 3, 1, Mehrere::DANACH, 'frühestens später')) . self::wahl(self::einheiten(), $f['einheit'] ?? 'werktage', ' form="" data-kal-folge="einheit" aria-label="Tage oder Werktage"') . ' später</label>' . $knopf('folge') . '</div>'
                . '<div class="kal-weg"><h3>Termin davor</h3><label class="kal-luft-zahl">' . self::wahl($arten, '', ' form="" data-kal-davor="davor" aria-label="Terminart davor"') . '</label><label class="kal-luft-zahl">' . str_replace('data-kal-reihe', 'data-kal-davor', $zahl('von', 5, 1, Mehrere::DANACH, 'mindestens Tage vorher') . 'bis ' . $zahl('bis', 9, 1, Mehrere::DANACH, 'höchstens Tage vorher')) . 'Tage vorher</label>' . $knopf('davor') . '</div>' : '') . '</div></details>';
        // Nach einem Fehler steht die Liste wieder da, mit einem neuen Vorschlag für das, was inzwischen weg ist
        $da = is_string($_GET['mehr'] ?? null) && preg_match('/^\d{1,11}(,\d{1,11}){1,' . (Mehrere::MAX - 1) . '}$/D', $_GET['mehr']) && is_string($_GET['mehr_art'] ?? null) && preg_match('/^[a-z0-9]{1,30}(,[a-z0-9]{1,30})*$/D', $_GET['mehr_art']) ? ' data-da="' . $_GET['mehr'] . '" data-da-art="' . $_GET['mehr_art'] . '" data-da-weg="' . Mehrere::weg($_GET['mehr_weg'] ?? null) . '"' : '';
        return $o . '<div class="kal-reihe" data-kal-mehrere data-ziel="' . self::a('/mehrere') . '" data-csrf="' . self::h(self::$csrf) . '" data-art="' . self::h($art) . '"' . (($m = Frei::$laenger[$art] ?? 0) ? ' data-dauer="' . $m . '"' : '') . ($f ? ' data-fest="' . self::h('folge:' . $f['folge'] . ':' . $f['einheit'] . ':' . $f['mindestens']) . '"' : '') . $da . ' aria-live="polite" hidden></div>';
    }

    // ---- Tagesliste -------------------------------------------------------------------------------------------------

    /** „2 von 6“ */
    public static function marke(array $t): string {
        $alle = array_column(Mehrere::alle($t['verbund']), 'id');
        $i = array_search($t['id'], $alle, true);
        return $i === false || count($alle) < 2 ? '' : ' <span class="tag opt">' . ($i + 1) . ' von ' . count($alle) . '</span>';
    }

    public static function menue(array $t): string {
        $alle = Mehrere::alle($t['verbund']);
        if (count($alle) < 2) return '';
        $o = '';
        foreach ($alle as $x) $o .= '<li>' . ($x['id'] === $t['id'] ? '<strong>' . Zeit::kurz($x['tag']) . ', ' . Zeit::uhrVon($x['beginn']) . '</strong>' : '<a href="' . self::a('/?tag=' . $x['tag'] . '&id=' . $x['id']) . '#t' . $x['id'] . '">' . Zeit::kurz($x['tag']) . ', ' . Zeit::uhrVon($x['beginn']) . '</a>') . '</li>';
        return '<details class="kal-alle"><summary class="kal-eintrag">' . (count($alle) === 2 ? 'Beide Termine' : 'Alle ' . count($alle) . ' Termine') . ' zeigen</summary><ol>' . $o . '</ol></details>';
    }

    /** Im Formular „Absagen“: nur dieser ist vorgewählt; die Rückfrage am Knopf nennt die Zahl (buchung.js) */
    public static function absagen(array $t): string {
        $n = count(Mehrere::abHier($t['id']));
        if ($n < 2) return '';
        // Kommt vor diesem noch einer, der nur seinetwegen vergeben ist, entfallen beide, außer jemand wählt „nur dieser“
        $mit = Mehrere::mitDavor($t['id']); $d = $mit ? Mehrere::davor($t['id']) : null;
        return ($d ? '<p class="kal-mit-davor">Damit entfällt auch: ' . self::h($d['name']) . ' am ' . Zeit::kurz($d['tag']) . '</p>' : '') . '<div class="vg-chips kal-abhier" role="group" aria-label="Welche Termine absagen?">' . self::chip('radio', 'ab_hier', '0', 'nur dieser', !$d) . self::chip('radio', 'ab_hier', '1', $n === 2 && count(Mehrere::alle($t['verbund'])) === 2 ? 'beide' : 'ab hier alle ' . $n, (bool)$d, ' data-kal-abhier="' . ($n === 2 ? 'Beide' : 'Alle ' . $n) . ' absagen?"') . '</div>';
    }

    /** Auf der Seite „Verlegen“: nur dieser ist vorgewählt */
    public static function verlegen(array $t): string {
        $n = count(Mehrere::abHier($t['id']));
        if ($n < 2) return '';
        return '<div class="vg-chips kal-abhier" role="group" aria-label="Welche Termine verlegen?">' . self::chip('radio', 'ab_hier', '0', 'nur dieser', true, ' form="kal-form"') . self::chip('radio', 'ab_hier', '1', $n === 2 && count(Mehrere::alle($t['verbund'])) === 2 ? 'beide' : 'ab hier alle ' . $n, false, ' form="kal-form"') . '</div>'
            . '<p class="muted kal-abhier-text">' . (Mehrere::mitDavor($t['id']) ? '„Beide“: Der Termin davor bleibt, wenn der Abstand noch passt. Sonst sucht der Kalender eine passende Zeit und sagt es Ihnen. ' : 'Alle rücken um gleich viele Tage. Ist dort nichts frei, nimmt der Kalender die nächste freie Zeit und sagt es Ihnen. ') . ($n === 2 ? 'Die SMS nennt dann beide.' : 'Die SMS nennt dann den ersten.') . '</p>';
    }

    /** „in der SMS zu Mo 11.01.“ */
    public static function sms(array $t): string {
        $s = Mehrere::smsTermin($t);
        if (!$s) return '';
        $zu = 'in der SMS zu ' . Zeit::kurz($s['tag']);
        return $s['stand'] === 'fehler' ? '<small class="kal-fehler">SMS nicht verschickt (' . $zu . ')</small>' : '<small class="muted">' . ($t['stand'] === 'abgesagt' ? 'Absage ' : '') . $zu . '</small>';
    }
}
