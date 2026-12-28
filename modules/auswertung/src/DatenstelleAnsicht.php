<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Liste der Datenstelle auf der Seite „DMP“: einlesen, Stand je Arzt, „Bitte zuordnen“. Gelesen wird in Datenstelle, gespeichert in DatenstelleStand. Namen stehen nur auf der Seite, nie in Adresse, Meldung oder Antwort.
 */
final class DatenstelleAnsicht extends Ansicht {
    /** So viele auf einmal unter „Bitte zuordnen“ und „Von Hand zugeordnet“ */
    private const ZEIGEN = 25;
    private const QUELLE = "Gemeint ist der „Reminder“, die Erinnerungsliste Ihrer DMP-Datenstelle als PDF, je Arzt eine.\n\nWas darauf steht, geht vor: Praxisherz rechnet nur dort selbst, wo die Liste nichts sagt. Was laut T2med nach dem Posteingang verschickt wurde, der auf der Liste steht, zählt trotzdem.\n\nDie PDF wird nicht gespeichert. Versichertennummer und Kasse übernimmt Praxisherz nicht.";

    /** Der Kasten unter den Kacheln. @param array<string,string> $w Auswahl der Seite */
    public static function kasten(\PraxisherzModul $k, array $w = []): string {
        $s = DatenstelleStand::kasten($k); $f = ['w' => http_build_query($w)]; $l = DatenstelleStand::listen($k); $q = Quartal::laufend(); $jetzt = array_values(array_filter($l, static fn(array $x): bool => $x['quartal'] === $q));
        $satz = match (true) { $l === [] => 'PDF der Datenstelle („Reminder“). Sie sagt genauer als jede Rechnung, wer dran ist und was fehlt.', $s['alt'] => 'Zuletzt eingelesen: Liste vom ' . Quartal::tag($s['letzte']) . '. Für das ' . Quartal::name($q) . ' fehlt sie noch.', default => self::zahlen(array_reduce($jetzt, static function (array $n, array $x): array { foreach ($x['n'] as $a => $b) $n[$a] = ($n[$a] ?? 0) + $b; return $n; }, [])) . ($s['fehlt'] ? ' <b>Für ' . self::h(count($s['fehlt']) > 3 ? count($s['fehlt']) . ' Ärzte' : implode(', ', array_map(Einst::name(...), $s['fehlt']))) . ' fehlt sie noch.</b>' : '') };
        $titel = $l === [] ? 'Liste der Datenstelle einlesen' : ($s['alt'] ? 'Neueste Liste einlesen' : 'Liste der Datenstelle vom ' . Quartal::tag($s['tag']) . ' eingelesen');
        $o = '<section class="dm-ds aw-kein-druck' . ($s['alt'] ? ' alt' : '') . '" id="datenstelle" data-dm-ds data-csrf="' . self::h(self::$csrf) . '" data-basis="' . self::h(aw_basis()) . '"><div class="dm-dk">' . self::ico($s['alt'] || $s['fehlt'] ? 'import' : 'haken') . '<div><b>' . $titel . \PraxisherzModul::hilfe(self::QUELLE) . '</b><small>' . $satz . '</small></div>'
            . '<label class="dm-dh" data-ablage>' . self::ico('import') . '<span><b class="aw-pc">PDF hierher ziehen oder <u>auswählen</u></b><b class="aw-handy">PDF auswählen</b></span><input type="file" multiple accept=".pdf,application/pdf" aria-label="Liste der Datenstelle als PDF auswählen"></label></div><noscript><p class="error">Zum Einlesen bitte JavaScript einschalten.</p></noscript><div data-dm-lauf hidden><p role="status" data-dm-fortschritt></p><ul class="aw-ergebnisse" data-dm-ergebnisse></ul></div>';
        $o .= self::aerzte($k, $f) . self::offene($k, $f, $s['offen']); $hand = DatenstelleStand::gewaehlt($k);
        if ($l || $hand) $o .= '<details class="dm-dl"><summary>' . ($hand ? 'Eingelesene Listen und Zuordnungen' : 'Eingelesene Listen') . '</summary>' . self::listen($l, $f) . self::hand($hand, $f) . '</details>';
        return $o . '</section>';
    }
    /** @param array<string,int> $n */
    private static function zahlen(array $n): string {
        $t = [Zahl::tausend($n['erwartet'] ?? 0) . ' erwartet']; if (($n['droht'] ?? 0) > 0) $t[] = 'davon ' . Zahl::tausend($n['droht']) . ' mit drohender Ausschreibung'; if (($n['nachreichen'] ?? 0) > 0) $t[] = Zahl::tausend($n['nachreichen']) . ' nachzureichen'; $t[] = Zahl::tausend($n['eingegangen'] ?? 0) . ' eingegangen';
        return implode(', ', $t) . '.';
    }
    private static function wessen(string $kuerzel, string $name, int $platz): string { return $kuerzel !== '' ? Einst::name($kuerzel) : ($name !== '' ? $name : 'Arzt ' . $platz); }
    /** Ergebnis einer PDF für den Browser: Arzt und Zahlen, nie Patienten. @param array<string,mixed> $x DatenstelleStand::einlesen @return array{text:string, stufe:string, nicht:bool, frage:bool} */
    public static function ergebnis(array $x): array {
        $wer = 'Liste vom ' . Quartal::tag($x['tag']) . (($w = $x['arzt'] !== '' ? Einst::name($x['arzt']) : $x['arztname']) === '' ? '' : ' für ' . $w) . ', ' . Quartal::name($x['quartal']) . ': '; $offen = $x['offen'] === 0 ? '' : ' ' . ($x['offen'] === 1 ? 'Einen Patienten' : $x['offen'] . ' Patienten') . ' bitte zuordnen.';
        return match ($x['stand']) {
            'rueckfrage' => ['text' => $wer . 'Sie gehört zu einer anderen Betriebsstätte (BSNR) als bisher' . (($e = $x['ersetzt'] ?? null) === null ? '' : ' und ersetzt die Liste desselben Arztes vom ' . Quartal::tag($e['tag']) . ' (' . Zahl::tausend($e['erwartet']) . ' erwartet)') . '. Trotzdem übernehmen?', 'stufe' => 'warn', 'nicht' => true, 'frage' => true],
            'aelter' => ['text' => $wer . 'Eine neuere Liste ist schon da. Übernommen ist nur, was eingegangen ist.' . $offen, 'stufe' => 'warn', 'nicht' => false, 'frage' => false],
            default => ['text' => $wer . ($x['stand'] === 'da' ? 'war schon eingelesen. ' : '') . self::zahlen($x['n']) . $offen, 'stufe' => $offen === '' ? 'ok' : 'warn', 'nicht' => false, 'frage' => false],
        };
    }

