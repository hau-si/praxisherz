<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Einrichtung → Verbindungen → KI-Anbieter: mehrere Anbieter (eigener Server im Praxisnetz, IONOS, OpenAI), je mit Modell, Schlüssel,
 * Prüfung und Datenschutz-Bestätigung. Module mit der Verbindung „ki“ wählen je Aufgabe einen davon; gefragt wird nur vom Dienst
 * praxisherz-ki der Basis (core/lib/praxisherz/ki.py), Adresse und Schlüssel verlassen die Basis nie.
 */
final class KiSeite {
    /**
     * Vorgeschlagene Modelle des IONOS AI Model Hub (Auswahl, frei überschreibbar; Schreibweise wie in der Schnittstelle von IONOS, „Hersteller/Modell“).
     * Bewusst ohne Code-, Bild- und „Reasoning“-Modelle (zu langsam für das Telefon, für Zusammenfassungen nicht nötig). Erstes = Vorgabe.
     */
    public const IONOS_TEXT = [
        'mistralai/Mistral-Small-24B-Instruct' => 'Mistral Small 24B – schnell und günstig, gut für das Telefon (Vorgabe)',
        'meta-llama/Llama-3.3-70B-Instruct' => 'Llama 3.3 70B – genauer, gut für Dokumente',
        'Qwen/Qwen3.5-397B-A17B' => 'Qwen 3.5 397B – am gründlichsten, teurer',
        'Qwen/Qwen3.5-9B' => 'Qwen 3.5 9B – sehr günstig, für einfache Aufgaben',
    ];
    public const IONOS_TON = ['openai/whisper-large-v3' => 'Whisper large v3 – Sprache in Text (Vorgabe)'];

    public const ARTEN = ['lokal' => 'Eigener oder anderer Server (OpenAI-kompatibel)', 'ionos' => 'IONOS AI Model Hub (extern, Rechenzentrum in Deutschland)', 'openai' => 'OpenAI (extern, USA)'];
    public const WARNUNG = 'Bei einem externen Dienst (IONOS, OpenAI oder ein Server außerhalb des Praxisnetzes) verlassen Inhalte die Praxis und werden in einem Rechenzentrum '
        . 'außerhalb Ihrer Kontrolle verarbeitet (bei OpenAI möglicherweise außerhalb der EU). Das können Gesundheitsdaten sein, je nach Modul auch Namen (z. B. in eingegangenen Arztbriefen). '
        . 'Vor dem Einschalten brauchen Sie: einen Vertrag zur Auftragsverarbeitung (Art. 28 DSGVO) mit dem Anbieter samt geeigneter Garantien für Übermittlungen in Drittländer, '
        . 'eine Rechtsgrundlage für Gesundheitsdaten (Art. 9 DSGVO, ggf. Einwilligung) und die Wahrung der ärztlichen Schweigepflicht (§ 203 StGB), einen Eintrag im Verzeichnis der '
        . 'Verarbeitungstätigkeiten, die Information der Patientinnen und Patienten und eine Prüfung, ob eine Datenschutz-Folgenabschätzung nötig ist. '
        . 'Fragen Sie im Zweifel Ihre Datenschutzbeauftragte bzw. Ihren Datenschutzbeauftragten. Ein KI-Server im eigenen Praxisnetz vermeidet die Übermittlung. '
        . 'Welche Inhalte ein Modul schickt, schalten Sie zusätzlich in den Einstellungen des Moduls frei.';

