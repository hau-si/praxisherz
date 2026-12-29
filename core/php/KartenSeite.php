<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Oberfläche „Einrichtung → Sicherheit → Karten“ (aus Web.php herausgelöst): Einstellungen, angelernte Karten, Anlernen,
 * Browser an den Lesern. Nur Ausgabe; Prüfen und Speichern in Karten, Routen und Aktionen in Web::kartenAction().
 */
final class KartenSeite {
    public function __construct(private Karten $k, private Arbeitsplaetze $ap, private Users $users, private string $csrf, private ?Request $req) {}

    private function hidden(string $action, array $extra = []): string {
        $out = V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . V::h($action) . '">';
        foreach ($extra as $name => $v) $out .= '<input type="hidden" name="' . V::h($name) . '" value="' . V::h($v) . '">';
        return $out;
    }

    /** Auswahlfeld einer Zeile der PC-Tabelle (gehört zum gemeinsamen Formular „pc-regeln“). */
    private function wahl(string $name, array $werte, string $gewaehlt, string $titel): string {
        $o = '<select name="' . $name . '" form="pc-regeln" aria-label="' . $titel . '">';
        foreach ($werte as $wert => $text) $o .= '<option value="' . V::h((string)$wert) . '"' . ($gewaehlt === (string)$wert ? ' selected' : '') . '>' . V::h($text) . '</option>';
        return $o . '</select>';
    }

    /** Kurz, was an einem PC tatsächlich gilt (mit allgemeinen Einstellungen verrechnet). */
    public static function gilt(bool $schutz, string $aus, bool $knoepfe, bool $sp, int $nach): string {
        $t = [];
        if ($schutz) $t[] = 'Sichtschutz ' . ($aus === 'c' ? 'Farbe' : 'schwarz') . ($knoepfe ? ' + Knöpfe' : '');
        $t[] = $sp ? ($nach > 0 ? 'sperrt nach ' . $nach . ' s' : 'sperrt sofort') : 'sperrt nicht';
        return implode(' · ', $t);
    }

