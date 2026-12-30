<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Bausteine der Seiten: Formulare mit CSRF-Feld, Symbolknöpfe, Auswahl von Personen, Anhänge. Aussehen aus core.css und qm.css. */
final class Bau {
    /** @param array<string,scalar> $felder versteckte Felder; „vorher“ (Prüfsumme des Gezeigten) bleibt nach einem Fehler bei den Eingaben (core.js, data-stand) */
    public static function form(string $ziel, string $aktion, array $felder, string $inhalt, string $klasse = '', string $extra = ''): string {
        $o = '<form method="post" action="' . qm_h($ziel) . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . $extra . '>' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . $k . '" value="' . qm_h((string)$w) . '"' . ($k === 'vorher' || $aktion === 'vorl-speichern' && $k === 'stand' ? ' data-stand' : '') . '>';
        return $o . $inhalt . '</form>';
    }

    /** Ein Knopf mit eigenem Formular; $frage beginnt die Rückfrage (Löschen über loeschen()). */
    public static function knopf(string $ziel, string $aktion, array $felder, string $text, string $symbol = '', string $klasse = 'secondary', string $frage = ''): string {
        return self::form($ziel, $aktion, $felder, '<button class="' . $klasse . ($symbol !== '' ? ' mit-icon' : '') . '"' . ($frage !== '' ? ' data-frage="' . qm_h($frage) . '"' : '') . '>' . ($symbol !== '' ? Ansicht::sym($symbol) : '') . qm_h($text) . '</button>', 'inline');
    }

    public static function loeschen(string $ziel, string $aktion, array $felder, string $frage, string $titel = 'Löschen'): string {
        return self::form($ziel, $aktion, $felder, '<button class="ib rot" title="' . $titel . '" aria-label="' . $titel . '" data-loeschen="' . qm_h($frage) . '">' . Ansicht::sym('loeschen') . '</button>', 'inline');
    }

    public static function ib(string $ziel, string $symbol, string $titel, string $klasse = '', string $extra = ''): string {
        return '<a class="ib' . ($klasse !== '' ? ' ' . $klasse : '') . '" href="' . qm_h($ziel) . '" title="' . qm_h($titel) . '" aria-label="' . qm_h($titel) . '"' . $extra . '>' . Ansicht::sym($symbol) . '</a>';
    }

    public static function text(string $t): string { return nl2br(qm_h($t)); }

    /** Kopf der Spalte links: Überschrift und „Neu“. */
    public static function spaltenkopf(string $titel, string $neu = '', string $neuText = ''): string {
        return '<div class="vg-kopf"><h2>' . qm_h($titel) . '</h2>' . ($neu !== '' ? '<span class="vg-kopf-knoepfe">' . self::ib($neu, 'plus', $neuText, 'haupt') . '</span>' : '') . '</div>';
    }

    /** Zeile der Liste links. $marken ist fertiges HTML. */
    public static function zeile(string $ziel, string $farbe, string $titel, string $klein, bool $an, string $marken = ''): string {
        return '<a class="vg-zeile ' . $farbe . ($an ? ' aktiv" aria-current="true' : '') . '" href="' . qm_h($ziel) . '"><strong>' . qm_h($titel) . '</strong><small>' . qm_h($klein) . '</small>'
            . ($marken !== '' ? '<span class="vg-fuss"><span class="vg-marken">' . $marken . '</span></span>' : '') . '</a>';
    }

    /** Zwei Spalten wie bei „Fehler und Beschwerden“: links Liste, rechts Inhalt; $zuerst = am Handy steht der Inhalt oben. */
    public static function raster(string $links, string $rechts, bool $zuerst): string {
        return '<div class="fe-raster' . ($zuerst ? ' zuerst' : '') . '"><div class="fe-links">' . $links . '</div><div class="fe-rechts">' . $rechts . '</div></div>';
    }

