<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Seite „Zahlen aus T2med“: ein Zustand, ein Hauptknopf; darunter Vergleich mit den Dateien, Quartale, Anleitung. */
final class SicherungAnsicht extends Ansicht {
    /** Sicherungen laufen täglich: So viele Tage alt dürfen die Zahlen sein, bevor es auffällt */
    public const ALT_TAGE = 4;
    /** Ohne Antwort nach so vielen Sekunden sagt es die Seite (wie T2medLieferstand::STUMM); hat der Agent angefangen zu lesen, darf es länger dauern */
    private const WARTEN = 600;
    private const LESEN = 1200;
    private const VERWALTUNG = '/verwaltung/t2med?reiter=auswertung';

    /** Kennwort des Agents → [Überschrift, was zu tun ist] */
    public const GRUND = [
        'keine' => ['Keine Datensicherung gefunden', 'Am T2med-Server liegt keine Sicherung im eingetragenen Ordner. Bitte prüfen, ob T2med nachts sichert. Den Ordner sieht und ändert ein Admin unter Einrichtung → T2med → Zahlen aus T2med.'],
        'alt' => ['Die letzte Datensicherung ist über 7 Tage alt', 'Bitte prüfen, ob T2med noch sichert. Das ist auch ohne die Auswertung wichtig.'],
        'beschaedigt' => ['Die Datensicherung ist nicht lesbar', 'Praxisherz versucht es mit der nächsten Sicherung von selbst. Kommt das öfter vor, bitte die Datensicherung von T2med prüfen lassen.'],
        'werkzeug' => ['Am T2med-Server noch nicht eingerichtet', 'Dort fehlt noch die Zustimmung, der Ordner der Sicherungen oder das Leseprogramm. Was genau, sieht ein Admin unter Einrichtung → T2med → Zahlen aus T2med. Die Schritte stehen unten.'],
        'verboten' => ['Die Zuordnungsdatei am T2med-Server erlaubt das nicht', 'Sie brauchen eine Fassung der Zuordnung, die es erlaubt. Ein Admin lädt sie unter Einrichtung → T2med → Zahlen aus T2med und stimmt am T2med-Server zu.'],
        'regeln' => ['Für Ihre Fachrichtung oder Ihr Bundesland gibt es noch keine Regeln', 'Bitte Fachrichtung und Bundesland unter Einstellungen → Regelpakete prüfen.'],
        'aufbau' => ['T2med hat den Aufbau geändert', 'Meist nach einem Update von T2med. Praxisherz liest nicht weiter, damit keine falschen Zahlen entstehen. Sie brauchen eine neue Zuordnung. Ob es sie schon gibt, sieht ein Admin unter Einrichtung → T2med → Zahlen aus T2med. Bis dahin helfen die Statistik-Dateien.'],
        'werte' => ['Die Zahlen passen nicht zur Zuordnung', 'Zu viele Angaben sind unbekannt. Praxisherz übernimmt dann nichts. Zuerst den Agent am T2med-Server aktualisieren, falls er älter ist. Sonst brauchen Sie eine neue Zuordnung. Ob es sie schon gibt, sieht ein Admin unter Einrichtung → T2med → Zahlen aus T2med. Bis dahin helfen die Statistik-Dateien.'],
        'grenze' => ['Das Lesen wurde abgebrochen', 'Es hat zu lange gedauert oder zu viel Speicher gebraucht. Bitte noch einmal versuchen, am besten abends.'],
        'format' => ['Die Lieferung war nicht lesbar', 'Meist ist der Agent am T2med-Server älter als Praxisherz. Bitte dort aktualisieren und dann noch einmal lesen.'],
    ];