    /** Nur wenn nicht sicher ist, wem eine Liste gehört, und es jemanden zur Auswahl gibt */
    private static function aerzte(\PraxisherzModul $k, array $f): string {
        $l = array_values(array_filter(DatenstelleStand::aerzte($k), static fn(array $a): bool => $a['arzt'] === '')); if (!$l) return ''; $hat = array_filter(array_column(DatenstelleStand::aerzte($k), 'arzt')); $wahl = [];
        foreach (Einst::personen() as $n => $_) $wahl[(string)$n] = Einst::name((string)$n); foreach (Patienten::dmp($k) as $x) foreach ($x['doku'] ?? [] as $d) if (($n = (string)($d[0]['arzt'] ?? '')) !== '') $wahl[$n] = Einst::name($n); $wahl = array_diff_key($wahl, array_flip($hat)); asort($wahl); if (!$wahl) return '';
        $je = []; foreach (DatenstelleStand::listen($k) as $x) $je[$x['stelle']] ??= $x['tag']; $o = '';
        foreach ($l as $a) if (isset($je[$a['stelle']])) {
            $s = '<option value="">Bitte wählen</option>'; foreach ($wahl as $n => $t) $s .= '<option value="' . self::h((string)$n) . '"' . ((string)$n === $a['vorschlag'] ? ' selected' : '') . '>' . self::h($t) . '</option>';
            $o .= self::form('dmp-liste-arzt', $f + ['stelle' => $a['stelle']], '<label>Wessen Liste ist die vom ' . Quartal::tag($je[$a['stelle']]) . ($a['name'] !== '' ? ' für ' . self::h($a['name']) : '') . '?<select name="arzt" required>' . $s . '</select></label><button class="secondary">Merken</button>' . ($a['vorschlag'] !== '' ? '<small class="muted">Vorschlag: Er hat bei den meisten zuletzt dokumentiert.</small>' : ''), 'dm-da');
        }
        return $o;
    }
    private static function offene(\PraxisherzModul $k, array $f, int $n): string {
        if ($n === 0) return ''; $l = DatenstelleStand::offene($k); $geb = static fn(string $t): string => 'geb. ' . (str_ends_with($t, '-00') ? substr($t, 0, 4) . ' (Tag fehlt)' : Quartal::tag($t));
        $o = '<div class="dm-zo" id="zuordnen"><h3>Bitte zuordnen <span class="n">' . Zahl::tausend($n) . '</span></h3><p class="muted">Sie stehen auf der Liste, aber nicht eindeutig im Verzeichnis. Die Wahl gilt auch für die nächsten Listen.</p>';
        foreach (array_slice($l, 0, self::ZEIGEN) as $x) {
            $g = $f + ['id' => (string)$x['id']]; $v = '';
            foreach ($x['vorschlaege'] as $y) $v .= self::form('dmp-liste-zu', $g + ['nr' => $y['nr']], '<button class="secondary mit-icon">' . self::ico('haken') . '<span>' . self::h($y['name']) . '<small>' . self::h($geb($y['geburt'])) . ' · Nr. ' . self::h($y['nr']) . '</small></span></button>', 'inline');
            $o .= '<div class="dm-zr"><div class="dm-n"><strong>' . self::h($x['name']) . '</strong><small>' . self::h($geb($x['geburt'])) . '</small></div><div class="dm-p"><b>' . self::h(implode(', ', array_map(DmpStand::name(...), $x['programme']))) . '</b>' . ($x['droht'] ? ' <span class="tag err">Ausschreibung droht</span>' : '') . ($x['gleich'] ? '<small>Zwei auf der Liste heißen so und haben dieses Geburtsdatum. Die Wahl gilt nur für diese Liste.</small>' : '') . '</div>'
                . '<div class="dm-zv">' . ($v !== '' ? '<small>Ist es einer davon?</small>' . $v : '') . self::form('dmp-liste-zu', $g + ['nr' => ''], '<input type="search" placeholder="Patient suchen" aria-label="Patient suchen für ' . self::h($x['name']) . '" data-dm-zsuche>', 'dm-zs', ' data-nicht-merken')
                . self::form('dmp-liste-zu', $g + ['fremd' => '1'], '<button class="dm-l">' . self::ico('schliessen') . 'Gehört nicht zu uns</button>', 'inline') . '</div></div>';
        }
        return $o . (count($l) > self::ZEIGEN ? '<p class="muted">Danach kommen noch ' . Zahl::tausend(count($l) - self::ZEIGEN) . '.</p>' : '') . '</div>';
    }
    private static function listen(array $l, array $f): string {
        $o = '<ul class="aw-bestand">';
        foreach ($l as $x) { $t = self::wessen($x['arzt'], $x['name'], $x['platz']) . ', ' . Quartal::name($x['quartal']); $o .= '<li><div><span><strong>' . self::h($t) . '</strong><small>Liste vom ' . Quartal::tag($x['tag']) . ($x['bis'] !== '' ? ', Posteingang bis ' . Quartal::tag($x['bis']) : '') . '. ' . self::zahlen($x['n']) . ' Eingelesen am ' . Quartal::tag(Quartal::tagVon((int)$x['zeit'])) . ' von ' . self::h($x['wer']) . '.</small></span><span class="aw-knoepfe">'
            . self::form('dmp-liste-weg', $f + ['stelle' => $x['stelle'], 'q' => $x['quartal']], '<button class="ib rot" title="Entfernen" aria-label="Liste entfernen: ' . self::h($t) . '" data-loeschen="Liste entfernen?">' . self::ico('loeschen') . '</button>', 'inline') . '</span></div></li>'; }
        return $o . '</ul>';
    }
    private static function hand(array $l, array $f): string {
        if (!$l) return ''; $o = '<h4>Von Hand zugeordnet</h4><ul class="aw-bestand">';
        foreach (array_slice($l, 0, self::ZEIGEN) as $x) $o .= '<li><div><span><strong>' . ($x['nr'] === '' ? 'Gehört nicht zu uns' : self::h($x['name'] !== '' ? $x['name'] : 'Nicht mehr im Verzeichnis')) . '</strong><small>' . ($x['nr'] === '' ? '' : ($x['geburt'] !== '' ? 'geb. ' . Quartal::tag($x['geburt']) . ' · ' : '') . 'Nr. ' . self::h($x['nr']) . ' · ') . 'am ' . Quartal::tag(Quartal::tagVon((int)$x['zeit'])) . ' von ' . self::h($x['wer']) . '</small></span><span class="aw-knoepfe">'
            . self::form('dmp-liste-zurueck', $f + ['z' => $x['w']], '<button class="ib" title="Zuordnung zurücknehmen" aria-label="Zuordnung zurücknehmen" data-frage="Zurücknehmen?">' . self::ico('rueckgaengig') . '</button>', 'inline') . '</span></div></li>';
        return $o . '</ul>' . (count($l) > self::ZEIGEN ? '<p class="muted">Zu sehen sind die neuesten ' . self::ZEIGEN . '.</p>' : '');
    }

