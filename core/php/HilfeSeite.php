<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Seite „Hilfe“ (/hilfe = Übersicht mit Suche, /hilfe/<name> = eine Anleitung) aus den Dateien core/hilfe/*.md. Für jede angemeldete Person.
 * Alle Texte laufen über V::h(); HTML aus einer Datei erscheint als Text. Links in die Einrichtung bekommt nur, wer dort ein Recht hat.
 */
final class HilfeSeite {
    public const PFAD = '/hilfe';

    /**
     * @param list<string> $basis Rechte der Basis dieser Person
     * @param list<string>|null $module Adressen der Module, die sie öffnen darf (/kalender); null = nicht prüfen
     */
    public function __construct(private bool $admin, private array $basis = [], private ?array $module = null) {}

    // ---- Übersicht -----------------------------------------------------------------------------------------------------
    public function uebersicht(string $suche): string {
        $o = '<section class="card hilfe-suche"><form method="get" action="' . self::PFAD . '" role="search"><label class="hilfe-feld">Was suchen Sie?'
            . '<input type="search" name="suche" value="' . V::h($suche) . '" maxlength="80" placeholder="Thema oder Stichwort suchen"></label><button class="primary">Suchen</button>'
            . '<button type="button" class="secondary mit-icon" data-tasten-hilfe hidden title="Bedienung über die Tastatur zeigen (F1)">' . V::icon('tasten') . 'Tastatur</button></form></section>';
        if (trim($suche) !== '') {
            $treffer = Hilfe::suchen($suche);
            if (!$treffer) return $o . '<section class="card"><p class="muted leerstand">Dazu gibt es noch keine Hilfeseite. Versuchen Sie ein anderes Wort oder <a href="' . self::PFAD . '">sehen Sie alle Themen an</a>.</p></section>';
            foreach ($treffer as $t) {
                $stellen = '';
                foreach ($t['stellen'] as $s) $stellen .= '<li><a href="' . V::h(self::PFAD . '/' . $t['name'] . '#' . $s['id']) . '">' . V::h($s['titel']) . '</a></li>';
                $o .= '<section class="card"><h2><a href="' . V::h(self::PFAD . '/' . $t['name']) . '">' . V::h($t['titel']) . '</a></h2><p>' . V::h($t['kurz']) . '</p>'
                    . ($stellen !== '' ? '<p class="muted">Stellen auf der Seite:</p><ul class="hilfe-stellen">' . $stellen . '</ul>' : '') . '</section>';
            }
            return $o;
        }
        $gruppen = [];
        foreach (Hilfe::liste() as $name => $k) $gruppen[$k['gruppe']][$name] = $k;
        foreach ($gruppen as $titel => $seiten) {
            $o .= '<section class="card"><h2>' . V::h($titel) . '</h2><div class="hilfe-themen">';
            foreach ($seiten as $name => $k) {
                $aufgaben = '';     // jede Aufgabe einzeln, damit man sie auf einen Blick findet
                if ($k['aufgaben']) foreach (Hilfe::seite($name)['abschnitte'] ?? [] as $a) if ($a['titel'] !== '') $aufgaben .= '<li><a href="' . V::h(self::PFAD . '/' . $name . '#' . $a['id']) . '">' . V::h($a['titel']) . '</a></li>';
                $o .= '<div class="hilfe-thema"><a href="' . V::h(self::PFAD . '/' . $name) . '">' . V::icon($k['symbol']) . '<span><strong>' . V::h($k['titel']) . '</strong>'
                    . ($aufgaben === '' ? '<small>' . V::h($k['kurz']) . '</small>' : '') . '</span></a>' . ($aufgaben !== '' ? '<ul>' . $aufgaben . '</ul>' : '') . '</div>';
            }
            $o .= '</div></section>';
        }
        return $o . ($gruppen ? '' : '<section class="card"><p class="muted leerstand">Noch keine Hilfeseiten.</p></section>');
    }