    public function body(): string {
        $csrf = V::csrf($this->csrf);
        $plaetze = $this->ap->liste();
        $hier = $this->req ? $this->k->browserPlatz((string)$this->req->cookie(Karten::COOKIE)) : null;
        $vorwahl = $hier ?? ($this->req ? ($this->ap->fuerBrowser($this->req->remote, Arbeitsplaetze::cookieWert($this->req))['id'] ?? '') : '');
        $platzWahl = '';
        foreach ($plaetze as $p) $platzWahl .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $vorwahl ? ' selected' : '') . '>' . V::h($p['name'] . ($p['online'] ? '' : ' (nicht verbunden)')) . '</option>';
        $aussehenWahl = '';
        foreach (Karten::AUSSEHEN as $id => $text) $aussehenWahl .= '<option value="' . $id . '"' . ($this->k->aussehen() === $id ? ' selected' : '') . '>' . V::h($text) . '</option>';
        $art = '';
        foreach (Karten::PASSWORT as $id => $text) $art .= '<option value="' . $id . '"' . ($this->k->passwort() === $id ? ' selected' : '') . '>' . V::h($text) . '</option>';
        $o = '<p>Jede Person bekommt eine Karte. Karte auf den Leser am PC legen: angemeldet. Karte abnehmen: abgemeldet, auf Wunsch wird der Rechner gesperrt. '
            . V::hilfe('Gebraucht werden: der Praxisherz-Agent auf dem PC (Windows), ein USB-Kartenleser für kontaktlose Karten (PC/SC, z. B. ACS ACR1252U) und Karten vom Typ MIFARE DESFire EV2 oder EV3. '
                . 'Einfache Karten (125 kHz, MIFARE Classic) lassen sich kopieren und werden nicht angenommen. Die Karte wird bei jedem Auflegen vom Server mit einem geheimen Schlüssel geprüft; die Kartennummer allein genügt nicht.') . '</p>'
            . '<form method="post" action="/verwaltung/karten">' . $this->hidden('speichern') . '<div class="form-zwei"><div>'
            . '<div id="karten-an">' . V::checkbox('an', '1', 'Anmeldung mit Karte einschalten', $this->k->an()) . '</div>'
            . V::checkbox('sperren', '1', 'Rechner sperren, wenn die Karte abgenommen wird (Windows-Sperrbildschirm; entsperren wie gewohnt)', $this->k->sperren())
            . '<label>Sperren erst nach … Sekunden (0 = sofort, höchstens ' . Karten::VERZOEGERUNG_MAX . ') ' . V::hilfe('In dieser Zeit kann die nächste Person ihre Karte auflegen; dann wird nicht gesperrt. '
                . 'Abgemeldet wird in Praxisherz immer sofort. Andere Programme auf dem Bildschirm (z. B. T2med) bleiben bis zum Sperren sichtbar. Je PC lässt sich das unten anders einstellen.')
            . '<input type="number" name="verzoegerung" min="0" max="' . Karten::VERZOEGERUNG_MAX . '" value="' . $this->k->verzoegerung() . '" required></label>'
            . '<label>Passwort zusätzlich zur Karte ' . V::hilfe('Konten mit Admin-Rechten brauchen immer mindestens einmal am Tag die volle Anmeldung (Passwort und Code oder Passkey). '
                . 'Einstellungen und andere heikle Aktionen fragen nach einer Kartenanmeldung zusätzlich nach dem Passwort.') . '<select name="passwort">' . $art . '</select></label>'
            . '<div class="hilfe-zeile">' . V::checkbox('feierabend', '1', 'Nach Feierabend sperren: Dann fragt die Karte wieder nach dem Passwort', $this->k->sperre()->an())
            . V::hilfe('Gesperrt wird beim Ausstempeln, sonst zwei Stunden nach dem letzten Dienst im veröffentlichten Dienstplan. Steht an dem Tag kein Dienst im Plan, nach zwei Stunden ohne Aktivität in Praxisherz. '
                . 'Das Passwort braucht es dann für die Anmeldung und für T2med. Offene Seiten werden abgemeldet; wer noch arbeitet, erst nach zehn Minuten Ruhe. Geräte mit „Angemeldet bleiben“ (eigenes Handy) bleiben angemeldet. '
                . 'Wer nur in T2med arbeitet und an dem Tag keinen Dienst im Plan hat, gibt das Passwort nach zwei Stunden neu ein. Bei „Die Karte allein genügt“ meldet Praxisherz nur ab und gibt T2med nicht mehr frei. Stempeln und Dienstplan kommen aus dem Modul Personal.') . '</div></div><div>'
            . V::checkbox('schutz', '1', 'Sichtschutz: Bildschirm abdecken, sobald die Karte abgenommen wird (der PC bleibt angemeldet)', $this->k->sichtschutz())
            . '<label>Aussehen des Sichtschutzes ' . V::hilfe('Der Sichtschutz verdeckt alle Bildschirme des PCs und verschwindet, sobald eine Karte anerkannt ist – oder nach Anmeldename und Passwort (beliebige Taste drücken). '
                . 'Er schützt vor Blicken und schnellem Zugriff, ersetzt aber nicht die Windows-Sperre: Mit Strg+Alt+Entf kommt man an ihm vorbei. Deshalb am besten zusätzlich „Rechner sperren“ nach einigen Minuten einstellen.')
            . '<select name="aussehen">' . $aussehenWahl . '</select></label>'
            . V::checkbox('stempel', '1', 'Auf dem Sichtschutz „Ausstempeln“ und „Pause beginnen“ anbieten (braucht das Modul Personal mit Zeiterfassung)', $this->k->stempel())
            . '</div></div><button>Speichern</button></form>';
        if (!$plaetze) return $o . '<p class="muted leerstand" id="karten-t2med">Noch kein Arbeitsplatz mit Praxisherz-Agent. Zuerst einen PC einrichten (Einrichtung → Arbeitsplätze → PC einrichten).</p>';