    // ---- Aktionen
    /** @return array{0:string, 1:string} Meldung, Merkzettel für „Rückgängig“ */
    public static function zuordnen(\PraxisherzModul $k, array $in, string $wer): array {
        $id = (string)($in['id'] ?? ''); $nr = trim((string)($in['nr'] ?? '')); $fremd = ($in['fremd'] ?? '') === '1'; if (!ctype_digit($id) || strlen($id) > 9 || !$fremd && (!ctype_digit($nr) || ltrim($nr, '0') === '')) throw new \InvalidArgumentException('Bitte einen Patienten aus der Liste wählen.');
        $z = DatenstelleStand::zuordnen($k, (int)$id, $fremd ? '' : $nr, $wer); return [$fremd ? 'Vermerkt: gehört nicht zu Ihnen.' : 'Zugeordnet.', (string)json_encode(['dm' => 'liste', 'z' => $z, 'w' => (string)($in['w'] ?? '')])];
    }
    public static function zurueck(\PraxisherzModul $k, string $z): string {
        return DatenstelleStand::zuordnungWeg($k, $z) ? 'Zurückgenommen. Steht wieder unter „Bitte zuordnen“.' : 'Zurückgenommen. Lesen Sie die Liste bitte noch einmal ein, dann steht der Eintrag wieder unter „Bitte zuordnen“.';
    }
}
