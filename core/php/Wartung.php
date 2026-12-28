<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Speicherplatz aufräumen (Einrichtung → Server → Zustand) und ausführliches Protokoll (Einrichtung → Sicherheit → Diagnose), nur für Admins.
 * Die Seite liest den Stand des root-Dienstes und schreibt höchstens eine Anfragedatei; ausgeführt wird sie von core/bin/praxisherz-wartung.
 */
final class Wartung {
    public static string $stand = '/var/lib/praxisherz/wartung/stand.json';
    public static string $protokoll = '/run/praxisherz/protokoll/stand.json';
    public static string $unit = '/etc/systemd/system/praxisherz-wartung.path';

    /** Kennung (wie PUNKTE in aufraeumen.py) → [Titel, Erklärung] */
    public const PUNKTE = [
        'versionen' => ['Alte Programmversionen', 'Die laufende und die vorige Version bleiben, damit der Weg zurück offen ist.'],
        'geladen' => ['Geladene Update-Dateien', 'Ausgepackte Dateien früherer Updates.'],
        'pakete' => ['Paketdateien von Ubuntu', 'Schon installiert; Ubuntu lädt sie bei Bedarf neu.'],
        'protokolle' => ['Alte Systemprotokolle', 'Älter als 7 Tage oder über 50 MB. Das Protokoll unter Einrichtung → Sicherheit bleibt.'],
        'schnappschuesse' => ['Alte Kopien vor Updates', 'Von jedem Modul bleibt die jüngste, bis das Update 3 Tage her und seitdem eine Sicherung gelungen ist. Bei der Basis bleibt, was für den Weg zurück nötig ist. Die eigentliche Sicherung bleibt unberührt.'],
        'zwischenspeicher' => ['Zwischenspeicher und Vorschaubilder', 'Entstehen von selbst neu.'],
        'reste' => ['Programme entfernter Module', 'Nur die Programme; gespeicherte Daten bleiben.'],
        'zwischendateien' => ['Liegengebliebene Zwischendateien', 'Älter als ein Tag.'],
        'datenbanken' => ['Leerer Platz in Datenbanken', 'Die Datenbanken werden nur verkleinert, kein Eintrag geht verloren.'],
    ];
    private const TEILE = ['programme' => 'Programme', 'protokolle' => 'Protokolle', 'pakete' => 'Paketdateien von Ubuntu', 'schnappschuesse' => 'Kopien vor Updates', 'sicherungscache' => 'Zwischenspeicher der Sicherung',
        'home' => 'Ordner in /home', 'core' => 'Basis', 'libretranslate' => 'Übersetzung', 'patienten' => 'Patientenverzeichnis', 'ki' => 'KI-Dienst', 'verbindungen' => 'Verbindungen', 'tasks' => 'Aufgaben', 'qm' => 'QM'];
    public const DAUER = ['1h' => 'Für 1 Stunde einschalten', '1d' => 'Für 1 Tag einschalten'];

    public function __construct(private readonly Database $db) {}

    private static function lesen(string $f): array {
        $d = @is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        return is_array($d) ? $d : [];
    }

    public static function stand(): array { return self::lesen(self::$stand); }

    /** Bis wann ausführlich geschrieben wird (Unix-Zeit); 0 = aus. */
    public static function protokollBis(): int {
        $bis = (int)(self::lesen(self::$protokoll)['bis'] ?? 0);
        return $bis > time() ? $bis : 0;
    }

    private function datei(): string { return $this->db->directory . '/anfragen/wartung.json'; }

    public function wartet(): bool { return is_file($this->datei()) || time() - (int)(self::stand()['laeuft'] ?? 0) < 1800; }