        // Angelernte Karten
        $o .= '<h3 class="abschnitt" id="karten-liste">Karten</h3>';
        $lernen = $this->k->anlernen();
        if ($lernen && isset($lernen['ergebnis'])) {
            $o .= $lernen['ergebnis']['ok'] ? V::notice((string)$lernen['ergebnis']['text']) : V::error('Anlernen nicht gelungen: ' . $lernen['ergebnis']['text']);
            $this->k->anlernenBeenden();
            $lernen = null;
        }
        $zeilen = '';
        foreach ($this->k->liste() as $c) {
            $zeilen .= '<tr><td>' . V::h($c['display'] !== '' ? $c['display'] : $c['login']) . ((int)$c['active'] === 1 ? '' : ' <span class="tag warn">Konto nicht aktiv</span>') . '</td><td>' . V::h($c['name']) . '</td>'
                . '<td>' . date('d.m.Y', (int)$c['erstellt']) . '</td><td>' . ((int)$c['zuletzt'] > 0 ? date('d.m.Y', (int)$c['zuletzt']) . ($c['platz'] !== '' ? ' · ' . V::h($c['platz']) : '') : '–') . '</td>'
                . '<td><form method="post" action="/verwaltung/karten">' . $this->hidden('karte-loeschen', ['id' => (string)$c['id']])
                . '<button class="ib rot" title="Karte entfernen" aria-label="Karte entfernen" data-loeschen="Karte entfernen?">' . V::icon('st:papierkorb') . '</button></form></td></tr>';
        }
        $o .= $zeilen !== '' ? '<div class="tabelle-rahmen"><table><thead><tr><th>Person</th><th>Bezeichnung</th><th>Angelernt</th><th>Zuletzt benutzt</th><th></th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
            : '<p class="muted leerstand">Noch keine Karte angelernt.</p>';
        if ($lernen) {
            $wer = $this->users->find((int)$lernen['user_id']);
            $wo = $this->ap->holen((string)$lernen['platz']);
            $o .= '<div class="box notice" role="status"><p><strong>Jetzt die neue Karte auf den Leser von „' . V::h((string)($wo['name'] ?? '')) . '“ legen</strong> (für ' . V::h((string)($wer['display'] ?? '') !== '' ? $wer['display'] : (string)($wer['login'] ?? ''))
                . '). Die Seite wartet noch ' . max(0, (int)$lernen['bis'] - time()) . ' Sekunden.</p>'
                . '<form method="post" action="/verwaltung/karten">' . $this->hidden('anlernen-abbrechen') . '<button class="secondary">Abbrechen</button></form></div>';
        } else {
            $personen = '';
            foreach ($this->users->all() as $u) if ((int)$u['active'] === 1) $personen .= '<option value="' . (int)$u['id'] . '">' . V::h($u['display'] !== '' ? $u['display'] . ' (' . $u['login'] . ')' : $u['login']) . '</option>';
            $o .= '<details class="fold" id="anlernen"' . ($this->k->an() ? '' : ' hidden') . '><summary>Karte anlernen</summary><form method="post" action="/verwaltung/karten">' . $this->hidden('anlernen')
                . '<label>Person<select name="person" required>' . $personen . '</select></label>'
                . '<label>Am Leser von<select name="platz" required>' . $platzWahl . '</select></label>'
                . V::input('name', 'Bezeichnung (freiwillig, z. B. „Ersatzkarte“)', 'text', '', 'maxlength="40"')
                . '<p class="muted">Nur neue Karten nehmen. Nach „Anlernen“ haben Sie drei Minuten Zeit, die Karte aufzulegen.</p><button>Anlernen</button></form></details>';
        }

