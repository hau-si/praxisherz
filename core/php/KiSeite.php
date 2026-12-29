<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Einrichtung → Verbindungen → KI-Anbieter: mehrere Anbieter (eigener Server im Praxisnetz, IONOS, STACKIT, noirdoc, OpenAI), je mit Modell, Schlüssel,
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
    /**
     * Vorgeschlagene Modelle von STACKIT AI Model Serving (Wunsch des Nutzers 16.12.2026; Namen aus Beispielen der Dokumentation, nicht gegen die Schnittstelle geprüft).
     * STACKIT bietet kein Modell für Sprache in Text an: Aufnahmen wandelt Whisper in der Praxis oder ein anderer Anbieter um.
     */
    public const STACKIT_TEXT = [
        'cortecs/Llama-3.3-70B-Instruct-FP8-Dynamic' => 'Llama 3.3 70B – schnell, gut für Telefon und Dokumente (Vorgabe)',
        'openai/gpt-oss-120b' => 'gpt-oss 120B – gründlich, denkt vor der Antwort (langsamer)',
        'openai/gpt-oss-20b' => 'gpt-oss 20B – sehr günstig, für einfache Aufgaben',
        'Qwen/Qwen3-VL-235B-A22B-Instruct-FP8' => 'Qwen3-VL 235B – am gründlichsten, teurer',
    ];
    /**
     * Eigener Server: welche Karte, welches Modell (Wunsch des Nutzers 24.12.2026; ausführlich in core/hilfe/ki-server.md = /hilfe/ki-server – Test hält die Namen
     * gleich). Getestet ist nur die Lösung des Nutzers; 16 und 24 GB sind gerechnet, nicht erprobt. Modellnamen wie bei Ollama.
     */
    public const KARTEN = [['NVIDIA RTX 3060 mit 12 GB', 'gemma4:12b-it-qat', true, 'Whisper large-v3-turbo'],
        ['NVIDIA mit 16 GB', 'gemma4:12b-it-qat', false, 'Whisper large-v3'], ['NVIDIA mit 24 GB', 'gemma4:26b-a4b-it-qat', false, 'Whisper large-v3-turbo']];
    public const LOKAL_TEXT = [
        'gemma4:12b-it-qat' => 'Gemma 4 12B – für 12 und 16 GB, mit RTX 3060 in der Praxis getestet',
        'gemma4:26b-a4b-it-qat' => 'Gemma 4 26B – für 24 GB (nicht selbst getestet)',
    ];
    /** Whisper unter Speaches, wie in der Anleitung (Schritte 10 bis 12). */
    public const LOKAL_TON = [
        'deepdml/faster-whisper-large-v3-turbo-ct2' => 'Whisper large-v3-turbo – für 12 und 24 GB, mit RTX 3060 in der Praxis getestet',
        'Systran/faster-whisper-large-v3' => 'Whisper large-v3 – für 16 GB, etwas genauer (nicht selbst getestet)',
    ];
    /** Vorgaben je Art für leere Modellfelder: [Texte, Aufnahmen]. */
    public const VORGABEN = ['ionos' => ['mistralai/Mistral-Small-24B-Instruct', 'openai/whisper-large-v3'], 'stackit' => ['cortecs/Llama-3.3-70B-Instruct-FP8-Dynamic', '']];

    public const ARTEN = ['lokal' => 'Eigener oder anderer Server (OpenAI-kompatibel)', 'ionos' => 'IONOS AI Model Hub (extern, Rechenzentrum in Deutschland)',
        'stackit' => 'STACKIT AI Model Serving (extern, Rechenzentrum in Deutschland)',
        'noirdoc' => 'noirdoc (extern, Vermittler zu vielen Modellen; Ort und § 203 je Modell prüfen)', 'openai' => 'OpenAI (extern, USA)'];
    /** Ersatz bei Ausfall: Minuten seit Beginn der Störung (gleich ki.ERSATZ_NACH, Test). Wer wartet, bekommt den Ersatz immer sofort. */
    public const ERSATZ_NACH = ['0' => 'sofort', '2' => '2 Minuten', '5' => '5 Minuten', '15' => '15 Minuten', '60' => '60 Minuten'];
    public const WARNUNG = 'Bei einem externen Dienst (IONOS, STACKIT, noirdoc, OpenAI oder ein Server außerhalb des Praxisnetzes) verlassen Inhalte die Praxis und werden in einem Rechenzentrum '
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
     * @param array $schlange   wartende Aufträge je Anbieter (Connections::kiSchlange)
     * @param array $ersatz     welcher Ersatz gerade einspringt (Connections::kiErsatz)
     */
    public static function abschnitt(array $ki, array $tests, array $stand, array $module, array $rechner, callable $hidden, callable $testLine, array $schlange = [], array $ersatz = []): string {
        $anbieter = array_values(array_filter((array)($ki['anbieter'] ?? []), 'is_array'));
        $o = '<section><h2>KI-Anbieter</h2><p class="muted hilfe-zeile">Welcher Anbieter welche Aufgabe erledigt, wählen Sie in den Einstellungen der Module.'
            . V::hilfe('Hier tragen Sie einen oder mehrere KI-Dienste ein. Adresse und Schlüssel kennt nur ein eigener Dienst der Basis; die Module geben ihm ihre Aufträge. '
            . 'Wie viele Anfragen ein Anbieter gleichzeitig bekommt, stellen Sie bei ihm ein; wer zuerst bedient wird, steht unten bei „Reihenfolge“.') . '</p>'
            . self::rechnerKarten($ki, $rechner, $hidden);
        $namen = array_column($anbieter, 'name', 'id');
        foreach ($anbieter as $a) {
            $id = (string)($a['id'] ?? '');
            $extern = (bool)($a['extern'] ?? true);
            $fehler = $stand[$id] ?? null;
            $e = (string)($a['ersatz'] ?? '');
            $laeuft = $e !== '' && ($ersatz[$id]['id'] ?? '') === $e && !isset($stand[$e]) ? $ersatz[$id] : null;      // nur bei Ausfall, und nur wenn er selbst antwortet
            // Planmäßig aus: Was vorher scheiterte, ist gerade kein Fehler; der KI-Dienst prüft beim nächsten Start von selbst (ki.py nachsehen).
            $t = $tests['ki:' . $id] ?? null;
            $pruefung = is_array($t) && !($t['ok'] ?? false) && empty($t['wieder']);
            $aus = ($fehler || $pruefung) && self::planmaessigAus($a, $rechner);
            $meldung = $aus ? '<p class="muted">Der KI-Rechner ist gerade planmäßig aus. Die Verbindung wird beim nächsten Start von selbst geprüft.</p>' : '';
            if ($aus) { $fehler = null; $pruefung = false; }
            // Eine rote Meldung nie zugeklappt verstecken: Die Kachel zeigte „Fehler“, und auf der Seite war keiner zu sehen (Meldung des Nutzers 25.12.2026).
            $o .= '<details class="fold"' . ($fehler || $pruefung ? ' open' : '') . '><summary><h3>' . V::h((string)($a['name'] ?? '')) . ' '
                . ($fehler && !$laeuft || $pruefung ? '<span class="tag err">Fehler</span> ' : '')
                . ($extern ? '<span class="tag opt">extern</span>' : '<span class="tag ok">im Praxisnetz</span>')
                . (($a['zeiten'] ?? '') === 'praxis' ? ' <span class="tag">nur Praxiszeiten, ab ' . (int)($a['vorlauf'] ?? 30) . ' Min. vorher</span>' : '')
                . (isset($schlange[$id]) ? ' <span class="tag warn">' . self::anzahl($schlange[$id]['n']) . '</span>' : '')
                . (isset($namen[$e]) ? ' <span class="tag' . ($laeuft ? ' warn' : '') . '">' . V::h($laeuft ? 'Ersatz läuft seit ' . V::date($laeuft['seit']) : 'Ersatz: ' . $namen[$e]) . '</span>' : '') . '</h3></summary>'
                . (isset($schlange[$id]) ? '<p class="notice">' . V::h(self::schlangeText($schlange[$id], $extern)) . '</p>' : '')
                . ($fehler && $laeuft ? '<p class="notice">Ausgefallen' . ($fehler['seit'] ? ' seit ' . V::h(V::date($fehler['seit'])) : '') . ', Ersatz arbeitet: ' . V::h((string)$namen[$e]) . '. (' . V::h($fehler['meldung']) . ')</p>' : '')
                . ($fehler && !$laeuft ? '<p class="error">Anfragen der Module scheitern' . ($fehler['seit'] ? ' (seit ' . V::h(V::date($fehler['seit'])) . ')' : '') . ': ' . V::h($fehler['meldung']) . '</p>' : '')
                . '<div class="verb-block">' . self::formular($a, $hidden, $anbieter)
                . (is_array($a['bestaetigt'] ?? null) ? '<p class="muted">Datenschutz-Hinweise bestätigt von ' . V::h((string)($a['bestaetigt']['name'] ?? '')) . ' am '
                    . V::h(V::date((int)($a['bestaetigt']['zeit'] ?? 0))) . ' für ' . V::h((string)($a['bestaetigt']['ziel'] ?? '')) . '.</p>' : '')
                . ($meldung ?: $testLine($tests, 'ki:' . $id))
                . '<div class="actions"><form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('pruefen', ['art' => 'ki', 'id' => $id])
                . '<button title="Schickt eine kurze Testfrage ohne Praxisdaten">Verbindung prüfen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('ki-entfernen', ['id' => $id])
                . '<button class="danger" data-loeschen="KI-Anbieter entfernen?">Entfernen</button></form></div></div></details>';
        }
        $o .= '<details class="fold"' . (!$anbieter ? ' open' : '') . '><summary><h3>' . V::icon('plus') . ' KI-Anbieter hinzufügen</h3></summary>' . self::formular([], $hidden, $anbieter) . '</details>'
            . self::liste('ki-lokal-text', self::LOKAL_TEXT) . self::liste('ki-ionos-text', self::IONOS_TEXT) . self::liste('ki-lokal-ton', self::LOKAL_TON) . self::liste('ki-ionos-ton', self::IONOS_TON) . self::liste('ki-stackit-text', self::STACKIT_TEXT);
        if (count($module) > 1) {
            $o .= '<details class="fold"><summary><h3>Reihenfolge</h3></summary><p class="muted">Wenn mehrere Module gleichzeitig etwas von der KI wollen, kommt zuerst das Modul, das weiter oben steht '
                . '(wichtig, wenn ein Anbieter nur eine Anfrage auf einmal bekommt). Gespräche in Echtzeit, etwa am Telefon, kommen immer zuerst.' . (isset($module['doku']) ? ' Am eigenen KI-Rechner kommt danach immer das Modul Doku, weil im Sprechzimmer jemand auf den Text wartet; '
                . 'seine Stelle in dieser Liste gilt nur bei externen Diensten.' : '') . '</p><ol class="ki-folge">';
            foreach (self::folge((array)($ki['vorrang'] ?? []), array_keys($module)) as $i => $mid) {
                $o .= '<li>' . V::h($module[$mid]) . ($i > 0 ? ' <form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('ki-vorrang', ['modul' => $mid])
                    . '<button class="secondary">An die erste Stelle</button></form>' : ' <span class="tag ok">zuerst</span>') . '</li>';
            }
            $o .= '</ol></details>';
        }
        return $o . '</section>';
    }

    private static function anzahl(int $n): string { return $n . ($n === 1 ? ' Auftrag wartet' : ' Aufträge warten'); }

    /** „3 Aufträge warten, der älteste seit … Grund. Läuft weiter, sobald …“ */
    public static function schlangeText(array $s, bool $extern): string {
        $eins = $s['n'] === 1;
        $ab = $s['ab'] > 0 ? (new \DateTimeImmutable('@' . $s['ab']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m. \\u\\m H:i') . ' Uhr' : '';
        [$grund, $weiter] = match ($s['grund']) {
            'aus' => $extern ? ['Der Dienst ist nicht erreichbar.', 'sobald er wieder antwortet'] : ['Der KI-Rechner ist aus oder nicht erreichbar.', 'sobald er an ist'],
            'schlaeft' => ['Der KI-Rechner läuft nur zu den Praxiszeiten.', $ab !== '' ? 'sobald er an ist, planmäßig am ' . $ab : 'sobald er an ist'],
            'grenze' => ['Die Monatsgrenze für KI-Anfragen ist erreicht.', 'sobald Sie sie anheben oder der Monat endet'],
            'stunde' => ['In dieser Stunde sind schon sehr viele Anfragen gelaufen.', 'in der nächsten Stunde'],
            'fehler' => ['Der KI-Dienst antwortet nicht richtig.', 'sobald er wieder antwortet'],
            default => ['Die KI ist gerade beschäftigt.', 'sobald sie frei ist'],
        };
        return self::anzahl($s['n']) . ($s['seit'] > 0 ? ($eins ? ' seit ' : ', der älteste seit ') . V::date($s['seit']) : '') . '. ' . $grund . ' ' . ($eins ? 'Er läuft' : 'Sie laufen') . ' von selbst weiter, ' . $weiter
            . '. Nach drei Tagen verfällt ein Auftrag.';
    }

    /** Uhrzeit in deutscher Zeit. */
    private static function uhr(?int $t): string {
        return $t ? (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('H:i') : '–';
    }

    /**
     * Ein gescheitertes Ein- oder Ausschalten steht nur hier (nie als p.error): Die Verbindung selbst geht, die Kachel zeigt deshalb keinen Fehler.
     * Eine Karte je KI-Rechner (eigene Server mit derselben Adresse; Wahl des Nutzers 19.12.2026: Entwurf B): Zustand, wartende Aufträge,
     * heutige Zeiten, Einschalten/Herunterfahren, automatisch aus nach Praxisende und die Einrichtung des Herunterfahrens auf dem Rechner.
     */
    /** Eigener Server „nur zu den Praxiszeiten“, der jetzt aus ist und aus sein darf (nach Praxisende, Wochenende, Feiertag). */
    private static function planmaessigAus(array $a, array $stand): bool {
        if (($a['zeiten'] ?? '') !== 'praxis') return false;
        foreach ((array)($stand['rechner'] ?? []) as $r) {
            if (!is_array($r) || !in_array((string)($a['name'] ?? ''), (array)($r['anbieter'] ?? []), true)) continue;
            $jetzt = time();
            return ($r['an'] ?? false) !== true && !(isset($r['heute_an'], $r['heute_aus']) && $jetzt >= (int)$r['heute_an'] && $jetzt < (int)$r['heute_aus']);
        }
        return false;
    }

    /** Ein Rechner startet oder fährt gerade herunter: Die Seite lädt sich neu, bis der Zustand feststeht. */
    public static function rechnerUnterwegs(array $stand): bool {
        foreach ((array)($stand['rechner'] ?? []) as $r) {
            if (is_array($r) && in_array($r['lage'] ?? '', ['startet', 'faehrt'], true)) return true;
        }
        return false;
    }

    public static function rechnerKarten(array $ki, array $stand, callable $hidden): string {
        $o = '';
        $einst = (array)($ki['rechner'] ?? []);
        foreach ((array)($stand['rechner'] ?? []) as $host => $r) {
            if (!is_array($r)) continue;
            $host = (string)$host;
            $an = ($r['an'] ?? false) === true;
            $n = (int)($r['wartend'] ?? 0);
            $lage = (string)($r['lage'] ?? '');
            $marke = match ($lage) {
                'startet' => '<span class="tag warn">startet …</span>',
                'faehrt' => '<span class="tag warn">fährt herunter …</span>',
                default => $an ? '<span class="tag ok">läuft</span>' : '<span class="tag">aus</span>',
            };
            $auto = ($einst[$host]['aus'] ?? false) === true;
            $letzte = is_array($r['letzte'] ?? null) ? $r['letzte'] : null;
            $o .= '<div class="ki-rechner" id="rechner-' . V::h(preg_replace('/[^a-z0-9]/', '-', $host)) . '">'
                . '<div class="ki-rechner-kopf"><span class="ki-rechner-punkt ' . ($an ? 'an' : 'aus') . '">' . Symbole::svg('geraet') . '</span><div>'
                . '<h3>KI-Rechner ' . V::h($host) . ' ' . $marke . '</h3>'
                . '<p class="muted">' . ($n ? self::anzahl($n) : 'Nichts wartet') . ' · für ' . V::h(implode(', ', array_map('strval', (array)($r['anbieter'] ?? [])))) . '</p></div></div>'
                . '<div class="ki-rechner-zeiten"><div><small>Heute an</small><b>' . V::h(self::uhr(isset($r['heute_an']) ? (int)$r['heute_an'] : null)) . '</b></div>'
                . '<div><small>Aus ab</small><b>' . ($auto ? V::h(self::uhr(isset($r['heute_aus']) ? (int)$r['heute_aus'] : null)) . ', wenn leer' : 'von Hand') . '</b></div></div>'
                . ($letzte ? '<p class="' . (($letzte['ok'] ?? false) ? 'notice' : 'notice warn') . '">' . V::h(V::date((int)($letzte['zeit'] ?? 0))) . ': '
                    . (($letzte['ok'] ?? false) ? '' : (($letzte['was'] ?? '') === 'ein' ? 'Einschalten' : 'Herunterfahren') . ' hat nicht geklappt. ') . V::h((string)($letzte['meldung'] ?? '')) . '</p>' : '')
                . '<div class="actions">' . (($r['mac'] ?? '') === '' ? self::macFehlt($ki, (array)($r['anbieter'] ?? []))
                    : '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('ki-rechner-befehl', ['host' => $host, 'tun' => 'ein']) . '<button class="secondary">Einschalten</button></form>') . ' '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('ki-rechner-befehl', ['host' => $host, 'tun' => 'aus'])
                . '<button class="secondary" data-frage="KI-Rechner herunterfahren?">Herunterfahren</button></form></div>'
                . '<form method="post" action="/verwaltung/verbindungen">' . $hidden('ki-rechner', ['host' => $host])
                . '<label class="check"><input type="checkbox" name="aus" value="1"' . ($auto ? ' checked' : '') . '> Nach Praxisende automatisch herunterfahren, sobald nichts mehr wartet</label> '
                . '<button class="secondary">Speichern</button></form>'
                . self::rechnerEinrichten((string)($stand['schluessel'] ?? ''), (string)($stand['nutzer'] ?? 'ph-aus'))
                . '</div>';
        }
        return $o;
    }

    /** Statt „Einschalten“: was dazu fehlt, mit dem Weg zum Feld beim ersten Anbieter auf diesem Rechner. */
    private static function macFehlt(array $ki, array $namen): string {
        $link = '';
        foreach ((array)($ki['anbieter'] ?? []) as $a) {
            if (is_array($a) && ($a['art'] ?? '') === 'lokal' && in_array((string)($a['name'] ?? ''), $namen, true)) { $link = ' <a class="ziel" href="#ki-wol-' . V::h((string)$a['id']) . '">Eintragen</a>'; break; }
        }
        return '<span class="muted">Zum Einschalten fehlt die MAC-Adresse.' . $link . '</span>';
    }

    /** Einmalige Einrichtung auf dem KI-Rechner: eigener Benutzer, der mit dem Schlüssel von Praxisherz nur herunterfahren kann. */
    private static function rechnerEinrichten(string $schluessel, string $nutzer): string {
        if (!preg_match('/^ssh-ed25519 [A-Za-z0-9+\/=]{40,100}( [\w.@-]{1,40})?$/D', $schluessel) || !preg_match('/^[a-z][a-z0-9-]{1,30}$/D', $nutzer)) {
            return '<p class="muted">Der Schlüssel zum Herunterfahren wird gerade erzeugt; die Einrichtung erscheint hier in einer Minute.</p>';
        }
        $b = fn(string $t): string => '<pre class="ki-befehl"><code>' . V::h($t) . '</code></pre>';
        return '<details class="fold"><summary><h3>Herunterfahren einrichten (einmal auf dem KI-Rechner)</h3></summary>'
            . '<p>Praxisherz fährt den Rechner per SSH herunter. Der Schlüssel unten kann <b>nur</b> herunterfahren – keine Anmeldung, keine anderen Befehle. '
            . 'Die vier Befehle einzeln auf dem KI-Rechner eingeben:</p>'
            . $b('sudo useradd -m -s /bin/sh ' . $nutzer)
            . $b("echo '" . $nutzer . " ALL=(root) NOPASSWD: /usr/bin/systemctl poweroff' | sudo tee /etc/sudoers.d/" . $nutzer . ' >/dev/null && sudo chmod 0440 /etc/sudoers.d/' . $nutzer)
            . $b('sudo install -d -m 700 -o ' . $nutzer . ' -g ' . $nutzer . ' /home/' . $nutzer . '/.ssh')
            . $b("echo 'command=\"sudo /usr/bin/systemctl poweroff\",restrict " . $schluessel . "' | sudo tee /home/" . $nutzer . '/.ssh/authorized_keys >/dev/null && sudo chown '
                . $nutzer . ': /home/' . $nutzer . '/.ssh/authorized_keys')
            . '<p class="muted">Die Firewall des KI-Rechners muss SSH nur vom Praxisherz-Server zulassen: <code>sudo ufw allow from ADRESSE-VON-PRAXISHERZ to any port 22 proto tcp</code> (schon erledigt, wenn Sie nach der Anleitung eingerichtet haben). '
            . 'Einen eigenen Zeitplan zum Herunterfahren auf dem Rechner (z. B. <code>/etc/cron.d/ki-aus</code>) danach entfernen.</p></details>';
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

    /** Leere Modellfelder bei IONOS und STACKIT mit den Vorgaben füllen (beim Speichern). */
    public static function vorgaben(array $d): array {
        $v = self::VORGABEN[(string)($d['art'] ?? '')] ?? null;
        if (!$v) return $d;
        if (trim((string)($d['modell'] ?? '')) === '') $d['modell'] = $v[0];
        if (trim((string)($d['modell_ton'] ?? '')) === '' && $v[1] !== '') $d['modell_ton'] = $v[1];
        return $d;
    }

    /** Nur bei eigenem Server: läuft er nur zu den Praxiszeiten, wartet die Arbeit bis kurz vor Praxisbeginn (Wunsch des Nutzers 17.12.2026). */
    private static function zeitenFelder(array $a): string {
        $praxis = ($a['zeiten'] ?? '') === 'praxis';
        return '<fieldset class="ki-zeiten"><legend>Wann läuft der eigene Server?</legend>'
            . '<label class="check"><input type="radio" name="zeiten" value=""' . ($praxis ? '' : ' checked') . '> Immer</label>'
            . '<label class="check"><input type="radio" name="zeiten" value="praxis"' . ($praxis ? ' checked' : '') . '> Nur zu den Praxiszeiten (Praxis → Öffnungszeiten)</label>'
            . V::input('vorlauf', 'Arbeit beginnt so viele Minuten vor Praxisbeginn (0 bis 240)', 'number', (string)(int)($a['vorlauf'] ?? 30), 'min="0" max="240"')
            . V::input('wol', 'MAC-Adresse zum Wecken (Wake-on-LAN, freiwillig)', 'text', (string)($a['wol'] ?? ''), 'maxlength="20" placeholder="AA:BB:CC:DD:EE:FF" autocomplete="off"' . (($a['id'] ?? '') !== '' ? ' id="ki-wol-' . V::h((string)$a['id']) . '"' : ''))
            . '<label class="check"><input type="checkbox" name="denken" value="1"' . (($a['denken'] ?? false) === true ? ' checked' : '') . '> '
            . 'Denkmodus: gründlicher, aber etwa zehnmal langsamer – nur für Dokumente sinnvoll, nie fürs Telefon</label>'
            . '<p class="hint">Außerhalb dieser Zeit warten Anrufe und Dokumente, bis der Server wieder läuft; Gespräche mit der KI am Telefon gibt es dann nicht. '
            . 'Mit MAC-Adresse schaltet Praxisherz den Rechner zur eingestellten Zeit ein, und der Knopf „Einschalten“ der Rechner-Karte weckt ihn – auch bei „Immer“ '
            . '(im BIOS und in der Netzwerkkarte „Wake-on-LAN“ einschalten). '
            . 'Ohne MAC-Adresse muss der Rechner bis dahin von selbst laufen. Das Ausschalten nach Praxisende stellen Sie auf der Karte „KI-Rechner“ ein.</p></fieldset>';
    }

    /** „Ersatz bei Ausfall“ (Wunsch des Nutzers 22.12.2026): wer einspringt und nach welcher Zeit. */
    private static function ersatzFelder(array $a, array $anbieter): string {
        $andere = array_values(array_filter($anbieter, fn($x) => ($x['id'] ?? '') !== ($a['id'] ?? '')));
        if (!$andere) return '';
        $e = (string)($a['ersatz'] ?? '');
        $o = '<option value="">keiner</option>';
        foreach ($andere as $x) {
            $o .= '<option value="' . V::h((string)$x['id']) . '"' . ($x['id'] === $e ? ' selected' : '') . '>' . V::h($x['name'] . (($x['extern'] ?? true) ? ' (extern)' : ' (im Praxisnetz)')
                . (($x['modell_ton'] ?? '') === '' ? ' – übernimmt nur Texte' : '')) . '</option>';
        }
        $n = '';
        foreach (self::ERSATZ_NACH as $k => $t) $n .= '<option value="' . $k . '"' . ((int)($a['ersatz_nach'] ?? 5) === (int)$k ? ' selected' : '') . '>' . $t . '</option>';
        $nurText = array_filter($andere, fn($x) => $x['id'] === $e && ($x['modell_ton'] ?? '') === '');
        return '<div class="form-zwei"><label>Ersatz bei Ausfall<select name="ersatz">' . $o . '</select></label><label>Ersatz nehmen nach<select name="ersatz_nach">' . $n . '</select></label></div>'
            . ($nurText ? '<p class="hint">Der Ersatz übernimmt nur Texte: Bei ihm ist kein Modell für Aufnahmen eingetragen. Aufnahmen warten, bis dieser Anbieter wieder da ist.</p>' : '')
            . '<p class="muted small hilfe-zeile">Wann springt der Ersatz ein?' . V::hilfe('Wenn dieser Anbieter nicht erreichbar oder gestört ist oder den API-Schlüssel nicht mehr annimmt. Lehnt er nur einen einzelnen Auftrag ab oder fehlt ihm das eingetragene Modell, springt der Ersatz nicht ein. Gespräche am Telefon und alles, worauf jemand wartet, gehen sofort an den Ersatz, auch wenn dieser Anbieter '
            . 'ausgelastet ist; alles andere erst nach der gewählten Zeit. Ist er wieder da, bekommt er die neuen Aufträge. Läuft ein eigener Server planmäßig nur zu den Praxiszeiten, warten die Aufträge außerhalb wie bisher. '
            . 'An einen externen Ersatz geht nur, was Sie im jeweiligen Modul (Telefon, Dokumente) dafür freigegeben haben. Der Ersatz des Ersatzes gilt nicht.') . '</p>';
    }

    /** Nur bei eigenem Server (core.js blendet ihn mit der Art um): Karte → Modell und der Weg zur Anleitung. */
    private static function kartenHinweis(bool $lokal, bool $offen): string {
        $o = '';
        foreach (self::KARTEN as [$karte, $modell, $getestet, $ton]) {
            $o .= '<li>' . V::h($karte) . ': <code>' . V::h($modell) . '</code> und ' . V::h($ton) . ' ' . ($getestet ? '<span class="tag ok">in der Praxis getestet</span>' : '<span class="tag opt">nicht selbst getestet</span>') . '</li>';
        }
        return '<details class="how" data-ki-art="lokal"' . ($offen ? ' open' : '') . ($lokal ? '' : ' hidden') . '><summary>Eigener Server: welche Grafikkarte, welches Modell?</summary>'
            . '<ul>' . $o . '</ul><p>Texte mit Ollama und ohne Denkmodus. Aufnahmen wandelt ein zweiter Eintrag mit Whisper um. '
            . '<a href="/hilfe/ki-server">Anleitung: eigenen KI-Server Schritt für Schritt einrichten</a> · <a href="/hilfe/ki-doku">KI-Rechner für Doku mit Sprechertrennung (16 GB)</a></p></details>';
    }

    private static function formular(array $a, callable $hidden, array $anbieter): string {
        $neu = !$a;
        $art = (string)($a['art'] ?? 'lokal');
        $liste = $art === 'lokal' || isset(self::VORGABEN[$art]) ? $art : 'ionos';
        $opt = '';
        foreach (self::ARTEN as $k => $t) $opt .= '<option value="' . $k . '"' . ($k === $art ? ' selected' : '') . '>' . V::h($t) . '</option>';
        $gesetzt = (bool)($a['schluessel_gesetzt'] ?? false);
        return '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $hidden('ki', $neu ? [] : ['id' => (string)$a['id']])
            . '<div class="form-zwei"><div>'
            . V::input('name', 'Name (so erscheint der Anbieter in den Modulen)', 'text', (string)($a['name'] ?? ''), 'maxlength="40" placeholder="z. B. KI-Server im Keller"')
            . '<label>Art<select name="art">' . $opt . '</select></label>'
            . V::input('url', 'Adresse (nur bei eigenem oder anderem Server)', 'text', (string)($a['url'] ?? ''), 'maxlength="200" placeholder="http://192.0.2.20:11434/v1"')
            . V::input('schluessel', 'API-Schlüssel', 'password', '', 'autocomplete="new-password" placeholder="' . ($gesetzt ? 'gespeichert – leer lassen für unverändert' : 'bei eigenem Server oft nicht nötig') . '"')
            . '<p class="muted small hilfe-zeile">Welcher Schlüssel?' . V::hilfe('Bei IONOS hier den Token-Wert (das lange Geheimnis) eintragen, nicht die Token-ID; bei STACKIT den Auth-Token von AI Model Serving aus dem STACKIT-Portal; bei noirdoc den Schlüssel, der mit „px-“ beginnt.') . '</p>'
            . '</div><div>'
            . V::input('modell', 'Modell für Texte', 'text', (string)($a['modell'] ?? ''), 'maxlength="80" placeholder="z. B. gemma4:12b-it-qat oder gpt-4.1-mini" list="ki-' . $liste . '-text"'
                . ' data-ki-vorgabe="' . V::h((string)json_encode(array_map(fn($v) => $v[0], self::VORGABEN))) . '"')
            . V::input('modell_ton', 'Modell für Aufnahmen (freiwillig; wandelt Sprache in Text um)', 'text', (string)($a['modell_ton'] ?? ''), 'maxlength="80" placeholder="z. B. whisper-1" list="ki-' . ($liste === 'lokal' ? 'lokal' : 'ionos') . '-ton"'
                . ' data-ki-vorgabe="' . V::h((string)json_encode(array_filter(array_map(fn($v) => $v[1], self::VORGABEN)))) . '"')
            . '<p class="muted small hilfe-zeile">Welches Modell?' . V::hilfe('Bei IONOS und STACKIT schlägt Praxisherz passende Modelle vor (Feld anklicken); leer gelassen gelten bei IONOS '
            . self::VORGABEN['ionos'][0] . ' und ' . self::VORGABEN['ionos'][1] . ', bei STACKIT ' . self::VORGABEN['stackit'][0]
            . '. STACKIT wandelt keine Aufnahmen um – dafür Whisper in der Praxis oder einen zweiten Anbieter nehmen. '
            . 'Bei noirdoc tragen Sie die Modelle selbst ein, so wie sie in der Modellübersicht von noirdoc stehen; nehmen Sie nur Modelle, bei denen noirdoc '
            . 'die Verschwiegenheit nach § 203 StGB und einen Ort in der EU ausweist (gilt dort je Modell, nicht für alle).') . '</p>'
            . V::input('plaetze', 'Gleichzeitige Anfragen (1 bis 8)', 'number', (string)max(1, (int)($a['plaetze'] ?? 1)), 'min="1" max="8" required title="Ein eigener KI-Server schafft meist nur eine Anfrage auf einmal, mit genug Grafikspeicher auch zwei; externe Dienste mehrere. So viele Gespräche kann die KI am Telefon auch gleichzeitig führen."')
            . '</div></div>'
            . self::kartenHinweis($art === 'lokal', $neu)
            . self::ersatzFelder($a, $anbieter)
            . self::zeitenFelder($a)
            . ($gesetzt ? '<label class="check"><input type="checkbox" name="schluessel_entfernen" value="1"> Gespeicherten Schlüssel entfernen</label>' : '')
            . '<details class="how"><summary>Datenschutz-Hinweise für externe Dienste</summary><p>' . V::h(self::WARNUNG) . '</p></details>'
            . '<label class="check"><input type="checkbox" name="datenschutz" value="1"> Ich habe die Datenschutz-Hinweise gelesen und die Voraussetzungen geprüft '
            . '(nötig bei einem externen Dienst; wird mit Ihrem Namen und der Zeit vermerkt)</label>'
            . '<button>' . ($neu ? 'Hinzufügen' : 'Speichern') . '</button></form>';
    }
}
