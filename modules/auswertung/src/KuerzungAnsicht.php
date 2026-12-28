<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Abzug der HZV wegen Mengenbegrenzung: Karte auf der Seite „Bescheide“ und die Zeilen neben Umsatz, Zuschlägen und Grenzen. Nur Anzeige; gerechnet wird in Kuerzung. */
final class KuerzungAnsicht extends Ansicht {
    public const NAME = 'Abzug Mengenbegrenzung, geschätzt';
    private static function p(float $n): string { return number_format($n, 1, ',', '.') . "\u{A0}%"; }

    /** Woher der Anteil kommt. @param array<string,mixed> $k Kuerzung::fuer() */
    private static function woher(array $k): string {
        return $k['art'] === 'hand' ? 'von Hand eingetragen' : 'aus ' . Quartal::spanne($k['quartale']);
    }
    private static function steigt(): string { return 'Kann noch steigen: Abzüge für die letzten Quartale kommen hier oft erst später.'; }

    // ---- Zeilen neben den Summen
    /** Je Vertrag mit Mengenbegrenzung und Statistik, aber ohne Abzug laut Nachweis; der Abzug ist in den Summen schon drin. @param array<string,mixed> $umsatz Zuschlaege::umsatz() */
    public static function zeilen(string $q, array $umsatz): string {
        if (!Zahl::$geld || !($umsatz['hzv']['gerechnet'] ?? false)) return '';
        $da = []; foreach ([...array_keys($umsatz['hzv']['ziffern']), ...array_keys($umsatz['hzv']['werte'])] as $k) $da[(string)preg_replace('/[|.].*$/D', '', (string)$k)] = true;
        $o = ''; $keiner = $offen = $bereit = [];
        foreach (Kuerzung::vertraege()['mit'] as $v => $kurz) {
            if (!isset($da[$v])) continue; $k = Angaben::kuerzung($v, $q); $b = (int)($umsatz['hzv']['werte']["$v.kuerzung"][0] ?? 0);
            if ($k === null) { if (Kuerzung::liegtBereit($v)) $bereit[] = $kurz; else $offen[] = $kurz; }
            elseif ($k['art'] !== 'nachweis' && $b !== 0) $o .= '<li>' . self::h('HZV ' . $kurz . ', ' . self::NAME . ': ') . '<strong>' . Zahl::euro($b, false) . '</strong> (' . self::p($k['prozent']) . ', ' . self::woher($k) . '), schon abgezogen.' . ($k['offen'] ? ' ' . self::steigt() : '') . '</li>';
            elseif ($k['art'] !== 'nachweis' && $k['prozent'] <= 0) $keiner[] = $kurz;
        }
        $ziel = static fn(string $t): string => ' <a href="' . self::a('/bescheide' . (self::$r['admin'] && $t !== 'Nachweis einlesen' ? '#werte' : '')) . '">' . $t . '</a>';
        if ($bereit) $o .= '<li>' . self::h('HZV ' . implode(', ', $bereit)) . ': Der Abzug wegen Mengenbegrenzung steht im Nachweis, ist aber noch nicht übernommen.' . $ziel('Ansehen') . '</li>';
        if ($offen) $o .= '<li>' . self::h('HZV ' . implode(', ', $offen)) . ': Ob etwas wegen Mengenbegrenzung abgezogen wird, ist unbekannt.' . $ziel('Nachweis einlesen') . '</li>';
        if ($keiner) $o .= '<li>' . self::h('HZV ' . implode(', ', $keiner)) . ': bisher kein Abzug wegen Mengenbegrenzung.</li>';
        return $o === '' ? '' : '<ul class="aw-abzug muted">' . $o . '</ul>';
    }

    /** Satz bei den Grenzen, je Vertrag */
    public static function satz(string $v, string $q): string {
        $k = Angaben::kuerzung($v, $q); $ein = self::$r['admin'] ? ' <a href="' . self::a('/bescheide#abzug') . '">Ändern</a>' : '';
        return ' ' . match (true) {
            $k === null => Kuerzung::liegtBereit($v) ? 'Der Abzug steht im Nachweis, ist aber noch nicht übernommen.' . (self::$r['admin'] ? ' <a href="' . self::a('/bescheide#werte') . '">Übernehmen</a>' : '') : 'Abzug unbekannt, bitte den <a href="' . self::a('/bescheide') . '">Nachweis einlesen</a>.',
            $k['art'] === 'nachweis' => $k['betrag'] <= 0 ? 'Laut Nachweis nicht gekürzt.' : 'Laut Nachweis gekürzt um ' . Zahl::euro((int)round($k['betrag'] * Zahl::EURO)) . ($k['prozent'] !== null ? ' (' . str_replace('.', ',', (string)round($k['prozent'], 1)) . "\u{A0}%)" : '') . '.',
            $k['prozent'] <= 0 => ($k['art'] === 'hand' ? 'Kein Abzug, von Hand eingetragen.' : 'Bisher kein Abzug (' . self::woher($k) . ').') . $ein,
            default => 'Abzug geschätzt: ' . self::p($k['prozent']) . ', ' . self::woher($k) . '.' . ($k['offen'] ? ' ' . self::steigt() : '') . $ein,
        };
    }