        // Anmeldung in T2med mit der Karte (freiwillig, Vorgabe aus)
        $t2 = $this->k->t2med();
        $o .= '<h3 class="abschnitt" id="karten-t2med">Anmeldung in T2med mit der Karte</h3><p>Liegt die Karte, tippt der Agent Benutzername und Passwort in das Anmeldefenster von T2med. '
            . V::hilfe('Jede Person hinterlegt ihre T2med-Zugangsdaten selbst unter Mein Konto; sie sind mit ihrem Praxisherz-Passwort verschlüsselt, auch Admins sehen sie nicht. '
                . 'Freigegeben werden sie nur, wenn sich die Person am selben Tag mit Passwort angemeldet hat, die Karte am Server geprüft wurde und es an diesem PC eingeschaltet ist (Tabelle unten). '
                . 'Der Agent tippt nur, wenn die blaue Anmeldemaske von T2med vorn ist (erkannt an Titel und Aussehen), und bricht ab, sobald ein anderes Fenster nach vorn kommt. '
                . 'Solange jemand klickt oder tippt, wartet er. Während er tippt (etwa zwei Sekunden), nimmt der PC keine Klicks und Tasten an. Das Passwort gibt er nur ein, wenn feststeht, dass der Cursor im Passwortfeld steht; '
                . 'sonst hört er auf, und am Symbol in der Taskleiste erscheint „Bitte selbst anmelden“. So kann das Passwort auch nach einem falschen Klick nicht lesbar im Feld Benutzername stehen. '
                . 'Zum Prüfen benutzt er kurz die Zwischenablage; kopierter Text ist danach wieder da, ein kopiertes Bild oder kopierte Dateien nicht. Den Benutzernamen (nie das Passwort) kann der Zwischenablageverlauf von Windows behalten. '
                . 'Er wählt immer zuerst „Benutzer wechseln“ und gibt dann Benutzername und Passwort ein – so geht ein Passwort nie an das Konto der Person, die die Maske gerade zeigt. '
                . 'Scheitert die Anmeldung, versucht er es nicht erneut, solange die Karte liegt. T2med hat diesen Weg nicht freigegeben; fragen Sie im Zweifel dort nach.') . '</p>'
            . '<form method="post" action="/verwaltung/karten">' . $this->hidden('t2med')
            . V::checkbox('t2med', '1', 'Anmeldung in T2med mit der Karte erlauben', $t2->an())
            . '<div class="form-zwei"><label>Titel des T2med-Fensters ' . V::hilfe('Steht oben links in der Titelzeile von T2med (Vorgabe „T2med“). Muss genau passen; ein Browser-Reiter „T2med – …“ zählt nicht.')
            . '<input name="titel" value="' . V::h($t2->titel()) . '" maxlength="' . T2medKarte::TITEL_MAX . '"></label>'
            . '<label>Programmdatei (freiwillig, z. B. javaw.exe) ' . V::hilfe('Engt die Erkennung weiter ein: Das Fenster muss zu einem Programm mit genau diesem Dateinamen gehören. Leer = nur der Titel zählt.')
            . '<input name="programm" value="' . V::h($t2->programm()) . '" maxlength="60"></label>'
            . '</div><div class="hilfe-zeile">' . V::checkbox('wechseln', '1', 'Auch wechseln, wenn der Agent nicht weiß, wer in T2med angemeldet ist (von Hand angemeldet oder PC neu gestartet)', $t2->wechseln())
            . V::hilfe('Vorsicht mit dieser Wahl: Dann meldet der Agent beim Auflegen auch dieselbe Person neu an. Ohne sie gilt: Hat der Agent selbst jemanden in T2med angemeldet und legt eine andere Person ihre Karte auf, wechselt er mit Strg+Umschalt+Q auf sie; '
                . 'liegt die Karte derselben Person, tut er nichts. Ob dabei geöffnete Patienten erhalten bleiben, entscheidet T2med.') . '</div>'
            . '<button>Speichern</button></form>';

