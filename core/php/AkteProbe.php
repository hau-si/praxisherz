<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * „Akte probelesen“ (Einrichtung → T2med, nur Admin): die Akte eines Testpatienten einmal lesen und ihren Aufbau ansehen. Gelesen wird im
 * root-Dienst (core/lib/praxisherz/akte_probe.py); das Webinterface hat kein Netz und sieht weder Zugangstoken noch Schlüssel.
 *
 * Auftrag und Ergebnis liegen nur im Arbeitsspeicher (/run/praxisherz/probelesen, nur für ph-core): nie in Datenbank, Sicherung oder
 * Protokoll. Das Ergebnis wird beim ersten Anzeigen gelöscht, sonst spätestens nach 10 Minuten. Die Kennung im Dateinamen kommt aus der
 * Sitzung; so sieht nur der Admin, der gelesen hat, das Ergebnis, und in keiner Adresse steht etwas.
 */
final class AkteProbe {
    public static string $ordner = '/run/praxisherz/probelesen';
    /** Sekunden, bis die Seite nicht mehr auf den Dienst wartet (außer er liest gerade etwas anderes), auf ein laufendes Lesen wartet und ein Ergebnis noch zeigt. */
    public const WARTEN = 60;
    public const LAEUFT = 240;
    public const LEBEN = 600;
    private const INSTALLER = 'Der Dienst zum Probelesen ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).';

    private string $kennung;

    public function __construct(string $sitzung) { $this->kennung = substr(hash('sha256', 'akte-probelesen|' . $sitzung), 0, 32); }

    private function datei(string $art): string { return self::$ordner . '/' . $art . '-' . $this->kennung . '.json'; }