    /**
     * @param array $ki         Ansicht aus dem Status (anbieter ohne Schlüssel, vorrang)
     * @param array $tests      Ergebnisse von „Verbindung prüfen“ (Schlüssel ki:<id>)
     * @param array $stand      Zustand je Anbieter aus dem Dienst (nur Fehlschläge)
     * @param array $module     [id => Name] der Module, die die Verbindung „ki“ anmelden
     * @param callable $hidden  fn(string $aktion, array $extra = []): string – CSRF und Aktion
     * @param callable $testLine fn(array $tests, string $key): string
     */
    public static function abschnitt(array $ki, array $tests, array $stand, array $module, callable $hidden, callable $testLine): string {
        $anbieter = array_values(array_filter((array)($ki['anbieter'] ?? []), 'is_array'));
        $o = '<section><h2>KI-Anbieter</h2><p class="muted">Hier tragen Sie einen oder mehrere KI-Dienste ein. In den Modulen (z. B. Telefon, Dokumente) wählen Sie dann je Aufgabe, '
            . 'welcher Anbieter sie erledigt. Adresse und Schlüssel kennt nur ein eigener Dienst der Basis; die Module geben ihm ihre Aufträge. '
            . 'Wie viele Anfragen ein Anbieter gleichzeitig bekommt, stellen Sie bei ihm ein; wer zuerst bedient wird, steht unten bei „Reihenfolge“.</p>';
        foreach ($anbieter as $a) {
            $id = (string)($a['id'] ?? '');
            $extern = (bool)($a['extern'] ?? true);
            $fehler = $stand[$id] ?? null;
            $o .= '<details class="fold"' . ($fehler ? ' open' : '') . '><summary><h3>' . V::h((string)($a['name'] ?? '')) . ' '
                . ($extern ? '<span class="tag warn">extern</span>' : '<span class="tag ok">im Praxisnetz</span>') . '</h3></summary>'
                . ($fehler ? '<p class="error">Anfragen der Module scheitern' . ($fehler['seit'] ? ' (seit ' . V::h(V::date($fehler['seit'])) . ')' : '') . ': ' . V::h($fehler['meldung']) . '</p>' : '')
                . self::formular($a, $hidden)
                . (is_array($a['bestaetigt'] ?? null) ? '<p class="muted">Datenschutz-Hinweise bestätigt von ' . V::h((string)($a['bestaetigt']['name'] ?? '')) . ' am '
                    . V::h(V::date((int)($a['bestaetigt']['zeit'] ?? 0))) . ' für ' . V::h((string)($a['bestaetigt']['ziel'] ?? '')) . '.</p>' : '')
                . $testLine($tests, 'ki:' . $id)
                . '<div class="actions"><form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('pruefen', ['art' => 'ki', 'id' => $id])
                . '<button title="Schickt eine kurze Testfrage ohne Praxisdaten">Verbindung prüfen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('ki-entfernen', ['id' => $id])
                . '<button class="danger" data-loeschen="KI-Anbieter entfernen?">Entfernen</button></form></div></details>';
        }
        $o .= '<details class="fold"' . (!$anbieter ? ' open' : '') . '><summary><h3>KI-Anbieter hinzufügen</h3></summary>' . self::formular([], $hidden) . '</details>'
            . self::liste('ki-ionos-text', self::IONOS_TEXT) . self::liste('ki-ionos-ton', self::IONOS_TON);
        if (count($module) > 1) {
            $o .= '<details class="fold"><summary><h3>Reihenfolge</h3></summary><p class="muted">Wenn mehrere Module gleichzeitig etwas von der KI wollen, kommt zuerst das Modul, das weiter oben steht '
                . '(wichtig, wenn ein Anbieter nur eine Anfrage auf einmal bekommt). Gespräche in Echtzeit, etwa am Telefon, kommen immer zuerst.</p><ol class="ki-folge">';
            foreach (self::folge((array)($ki['vorrang'] ?? []), array_keys($module)) as $i => $mid) {
                $o .= '<li>' . V::h($module[$mid]) . ($i > 0 ? ' <form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('ki-vorrang', ['modul' => $mid])
                    . '<button class="secondary">An die erste Stelle</button></form>' : ' <span class="tag ok">zuerst</span>') . '</li>';
            }
            $o .= '</ol></details>';
        }
        return $o . '</section>';
    }

    /** Gleiche Reihenfolge wie ki.reihenfolge im Dienst: erst die eingestellten Module, dann Telefon, dann nach der Kennung. */
    public static function folge(array $vorrang, array $module): array {
        $rest = array_values(array_diff($module, $vorrang));
        usort($rest, fn($a, $b) => [$a !== 'telefon', $a] <=> [$b !== 'telefon', $b]);
        return [...array_values(array_filter($vorrang, fn($m) => in_array($m, $module, true))), ...$rest];
    }

    /** Vorschlagsliste für ein Modellfeld (der Browser zeigt sie beim Anklicken; eigene Einträge bleiben möglich). */
    private static function liste(string $id, array $modelle): string {
        $o = '<datalist id="' . $id . '">';
        foreach ($modelle as $m => $t) $o .= '<option value="' . V::h($m) . '" label="' . V::h($t) . '">' . V::h($t) . '</option>';
        return $o . '</datalist>';
    }

