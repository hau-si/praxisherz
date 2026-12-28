<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** „Termine klären“: je Tag und Grund ein Kasten mit einer Zeile je Termin, auf der Tagesseite und unter /klaeren. Ohne Skript geht alles, jeder Knopf ist ein gewöhnliches Formular. */
final class KlaerungAnsicht extends Ansicht {
    private static function viele(): bool { return !empty(self::$r['absagen_alle']); }

    /** Oben auf der Tagesseite: der früheste Kasten mit Vorschlägen, wenn er kurz genug ist; alles andere als Zeile mit Verweis */
    public static function tag(\PraxisherzModul $k, string $tag): string {
        $o = ''; $weiter = [];
        foreach (Klaerung::kaesten($k) as $i => $z) if ($i === 0 && count($z['zeilen']) <= Klaerung::ZEIGEN) $o .= self::kasten($k, $z, Klaerung::vorschlaege($k, array_column($z['zeilen'], 'id')), ['von_tag' => $tag]); else $weiter[] = $z;
        if (!$weiter) return $o;
        $n = array_sum(array_map(static fn(array $z): int => count($z['zeilen']), $weiter));
        $o .= '<div class="kal-hinweis err" role="note">' . self::ico('warnung') . '<div><strong>' . ($o === '' ? '' : 'Noch ') . self::n($n, 'Termin', 'Termine') . ' klären.</strong> Von selbst wird nichts abgesagt.<ul class="kal-kl-mehr">';
        foreach (array_slice($weiter, 0, 4) as $z) $o .= '<li><a href="' . self::a('/klaeren#k' . $z['schluessel']) . '">' . self::h($z['titel']) . '</a> <small>' . self::n(count($z['zeilen']), 'Termin', 'Termine') . '</small></li>';
        return $o . (count($weiter) > 4 ? '<li>und ' . self::n(count($weiter) - 4, 'weiterer Tag oder Grund', 'weitere Tage oder Gründe') . '</li>' : '') . '</ul></div><a class="button secondary small" href="' . self::a('/klaeren') . '">Alle ansehen</a></div>';
    }

    /** Seite /klaeren: alle Kästen; Vorschläge für die ersten Termine, der Rest folgt danach */
    public static function seite(\PraxisherzModul $k): string {
        $kaesten = Klaerung::kaesten($k);
        $o = AusfallAnsicht::kasten($k, 'klaeren');
        if (!$kaesten) return $o . '<section class="card">' . \PraxisherzModul::leer('haken', 'Es gibt nichts zu klären. Alle Termine passen zu Öffnungszeiten, Terminzeiten und Dienstplan.', '<a class="button secondary" href="' . self::a('/') . '">Zum heutigen Tag</a>') . '</section>';
        $ids = array_merge(...array_map(static fn(array $z): array => array_column($z['zeilen'], 'id'), $kaesten));
        $v = Klaerung::vorschlaege($k, array_slice($ids, 0, Klaerung::MAX));
        foreach ($kaesten as $z) $o .= self::kasten($k, $z, $v, ['seite' => 'klaeren']);
        return $o . (count($ids) > Klaerung::MAX ? '<p class="muted">Weitere Vorschläge folgen, wenn die ersten ' . Klaerung::MAX . ' Termine geklärt sind.</p>' : '');
    }