    /** Marke „läuft“ des Dienstes, solange sie gilt. Ihre Datei ist winzig; Ergebnisse anderer werden deshalb nie gelesen. */
    private static function laeuft(string $datei): bool {
        if ((int)@filemtime($datei) < time() - self::LAEUFT || (int)@filesize($datei) > 200) return false;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['stand'] ?? '') === 'laeuft';
    }

    /** Liest der Dienst gerade etwas anderes? Er arbeitet Aufträge nacheinander ab. */
    public static function beschaeftigt(): bool {
        foreach (glob(self::$ordner . '/ergebnis-*.json') ?: [] as $f) if (self::laeuft($f)) return true;
        return false;
    }

    /** Auftrag prüfen und ablegen; ein früheres Ergebnis dieser Sitzung verschwindet. */
    public function starten(array $in): void {
        if (($in['testpatient'] ?? '') !== '1') throw new Problem('Bitte bestätigen, dass es ein Testpatient ist.', 422);
        $d = [];
        foreach (['nachname' => 'Nachname', 'vorname' => 'Vorname'] as $k => $name) {
            $d[$k] = trim((string)($in[$k] ?? ''));
            if ($d[$k] === '' || mb_strlen($d[$k]) > 100 || preg_match('/[\x00-\x1f\x7f]/', $d[$k])) throw new Problem($name . ' fehlt.', 422);
        }
        foreach (['geburtsdatum' => 'Geburtsdatum', 'von' => 'Zeitraum von', 'bis' => 'Zeitraum bis'] as $k => $name) {
            $d[$k] = trim((string)($in[$k] ?? ''));
            $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $d[$k]);
            if (!$t || $t->format('Y-m-d') !== $d[$k] || $d[$k] < '1880-01-01') throw new Problem($name . ': bitte ein Datum angeben.', 422);
        }
        if ($d['von'] > $d['bis']) throw new Problem('Der Zeitraum endet vor seinem Beginn.', 422);
        if (!is_dir(self::$ordner)) throw new Problem(self::INSTALLER, 503);
        clearstatcache();
        if (!self::laeuft($this->datei('ergebnis'))) @unlink($this->datei('ergebnis'));     // läuft noch eins, bleibt seine Marke; der Dienst überschreibt sie
        $tmp = self::$ordner . '/.neu-' . bin2hex(random_bytes(8));
        $fh = @fopen($tmp, 'x');
        if (!$fh) throw new Problem(self::INSTALLER, 503);
        chmod($tmp, 0600);
        $ok = fwrite($fh, json_encode($d + ['testpatient' => true], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) !== false;
        if (!(fclose($fh) && $ok && rename($tmp, $this->datei('auftrag')))) { @unlink($tmp); throw new Problem('Der Auftrag konnte nicht gespeichert werden.', 500); }
    }

    /**
     * Stand abholen: leer | wartet (andere = der Dienst liest noch etwas anderes) | laeuft | fehler (meldung) | fertig (Ergebnis des Dienstes). Fertiges und Fehler werden dabei gelöscht,
     * bevor die Seite sie zeigt.
     */
    public function abholen(): array {
        $auftrag = $this->datei('auftrag');
        $ergebnis = $this->datei('ergebnis');
        clearstatcache();
        if (is_file($auftrag)) {
            $frisch = (int)@filemtime($auftrag) >= time() - self::WARTEN;
            $andere = self::beschaeftigt();
            if ($frisch || $andere) return ['stand' => 'wartet', 'andere' => $andere];
            @unlink($auftrag);
            @unlink($ergebnis);
            return ['stand' => 'fehler', 'meldung' => self::INSTALLER];
        }
        if (!is_file($ergebnis)) return ['stand' => 'leer'];
        $alter = time() - (int)@filemtime($ergebnis);
        $d = json_decode((string)@file_get_contents($ergebnis), true);
        if (is_array($d) && ($d['stand'] ?? '') === 'laeuft') {
            if ($alter < self::LAEUFT) return ['stand' => 'laeuft'];
            $d = ['stand' => 'fehler', 'meldung' => 'Das Lesen wurde unterbrochen. Bitte erneut versuchen.'];
        }
        if (!@unlink($ergebnis)) return ['stand' => 'fehler', 'meldung' => 'Das Ergebnis lässt sich nicht löschen und wird deshalb nicht gezeigt. ' . self::INSTALLER];
        if ($alter >= self::LEBEN) return ['stand' => 'leer'];
        return is_array($d) && in_array($d['stand'] ?? '', ['fertig', 'fehler'], true) ? $d : ['stand' => 'fehler', 'meldung' => 'Das Ergebnis ist nicht lesbar. Bitte erneut versuchen.'];
    }

    /** Eingabe (Karte unter Einrichtung → T2med und unter dem Ergebnis). $bereit = bei T2med angemeldet, $e = letzte Eingabe. */
    public static function formular(string $versteckt, bool $bereit, array $e = []): string {
        $w = static fn(string $k, string $vorgabe = ''): string => is_string($e[$k] ?? null) ? $e[$k] : $vorgabe;
        return '<p class="ap-nur">Nur mit einem Testpatienten. Für echte Patienten erst, wenn T2med das Lesen der Akte für Praxisherz freigegeben hat (Anlage 2).</p>'
            . ($bereit ? '' : '<p class="error">Zuerst fehlt die Anmeldung bei T2med. ' . V::ziel('t2med-geraet') . '</p>')
            . '<form method="post" action="/verwaltung/t2med/probelesen" class="box wide ap-form">' . $versteckt
            . '<div class="form-zwei drei">'
            . V::input('nachname', 'Nachname', 'text', $w('nachname'), 'maxlength="100" autocomplete="off" required')
            . V::input('vorname', 'Vorname', 'text', $w('vorname'), 'maxlength="100" autocomplete="off" required')
            . V::input('geburtsdatum', 'Geburtsdatum', 'date', $w('geburtsdatum'), 'required')
            . V::input('von', 'Zeitraum von', 'date', $w('von', date('Y-m-d', (int)strtotime('-12 months'))), 'required')
            . V::input('bis', 'Zeitraum bis', 'date', $w('bis', date('Y-m-d')), 'required') . '</div>'
            . '<label class="check"><input type="checkbox" name="testpatient" value="1" required> Das ist ein Testpatient</label>'
            . '<button class="mit-icon"' . ($bereit ? '' : ' disabled title="Erst bei T2med anmelden"') . '>' . V::icon('ansehen') . 'Akte lesen</button></form>';
    }

    /** Karte auf der Seite Einrichtung → T2med. */
    public static function karte(string $versteckt, bool $bereit): string {
        return '<h2>Akte probelesen</h2>' . V::quellen('fhir') . '<div id="probelesen"><p class="muted hilfe-zeile">Zeigt, ob Medikationsplan und Impfungen in der Akte stehen, die T2med liefert.'
            . V::hilfe('Praxisherz liest die Akte eines Testpatienten einmal (ab T2med 26.11). Das Ergebnis wird nur einmal gezeigt, danach gelöscht und nirgends gespeichert. In T2med wird nichts geändert.')
            . '</p>' . self::formular($versteckt, $bereit) . '</div>';
    }

    private static function tag(mixed $zeit): string {
        $t = is_string($zeit) && $zeit !== '' ? strtotime(strlen($zeit) === 4 ? $zeit . '-01-01' : $zeit) : false;
        return $t === false ? 'ohne Datum' : date('d.m.Y', $t);
    }

    private static function eintraege(int $n): string { return number_format($n, 0, ',', '.') . ($n === 1 ? ' Eintrag' : ' Einträge'); }

    private static function dokumente(int $n): string { return number_format($n, 0, ',', '.') . ($n === 1 ? ' Dokument' : ' Dokumente'); }

    /** Ergebnis als HTML. Alles aus der Antwort von T2med geht nur als reiner Text hinaus. */
    public static function ergebnis(array $d): string {
        $z = static fn(array $a, string $k): int => is_int($a[$k] ?? null) ? $a[$k] : 0;
        $s = static fn(array $a, string $k): string => is_string($a[$k] ?? null) ? $a[$k] : '';
        $listen = static fn(mixed $l): array => array_values(array_filter(is_array($l) ? $l : [], 'is_array'));
        $paare = static fn(mixed $l, string $vor = '„', string $nach = '“'): string => implode(', ', array_map(
            static fn(array $p) => $vor . V::h((string)($p[0] ?? '')) . $nach . ' ' . (int)($p[1] ?? 0) . '×', $listen($l)));
        $alle = $z($d, 'eintraege');
        $o = '<h2>Kommt es vor?</h2><div class="ap-fragen">';
        foreach ($listen($d['fragen'] ?? null) as $f) {
            $n = $z($f, 'zahl');
            $dok = $z($f, 'dokumente');
            $neben = is_array($f['neben'] ?? null) ? $f['neben'] : [];
            [$art, $marke] = $n ? ['ok', 'gefunden'] : ($dok ? ['warn', 'nur als Dokument'] : ['opt', 'nicht gefunden']);
            $o .= '<div class="ap-frage"><p><strong>' . V::h($s($f, 'frage')) . ':</strong> <span class="tag ' . $art . '">' . $marke . '</span></p>'
                . ($n ? '<p>' . self::eintraege($n) . ', zuletzt ' . self::tag($f['zeit'] ?? '') . '</p><p class="muted small">Wörter: ' . $paare($f['woerter'] ?? null) . '<br>Titel: ' . $paare($f['titel'] ?? null) . '</p>' : '')
                . ($dok ? '<p>' . self::dokumente($dok) . '</p><p class="muted small">Name: ' . $paare($f['dokumentnamen'] ?? null) . '</p>' : '');
            if (!$n && !$dok) {
                $teile = array_filter([$z($neben, 'zahl') ? self::eintraege($z($neben, 'zahl')) : '', $z($neben, 'dokumente') ? self::dokumente($z($neben, 'dokumente')) : '']);
                $o .= $teile ? '<p>Nur das Wort „' . V::h($s($neben, 'wort')) . '“ kommt vor: ' . implode(', ', $teile) . '</p><p class="muted small">Titel: ' . $paare($neben['titel'] ?? null) . '</p>'
                    : '<p class="muted small">Das Wort kommt in diesem Zeitraum in Titel, Text und Dokumentnamen nicht vor.</p>';
            }
            $o .= '</div>';
        }
        $o .= '</div><p class="muted small">„Gefunden“ heißt nur: Das Wort kommt in Titel oder Text vor. Ob der aktuelle Plan oder alle Impfungen dabei sind, bitte mit T2med vergleichen.'
            . ($z($d, 'dokumente') ? ' Dokumente sind nur nach ihrem Namen durchsucht, nicht nach dem Inhalt' . ($z($d, 'ohne_namen') ? ' (' . $z($d, 'ohne_namen') . ' ohne Namen)' : '') . '.' : '') . '</p>'
            . '<h2>Einträge</h2><p>' . self::tag($d['von'] ?? '') . ' bis ' . self::tag($d['bis'] ?? '') . ': <strong>' . self::eintraege($alle) . '</strong>, '
            . number_format($z($d, 'dokumente'), 0, ',', '.') . ($z($d, 'dokumente') === 1 ? ' Verweis auf ein Dokument' : ' Verweise auf Dokumente') . '</p>'
            . (($d['weitere_seiten'] ?? false) === true ? '<p class="error">T2med hat nicht alles auf einmal geliefert. Die weiteren Seiten sind nicht gelesen; bitte einen kürzeren Zeitraum wählen.</p>' : '')
            . ($alle > $z($d, 'gezeigt') ? '<p class="muted">Texte stehen nur bei ' . $z($d, 'gezeigt') . ' von ' . number_format($alle, 0, ',', '.') . ' Einträgen. Gezählt und durchsucht sind alle.</p>' : '');
        $gruppen = $listen($d['gruppen'] ?? null);
        if (!$gruppen) $o .= '<p class="muted leerstand">Keine Einträge in diesem Zeitraum</p>';
        foreach ($gruppen as $g) {
            $o .= '<details class="how ap-gruppe"><summary><span class="ap-titel">' . V::h($s($g, 'titel')) . '</span> <span class="muted">' . $z($g, 'zahl') . ' · ' . self::tag($g['zeit'] ?? '') . '</span></summary>';
            $texte = $listen($g['texte'] ?? null);
            foreach ($texte as $t) {
                $lang = $z($t, 'laenge');
                $da = mb_strlen($s($t, 'text'));
                $o .= '<p class="ap-zeit">' . self::tag($t['zeit'] ?? '') . '</p>' . ($s($t, 'text') !== '' ? '<pre>' . V::h($s($t, 'text')) . '</pre>' : '<p class="muted">(ohne Text)</p>')
                    . ($lang > $da ? '<p class="muted small">Gekürzt: ' . number_format($da, 0, ',', '.') . ' von ' . number_format($lang, 0, ',', '.') . ' Zeichen.</p>' : '');
            }
            if (($rest = $z($g, 'zahl') - count($texte)) > 0) $o .= '<p class="muted small">' . self::eintraege($rest) . ' ohne Text gezeigt.</p>';
            $o .= '</details>';
        }
        if (($n = $z($d, 'weitere_titel')) > 0) $o .= '<p class="muted">… und ' . number_format($n, 0, ',', '.') . ' weitere Titel.</p>';
        $aufbau = $s($d, 'aufbau');
        return $o . '<h2>Aufbau</h2><p>Nur Titel, Zahl und Aufbau, keine Texte der Einträge.</p>'
            . '<p><button type="button" data-copy="' . V::h($aufbau) . '">Aufbau kopieren</button></p><details class="how"><summary>Aufbau ansehen</summary><pre>' . V::h($aufbau) . '</pre></details>';
    }
}