    /** Leere Modellfelder bei IONOS mit den Vorgaben füllen (beim Speichern). */
    public static function ionosVorgaben(array $d): array {
        if (($d['art'] ?? '') !== 'ionos') return $d;
        if (trim((string)($d['modell'] ?? '')) === '') $d['modell'] = (string)array_key_first(self::IONOS_TEXT);
        if (trim((string)($d['modell_ton'] ?? '')) === '') $d['modell_ton'] = (string)array_key_first(self::IONOS_TON);
        return $d;
    }

    private static function formular(array $a, callable $hidden): string {
        $neu = !$a;
        $art = (string)($a['art'] ?? 'lokal');
        $opt = '';
        foreach (self::ARTEN as $k => $t) $opt .= '<option value="' . $k . '"' . ($k === $art ? ' selected' : '') . '>' . V::h($t) . '</option>';
        $gesetzt = (bool)($a['schluessel_gesetzt'] ?? false);
        return '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $hidden('ki', $neu ? [] : ['id' => (string)$a['id']])
            . V::input('name', 'Name (so erscheint der Anbieter in den Modulen)', 'text', (string)($a['name'] ?? ''), 'maxlength="40" placeholder="z. B. KI-Server im Keller"')
            . '<label>Art<select name="art">' . $opt . '</select></label>'
            . V::input('url', 'Adresse (nur bei eigenem oder anderem Server)', 'text', (string)($a['url'] ?? ''), 'maxlength="200" placeholder="http://192.0.2.20:11434/v1"')
            . V::input('modell', 'Modell für Texte', 'text', (string)($a['modell'] ?? ''), 'maxlength="80" placeholder="z. B. llama3.1:8b oder gpt-4.1-mini" list="ki-ionos-text"'
                . ' data-ki-ionos="' . V::h(array_key_first(self::IONOS_TEXT)) . '"')
            . V::input('modell_ton', 'Modell für Aufnahmen (freiwillig; wandelt Sprache in Text um)', 'text', (string)($a['modell_ton'] ?? ''), 'maxlength="80" placeholder="z. B. whisper-1" list="ki-ionos-ton"'
                . ' data-ki-ionos="' . V::h(array_key_first(self::IONOS_TON)) . '"')
            . '<p class="hint">Bei IONOS schlägt Praxisherz passende Modelle vor (Feld anklicken); leer gelassen gelten die Vorgaben '
            . V::h(array_key_first(self::IONOS_TEXT)) . ' und ' . V::h(array_key_first(self::IONOS_TON)) . '.</p>'
            . V::input('plaetze', 'Gleichzeitige Anfragen (1 bis 8)', 'number', (string)max(1, (int)($a['plaetze'] ?? 1)), 'min="1" max="8" required title="Ein eigener KI-Server schafft meist nur eine Anfrage auf einmal, mit genug Grafikspeicher auch zwei; externe Dienste mehrere. So viele Gespräche kann die KI am Telefon auch gleichzeitig führen."')
            . V::input('schluessel', 'API-Schlüssel', 'password', '', 'autocomplete="new-password" placeholder="' . ($gesetzt ? 'gespeichert – leer lassen für unverändert' : 'bei eigenem Server oft nicht nötig') . '"')
            . '<p class="hint">Bei IONOS hier den Token-Wert (das lange Geheimnis) eintragen, nicht die Token-ID.</p>'
            . ($gesetzt ? '<label class="check"><input type="checkbox" name="schluessel_entfernen" value="1"> Gespeicherten Schlüssel entfernen</label>' : '')
            . '<details class="how"><summary>Datenschutz-Hinweise für externe Dienste</summary><p>' . V::h(self::WARNUNG) . '</p></details>'
            . '<label class="check"><input type="checkbox" name="datenschutz" value="1"> Ich habe die Datenschutz-Hinweise gelesen und die Voraussetzungen geprüft '
            . '(nötig bei einem externen Dienst; wird mit Ihrem Namen und der Zeit vermerkt)</label>'
            . '<button>' . ($neu ? 'Hinzufügen' : 'Speichern') . '</button></form>';
    }
}