    /** @param array<string,mixed> $auftrag */
    private function anfordern(array $auftrag): void {
        if (!is_file(self::$unit)) throw new Problem('Der Dienst zum Aufräumen ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        if (is_file($this->datei())) throw new Problem('Es läuft schon ein Auftrag. Bitte kurz warten.', 409);
        $dir = dirname($this->datei());
        if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        $tmp = $dir . '/.wartung.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, json_encode($auftrag, JSON_THROW_ON_ERROR)) === false || !rename($tmp, $this->datei())) { @unlink($tmp); throw new Problem('Anfrage konnte nicht gespeichert werden.', 500); }
    }

    /** @return array{string, string, string} Rückweg, Meldung, Eintrag im Protokoll ('' = keiner) */
    public function aktion(Request $r): array {
        $zustand = '/verwaltung/server?bereich=zustand#platz';
        switch ($r->field('aktion', 20)) {
            case 'ansehen':
                $this->anfordern(['art' => 'ansehen']);
                return [$zustand, 'Der Speicherplatz wird neu gemessen.', ''];
            case 'aufraeumen':
                $punkte = array_values(array_intersect(array_keys(self::PUNKTE), array_filter((array)($r->post['punkte'] ?? []), 'is_string')));
                if (!$punkte) throw new Problem('Bitte mindestens einen Punkt ankreuzen.', 422);
                $this->anfordern(['art' => 'aufraeumen', 'punkte' => $punkte]);
                return [$zustand, 'Es wird aufgeräumt.', 'aufgeraeumt ' . implode(',', $punkte)];
            case 'protokoll':
                $dauer = $r->field('dauer', 5);
                if ($dauer !== 'aus' && !isset(self::DAUER[$dauer])) throw new Problem('Bitte eine Dauer wählen.', 422);
                $this->anfordern(['art' => 'protokoll', 'dauer' => $dauer]);
                return ['/verwaltung/sicherheit?bereich=diagnose#ausfuehrlich', $dauer === 'aus' ? 'Das ausführliche Protokoll wird ausgeschaltet.' : 'Das ausführliche Protokoll wird eingeschaltet.', 'protokoll-ausfuehrlich ' . $dauer];
        }
        throw new Problem('Unbekannte Aktion.', 422);
    }

    private static function wann(int $t): string { return date('d.m.Y') === date('d.m.Y', $t) ? 'heute ' . date('H:i', $t) : date('d.m.Y H:i', $t); }

    /** Zuwachs eines Teils im letzten Monat (Bytes, auf 30 Tage umgerechnet; aufraeumen.py zuwachs). */
    private static function zuwachs(mixed $b): string {
        if (!is_int($b)) return '–';
        return abs($b) < 1048576 ? 'gleich' : ($b > 0 ? '+' : '−') . SystemStatus::bytes((float)abs($b));
    }

    /** Karte „Speicherplatz“ der Seite Server → Zustand. */
    public function karte(string $csrf): string {
        $d = self::stand();
        $wartet = $this->wartet();
        $form = static fn(string $aktion, string $innen): string => '<form method="post" action="/verwaltung/wartung">' . $csrf . '<input type="hidden" name="aktion" value="' . $aktion . '">' . $innen . '</form>';
        $o = '<section class="card" id="platz"><div class="kartenkopf"><h2>Speicherplatz</h2>' . V::hilfe('Praxisherz räumt einmal in der Woche von selbst auf. Patientendaten, Dokumente, Aufnahmen, Rechnungen, Sicherungen, Papierkörbe und Einstellungen werden dabei nie gelöscht.') . '</div>';
        if (($d['fehler'] ?? '') !== '') $o .= '<p class="error">' . V::h((string)$d['fehler']) . '</p>';
        $l = is_array($d['letzte'] ?? null) ? $d['letzte'] : null;
        if ($l) {
            $o .= '<p class="platz-letzte">' . (($l['bytes'] ?? 0) >= 1048576 ? '<strong>' . SystemStatus::bytes((float)$l['bytes']) . ' frei gemacht</strong>' : 'Es gab nichts zu holen') . ' <small class="muted">' . V::h(self::wann((int)$l['zeit']) . (empty($l['von_selbst']) ? '' : ', von selbst')) . '</small></p>';
            foreach ((array)($l['fehler'] ?? []) as $f) $o .= '<p class="error">' . V::h((self::PUNKTE[$f['id'] ?? ''][0] ?? 'Ein Punkt') . ': ' . (string)($f['meldung'] ?? '')) . '</p>';
        }
        if ($wartet) $o .= '<p class="notice">Wird ausgeführt …</p>';
        if (!isset($d['punkte'])) return $o . $form('ansehen', '<button class="secondary"' . ($wartet ? ' disabled' : '') . '>Speicherplatz messen</button>') . '</section>';
        $zeilen = ''; $summe = 0;
        foreach ((array)$d['punkte'] as $p) {
            $b = (int)($p['bytes'] ?? 0);
            if (!isset(self::PUNKTE[$p['id'] ?? '']) || $b < 1048576) continue;
            [$titel, $text] = self::PUNKTE[$p['id']];
            $summe += $b;
            $zeilen .= '<tr><td><label class="checkbox"><input type="checkbox" name="punkte[]" value="' . V::h($p['id']) . '" checked> <span>' . V::h($titel) . '<small class="muted platz-text">' . V::h($text) . '</small></span></label></td><td class="num">' . SystemStatus::bytes($b) . '</td></tr>';
        }
        $o .= $zeilen !== '' ? '<h3>Kann weg (' . SystemStatus::bytes($summe) . ')</h3>' . $form('aufraeumen', '<table class="platz-liste"><tbody>' . $zeilen . '</tbody></table><p class="actions"><button class="primary mit-icon" data-loeschen="Jetzt aufräumen?"' . ($wartet ? ' disabled' : '') . '>' . V::icon('loeschen') . 'Ausgewähltes aufräumen</button></p>')
            : '<p>Es gibt nichts aufzuräumen.</p>';
        $teile = '';
        $zeilen = (array)($d['belegung'] ?? []);
        $vergleich = array_filter($zeilen, static fn(mixed $t): bool => is_array($t) && isset($t['monat'])) !== [];
        foreach (array_slice($zeilen, 0, 25) as $t) {
            $id = (string)($t['teil'] ?? '');
            $daten = str_starts_with($id, 'daten:');
            $kurz = $daten ? substr($id, 6) : $id;
            $teile .= '<tr><td>' . V::h(($daten ? 'Daten: ' : '') . (self::TEILE[$kurz] ?? ucfirst($kurz))) . '</td><td class="num">' . SystemStatus::bytes((float)($t['bytes'] ?? 0)) . '</td>' . ($vergleich ? '<td class="num">' . self::zuwachs($t['monat'] ?? null) . '</td>' : '') . '</tr>';
        }
        $o .= '<details class="how"><summary>Was den Platz braucht</summary><table class="platz-liste"><thead><tr><th>Teil</th><th class="num">Belegt</th>' . ($vergleich ? '<th class="num">Letzter Monat</th>' : '') . '</tr></thead><tbody>' . $teile . '</tbody></table>'
            . ($vergleich ? '' : '<p class="muted">Wie viel im letzten Monat dazukam, steht hier etwa 30 Tage nach der ersten Messung.</p>');
        foreach ((array)($d['unbekannt'] ?? []) as $u) $o .= '<p class="muted">Gehört zu keinem installierten Teil und bleibt liegen: <code>' . V::h((string)($u['pfad'] ?? '')) . '</code> (' . SystemStatus::bytes((float)($u['bytes'] ?? 0)) . ')</p>';
        $o .= '</details>';
        if (($d['trim'] ?? null) === false) $o .= '<p class="muted hilfe-zeile">Gelöschtes verkleinert die Datei der virtuellen Maschine nicht.' . V::hilfe('Die Festplatte dieses Servers meldet freien Platz nicht zurück (kein TRIM). Praxisherz benutzt frei gewordenen Platz wieder, die Datei im VM-Programm bleibt aber so groß wie bisher. Abhilfe: Anleitung „Installation“, Abschnitt „Die VM wächst“.') . '</p>';
        return $o . $form('ansehen', '<p class="muted">Gemessen ' . V::h(self::wann((int)($d['zeit'] ?? 0))) . ' <button class="secondary small"' . ($wartet ? ' disabled' : '') . '>Neu messen</button></p>') . '</section>';
    }

    /** Abschnitt „Ausführliches Protokoll“ der Seite Diagnose. */
    public function protokollTeil(string $csrf): string {
        $bis = self::protokollBis();
        $wartet = is_file($this->datei());
        $knopf = static fn(string $dauer, string $text, string $art): string => '<form method="post" action="/verwaltung/wartung" class="inline">' . $csrf . '<input type="hidden" name="aktion" value="protokoll"><input type="hidden" name="dauer" value="' . $dauer . '"><button class="' . $art . '"' . ($wartet ? ' disabled' : '') . '>' . $text . '</button></form>';
        $o = '<h2 id="ausfuehrlich">Ausführliches Protokoll</h2>' . ($wartet ? '<p class="notice">Wird übernommen …</p>' : '');
        if ($bis) return $o . '<p><span class="tag warn">an bis ' . V::h(self::wann($bis)) . '</span> Danach schaltet es sich von selbst aus, ebenso bei einem Neustart des Servers.</p><p class="actions">' . $knopf('aus', 'Jetzt ausschalten', 'primary') . '</p>'
            . '<p class="muted">Ansehen am Server: <code class="secret">sudo journalctl -f -u "praxisherz-*"</code></p>';
        return $o . '<p><span class="tag opt">aus</span> Normalerweise schreiben die Dienste nur, was wichtig ist, vor allem Fehler. Zur Fehlersuche halten sie für kurze Zeit jeden Schritt fest. Patientendaten, Rufnummern und Zugangsdaten stehen auch dann nie darin.</p>'
            . '<p class="actions">' . implode(' ', array_map(static fn(string $d, string $t): string => $knopf($d, $t, 'secondary'), array_keys(self::DAUER), self::DAUER)) . '</p>';
    }

    /** Hinweis auf allen Seiten der Basis für Admins, solange ausführlich geschrieben wird. */
    public static function hinweis(): string {
        $bis = self::protokollBis();
        return $bis ? '<p class="notice warn" id="ausfuehrlich-an">Das ausführliche Protokoll ist an bis ' . V::h(self::wann($bis)) . '. <a href="/verwaltung/sicherheit?bereich=diagnose#ausfuehrlich">Ausschalten</a></p>' : '';
    }
}
