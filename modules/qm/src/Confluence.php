<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Seiten aus dem HTML-Export eines Confluence-Bereichs (Atlassian; „Bereich exportieren → HTML“). Jede Seite liegt dort als eigene
 * HTML-Datei mit Brotkrumen (Elternseiten), Titel und dem Inhalt in #main-content; Bilder unter attachments/<Seite>/<Anhang>.
 * Hier wird nur gelesen und umgeformt; Speichern und Reinigen übernehmen Import, Dokumente und Html.
 */
final class Confluence {
    public const MAX_SEITE = 10_000_000;

    /** Kopf einer Exportseite: null, wenn es keine Confluence-Seite ist. @return array{titel:string, pfad:list<string>, dateien:list<string>, id:string}|null */
    public static function kopf(string $html, string $datei): ?array {
        if (!str_contains($html, 'id="main-content"') || !preg_match('#<span id="title-text">(.*?)</span>#s', $html, $m)) return null;
        $titel = self::text($m[1]);
        $pfad = [];
        $dateien = [];
        $bereich = '';
        if (preg_match('#<ol id="breadcrumbs">(.*?)</ol>#s', $html, $b) && preg_match_all('#<a href="([^"]*)"[^>]*>(.*?)</a>#s', $b[1], $as, PREG_SET_ORDER)) {
            foreach ($as as $n => $a) {
                if ($n === 0) { $bereich = self::text($a[2]); continue; }   // erster Eintrag: der Bereich selbst (index.html)
                $pfad[] = self::text($a[2]);
                $dateien[] = basename(html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        // Titel im Export: „Bereich : Seitentitel“
        if ($bereich !== '' && str_starts_with($titel, $bereich . ' : ')) $titel = substr($titel, strlen($bereich) + 3);
        elseif (preg_match('/^.{1,120}? : (.+)$/su', $titel, $t) && $bereich === '') $titel = $t[1];
        $titel = trim($titel) !== '' ? trim($titel) : pathinfo($datei, PATHINFO_FILENAME);
        return ['titel' => mb_substr($titel, 0, 150), 'pfad' => array_values(array_filter($pfad, fn($p) => $p !== '')), 'dateien' => $dateien, 'id' => self::seitenId($datei)];
    }

    /** Seiten-ID aus dem Dateinamen („Hygieneplan_123456.html“ oder „123456.html“), sonst der Dateiname. */
    public static function seitenId(string $datei): string {
        $b = basename($datei);
        return preg_match('/(?:^|_)([0-9]{1,20})\.html?$/D', $b, $m) ? $m[1] : $b;
    }

    /**
     * Inhalt einer Seite als HTML für den Reiniger. $bild(zipPfad) liefert die Adresse des gespeicherten Bildes oder null;
     * $link(dateiname) die Adresse des übernommenen Dokuments oder null.
     * @return array{html:string, anhaenge:int, bilder_fehlen:int, links_offen:int}
     */
    public static function inhalt(string $html, string $datei, callable $bild, callable $link): array {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $alt = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($alt);
        $xp = new \DOMXPath($doc);
        $haupt = $xp->query('//*[@id="main-content"]')->item(0);
        $r = ['html' => '', 'anhaenge' => 0, 'bilder_fehlen' => 0, 'links_offen' => 0];
        if (!$haupt instanceof \DOMElement) return $r;
        $klasse = fn(string $k): string => './/*[contains(concat(" ", normalize-space(@class), " "), " ' . $k . ' ")]';

        // Inhaltsverzeichnis (nur Sprungmarken), Anhangslisten, Symbole und Skripte entfallen.
        foreach (['toc-macro', 'plugin_attachments_container', 'expand-control-icon', 'aui-icon', 'confluence-information-macro-icon'] as $k) {
            foreach (iterator_to_array($xp->query($klasse($k), $haupt)) as $n) {
                if ($k === 'plugin_attachments_container') $r['anhaenge'] += $xp->query('.//a[contains(@href, "attachments/")]', $n)->length;
                $n->parentNode?->removeChild($n);
            }
        }
        foreach (iterator_to_array($xp->query('.//script|.//style', $haupt)) as $n) $n->parentNode?->removeChild($n);

        // Info-, Hinweis- und Warnkästen als Zitatblock
        foreach (iterator_to_array($xp->query($klasse('confluence-information-macro'), $haupt)) as $kasten) {
            $q = $doc->createElement('blockquote');
            $koerper = $xp->query($klasse('confluence-information-macro-body'), $kasten)->item(0) ?? $kasten;
            foreach (iterator_to_array($kasten->childNodes) as $k) if ($k instanceof \DOMElement && $k->getAttribute('class') === 'title') $q->appendChild($doc->createElement('strong', $k->textContent));
            foreach (iterator_to_array($koerper->childNodes) as $k) if ($k !== $koerper) $q->appendChild($k);
            $kasten->parentNode?->replaceChild($q, $kasten);
        }

        // Aufgabenlisten als Checkliste
        foreach (iterator_to_array($xp->query($klasse('inline-task-list'), $haupt)) as $ul) {
            $ul->setAttribute('class', 'checkliste');
            foreach ($ul->childNodes as $li) if ($li instanceof \DOMElement) $li->setAttribute('class', preg_match('/\bchecked\b/', $li->getAttribute('class')) ? 'erledigt' : '');
        }

        $ordner = trim(dirname(str_replace('\\', '/', $datei)), './');
        foreach (iterator_to_array($xp->query('.//img', $haupt)) as $img) {
            $src = trim($img->getAttribute('data-image-src') ?: $img->getAttribute('src'));
            $pfad = self::relativ($ordner, $src);
            // Symbole und Smileys aus images/ sowie Bilder aus dem Internet werden nicht übernommen.
            $url = $pfad !== null && !preg_match('#(^|/)images/#', $pfad) ? $bild($pfad) : null;
            if ($url === null) {
                if ($pfad !== null && !preg_match('#(^|/)images/#', $pfad)) $r['bilder_fehlen']++;
                $img->parentNode?->removeChild($img);
                continue;
            }
            $altText = $img->getAttribute('alt') ?: $img->getAttribute('data-linked-resource-default-alias');
            foreach (iterator_to_array($img->attributes) as $a) $img->removeAttribute($a->nodeName);
            $img->setAttribute('src', $url);
            $img->setAttribute('alt', $altText);
        }

        foreach (iterator_to_array($xp->query('.//a', $haupt)) as $a) {
            $href = trim($a->getAttribute('href'));
            $k = ' ' . $a->getAttribute('class') . ' ';
            if (str_contains($k, ' confluence-userlink ') || str_contains($k, ' user-mention ') || $href === '' || $href[0] === '#') { self::auspacken($a); continue; }
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) continue;   // https:, mailto: – prüft der Reiniger
            $pfad = self::relativ($ordner, $href);
            if ($pfad !== null && preg_match('#(^|/)attachments/#', $pfad)) { $r['anhaenge']++; self::auspacken($a); continue; }
            if ($pfad !== null && preg_match('/\.html?$/i', $pfad)) {
                $ziel = $link(basename($pfad));
                if ($ziel !== null) { $a->setAttribute('href', $ziel); continue; }
                $r['links_offen']++;
            }
            self::auspacken($a);
        }

        $out = '';
        foreach ($haupt->childNodes as $k) $out .= $doc->saveHTML($k);
        $r['html'] = $out;
        return $r;
    }

    /** Relativen Pfad (Bild, Link) zur Seite auflösen; ohne Abfrage und Sprungmarke. Null bei fremden Adressen oder Ausbruch nach oben. */
    private static function relativ(string $ordner, string $src): ?string {
        if ($src === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $src)) return null;
        $src = (string)preg_replace('/[?#].*$/s', '', html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $teile = $ordner !== '' ? explode('/', $ordner) : [];
        foreach (explode('/', ltrim($src, '/')) as $t) {
            if ($t === '' || $t === '.') continue;
            if ($t === '..') { if (!$teile) return null; array_pop($teile); continue; }
            $teile[] = $t;
        }
        return $teile ? implode('/', $teile) : null;
    }

    private static function auspacken(\DOMElement $e): void {
        $p = $e->parentNode;
        if (!$p) return;
        while ($e->firstChild) $p->insertBefore($e->firstChild, $e);
        $p->removeChild($e);
    }

    private static function text(string $html): string {
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