    /** @param array<string,mixed> $s Empfang::basis() @return 'aus'|'weg'|'wartet'|'stumm'|'fehler'|'leer'|'anders'|'offen'|'gut' */
    public static function lage(array $s): string {
        $l = Sicherung::letzte(); $f = Einst::lesen('sicherung.fehler');
        if (!$s['an']) return $l === null ? 'aus' : self::pruefung();
        if (!$s['da']) return 'weg';
        $beantwortet = $s['marke'] === ($l['marke'] ?? null) || $s['marke'] === ($f['marke'] ?? null);
        if ($s['lesen'] > 0 && !$beantwortet) return Quartal::jetzt() - $s['lesen'] < self::WARTEN || is_array($x = Einst::lesen('sicherung.lauf')) && $x['marke'] === $s['marke'] && Quartal::jetzt() - $x['zeit'] < self::LESEN ? 'wartet' : 'stumm';
        if ($f !== null) return 'fehler';
        return $l === null ? 'leer' : self::pruefung();
    }
    private static function pruefung(): string { return ['gleich' => 'gut'][$x = Abgleich::zusammenStand(Abgleich::bereiche())] ?? $x; }
    /** Ändert sich mit allem, was die Seite zeigt (für die Abfrage der offenen Seite) */
    public static function kennung(array $s): string { return substr(hash('sha256', self::lage($s) . '|' . json_encode([Sicherung::letzte(), Einst::lesen('sicherung.fehler'), $s['an'], $s['online'], $s['alt']])), 0, 16); }

    public static function seite(\PraxisherzModul $k, array $in): string {
        $s = Empfang::basis($_SERVER); $lage = self::lage($s); $basisAdmin = ($k->menue()['admin'] ?? false) === true;
        $o = self::kopfzeile('/sicherung') . self::wege('/sicherung') . '<div class="aw-zwei aw-ein"><div>' . self::zustand($s, $lage, $basisAdmin) . self::vergleich() . '</div><div>';
        return $o . self::anleitung($s, $lage, $basisAdmin) . self::quartale() . '</div></div>';
    }

    // ---- Zustand
    /** Kasten „Lesen“ der Basis (T2medLesen) mit Knopf und Stand je Bereich: core.js holt ihn und hält ihn aktuell. $bis = was dort steht, bis er da ist */
    public static function kasten(string $seite, string $bis, bool $haupt): string { return '<div data-t2-holen="/arbeitsplatz/auswertung-stand?seite=' . $seite . '&amp;html=1' . ($haupt ? '&amp;haupt=1' : '') . '">' . $bis . '</div>'; }
    private static function knopf(string $ziel, string $text, bool $extern = false): string { return '<a class="button primary" href="' . ($extern ? self::h($ziel) : self::a($ziel)) . '">' . $text . '</a>'; }

