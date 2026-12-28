<?php
declare(strict_types=1);

namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/** Luftlinie und Wegegeldzone in der Oberfläche: die Zeile bei der Anschrift (Verzeichnis, Heim, Hausbesuch) und die Karte unter Praxis → Hausbesuche → Einstellungen. */
final class EntfernungSeite {
    public const PFAD = '/verwaltung/entfernung';
    public const EINSTELLUNG = HausbesuchSeite::PFAD . '?ansicht=einstellungen#entfernung';

    /**
     * Zeile bei der Anschrift. Die Felder „Von Hand“ gehören zum Formular aus formular(), damit die Zeile auch innerhalb eines anderen Formulars stehen kann.
     * Ausgeschaltet: für Admins nur der Weg zur Einstellung, für alle anderen nichts.
     */
    public static function zeile(array $f, string $vers, bool $admin): string {
        $lupe = '<button type="submit" form="ent-neu" class="link">Noch einmal suchen</button>';
        $hand = $f['stand'] === 'hand';
        $hinweis = Entfernung::hinweis($f, $vers);
        [$text, $klasse] = match ($f['stand']) {
            'leer' => ['', ''],
            'aus' => [$admin ? '<a class="ziel" href="' . self::EINSTELLUNG . '">Entfernung und Wegegeldzone anzeigen lassen</a>' : '', ''],
            'wartet' => ['Entfernung wird berechnet …', ' data-ent-warten'],
            'spaeter' => ['Entfernung wird später ergänzt.', ''],
            'praxis' => ['Entfernung: Die Lage der Praxis fehlt noch.' . ($admin ? ' <a class="ziel" href="' . self::EINSTELLUNG . '">Eintragen</a>' : ''), ''],
            'ungenau' => ['Entfernung: Dafür braucht es Straße mit Hausnummer, PLZ und Ort in Deutschland.', ''],
            'nicht' => ['Entfernung: Anschrift nicht eindeutig gefunden. ' . $lupe, ''],
            default => ['<strong>' . V::h(Entfernung::anzeige($f, $vers)) . '</strong>' . ($hand ? ' <span class="tag" title="' . V::h($f['wer'] !== '' ? 'eingetragen von ' . $f['wer'] : '') . '">von Hand</span>' : '')
                . ($hinweis !== '' ? ' <span class="tag warn">' . V::h($hinweis) . ' – bitte prüfen</span>' : '') . ' ' . V::hilfe(self::hilfe($vers, $hand)), ''],
        };
        if ($text === '' || $f['stand'] === 'aus') return $text === '' ? '' : '<p class="ent small">' . $text . '</p>';
        $zonen = '<option value="">–</option>';
        $kvb = Entfernung::zonen()['kvb'];
        foreach ($kvb as $i => [$bis, $name]) $zonen .= '<option' . ($hand && $f['zone'] === $name ? ' selected' : '') . ' value="' . $name . '">' . $name . ' (' . ($bis === null ? 'über ' . $kvb[$i - 1][0] / 1000 : ($i > 0 ? 'über ' . $kvb[$i - 1][0] / 1000 . ' ' : '') . 'bis ' . $bis / 1000) . ' km)</option>';
        return '<div class="ent" id="ent"' . $klasse . '><span role="status">' . $text . '</span><details><summary>' . (in_array($f['stand'], ['ok', 'hand'], true) ? 'Ändern' : 'Von Hand eintragen') . '</summary><div class="ent-hand"><label>Luftlinie in km<input form="ent-form" type="text" name="km" inputmode="decimal" maxlength="10" autocomplete="off" pattern="\s*\d{1,3}([.,]\d{1,3})?\s*(km)?\s*" title="Kilometer, z. B. 3,4" value="'
            . ($hand && $f['m'] !== null ? V::h(str_replace('.', ',', (string)round($f['m'] / 1000, 3))) : '') . '"></label>' . ($kvb ? '<label>oder nur KVB-Zone<select form="ent-form" name="zone">' . $zonen . '</select></label>' : '')
            . '<button type="submit" form="ent-form" name="aktion" value="hand" class="secondary">Übernehmen</button>' . ($hand ? '<button type="submit" form="ent-form" name="aktion" value="weg" class="secondary">Handeintrag entfernen</button>' : '') . '</div></details></div>';
    }

