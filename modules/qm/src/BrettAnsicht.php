<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Schwarzes Brett: Karte auf der ersten Seite des QM und die eigene Seite mit Liste, Mitteilung und Formular. */
final class BrettAnsicht {
    private static function leitet(): bool { return !empty(Ansicht::$r['vorlegen']); }
    private static function d(string $tag): string { return date(substr($tag, 0, 4) === date('Y') ? 'd.m.' : 'd.m.Y', (int)strtotime($tag)); }
    private static function fristTag(array $b): string { return $b['lesen_bis'] === '' ? '' : ($b['lesen_bis'] < date('Y-m-d') ? Ansicht::tag('überfällig', 'err') : Ansicht::tag('lesen bis ' . self::d($b['lesen_bis']), 'warn')); }

    /** Karte unter der Lesemappe: was gerade hängt, Bestätigen mit einem Klick. */
    public static function karte(): string {
        $liste = Brett::liste('haengt', Ansicht::$login, self::leitet());
        $vorschlaege = self::leitet() ? count(Brett::liste('vorschlag', Ansicht::$login, true)) : 0;
        $o = '<section class="card" id="brett"><div class="qm-bf-kopf"><h2><a href="' . qm_h(Ansicht::u('/brett')) . '">Schwarzes Brett</a></h2>' . Bau::ib(Ansicht::u('/brett', ['neu' => '1']), 'plus', 'Mitteilung schreiben', 'haupt') . '</div>';
        if ($vorschlaege > 0) $o .= '<p><a href="' . qm_h(Ansicht::u('/brett', ['ansicht' => 'vorschlag'])) . '">' . ($vorschlaege === 1 ? '1 Vorschlag' : $vorschlaege . ' Vorschläge') . ' aus dem Team</a> ' . Ansicht::tag('neu', 'warn') . '</p>';
        if (!$liste) return $o . '<p class="muted leerstand">Zurzeit hängt nichts.</p></section>';
        $offen = array_column(Brett::offen(Ansicht::$login), 'id');
        usort($liste, static fn(array $a, array $b): int => (int)in_array($b['id'], $offen, true) <=> (int)in_array($a['id'], $offen, true));   // Ungelesenes zuerst, sonst bleibt die Folge
        foreach (array_slice($liste, 0, 6) as $b) {
            $muss = in_array($b['id'], $offen, true);
            $o .= '<div class="qm-eintrag"><div><a href="' . qm_h(Ansicht::u('/brett', ['m' => $b['id']])) . '"><strong>' . qm_h($b['titel']) . '</strong></a> ' . ($muss ? self::fristTag($b) : '') . '<br><span class="muted">' . qm_h($b['name']) . ' · ' . \PraxisherzModul::wann((int)$b['ausgehaengt'], false) . '</span></div>'
                . ($muss ? Bau::form(Ansicht::u('/'), 'brett-gelesen', ['m' => $b['id']], '<button class="secondary small mit-icon">' . Ansicht::sym('haken') . 'Gelesen</button>', 'inline') : '') . '</div>';
        }
        return $o . (count($liste) > 6 ? '<p><a href="' . qm_h(Ansicht::u('/brett')) . '">Alle ' . count($liste) . ' Mitteilungen</a></p>' : '') . '</section>';
    }