    private static function zustand(array $s, string $lage, bool $admin): string {
        $l = Sicherung::letzte(); $stand = $l === null ? '' : Quartal::tag(Sicherung::tag($l['stand'])); $q = Quartal::abgeschlossen(); $ein = self::$r['einlesen'];
        $schalter = $admin ? self::knopf(self::VERWALTUNG, 'Einschalten', true) : ''; $nurAdmin = $admin ? '' : ' Einschalten kann es nur der Admin von Praxisherz.';
        $wer = $s['pc'] !== '' ? '„' . $s['pc'] . '“' : 'dem T2med-Server';
        [$titel, $text, $knopf, $klasse, $marke] = match ($lage) {
            'aus' => ['Noch nicht eingeschaltet', 'Die Auswertung kann sich aus der nächtlichen Datensicherung von T2med selbst füllen. Dann brauchen Sie keine Statistik-Dateien mehr.' . $nurAdmin, $schalter, 'opt', 'aus'],
            'weg' => ['Der T2med-Server fehlt', 'Der gewählte Rechner ist in Praxisherz nicht mehr eingerichtet.' . ($admin ? '' : ' Bitte den Admin fragen.'), $admin ? self::knopf(self::VERWALTUNG, 'Rechner neu wählen', true) : '', 'err', 'Rechner fehlt'],
            'wartet' => ['Wird gelesen', 'Das dauert meist ein bis drei Minuten, die Seite erneuert sich von selbst. Sie können die Seite verlassen.', '', 'opt', 'läuft'],
            'stumm' => ['Keine Antwort vom T2med-Server', $s['online'] ? 'Der Agent ist verbunden, hat aber noch nicht gelesen. Rund um die Sicherungszeit wartet er. Sonst bitte den Agent dort aktualisieren.' : 'Der Rechner ' . $wer . ' ist nicht verbunden. Bitte prüfen, ob er läuft und der Praxisherz-Agent dort installiert ist.', '', 'warn', 'keine Antwort'],
            'fehler' => [...self::GRUND[Einst::lesen('sicherung.fehler')['grund'] ?? 'format'] ?? self::GRUND['format'], '', 'err', 'bitte ansehen'],
            'leer' => ['Eingeschaltet, noch nichts gelesen', 'Ist der T2med-Server eingerichtet (Schritte rechts), lesen Sie jetzt zum ersten Mal.', '', 'opt', 'bereit'],
            'anders' => ['Die Zahlen weichen von der Datei ab', 'Unten steht jede abweichende Ziffer mit beiden Zahlen. Wurde nach dem Export noch etwas nachgetragen? Dann die Statistik heute neu ausgeben und einlesen.', $ein ? self::knopf('/einlesen?q=' . self::vergleichsquartal(), 'Datei neu einlesen') : '', 'err', 'weicht ab'],
            'offen' => ['Zahlen sind da, noch nicht geprüft', 'Lesen Sie einmal die Statistik-Dateien für das ' . Quartal::name($q) . ' ein. Praxisherz vergleicht dann jede Ziffer.' . (($x = self::ungeprueft()) !== '' ? ' Es fehlt noch: ' . $x . '.' : ''), $ein ? self::knopf('/einlesen?q=' . $q, 'Datei zum Vergleich einlesen') : '', 'warn', 'noch nicht geprüft'],
            default => ['Alles in Ordnung', 'Die Zahlen stimmen mit der Datei für das neueste Quartal überein.' . ($s['an'] ? ' Neue holt der Agent nachts von selbst.' : '') . (array_filter(Abgleich::alle(), static fn(array $v): bool => $v['anders'] !== []) ? ' Ältere Quartale weichen noch ab, siehe unten. Oft fehlen in der alten Datei Nachträge.' : ''), self::$r['ansehen'] ? self::knopf('/', 'Zahlen ansehen') : '', 'ok', 'geprüft'],
        };
        $o = '<section class="card aw-lage"' . (in_array($lage, ['wartet', 'leer', 'stumm', 'fehler'], true) ? ' data-aw-wartet="' . self::kennung($s) . '" data-basis="' . self::h(aw_basis()) . '"' : '') . '><div class="kartenkopf"><h2>' . $titel . '</h2><span class="tag ' . $klasse . '">' . $marke . '</span></div>' . \PraxisherzModul::quellen('sicherung');
        // Was gerade geschieht oder woran es liegt, sagt der Kasten der Basis genauer; der eigene Satz steht dort nur, bis er geladen ist
        $satz = '<p>' . self::h($text) . '</p>'; $kasten = in_array($lage, ['wartet', 'stumm', 'fehler'], true); $o .= $kasten ? self::kasten('sicherung', $satz, true) : $satz;
        if ($l !== null) $o .= '<p class="muted">Stand der Zahlen: Sicherung vom <strong>' . $stand . '</strong>, übernommen am ' . Quartal::tag(Quartal::tagVon($l['zeit'])) . '.' . ($s['an'] ? '' : ' Das Lesen ist ausgeschaltet.') . '</p>';
        if ($s['an'] && $lage !== 'wartet' && $lage !== 'fehler' && self::zuAlt()) $o .= '<p class="error">Seit dem ' . $stand . ' kam nichts Neues. Bitte prüfen, ob T2med nachts sichert und der T2med-Server läuft.</p>';
        if ($s['alt']) $o .= '<p class="error"><strong>Agent auf dem T2med-Server ist älter</strong> (Version ' . self::h($s['version']) . ', neu: ' . self::h($s['neu']) . '). ' . ($admin ? '<a href="' . self::VERWALTUNG . '#agent-neu">So aktualisieren Sie ihn</a>' : 'Bitte den Admin fragen.') . '</p>';
        if (!Einst::gefragt() && $lage !== 'aus') $o .= '<p class="error">Bitte noch die Fachrichtung wählen, sonst fehlen Vertragsnamen und Altersstufen.' . (self::$r['admin'] ? ' <a href="' . self::a('/einstellungen#paket') . '">Jetzt wählen</a>' : '') . '</p>';
        return $o . ($knopf !== '' ? '<div class="row-buttons">' . $knopf . '</div>' : '') . (!$kasten && $s['an'] && $s['da'] ? self::kasten('sicherung', '', $lage === 'leer') : '') . '</section>';
    }
    public static function zuAlt(): bool { $l = Sicherung::letzte(); return $l !== null && Quartal::jetzt() - Sicherung::zeitpunkt($l['stand']) > self::ALT_TAGE * 86400; }
    private static function ungeprueft(): string { return implode(', ', array_map(static fn(string $b): string => Statistik::BEREICHE[$b], array_filter(Abgleich::bereiche(), static fn(string $b): bool => Abgleich::stand($b) === 'offen'))); }
    private static function vergleichsquartal(): string { foreach (Abgleich::alle() as $v) if ($v['anders']) return $v['q']; return Quartal::abgeschlossen(); }