    // ---- Eine Anleitung ------------------------------------------------------------------------------------------------
    /** @param array<string,mixed> $s aus Hilfe::seite() */
    public function anleitung(array $s): string {
        $liste = $inhalt = '';
        foreach ($s['abschnitte'] as $a) {
            if ($a['titel'] !== '') {
                $liste .= '<li><a href="#' . V::h($a['id']) . '">' . V::h($a['titel']) . '</a></li>';
                $inhalt .= '<section class="card" id="' . V::h($a['id']) . '"><h2>' . V::h($a['titel']) . '</h2>' . $this->bloecke($a['bloecke']) . '</section>';
            } else $inhalt .= '<section class="card hilfe-vorweg">' . $this->bloecke($a['bloecke']) . '</section>';
        }
        // Menüwege im Text („Einrichtung → Updates → Lizenz“) macht core.js für Berechtigte zu Links (Praxisherz.verlinken).
        return '<div class="hilfe-seite"><nav class="hilfe-inhalt" aria-label="Inhalt"><strong>Inhalt</strong><ol>' . $liste . '</ol>' . ($s['stand'] !== '' ? '<p class="muted">Stand: ' . V::h($s['stand']) . '</p>' : '') . '</nav><div class="hilfe-text">' . $inhalt . '</div></div>';
    }

    /** Nur der Inhalt eines Abschnitts (für Seiten des Programms, die dieselben Schritte zeigen). */
    public function abschnitt(string $name, string $id): string {
        foreach (Hilfe::seite($name)['abschnitte'] ?? [] as $a) if ($a['id'] === $id) return $this->bloecke($a['bloecke']);
        return '';
    }

    /** Knopfleiste der Anleitung: zurück zur Übersicht, zugehörige Seite im Programm, Drucken. */
    public function werkzeuge(array $s): string {
        $programm = $s['programm'] !== '' && $this->darf($s['programm']) ? '<a class="button secondary mit-icon" href="' . V::h($s['programm']) . '">' . V::icon('oeffnen') . 'Seite im Programm öffnen</a>' : '';
        return '<a class="button secondary mit-icon" href="' . self::PFAD . '">' . V::icon('zurueck') . 'Alle Hilfeseiten</a>' . $programm
            . '<button type="button" class="secondary mit-icon" data-tasten-hilfe hidden title="Bedienung über die Tastatur zeigen (F1)">' . V::icon('tasten') . 'Tastatur</button>'
            . '<button type="button" class="secondary mit-icon" data-print>' . V::icon('drucken') . 'Drucken</button>';
    }

    /** @param list<array<string,mixed>> $bloecke */
    private function bloecke(array $bloecke): string {
        $o = '';
        $schritte = false;
        foreach ($bloecke as $b) {
            // Aufeinanderfolgende Schritte bilden eine Liste.
            if (($b['art'] === 'schritt') !== $schritte) { $o .= $schritte ? '</ol>' : '<ol class="hilfe-schritte">'; $schritte = !$schritte; }
            $o .= $this->block($b);
        }
        return $o . ($schritte ? '</ol>' : '');
    }