    /** Formulare zur Zeile, außerhalb anderer Formulare; „Noch einmal suchen“ für sich, damit die Eingabetaste im Feld „Luftlinie“ übernimmt. $von = r<Eintrag im Verzeichnis> | b<Hausbesuch>. */
    public static function formular(string $csrf, string $von): string {
        return '<form method="post" action="' . self::PFAD . '" id="ent-form" hidden>' . V::csrf($csrf) . '<input type="hidden" name="von" value="' . V::h($von) . '"></form>'
            . '<form method="post" action="' . self::PFAD . '" id="ent-neu" hidden>' . V::csrf($csrf) . '<input type="hidden" name="von" value="' . V::h($von) . '"><input type="hidden" name="aktion" value="neu"></form>';
    }

    private static function hilfe(string $vers, bool $hand): string {
        $ohne = $vers !== 'privat' && !Entfernung::zonen()['kvb'];
        return ($hand ? 'Von Hand eingetragen, geht der Berechnung vor.' : 'Luftlinie von der Praxis zur Anschrift, bei Heimpatienten zum Heim.') . match ($ohne ? 'ohne' : $vers) {
            'ohne' => Ziffern::ohneKv() ? ' Zonen gibt es für Ihr Bundesland noch nicht.' : ' Die Zonen Ihrer KV und der Hausarztverträge kommen mit den Zusatzinhalten (Einrichtung → Verbindungen → „Freischaltung und Forum“).',
            'privat' => ' Stufe des Wegegelds nach § 8 GOÄ.',
            'hzv' => ' Zone nach den HZV-Verträgen in Bayern. Welcher Vertrag gilt, weiß Praxisherz nicht: Einige zahlen den Weg mit der Pauschale.',
            'gesetzlich' => ' Zone der KVB.',
            default => ' Zone der KVB; ist im Verzeichnis „Privat“ oder „HZV“ gewählt, steht hier deren Stufe.',
        } . ($hand ? '' : ' ' . Entfernung::NENNUNG . '.');
    }

    /** Karte in den Einstellungen der Hausbesuche; ändern nur Admins. */
    public static function karte(Entfernung $e, bool $an, bool $admin, string $csrf, array $eingabe = []): string {
        $o = '<section class="card hb-neu" id="entfernung"><h2>Entfernung und Wegegeldzone</h2>';
        if (!$admin) $o .= '<p>' . ($an ? '<span class="tag ok">ein</span> Luftlinie und Zone stehen bei der Anschrift im Verzeichnis und am Hausbesuch.' : '<span class="tag">aus</span> Einschalten kann es ein Admin.') . '</p>';
        else {
            $p = $e->praxis();
            $w = static fn(string $k): string => is_string($eingabe[$k] ?? null) ? $eingabe[$k] : ($p['stand'] === 'hand' ? str_replace('.', ',', (string)$p[$k]) : '');
            $offen = $p['stand'] === 'hand' || isset($eingabe['breite']) || ($an && in_array($p['stand'], ['nicht', 'ungenau', 'ungefaehr'], true));
            $o .= '<form method="post" action="' . HausbesuchSeite::PFAD . '">' . V::csrf($csrf) . '<input type="hidden" name="aktion" value="entfernung">'
                . V::checkbox('an', '1', 'Entfernung über Online-Dienst berechnen', $eingabe ? isset($eingabe['an']) : $an)
                . '<p>Danach stehen Luftlinie und Zone bei der Anschrift im Verzeichnis und am Hausbesuch. An die Adresssuche Photon (photon.komoot.io) gehen nur Straße, Hausnummer, PLZ und Ort, kein Name. '
                . 'Bei einem Einfamilienhaus kann eine Anschrift trotzdem auf eine Person schließen lassen. Jede Anschrift geht einmal hinaus, erst wenn jemand den Patienten oder Besuch öffnet.</p>'
                . '<h3>Lage der Praxis</h3>' . self::praxisLage($p, $an)
                . '<details' . ($offen ? ' open' : '') . '><summary>Lage von Hand eintragen</summary><div class="ent-hand"><label>Breite<input type="text" name="breite" inputmode="decimal" maxlength="16" autocomplete="off" placeholder="48,13712" value="' . V::h($w('breite')) . '"></label>'
                . '<label>Länge<input type="text" name="laenge" inputmode="decimal" maxlength="16" autocomplete="off" placeholder="11,57541" value="' . V::h($w('laenge')) . '"></label></div><p class="muted small">Leer lassen für die Adresssuche.</p></details>'
                . '<p class="ent-knoepfe"><button class="primary">Speichern</button>' . ($an && !in_array($p['stand'], ['hand', 'fehlt', 'ungenau', 'wartet'], true) ? '<button class="secondary" name="aktion" value="entfernung-praxis">Lage neu suchen</button>' : '') . '</p></form>';
        }
        return $o . '<details><summary>Zonen und Grenzen</summary>' . self::grenzen() . '</details><p class="muted small">Adresssuche: <a href="https://photon.komoot.io" target="_blank" rel="noopener noreferrer">Photon (komoot)</a>, Daten © '
            . '<a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap-Mitwirkende</a>, ODbL</p></section>';
    }