    public static function seite(array $q, string $meldung, array $personen): string {
        $leitet = self::leitet();
        $b = is_string($q['m'] ?? null) && ctype_digit($q['m']) ? Brett::eine((int)$q['m']) : null;
        if ($b && !Brett::sichtbar($b, Ansicht::$login, $leitet)) $b = null;
        $fehlt = isset($q['m']) && !$b;
        $neu = ($q['neu'] ?? '') === '1';
        $ansicht = in_array($q['ansicht'] ?? '', ['vorschlag', 'weg'], true) ? $q['ansicht'] : ($b ? Brett::zustand($b) : 'haengt');
        $liste = Brett::liste($ansicht, Ansicht::$login, $leitet);
        if (!$b && !$fehlt && !$neu) $b = $liste[0] ?? null;
        $links = '<aside class="vg-spalte">' . Bau::spaltenkopf('Mitteilungen', Ansicht::u('/brett', ['neu' => '1']), 'Mitteilung schreiben') . '<nav class="vg-reiter" aria-label="Stand">';
        foreach (['haengt' => 'Hängt', 'vorschlag' => $leitet ? 'Vorschläge' : 'Meine Vorschläge', 'weg' => 'Abgehängt'] as $k => $t) {
            $n = $k === $ansicht ? count($liste) : count(Brett::liste($k, Ansicht::$login, $leitet));
            $links .= '<a class="vg-tab" href="' . qm_h(Ansicht::u('/brett', ['ansicht' => $k === 'haengt' ? '' : $k])) . '"' . ($k === $ansicht ? ' aria-current="page"' : '') . '>' . $t . '<span class="n">' . $n . '</span></a>';
        }
        $links .= '</nav>';
        if (!$liste) $links .= '<p class="vg-leer">' . ['haengt' => 'Zurzeit hängt nichts.', 'vorschlag' => 'Keine Vorschläge.', 'weg' => 'Noch nichts abgehängt.'][$ansicht] . '</p>';
        else {
            $links .= '<div class="vg-liste">';
            foreach ($liste as $z) {
                $muss = $ansicht === 'haengt' && (int)$z['lesen'] === 1 && (int)$z['gelesen'] === 0 && $z['login'] !== Ansicht::$login;
                $links .= Bau::zeile(Ansicht::u('/brett', ['m' => $z['id']]), $muss ? 'gelb' : ($ansicht === 'haengt' ? 'gruen' : 'grau'), $z['titel'], $z['name'] . ' · ' . ($ansicht === 'vorschlag' ? 'vom ' . Ansicht::d((int)$z['angelegt']) : ($ansicht === 'weg' ? 'bis ' : 'hängt bis ') . self::d($z['bis'])), $b && !$neu && $b['id'] === $z['id'], $muss ? self::fristTag($z) ?: Ansicht::tag('lesen', 'warn') : '');
            }
            $links .= '</div>';
        }
        $links .= '</aside>';
        $aendern = $b && ($q['aendern'] ?? '') === '1' && ($leitet || Brett::eigener($b, Ansicht::$login));
        $rechts = $neu ? self::formular(null) : ($aendern ? self::formular($b) : ($b ? self::mitteilung($b, $personen) : '<section class="card">' . \PraxisherzModul::leer('notiz', $fehlt ? 'Die Mitteilung ist nicht mehr da.' : ($ansicht === 'haengt' ? 'Kurze Mitteilungen ans Team, mit Anhang oder Video. Verbindliche Regeln gehören ins Handbuch.' : 'Hier ist nichts.'),
            !$fehlt && $ansicht === 'haengt' ? '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/brett', ['neu' => '1'])) . '">' . Ansicht::sym('plus') . 'Mitteilung schreiben</a>' : '') . '</section>'));
        return '<div class="qm fe">' . Ansicht::seitenkopf('brett', 'QM', 'Schwarzes Brett') . $meldung . Bau::raster($links, $rechts, $neu || isset($q['m'])) . '</div>';
    }

    private static function mitteilung(array $b, array $personen): string {
        $leitet = self::leitet();
        $eigen = Brett::eigener($b, Ansicht::$login);
        $hier = Ansicht::u('/brett', ['m' => $b['id']]);
        $zustand = Brett::zustand($b);
        $gelesen = Brett::gelesenVon((int)$b['id']);
        $ich = in_array(Ansicht::$login, array_column($gelesen, 'login'), true);
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . Ansicht::tag(['vorschlag' => 'Vorschlag', 'haengt' => 'hängt bis ' . self::d($b['bis']), 'weg' => 'abgehängt'][$zustand], ['vorschlag' => 'warn', 'haengt' => 'ok', 'weg' => ''][$zustand]) . '</span><span class="qm-bf-aktionen">';
        if ($leitet || $eigen) $o .= Bau::ib(Ansicht::u('/brett', ['m' => $b['id'], 'aendern' => '1']), 'bearbeiten', 'Bearbeiten') . Bau::loeschen($hier, 'brett-loeschen', ['m' => $b['id']], 'Mitteilung löschen?');
        $o .= '</span></div><h2 class="fe-text">' . qm_h($b['titel']) . '</h2><p class="muted">' . qm_h($b['name']) . ' · ' . \PraxisherzModul::wann((int)($b['ausgehaengt'] ?: $b['angelegt'])) . ($b['ausgehaengt_von'] !== '' && $b['ausgehaengt_von'] !== $b['name'] ? ' · ausgehängt von ' . qm_h($b['ausgehaengt_von']) : '') . '</p>'
            . ($b['text'] !== '' ? '<p class="qm-frei">' . Bau::text($b['text']) . '</p>' : '') . ($b['link'] !== '' ? '<p><a href="' . qm_h($b['link']) . '" target="_blank" rel="noopener noreferrer">' . qm_h($b['link']) . '</a></p>' : '')
            . Bau::anhaenge('brett', (int)$b['id'], $leitet || $eigen, $hier) . ($leitet || $eigen ? Bau::hochladen('brett', (int)$b['id']) : '');
        if ($zustand === 'vorschlag' && $leitet) $o .= '<div class="actions">' . Bau::knopf($hier, 'brett-aushaengen', ['m' => $b['id']], 'Aushängen', 'haken', 'primary') . '<span class="muted">Dann sehen es alle. Passt es nicht, löschen Sie den Vorschlag oben.</span></div>';
        elseif ($zustand === 'vorschlag') $o .= '<p class="muted">Hängt aus, sobald jemand mit dem Recht dafür zustimmt.</p>';
        if ($zustand === 'haengt' && (int)$b['lesen'] === 1 && $b['login'] !== Ansicht::$login) $o .= $ich ? '<p class="muted">Von Ihnen gelesen.</p>' : '<div class="actions">' . Bau::knopf($hier, 'brett-gelesen', ['m' => $b['id']], 'Gelesen', 'haken', 'primary') . self::fristTag($b) . '</div>';
        if ($zustand === 'haengt' && $leitet) $o .= '<p>' . Bau::knopf($hier, 'brett-abhaengen', ['m' => $b['id']], 'Jetzt abhängen', 'archiv', 'secondary', 'Mitteilung abhängen?') . '</p>';
        $o .= '</section>';
        if ((int)$b['lesen'] === 1 && $b['stand'] === 'aktiv' && ($leitet || $b['login'] === Ansicht::$login)) {
            $da = array_column($gelesen, 'login');
            $o .= '<section class="card"><h2>Wer hat bestätigt?</h2><div class="vg-marken">';
            foreach ($gelesen as $g) $o .= Ansicht::tag($g['name'] . ' ' . date('d.m.', (int)$g['am']), 'ok');
            foreach ($personen as $p) if (!in_array($p['login'], $da, true) && $p['login'] !== $b['login']) $o .= Ansicht::tag($p['name'] . ' offen', 'warn');
            $o .= '</div></section>';
        }
        return $o;
    }

    private static function formular(?array $b): string {
        $leitet = self::leitet();
        $inhalt = '<h2>' . ($b ? 'Mitteilung ändern' : 'Neue Mitteilung') . '</h2><label>Überschrift<input name="titel" maxlength="150" required value="' . qm_h($b['titel'] ?? '') . '"></label>'
            . '<label>Text<textarea name="text" rows="5" maxlength="' . Brett::MAX_TEXT . '">' . qm_h($b['text'] ?? '') . '</textarea></label><p class="muted fe-klein">Bitte keine Patientennamen.</p>'
            . '<label>Link <small>freiwillig</small><input name="link" type="url" maxlength="500" placeholder="https://" value="' . qm_h($b['link'] ?? '') . '"></label>'
            . '<div class="qm-felder"><label>Hängt bis<input type="date" name="bis" required value="' . qm_h($b['bis'] ?? date('Y-m-d', (int)strtotime('+' . Brett::TAGE . ' days'))) . '"></label><label>Lesen bis <small>freiwillig</small><input type="date" name="lesen_bis" value="' . qm_h($b['lesen_bis'] ?? '') . '"></label></div>'
            . '<label class="check"><input type="checkbox" name="lesen" value="1"' . (!$b || (int)$b['lesen'] === 1 ? ' checked' : '') . '> Alle sollen bestätigen, dass sie es gelesen haben</label>'
            . '<div class="actions"><button>' . ($b ? 'Speichern' : ($leitet ? 'Aushängen' : 'Vorschlagen')) . '</button><a class="button secondary" href="' . qm_h(Ansicht::u('/brett', ['m' => $b['id'] ?? 0])) . '">Abbrechen</a></div>'
            . ($b ? '' : '<p class="muted fe-klein">' . ($leitet ? '' : 'Ihr Vorschlag hängt aus, sobald jemand mit dem Recht dafür zustimmt. ') . 'Anhänge und Videos fügen Sie im nächsten Schritt hinzu.</p>');
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/brett', $b ? ['m' => $b['id'], 'aendern' => '1'] : ['neu' => '1']), $b ? 'brett-aendern' : 'brett-neu', $b ? ['m' => $b['id'], 'vorher' => Brett::vorher($b)] : [], $inhalt) . '</section>';
    }
}