    /** @param array<string,mixed> $b */
    private function block(array $b): string {
        $punkte = fn(): string => implode('', array_map(fn(array $p): string => '<li>' . $this->text($p) . '</li>', $b['punkte']));
        switch ($b['art']) {
            case 'schritt': return '<li id="' . V::h($b['id']) . '"><span class="hilfe-nr" aria-hidden="true">' . V::h($b['nr']) . '</span><div><h3><span class="sr-only">Schritt ' . V::h($b['nr']) . ': </span>' . V::h($b['titel']) . '</h3>' . $this->bloecke($b['bloecke']) . '</div></li>';
            case 'weg': return '<details class="hilfe-weg" id="' . V::h($b['id']) . '"><summary>' . V::h($b['titel']) . '</summary>' . $this->bloecke($b['bloecke']) . '</details>';
            case 'ueberschrift': return '<h3 id="' . V::h($b['id']) . '">' . V::h($b['titel']) . '</h3>';
            case 'punkte': return '<ul>' . $punkte() . '</ul>';
            case 'nummern': return '<ol>' . $punkte() . '</ol>';
            case 'haken': return '<ul class="hilfe-haken">' . $punkte() . '</ul>';
            case 'kasten': return '<div class="hilfe-kasten ' . V::h($b['kasten']) . '"><strong>' . V::h(Hilfe::KASTEN_TITEL[$b['kasten']]) . '</strong><p>' . $this->text($b['text']) . '</p></div>';
            case 'befehl':
                $t = V::h(Hilfe::text($b['text']));
                return '<div class="hilfe-befehl"><pre class="ki-befehl"><code>' . $t . '</code></pre><button type="button" class="secondary" data-copy="' . $t . '">Kopieren</button></div>';
            case 'bild':
                $src = V::h(V::datei('hilfe/' . $b['datei']));
                // Mit Maßen: Sonst verschieben die Bilder die Seite beim Laden, und ein Sprung zu einem Schritt landet daneben.
                $groesse = @getimagesize(dirname(__DIR__) . '/public/assets/hilfe/' . $b['datei']);
                return '<figure class="hilfe-bild"><a href="' . $src . '" target="_blank" rel="noopener" data-bild-gross title="Bild groß ansehen"><img src="' . $src . '" alt="' . V::h($b['alt']) . '"' . ($groesse ? ' ' . $groesse[3] : '') . '></a>'
                    . ($b['unterschrift'] !== '' ? '<figcaption>' . V::h($b['unterschrift']) . '</figcaption>' : '') . '</figure>';
            case 'tabelle':
                $zeile = fn(array $r, string $t): string => '<tr>' . implode('', array_map(fn(array $f): string => "<$t>" . $this->text($f) . "</$t>", $r)) . '</tr>';
                return '<table class="hilfe-tabelle">' . ($b['kopf'] ? '<thead>' . $zeile($b['kopf'], 'th') . '</thead>' : '') . '<tbody>' . implode('', array_map(fn(array $r): string => $zeile($r, 'td'), $b['zeilen'])) . '</tbody></table>';
            default: return '<p>' . $this->text($b['text']) . '</p>';
        }
    }

    /** @param list<array<int,string>> $teile */
    private function text(array $teile): string {
        $o = '';
        foreach ($teile as $t) {
            $h = V::h($t[1]);
            $o .= match ($t[0]) {
                'fett' => "<strong>$h</strong>",
                'knopf' => '<span class="hilfe-knopf-name">' . $h . '</span>',
                'eingabe' => "<code>$h</code>",
                'link' => $this->link($h, $t[2]),
                default => $h,
            };
        }
        return $o;
    }

    private function link(string $h, string $ziel): string {
        if (str_starts_with($ziel, 'https://')) return '<a href="' . V::h($ziel) . '" target="_blank" rel="noopener noreferrer">' . $h . '</a>';
        return $ziel[0] === '#' || $this->darf($ziel) ? '<a href="' . V::h($ziel) . '">' . $h . '</a>' : '<strong>' . $h . '</strong>';
    }

    /** Darf die Person diese Seite des Programms öffnen? Rechte aus Ziele::ALLE; Unbekanntes unter /verwaltung/ nur für Admins, Seiten eines Moduls nur mit Zugang dazu. */
    private function darf(string $ziel): bool {
        $seite = (string)strtok($ziel, '?#');
        if ($this->module !== null && !preg_match('#^/(verwaltung|hilfe|konto|$)#', $seite) && !in_array('/' . explode('/', $seite)[1], $this->module, true)) return false;
        if ($this->admin) return true;
        foreach (Ziele::ALLE as $k => [, $adresse]) if ($adresse === $ziel || strtok($adresse, '?#') === $seite) return Ziele::darf($k, false, $this->basis);
        return !str_starts_with($ziel, '/verwaltung/');
    }
}