    private static function praxisLage(array $p, bool $an): string {
        $aus = V::ziel('praxis');
        $karte = $p['breite'] !== null ? ' <a href="https://www.openstreetmap.org/?mlat=' . $p['breite'] . '&amp;mlon=' . $p['laenge'] . '#map=18/' . $p['breite'] . '/' . $p['laenge'] . '" target="_blank" rel="noopener noreferrer">Auf der Karte prüfen</a>' : '';
        $aendern = '<p>Praxisdaten: ' . V::h($p['anschrift']) . '</p>';
        return match ($p['stand']) {
            'fehlt' => '<p><span class="tag warn">fehlt</span> Die Anschrift der Praxis fehlt. ' . $aus . '</p>',
            'ungenau' => $aendern . '<p><span class="tag warn">ungenau</span> Es braucht Straße mit Hausnummer, PLZ und Ort. ' . $aus . '</p>',
            'aus' => $aendern . '<p class="muted">Wird nach dem Einschalten gesucht.</p>',
            'wartet' => $aendern . '<p id="ent" data-ent-warten><span role="status">Wird gesucht …</span></p>'
                . ($p['seit'] < time() - 600 && $p['versuche'] === 0 ? '<p class="error">Seit ' . V::date($p['seit']) . ' hat der Dienst nicht gefragt. Bitte am Server einmal <code>sudo bash /opt/praxisherz/core/current/installer/install.sh</code> ausführen.</p>' : ($p['versuche'] > 0 ? '<p class="muted">Die Adresssuche antwortet gerade nicht, Praxisherz versucht es später wieder.</p>' : '')),
            'nicht' => $aendern . '<p><span class="tag warn">nicht gefunden</span> Bitte die Lage von Hand eintragen.</p>',
            'hand' => $aendern . '<p><span class="tag">von Hand</span>' . $karte . '</p>',
            default => $aendern . '<p><span class="tag ' . ($p['stand'] === 'ok' ? 'ok' : 'warn') . '">' . ($p['stand'] === 'ok' ? 'gefunden' : 'nur ungefähr, bitte prüfen') . '</span> ' . V::h($p['gefunden']) . $karte . '</p>',
        };
    }

    private static function grenzen(): string {
        $o = '<table class="ent-tab">'; $z = Entfernung::zonen();
        foreach (array_filter(['KVB' => $z['kvb'], 'GOÄ § 8' => Entfernung::GOAE, 'HZV Bayern' => $z['hzv']]) as $name => $stufen) {
            $t = []; $vor = 0;
            foreach ($stufen as [$bis, $s]) { $t[] = $name === 'GOÄ § 8' ? $s : $s . ' ' . ($bis === null ? 'über ' . $vor / 1000 : 'bis ' . $bis / 1000) . ' km'; $vor = $bis; }
            $o .= '<tr><th scope="row">' . $name . '</th><td>' . V::h(implode(' · ', $t)) . '</td></tr>';
        }
        return $o . '</table><p class="muted small">Quellen: §§ 8 und 9 GOÄ' . ($z['quelle'] !== '' ? '; ' . V::h($z['quelle']) . ', Stand ' . V::h($z['stand']) : (Ziffern::ohneKv() ? '. Zonen gibt es für Ihr Bundesland noch nicht' : '. Die Zonen Ihrer KV und der Hausarztverträge kommen mit den Zusatzinhalten')) . '. Verglichen wird die ungerundete Luftlinie; '
            . 'näher als ' . Entfernung::KNAPP . ' m an einer Grenze steht „bitte prüfen“ dabei.</p>';
    }
}