    // ---- Karte auf der Seite „Bescheide“
    public static function karte(): string {
        $l = Kuerzung::vertraege(); if (!Zahl::$geld || !$l['mit']) return ''; $q = Quartal::laufend();
        $o = '<section class="card" id="abzug"><div class="kartenkopf"><h2>Abzug der HZV wegen Mengenbegrenzung</h2>' . \PraxisherzModul::hilfe("Manche HZV-Verträge haben eine Obergrenze je Eingeschriebenem. Sie gilt für den Durchschnitt aller Ärzte, deshalb lässt sich der Abzug nicht aus Ihren Zahlen ausrechnen. Praxisherz schätzt ihn nur aus den Abzügen Ihrer letzten Nachweise: der mittlere Wert (Median) aus höchstens " . Kuerzung::QUARTALE . " Quartalen, nicht älter als zwei Jahre.\n\nHolt die HZV Abzüge später nach, zählen sie zu dem Quartal, für das sie gelten. War das bei mindestens zwei Quartalen so, rechnet Praxisherz die übliche Nachholung für die neuesten Quartale dazu.\n\nEine Zahl von Hand gilt für alle Quartale ohne Nachweis dieses Vertrags.") . '</div>'
            . '<p class="muted">So viel zieht die HZV voraussichtlich in Quartalen ab, zu denen noch kein Nachweis da ist. In Umsatz und Zuschlägen ist das schon abgezogen.</p><ul class="aw-erf">';
        foreach ($l['mit'] as $v => $kurz) $o .= '<li>' . self::vertrag($v, $kurz, Kuerzung::schaetzen($v, $q), Kuerzung::hand()[$v] ?? null) . '</li>';
        return $o . '</ul>' . ($l['ohne'] ? '<p class="muted">' . self::h(implode(', ', $l['ohne'])) . ': Im Vertrag steht keine Mengenbegrenzung. Praxisherz zieht dort nichts ab.</p>' : '') . '</section>';
    }
    /** @param ?array<string,mixed> $k Schätzung ohne die Zahl von Hand @param ?array{p:int, wer:string, zeit:int} $hand */
    private static function vertrag(string $v, string $kurz, ?array $k, ?array $hand): string {
        $auto = match (true) {
            $k === null => Kuerzung::liegtBereit($v) ? 'Der Abzug steht im Nachweis, ist aber noch nicht übernommen.' . (self::$r['admin'] ? ' <a href="#werte">Werte übernehmen</a>' : '') : 'Unbekannt. Bitte einen Nachweis dieses Vertrags einlesen.',
            $k['prozent'] <= 0 => 'Bisher kein Abzug<small>' . self::woher($k) . '</small>',
            default => 'Geschätzt: <b>' . self::p($k['prozent']) . '</b>' . ($k['netto'] ? '' : ' der Gesamtsumme') . '<small>' . self::woher($k) . ($k['bis'] - $k['von'] >= 0.05 ? ', zuletzt ' . number_format($k['von'], 1, ',', '.') . ' bis ' . self::p($k['bis']) : '') . '</small>',
        };
        $o = '<div class="aw-erf-kopf"><div><h3>HZV ' . self::h($kurz) . '</h3>' . ($hand === null ? '' : '<p><span class="tag ok">von Hand</span> <b>' . self::p($hand['p'] / 10) . '</b> für Quartale ohne Nachweis</p>') . '<p>' . $auto . '</p>' . ($k !== null && $k['offen'] ? '<p>' . self::steigt() . ($k['nachholung'] > 0 ? ' Dafür sind ' . self::p($k['nachholung']) . ' eingerechnet.' : '') . '</p>' : '') . '</div>';
        if (self::$r['admin']) {
            $id = 'abz-' . ZuschlagAnsicht::id($v);
            $f = self::form('bescheid-abzug', ['teil' => $v], '<label for="' . $id . '">Prozent, 0 = kein Abzug</label><span><input id="' . $id . '" name="p" value="' . ($hand === null ? '' : number_format($hand['p'] / 10, 1, ',', '')) . '" size="6" maxlength="5" inputmode="decimal" required autocomplete="off"><button class="secondary">' . ($hand === null ? 'Übernehmen' : 'Ändern') . '</button></span>', 'aw-erf-form');
            $o .= '<div class="aw-erf-tun">' . ($hand === null ? '<details class="aw-mehr"><summary>Von Hand eintragen</summary>' . $f . '</details>' : $f . self::form('bescheid-abzug-auto', ['teil' => $v], '<button class="secondary">Zurück auf automatisch</button>', 'inline')) . '</div>';
        }
        $o .= '</div>'; if ($k === null || !$k['je']) return $o;
        $o .= '<details class="aw-mehr"><summary>Quartale ansehen</summary><div class="aw-rolle"><table class="aw-besch"><thead><tr><th scope="col">Quartal</th><th scope="col">Abzug</th><th scope="col">davon nachgeholt</th><th scope="col">Prozent</th></tr></thead><tbody>';
        foreach ($k['je'] as $x) $o .= '<tr><th scope="row">' . Quartal::name($x['q']) . ($x['offen'] ? '<small>kann noch steigen</small>' : '') . '</th><td data-l="Abzug">' . Zahl::euro(BescheidWerte::nano($x['cent'])) . '</td><td data-l="davon nachgeholt">' . ($x['nach'] > 0 ? Zahl::euro(BescheidWerte::nano($x['nach'])) : '–') . '</td><td data-l="Prozent"><strong>' . self::p($x['prozent']) . '</strong>' . ($x['dazu'] > 0 ? '<small>+ ' . self::p($x['dazu']) . ' erwartet</small>' : '') . '</td></tr>';
        return $o . '</tbody></table></div>' . ($k['netto'] ? (Regelwerk::hzv(max($k['quartale']))['vertraege'][$v]['voll'] ?? [] ? '<p class="muted">Anteil ohne Leistungen, die der Vertrag voll bezahlt.</p>' : '') : '<p class="muted">Anteil an der Gesamtsumme, weil nicht zu jedem Quartal der Nachweis gelesen ist.</p>') . '</details>';
    }
}
