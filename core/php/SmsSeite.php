<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Einrichtung → Verbindungen → SMS: seven.io und das eigene Gerät mit SIM-Karte (Android-Handy oder USB-Stick; core/lib/praxisherz/sms_geraet.py).
 * Welcher Weg gilt, steht oben in einem Satz; die Test-SMS geht immer über diesen Weg.
 */
final class SmsSeite {
    /** Vorschlag für die Standardantwort; {homepage} = Adresse aus Einrichtung → Praxisdaten. */
    public static function antwortVorschlag(string $homepage): string {
        return 'Antworten an diese Nummer werden nicht gelesen. Bitte ' . ($homepage !== '' ? 'nutzen Sie unsere Homepage ' . $homepage . ' oder ' : '') . 'rufen Sie uns an. Im Notfall 112.';
    }

    /**
     * @param callable $hidden fn(string $aktion, array $mehr = []): string
     * @param callable $testLine fn(array $tests, string $key): string
     * @param string $seven Formular und Knöpfe von seven.io
     * @param array $geraet Stand des Geräts (Connections::smsGeraetStand)
     */
    public static function abschnitt(array $st, string $fehler, string $seven, array $geraet, bool $telefon, string $homepage, callable $hidden, callable $testLine): string {
        $g = $st['sms_geraet'];
        $da7 = !empty($st['sms']);
        $name = ($g['art'] ?? '') === 'stick' ? 'den USB-Stick' : 'das eigene Handy';
        $weg = $g && $g['an'] ? $name . ($g['ersatz'] && $da7 ? ' (Ersatz: seven.io)' : '') : ($da7 ? 'seven.io' : '');
        $o = '<section><h2>SMS</h2>' . $fehler . '<p class="muted">Für Anmeldecodes und Nachrichten an Patienten.' . ($weg !== '' ? ' Verschickt wird über <strong>' . V::h($weg) . '</strong>.' : '') . '</p>';
        if ($weg !== '') {
            $o .= '<div class="sms-test">' . $testLine($st['tests'], 'testsms') . '<form method="post" action="/verwaltung/verbindungen" class="inline grp">' . $hidden('testsms')
                . '<input type="tel" name="an" placeholder="01701234567" required maxlength="30" aria-label="Handynummer der Test-SMS"> <button data-handy="an">Test-SMS senden</button></form></div>';
        }
        $o .= '<details class="fold" id="sms-seven"' . ($g ? '' : ' open') . '><summary><h3>seven.io ' . ($da7 ? '<span class="tag ok">✓ eingerichtet</span>' : '<span class="tag opt">nicht eingerichtet</span>') . '</h3></summary>'
            . '<p class="muted">Anbieter mit Preis je SMS. Der Praxisname kann als Absender erscheinen, Patienten können nicht antworten.</p>' . $seven . '</details>';
        return $o . self::geraet($st, $geraet, $telefon, $homepage, $hidden, $testLine) . '</section>';
    }