    // ---- Vergleich Datei gegen Sicherung
    private static function vergleich(): string {
        if (Sicherung::letzte() === null) return '';
        $alle = Abgleich::alle();
        $o = '<section class="card" id="vergleich"><div class="kartenkopf"><h2>Vergleich mit den Dateien</h2>' . \PraxisherzModul::hilfe('Verglichen werden ganze Quartale, für die es beides gibt: Anzahl je Ziffer genau, Summe auf den Cent. Freie Kürzel der Praxis stehen dabei zusammen in einer Zeile. Es zählt das neueste Quartal; in älteren Dateien fehlen oft Nachträge. Fälle, Patienten und HZV-Zahlen stehen in keiner Datei und lassen sich so nicht prüfen.') . '</div>';
        if (!$alle) return $o . '<p class="muted">Noch nichts zu vergleichen. Es braucht eine Statistik-Datei für ein ganzes Quartal.</p></section>';
        foreach ($alle as $v) {
            $n = count($v['anders']); $name = Statistik::BEREICHE[$v['b']] . ', ' . Quartal::name($v['q']);
            $kopf = '<strong>' . $name . '</strong> <span class="tag ' . ($n ? 'err">' . ($n === 1 ? '1 Ziffer weicht ab' : $n . ' Ziffern weichen ab') : 'ok">stimmt, ' . $v['zeilen'] . ' Ziffern') . '</span>';
            $dazu = '<p class="muted">Datei vom ' . Quartal::tag($v['datei']['stand']) . ', Sicherung vom ' . Quartal::tag($v['sicherung']['stand']) . '.' . ($v['offen'] > 0 ? ' Bei ' . Zahl::tausend($v['offen']) . ' Leistungen fehlt in der Sicherung der Betrag; dort ist nur die Anzahl verglichen.' : '') . '</p>';
            if (!$n) { $o .= '<div class="aw-abgleich">' . $kopf . $dazu . '</div>'; continue; }
            $g = new Gruppen(); $o .= '<details class="aw-abgleich"' . ($v === $alle[0] || $n < 6 ? ' open' : '') . '><summary>' . $kopf . '</summary>' . $dazu . '<div class="aw-rolle"><table class="aw-aerzte aw-gegen"><thead><tr><th>Ziffer</th><th class="z">Datei</th><th class="z">Sicherung</th></tr></thead><tbody>';
            $zahl = static fn(?array $x, int $offen): string => $x === null ? '<span class="muted">nicht dabei</span>' : '<strong>' . Zahl::tausend($x[0]) . '</strong><small>' . Zahl::euro($x[1]) . ($offen > 0 ? ' (unvollständig)' : '') . '</small>';
            foreach ($v['anders'] as $x) $o .= '<tr><td><strong>' . self::h($x['z']) . '</strong> ' . self::h($g->name($x['b'], $x['v'], $x['z'], $x['text'], 48)) . ($x['b'] === 'ebm' ? '' : '<small class="muted">' . self::h($x['b'] === 'hzv' ? $g->vertrag($x['v']) : $x['a']) . '</small>') . '</td><td class="z">' . $zahl($x['datei'], 0) . '</td><td class="z">' . $zahl($x['sicherung'], $x['offen']) . '</td></tr>';
            $o .= '</tbody></table></div></details>';
        }
        return $o . '</section>';
    }

