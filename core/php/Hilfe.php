<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Anleitungen im Programm (/hilfe/<name>): dieselbe Datei wie unter docs/, in core/hilfe/ mitgeliefert, weil docs/ nicht im Release liegt (Test hält beide gleich).
 * Es gibt je Anleitung nur diese eine, zur installierten Version passende Fassung.
 * html() versteht nur, was diese eigenen Dateien brauchen: Überschriften ##/###, Absätze, Listen, Tabellen, Kästen mit Befehlen, **fett**, `code`
 * und Verweise innerhalb der Seite (#…). Alles andere erscheint als Text; aller Text wird maskiert.
 */
final class Hilfe {
    /** Name in der Adresse => [Titel, Datei in core/hilfe]. */
    public const SEITEN = ['ki-server' => ['Eigener KI-Server in der Praxis', 'ki-server.md']];

    public static function seite(string $name): string {
        $text = @file_get_contents(dirname(__DIR__) . '/hilfe/' . self::SEITEN[$name][1]);
        if (!is_string($text)) throw new Problem('Die Anleitung fehlt auf diesem Server. Ein Update von Praxisherz bringt sie wieder mit.', 503);
        return self::html($text);
    }

    /** Sprungmarke wie bei GitHub, damit die Verweise in der Datei an beiden Orten gelten. */
    private static function marke(string $titel): string {
        return str_replace(' ', '-', (string)preg_replace('/[^\p{L}\p{N} -]/u', '', mb_strtolower($titel)));
    }

    private static function zeile(string $t): string {
        $o = '';
        foreach (preg_split('/(`[^`]+`)/', $t, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $teil) {
            if (preg_match('/^`([^`]+)`$/D', $teil, $m)) { $o .= '<code>' . V::h($m[1]) . '</code>'; continue; }
            $h = (string)preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', V::h($teil));
            $o .= preg_replace('/\[([^\]]+)\]\((#[\p{L}\p{N}-]+)\)/u', '<a href="$2">$1</a>', $h);
        }
        return $o;
    }

    private static function tabelle(array $zeilen): string {
        $o = '';
        foreach ($zeilen as $i => $z) {
            if ($i === 1) continue;      // |---|---|
            $tag = $i === 0 ? 'th' : 'td';
            $o .= '<tr>';
            foreach (explode('|', trim($z, '| ')) as $f) $o .= "<$tag>" . self::zeile(trim($f)) . "</$tag>";
            $o .= '</tr>' . ($i === 0 ? '</thead><tbody>' : '');
        }
        return '<div class="hilfe-tab"><table><thead>' . $o . '</tbody></table></div>';
    }

    public static function html(string $text): string {
        $karten = [];          // [Marke, Titel, Inhalt]; die erste ohne Titel = Einleitung
        $karte = ['', '', ''];
        $z = explode("\n", str_replace("\r\n", "\n", $text));
        for ($i = 0, $n = count($z); $i < $n; $i++) {
            $l = $z[$i];
            if (trim($l) === '' || str_starts_with($l, '# ')) continue;      // Titel der Datei = Titel der Seite
            if (str_starts_with($l, '## ')) {
                $karten[] = $karte;
                $karte = [self::marke(substr($l, 3)), substr($l, 3), ''];
            } elseif (str_starts_with($l, '### ')) {
                $karte[2] .= '<h3 id="' . V::h(self::marke(substr($l, 4))) . '">' . self::zeile(substr($l, 4)) . '</h3>';
            } elseif (str_starts_with($l, '```')) {
                for ($b = [], $i++; $i < $n && !str_starts_with($z[$i], '```'); $i++) $b[] = $z[$i];
                $b = implode("\n", $b);
                $karte[2] .= '<div class="hilfe-befehl"><pre class="ki-befehl"><code>' . V::h($b) . '</code></pre><button type="button" class="secondary" data-copy="' . V::h($b) . '">Kopieren</button></div>';
            } elseif ($l[0] === '|') {
                for ($t = []; $i < $n && str_starts_with($z[$i], '|'); $i++) $t[] = $z[$i];
                $i--;
                $karte[2] .= self::tabelle($t);
            } elseif (preg_match('/^(-|\d+\.) /', $l, $m)) {
                $muster = $m[1] === '-' ? '/^- (.+)$/D' : '/^\d+\. (.+)$/D';
                for ($t = ''; $i < $n && preg_match($muster, $z[$i], $p); $i++) $t .= '<li>' . self::zeile($p[1]) . '</li>';
                $i--;
                $karte[2] .= $m[1] === '-' ? "<ul>$t</ul>" : '<ol' . ((int)$m[1] > 1 ? ' start="' . (int)$m[1] . '"' : '') . ">$t</ol>";
            } else $karte[2] .= '<p>' . self::zeile($l) . '</p>';
        }
        $karten[] = $karte;
        $inhalt = $o = '';
        foreach ($karten as [$marke, $titel, $text]) {
            if ($titel === '') continue;
            $inhalt .= '<li><a href="#' . V::h($marke) . '">' . V::h($titel) . '</a></li>';
            $o .= '<section class="card hilfe-text" id="' . V::h($marke) . '"><h2>' . V::h($titel) . '</h2>' . $text . '</section>';
        }
        return '<section class="card hilfe-text">' . $karten[0][2] . '<ul class="hilfe-inhalt">' . $inhalt . '</ul></section>' . $o;
    }
}