    private static function geraet(array $st, array $stand, bool $telefon, string $homepage, callable $hidden, callable $testLine): string {
        $g = $st['sms_geraet'] ?? [];
        $h = V::h(...);
        $stick = ($g['art'] ?? '') === 'stick';
        $marke = !$g ? '<span class="tag opt">nicht eingerichtet</span>' : (!$g['an'] && $g['empfang'] === 'aus' ? '<span class="tag opt">ausgeschaltet</span>'
            : (($stand['ok'] ?? null) === false ? '<span class="tag err">nicht bereit</span>' : '<span class="tag ok">✓ ' . ($stick ? 'USB-Stick' : 'Handy') . '</span>'));
        $lage = [];
        if ($g && ($stand['ok'] ?? null) === true) {
            if (is_int($stand['akku'] ?? null)) $lage[] = 'Akku ' . $stand['akku'] . ' %' . (!empty($stand['laedt']) ? ', lädt' : '');
            if (is_string($stand['netz'] ?? null) && $stand['netz'] !== '') $lage[] = 'Netz ' . $stand['netz'] . (is_int($stand['signal'] ?? null) ? ', Empfang ' . $stand['signal'] . ' %' : '');
        }
        $o = '<details class="fold" id="sms-geraet"' . ($g ? ' open' : '') . '><summary><h3>Eigenes Gerät mit SIM-Karte ' . $marke . '</h3></summary>'
            . '<p class="muted hilfe-zeile">SMS gehen über eine eigene SIM-Karte mit SMS-Flat hinaus, Patienten können antworten.'
            . V::hilfe('Zwei Geräte gehen: ein altes Android-Handy im WLAN der Praxis (empfohlen, ohne Eingriff am Server) oder ein USB-Stick mit SIM-Karte am Server. Beim Patienten erscheint die Nummer der SIM-Karte. '
                . 'Bei den Texten bleibt alles wie bisher.') . '</p>'
            . '<p class="muted">Bitte vorher den Tarif prüfen: Viele SMS-Flats erlauben nur von Hand geschriebene, private SMS. Der Anbieter kann die Karte sonst sperren oder kündigen.</p>'
            . ($lage ? '<p>' . $h(implode(' · ', $lage)) . '</p>' : '') . ($g ? $testLine($st['tests'], 'sms-geraet') : '');
        $o .= '<div class="verb-block"><form method="post" action="/verwaltung/verbindungen" class="box wide sms-geraet">' . $hidden('sms-geraet')
            . '<fieldset><legend>Gerät</legend>' . self::radio('art', 'handy', 'Android-Handy im WLAN der Praxis', !$stick) . self::radio('art', 'stick', 'USB-Stick am Server (Huawei E3372-325 oder Quectel EC25)', $stick) . '</fieldset>'
            . '<div class="sms-nur-handy">'
            . '<label>Adresse aus der App<input type="text" name="adresse" maxlength="100" placeholder="192.0.2.20:8080" autocomplete="off" value="' . $h(isset($g['adresse']) ? $g['adresse'] . ':' . $g['port'] : '') . '"></label>'
            . '<label>Benutzername aus der App<input type="text" name="nutzer" maxlength="100" autocomplete="off" value="' . $h((string)($g['nutzer'] ?? '')) . '"></label>'
            . '<label>Passwort aus der App<input type="password" name="passwort" maxlength="200" autocomplete="new-password" placeholder="' . (!$stick && !empty($g['passwort_gesetzt']) ? 'gespeichert – leer lassen für unverändert' : '') . '"></label>'
            . '<label>SIM-Karte<select name="sim">' . implode('', array_map(fn($n, $t) => '<option value="' . $n . '"' . ((int)($g['sim'] ?? 0) === $n ? ' selected' : '') . '>' . $t . '</option>', [0, 1, 2], ['wie am Handy eingestellt', 'SIM 1', 'SIM 2'])) . '</select></label></div>'
            . '<div class="sms-nur-stick"><label>Passwort des Sticks (nur, wenn er eines verlangt)<input type="password" name="stick_passwort" maxlength="200" autocomplete="new-password" placeholder="' . ($stick && !empty($g['passwort_gesetzt']) ? 'gespeichert – leer lassen für unverändert' : 'meist leer') . '"></label></div>'
            . '<label class="check"><input type="checkbox" name="an" value="1"' . (!$g || $g['an'] ? ' checked' : '') . '> SMS über dieses Gerät verschicken</label>'
            . '<label class="check"><input type="checkbox" name="ersatz" value="1"' . (!empty($g['ersatz']) ? ' checked' : '') . '> Fällt es aus oder ist die Höchstzahl erreicht: über seven.io verschicken'
            . (empty($st['sms']) ? ' <span class="muted">(seven.io ist noch nicht eingerichtet)</span>' : '') . '</label>'
            . '<div class="form-zwei"><label>Höchstens SMS je Stunde<input type="number" name="je_stunde" min="1" max="500" required value="' . (int)($g['je_stunde'] ?? 20) . '"></label>'
            . '<label>Höchstens SMS am Tag<input type="number" name="je_tag" min="1" max="5000" required value="' . (int)($g['je_tag'] ?? 100) . '"></label></div>'
            . '<p class="muted">Was darüber hinausgeht, wartet bis zu vier Stunden (oder geht über seven.io). Anmeldecodes warten nie.</p>'
            . '<fieldset><legend>Antworten von Patienten</legend>' . self::radio('empfang', 'aus', 'Nicht abholen', ($g['empfang'] ?? 'aus') === 'aus')
            . self::radio('empfang', 'antwort', 'Nicht lesen, von selbst antworten', ($g['empfang'] ?? '') === 'antwort')
            . self::radio('empfang', 'anliegen', 'Als Anliegen ins Telefon übernehmen' . ($telefon ? '' : ' (dafür fehlt das Modul Telefon)'), ($g['empfang'] ?? '') === 'anliegen', !$telefon && ($g['empfang'] ?? '') !== 'anliegen') . '</fieldset>'
            . '<label class="sms-nur-antwort">Text der Antwort<textarea name="antwort" rows="4" maxlength="320">' . $h(($g['antwort'] ?? '') !== '' ? (string)$g['antwort'] : self::antwortVorschlag($homepage)) . '</textarea>'
            . '<small class="muted">Jede Nummer bekommt sie höchstens einmal am Tag. Über 160 Zeichen zählen als zwei SMS.</small></label>'
            . '<button>Speichern</button></form>';
        if ($g) {
            $z = $st['sms_stick']['zustand'] ?? '';
            $o .= '<div class="actions">' . ($stick ? '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('sms-stick') . '<button class="secondary"' . ($z === 'laeuft' ? ' disabled' : '') . '>Stick einrichten</button></form> ' : '')
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('pruefen', ['art' => 'sms-geraet']) . '<button>Verbindung prüfen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $hidden('entfernen', ['was' => 'sms-geraet']) . '<button class="danger" data-loeschen="Gerät entfernen?">Entfernen</button></form></div>';
            if ($stick) $o .= match ($z) {
                'laeuft' => '<p class="notice" role="status">Der Stick wird eingerichtet, das dauert ein bis drei Minuten.</p>',
                'fehler' => '<p class="error">Einrichten des Sticks gescheitert: ' . $h((string)($st['sms_stick']['meldung'] ?? '')) . '</p>', default => '' };
        }
        $o .= '</div>';
        if ($stick && !empty($stand['dienst'])) {
            $o .= '<details class="fold"><summary><h4>SMS vom Mobilfunkanbieter</h4></summary><ul>' . implode('', array_map(fn($x) => '<li><strong>' . $h((string)$x['von']) . '</strong>, ' . V::date((int)$x['zeit']) . ': ' . $h((string)$x['text']) . '</li>', $stand['dienst'])) . '</ul></details>';
        }
        return $o . self::anleitung() . '</details>';
    }

    private static function radio(string $name, string $wert, string $text, bool $an, bool $aus = false): string {
        return '<label class="check"><input type="radio" name="' . $name . '" value="' . $wert . '"' . ($an ? ' checked' : '') . ($aus ? ' disabled' : '') . '> ' . V::h($text) . '</label>';
    }

    private static function anleitung(): string {
        return '<details class="how"><summary>So richten Sie das Android-Handy ein</summary><ol>'
            . '<li>SIM-Karte einlegen, die PIN-Abfrage der Karte ausschalten, das Handy ins WLAN der Praxis bringen und dauerhaft am Ladegerät lassen.</li>'
            . '<li>Am Handy im Browser <strong>github.com/capcom6/android-sms-gateway/releases</strong> öffnen und die neueste Datei mit der Endung „.apk“ installieren (App „SMS Gateway for Android“, kostenlos).</li>'
            . '<li>Beim ersten Start die Berechtigungen für <strong>SMS</strong> und <strong>Telefon</strong> erlauben. In den Einstellungen der App den Akku-Sparmodus für die App abschalten und den automatischen Start einschalten.</li>'
            . '<li>Auf dem ersten Bild <strong>Local Server</strong> einschalten (Cloud Server bleibt aus) und auf <strong>Start Service</strong> tippen. Die App zeigt nun Adresse, Benutzername und Passwort: oben eintragen.</li>'
            . '<li>Im Router der Praxis dem Handy immer dieselbe Adresse geben (bei der FRITZ!Box: Heimnetz → Netzwerk → Gerät bearbeiten → „Immer die gleiche IPv4-Adresse zuweisen“).</li>'
            . '<li>In der App „Messages“ von Google die Chatfunktionen (RCS) ausschalten, sonst kommen Antworten nicht als SMS an.</li></ol>'
            . '<p class="muted">Die SMS bleiben auch auf dem Handy lesbar: Bitte mit einer Bildschirmsperre schützen und dort aufstellen, wo nur die Praxis hinkommt. Zwischen Server und Handy gehen sie unverschlüsselt durch das WLAN, deshalb nie das Gäste-WLAN benutzen.</p></details>'
            . '<details class="how"><summary>So richten Sie den USB-Stick ein</summary><ol>'
            . '<li>Zwei Sticks sind vorgesehen: der <strong>Huawei E3372-325</strong> (auch „Brovi E3372-325“, günstig und überall zu kaufen) oder ein Stick mit dem Modem <strong>Quectel EC25</strong> (Ausführung für Europa: EC25-EU oder EC25-EUX). Welcher steckt, erkennt Praxisherz selbst; bitte nur einen einstecken.</li>'
            . '<li>Die SIM-Karte zuerst in ein Handy stecken und dort die PIN-Abfrage ausschalten. Danach kommt sie in den Stick.</li>'
            . '<li>Den Stick am Server einstecken. Läuft Praxisherz in einer virtuellen Maschine, den Stick dort durchreichen, z. B. bei Proxmox: Maschine → Hardware → Hinzufügen → USB-Gerät → „USB-Hersteller-/Geräte-ID verwenden“ (Huawei 3566:2001, Quectel 2c7c:0125). '
            . 'Bei VMware und VirtualBox geht es in den Einstellungen der Maschine unter USB. Hyper-V kann keine USB-Geräte durchreichen, dort bitte das Handy nehmen.</li>'
            . '<li>Oben „USB-Stick am Server“ wählen und speichern. Praxisherz lädt die nötigen Programme selbst (ein bis drei Minuten). Danach auf <strong>Verbindung prüfen</strong>.</li></ol>'
            . '<p class="muted">Den Huawei-Stick benutzt der Server nur für SMS: nie als Internetzugang, und die mobile Datenverbindung schaltet Praxisherz am Stick aus.</p></details>';
    }
}