        // Browser an den Lesern
        $zahl = $this->k->browserZahl();
        $o .= '<h3 class="abschnitt" id="karten-leser">PCs mit Kartenleser</h3><p>An jedem PC mit Leser einmal hier anmelden und diesen Browser mit dem PC verbinden. Erst dann meldet die Karte dort an. '
            . V::hilfe('So weiß Praxisherz sicher, welcher Browser an welchem Leser steht. Die Verbindung gilt nur für diesen Browser und dieses Windows-Konto (zwei Jahre) und lässt sich hier wieder trennen.') . '</p>';
        $hierName = '';
        foreach ($plaetze as $p) if ($p['id'] === $hier) $hierName = (string)$p['name'];
        $o .= $hier !== null ? '<p><span class="tag ok">Dieser Browser ist verbunden mit „' . V::h($hierName) . '“</span></p>' : '<p><span class="tag warn">Dieser Browser ist mit keinem Leser verbunden</span></p>';
        $o .= '<form method="post" action="/verwaltung/karten" class="row">' . $this->hidden('browser-verbinden') . '<label>Dieser PC ist<select name="platz" required>' . $platzWahl . '</select></label><button>Diesen Browser verbinden</button></form>';
        // Je PC eine Zeile, alle Zeilen in einem Formular mit einem Speichern-Knopf (Wunsch des Nutzers 17.12.2026: vorher je Zeile eigener Knopf ganz rechts)
        $zeilen = '';
        $f = 'pc-regeln';
        foreach ($plaetze as $p) {
            $n = $zahl[$p['id']] ?? 0;
            $id = V::h((string)$p['id']);
            $name = V::h((string)$p['name']);
            $regel = $this->k->platzRegel((string)$p['id']);
            [$sp, $nach] = $this->k->sperrRegel((string)$p['id']);
            [$schutz, $aus, $knoepfe] = $this->k->schutzRegel((string)$p['id']);
            $zeilen .= '<div class="karten-pc"><div class="kp-name"><strong>' . $name . '</strong><input type="hidden" name="pc_' . $id . '" value="1" form="' . $f . '">'
                . '<span class="karten-pc-fuss">' . ($n > 0 ? $n . ' Browser' : '<span class="muted">kein Browser</span>')
                . ($n > 0 ? '<form method="post" action="/verwaltung/karten">' . $this->hidden('browser-trennen', ['platz' => (string)$p['id']])
                    . '<button class="ib rot" title="Verbindung trennen" aria-label="Verbindung trennen an ' . $name . '" data-loeschen="Alle Browser dieses PCs trennen?">' . V::icon('st:papierkorb') . '</button></form>' : '') . '</span>'
                . '<span class="karten-gilt" title="Gilt jetzt an diesem PC">' . V::h(self::gilt($schutz, $aus, $knoepfe, $sp, $nach)) . '</span></div>'
                . '<div><small>Sichtschutz</small>' . $this->wahl('schutz_' . $id, ['' => 'Wie oben', 'ja' => 'An', 'nein' => 'Aus'], $regel['schutz'], 'Sichtschutz an ' . $name) . '</div>'
                . '<div><small>Aussehen</small>' . $this->wahl('aussehen_' . $id, ['' => 'Wie oben'] + Karten::AUSSEHEN_KURZ, (string)$regel['aussehen'], 'Aussehen des Sichtschutzes an ' . $name) . '</div>'
                . '<div><small>Abmelden, Aus</small><label class="check"><input type="checkbox" name="knoepfe_' . $id . '" value="1" form="' . $f . '"' . ($regel['knoepfe'] ? ' checked' : '') . ' aria-label="Schaltflächen Abmelden und Herunterfahren auf dem Sichtschutz an ' . $name . '"> zeigen</label></div>'
                . '<div><small>T2med</small><label class="check"><input type="checkbox" name="t2med_' . $id . '" value="1" form="' . $f . '"' . ($regel['t2med'] ? ' checked' : '') . ' aria-label="Anmeldung in T2med an ' . $name . '"> an</label>'
                . '<label class="check"><input type="checkbox" name="t2med_vorn_' . $id . '" value="1" form="' . $f . '"' . ($regel['t2med_vorn'] ? ' checked' : '') . ' aria-label="T2med beim Auflegen nach vorn holen an ' . $name . '"> nach vorn</label></div>'
                . '<div><small>Rechner</small>' . $this->wahl('sperren_' . $id, ['' => 'Wie oben', 'ja' => 'Sperren', 'nein' => 'Nicht'], $regel['sperren'], 'Rechner sperren an ' . $name) . '</div>'
                . '<div><small>Sperren nach Sekunden</small><input type="number" name="verzoegerung_' . $id . '" form="' . $f . '" min="0" max="' . Karten::VERZOEGERUNG_MAX . '" value="' . ($regel['verzoegerung'] ?? '') . '" placeholder="wie oben" aria-label="Sperren nach Sekunden an ' . $name . '"></div></div>';
        }
        $o .= '<div class="karten-pcs-block"><p class="muted">Je PC abweichend einstellen. Abmelden, Aus ' . V::hilfe('Zeigt auf dem Sichtschutz dieses PCs unten rechts zwei kleine Schaltflächen: „Abmelden“ meldet das Windows-Konto ab, „Herunterfahren“ schaltet den PC aus. Beides fragt vorher nach. Achtung: Nicht gespeicherte Arbeit in offenen Programmen geht dabei verloren, und jede Person am PC kann die Schaltflächen bedienen. Nur mit Sichtschutz.') . ' T2med ' . V::hilfe('Anmeldung in T2med mit der Karte an diesem PC. Wirkt nur, wenn sie oben erlaubt ist. „Nach vorn“: Beim Auflegen einer Karte holt der Agent das T2med-Fenster selbst nach vorn (auch aus der Taskleiste), damit die Anmeldung oder der Benutzerwechsel sofort beginnt. Dann springt T2med auch nach vorn, wenn gerade in einem anderen Programm gearbeitet wird.') . '</p>'
            . '<div class="karten-pcs">' . $zeilen . '</div>'
            . '<form method="post" action="/verwaltung/karten" id="' . $f . '" class="karten-speichern">' . $this->hidden('platz-regeln')
            . '<span class="muted">„Wie oben“ = allgemeine Einstellung oben. Gilt ab dem nächsten Auflegen einer Karte.</span><button class="primary">Alle PCs speichern</button></form></div>';
        return $o;
    }
}