    /** @param array<string,mixed> $z Klaerung::kaesten() @param array<int, array{beginn:int, bei:int, tag:string, uhr:string}|null> $v Vorschläge; fehlt ein Termin, folgt seiner später @param array<string,string> $wo Felder für den Rückweg */
    private static function kasten(\PraxisherzModul $k, array $z, array $v, array $wo): string {
        $termine = [];
        foreach ($z['zeilen'] as $x) if ($t = Termine::eins($k, $x['id'])) $termine[$x['id']] = $t;
        $offen = array_filter($termine, static fn(array $t): bool => $t['beginn'] > Zeit::jetzt());
        $arten = count(array_unique(array_column($termine, 'terminart'))) > 1;
        $neu = $liste = $lassen = [];
        $zeilen = '';
        $marke = static fn(): array => ['marke' => bin2hex(random_bytes(16))];
        foreach ($z['zeilen'] as $x) {
            if (!($t = $termine[$x['id']] ?? null)) continue;
            $id = $t['id']; $da = isset($offen[$id]); $p = $v[$id] ?? null;
            $weg = Absage::weg($k, $t);
            $lassen[] = $id . '.' . $x['art'] . '.' . $x['grad'];
            if ($da) $liste[] = $id;
            if ($da && $p) $neu['zeilen[' . $id . ']'] = $t['fassung'] . '.' . $p['beginn'] . '.' . $p['bei'];
            $zeilen .= '<li><a class="kal-uhr" href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $id) . '#t' . $id . '" title="Zum Termin">' . $t['uhr'] . '</a><div class="kal-kl-wer">' . self::name($t['name']) . '<small>' . match ($weg['weg']) { 'sms' => 'SMS', 'mail' => 'E-Mail', default => 'anrufen, ' . self::h($weg['grund']) } . ($arten ? ' · ' . self::h($t['art_name']) : '') . '</small></div>'
                . '<div class="kal-kl-neu">' . (!$da ? 'hat schon begonnen' : ($p ? 'neu: <strong>' . Zeit::kurz($p['tag']) . ', ' . $p['uhr'] . '</strong>' : (array_key_exists($id, $v) ? 'kein Vorschlag' : 'Vorschlag folgt'))) . '</div><div class="kal-knoepfe">';
            if ($da) $zeilen .= ($p ? self::form('klaerung-verlegen', $marke() + $wo + ['zeilen[' . $id . ']' => $neu['zeilen[' . $id . ']']], '<button class="primary small">Verlegen</button>', 'inline') : '')
                . '<a class="button secondary small" href="' . self::a('/verlegen?id=' . $id . '&klaerung=1' . (isset($wo['seite']) ? '&seite=' . $wo['seite'] : '') . ($p ? '&beginn=' . $p['beginn'] . ($p['bei'] ? '&bei=' . $p['bei'] : '') : '')) . '">Andere Zeit</a>'
                . self::form('klaerung-absagen', $marke() + $wo + ['ids' => $id], '<button class="secondary small kal-kl-rot" data-loeschen="Termin absagen?">Absagen</button>', 'inline');
            $zeilen .= '</div></li>';
        }
        $alle = '';
        if (self::viele() && count($liste) > 1) {
            $n = count($neu); $menue = '';
            if ($n > 1 && $n <= Klaerung::MAX) $alle = self::form('klaerung-alle', $marke() + $wo + $neu, '<button class="primary" data-frage="' . $n . ' Termine verlegen?">' . ($n === count($liste) ? 'Alle ' : '') . $n . ' verlegen</button>', 'inline');
            if ($s = Klaerung::waehlen($k, $offen)) $menue .= self::form('klaerung-waehlen', $marke() + $wo + ['ids' => implode(',', $liste)], '<button class="kal-eintrag" title="Der alte Termin entfällt, der Patient bekommt einen Link zu freien Zeiten." data-frage="' . self::n(count($s), 'Termin', 'Termine') . ' absagen, Patienten wählen neu?">Patienten wählen selbst</button>');
            $menue .= self::form('klaerung-alle-absagen', $marke() + $wo + ['ids' => implode(',', $liste)], '<button class="kal-eintrag rot" data-loeschen="' . count($liste) . ' Termine absagen?">Alle ' . count($liste) . ' absagen</button>');
            $alle .= '<details class="plus-menue"><summary class="ib" title="Mehr" aria-label="Mehr für diesen Kasten">' . self::ico('mehr') . '</summary><div class="plus-menue-liste">' . $menue . '</div></details>';
        }
        $felder = $marke() + $wo;
        foreach ($lassen as $i => $x) $felder['zeilen[' . $i . ']'] = $x;
        return '<section class="card kal-kl" id="k' . $z['schluessel'] . '"><div class="kal-kl-kopf"><div><h2>' . self::h($z['titel']) . '</h2><p>' . self::h($z['satz']) . '</p></div>' . ($alle !== '' ? '<div class="kal-knoepfe">' . $alle . '</div>' : '') . '</div><ul>' . $zeilen . '</ul>'
            . '<div class="kal-kl-fuss"><span>Nach jedem Klick 3 Minuten lang rückgängig.</span>' . self::form('klaerung-lassen', $felder, '<button class="secondary small">' . self::h($z['lassen']) . '</button>', 'inline') . '</div></section>';
    }