    public static function namenWahl(array $personen, string $an, string $leer = 'noch offen'): string {
        $namen = array_column($personen, 'name');
        if ($an !== '' && !in_array($an, $namen, true)) $namen[] = $an;   // hat heute keinen Zugang mehr: Name bleibt wählbar
        $o = '<option value="">' . qm_h($leer) . '</option>';
        foreach ($namen as $n) $o .= '<option' . ($n === $an ? ' selected' : '') . '>' . qm_h($n) . '</option>';
        return $o;
    }

    /** @param array<string|int,string> $werte */
    public static function wahl(array $werte, string $an): string {
        $o = '';
        foreach ($werte as $k => $t) $o .= '<option value="' . qm_h((string)$k) . '"' . ((string)$k === $an ? ' selected' : '') . '>' . qm_h($t) . '</option>';
        return $o;
    }

    /** Seite zum Drucken ohne Rahmen; $klasse zusätzlich am body. */
    public static function druckKopf(string $titel, string $bereich, array $praxis, string $klasse = ''): string {
        $base = qm_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . qm_h($titel) . '</title><link rel="stylesheet" href="' . qm_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="'
            . qm_h($base) . '/assets/qm.js' . $v('qm.js') . '" defer></script></head><body class="qm-druck qm-bf-druck fe-druck' . ($klasse !== '' ? ' ' . $klasse : '') . '"><p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button></p>'
            . '<table class="kopf"><tr><td class="praxis">' . qm_h((string)($praxis['name'] ?? '')) . '<br><small>' . qm_h($bereich) . '</small></td><td>Ausdruck vom ' . date('d.m.Y') . '</td></tr></table><h1>' . qm_h($titel) . '</h1>';
    }

    // ---- Anhänge --------------------------------------------------------------------------------------------------------------

    public static function anhaenge(string $art, int $bezug, bool $darf, string $ziel): string {
        $o = '';
        foreach (Dateien::liste($art, $bezug) as $d) {
            $url = Ansicht::u('/datei/' . $d['id']);
            $weg = $darf ? self::loeschen($ziel, 'datei-loeschen', ['datei' => $d['id']], 'Datei löschen?') : '';
            if (isset(Dateien::VIDEO[$d['typ']])) $o .= '<li class="qm-anhang breit"><video controls preload="metadata" src="' . qm_h($url) . '"></video><span>' . qm_h($d['name']) . '</span>' . $weg . '</li>';
            elseif (isset(Dateien::BILD[$d['typ']])) $o .= '<li class="qm-anhang breit"><a href="' . qm_h($url) . '" target="_blank" rel="noopener"><img src="' . qm_h($url) . '" alt="' . qm_h($d['name']) . '" loading="lazy"></a><span>' . qm_h($d['name']) . '</span>' . $weg . '</li>';
            else $o .= '<li class="qm-anhang"><a class="button secondary mit-icon" href="' . qm_h($url) . '" target="_blank" rel="noopener">' . Ansicht::sym('pdf') . qm_h($d['name']) . '</a>' . $weg . '</li>';
        }
        return $o === '' ? '' : '<ul class="qm-anhaenge">' . $o . '</ul>';
    }

    public static function hochladen(string $art, int $bezug): string {
        return '<label class="ks-hinein qm-hoch" data-qm-hoch data-art="' . $art . '" data-bezug="' . $bezug . '">' . Ansicht::sym('import') . '<span><span data-ks-stand><u>Datei wählen</u> oder hierher ziehen</span><small>'
            . ($art === 'markierung' ? 'Bild (PNG, JPEG, WebP)' : 'PDF oder Bild bis 20 MB, Video (MP4, WebM) bis 200 MB') . '</small></span><input type="file" accept="' . ($art === 'markierung' ? 'image/png,image/jpeg,image/webp' : '.pdf,.png,.jpg,.jpeg,.webp,.mp4,.webm') . '" aria-label="Datei wählen"></label>';
    }
}