    // ---- Was da ist
    private static function quartale(): string {
        $alle = Sicherung::quartale();
        if (!$alle) return '';
        $je = [];
        foreach (Speicher::zeilen("SELECT * FROM einlesungen WHERE quelle = 'sicherung'") as $z) $je[$z['quartal']][$z['bereich']] = $z;
        $o = '<section class="card" id="quartale"><h2>Aus der Sicherung</h2><ul class="aw-bestand">';
        foreach ($alle as $q => $d) {
            if (!isset($je[$q]) && ($d['bg']['n'] ?? 0) === 0 && ($d['offen'] ?? 0) === 0) continue;      // Quartale vor dem ersten Eintrag
            $o .= '<li><h3><a href="' . self::a('/?q=' . $q) . '">' . Quartal::name((string)$q) . '</a></h3>';
            foreach (array_intersect_key(Statistik::BEREICHE, $je[$q] ?? []) as $b => $name) {
                $z = $je[$q][$b]; $n = array_sum(array_column(array_filter($d['faelle'] ?? [], static fn(array $f): bool => $f['b'] === $b), 'faelle'));
                $o .= '<div><span><strong>' . $name . '</strong> ' . Zahl::euro((int)$z['summe']) . ((int)$z['voll'] === 1 ? '' : ' <span class="tag warn">läuft noch</span>') . ((int)$z['offen'] > 0 && Preisliste::einlesung($z)['offen'] > 0 ? ' <span class="tag warn">Beträge unvollständig</span>' : '')
                    . '<small>' . implode(' · ', array_filter([$n > 0 ? Zahl::tausend($n) . ' Fälle' : '', (int)$z['aktiv'] === 1 ? '' : 'es gilt die Datei'])) . '</small></span></div>';
            }
            if (($d['bg']['n'] ?? 0) > 0) $o .= '<div><span><strong>BG</strong> ' . Zahl::euro((int)$d['bg']['s']) . ($d['bg']['o'] > 0 ? ' <span class="tag warn">Beträge unvollständig</span>' : '') . '<small>' . Zahl::tausend((int)$d['bg']['n']) . ' Leistungen, nur hier gezeigt</small></span></div>';
            if (($d['offen'] ?? 0) > 0) $o .= '<div><span><small>' . Zahl::tausend((int)$d['offen']) . ' Leistungen ließen sich nicht zuordnen und fehlen hier.</small></span></div>';
            $o .= '</li>';
        }
        $o .= '</ul>';
        if (self::$r['einlesen']) $o .= self::form('sicherung-weg', [], '<button class="danger" data-loeschen="Zahlen löschen?" title="Löscht alles aus der Sicherung. Statistik-Dateien bleiben. Solange das Lesen eingeschaltet ist, kommen die Zahlen beim nächsten Mal wieder.">Zahlen aus der Sicherung löschen</button>');
        return $o . '</section>';
    }

    // ---- Anleitung
    private static function anleitung(array $s, string $lage, bool $admin): string {
        $grund = Einst::lesen('sicherung.fehler')['grund'] ?? ''; $auf = in_array($lage, ['aus', 'leer', 'stumm'], true) || ($lage === 'fehler' && in_array($grund, ['werkzeug', 'aufbau', 'werte'], true));
        $ein = '<li><b>Einschalten:</b> ' . ($admin ? '<a href="' . self::VERWALTUNG . '">Einrichtung → T2med → Zahlen aus T2med</a>' : 'Einrichtung → T2med → Zahlen aus T2med (Admin)') . '. Dort den T2med-Server wählen.</li>';
        return '<details class="card aw-weg" id="einrichten"' . ($auf ? ' open' : '') . '><summary><h2>Einmal am T2med-Server einrichten</h2></summary><ol class="steps">' . ($s['an'] ? '' : $ein)
            . '<li><b>Zuordnung laden:</b> ' . ($admin ? '<a href="' . self::VERWALTUNG . '#zuordnung">Einrichtung → T2med → Zahlen aus T2med</a>' : 'Einrichtung → T2med → Zahlen aus T2med (Admin)') . ', dort „Zuordnung laden“. Sie sagt dem Agent, wo in der Sicherung was steht. Darunter Ordner und Uhrzeiten der Datensicherung prüfen und speichern.</li>'
            . '<li><b>Am T2med-Server zustimmen:</b> als Administrator anmelden.<br><b>Windows:</b> auf das Symbol von Praxisherz neben der Uhr klicken, dann auf „Zuordnung bereit – hier klicken“ und zustimmen.<br><b>Linux:</b> <code>sudo /opt/praxisherz-agent/praxisherz-starter --sicherung-einrichten</code></li>'
            . '<li>Hier „Alles jetzt lesen“ wählen.</li></ol><p class="muted">Danach liest der Agent nachts von selbst. Zum T2med-Server geht nie etwas zurück.</p><p><a href="/hilfe/auswertung#sicherung">Ausführliche Anleitung</a></p></details>';
    }
}