    /** Was sich gerade noch zurücknehmen lässt: je Schritt eine Zeile mit „Rückgängig“, sichtbar für alle, die den Kalender benutzen. $seite = '' | woche | telefonliste | klaeren */
    public static function schritte(string $seite): string {
        if (empty(self::$r['kalender'])) return '';
        $o = '';
        foreach (Klaerung::offen() as $z) $o .= self::leiste(['nr' => $z['nr'], 'was' => 'klaerung', 'seite' => $seite], self::was($z), $z['rest'], $z['wartet'], $z['anrufen'], $seite);
        return $o;
    }

    /** „Max Muster: Mi 13.01., 10:00 auf Do 14.01., 08:30 verlegt.“; bei mehreren nur die Zahl */
    private static function was(array $z): string {
        $lassen = $z['was'] === 'lassen';
        $t = $z['einer'] ? Termine::eins(\kal_modul(), $z['einer']) : null;
        if (!$t) return $lassen ? self::n($z['zahl'], 'Termin bleibt', 'Termine bleiben') . ', wie ' . ($z['zahl'] === 1 ? 'er ist.' : 'sie sind.') : self::n($z['zahl'], 'Termin', 'Termine') . ' verlegt.';
        $jetzt = Zeit::kurz($t['tag']) . ', ' . $t['uhr']; $wer = self::name($t['name'], 'span') . ': ';
        if ($lassen) return $wer . $jetzt . ' bleibt, wie er ist.';
        $alt = Speicher::zeile('SELECT a.tag, a.beginn FROM termine t JOIN termine a ON a.id = t.ersetzt WHERE t.id = ?', [$t['id']]);
        return $wer . ($alt ? Zeit::kurz((string)$alt['tag']) . ', ' . Zeit::uhrVon((int)$alt['beginn']) . ' ' : '') . 'auf ' . $jetzt . ' verlegt.';
    }

    /** @param array<string,mixed> $felder für klaerung-zurueck; $satz = fertiges HTML */
    public static function leiste(array $felder, string $satz, int $rest, int $wartet, int $anrufen, string $seite): string {
        $m = max(1, (int)ceil($rest / 60));
        return '<div class="kal-hinweis kal-af-rueck" role="status" data-kal-rest="' . $rest . '"' . ($wartet ? '' : ' data-kal-still') . '>' . self::ico('haken') . '<div><strong>' . $satz . '</strong>' . ($wartet ? ($wartet === 1 ? ' Die Nachricht geht' : ' Die ' . $wartet . ' Nachrichten gehen') . ' in etwa ' . ($m === 1 ? 'einer Minute' : $m . ' Minuten') . ' hinaus.' : '') . ($anrufen && $seite !== 'telefonliste' ? ' Bitte ' . ($anrufen === 1 ? 'einen' : $anrufen) . ' Patienten' . ' anrufen.' : '')
            . '<div class="kal-knoepfe">' . ($anrufen && $seite !== 'telefonliste' ? '<a class="button secondary small" href="' . self::a('/telefonliste') . '">Telefonliste</a>' : '') . self::form('klaerung-zurueck', $felder, '<button class="secondary small mit-icon">' . self::ico('rueckgaengig') . 'Rückgängig</button>', 'inline') . '</div></div></div>';
    }
}
