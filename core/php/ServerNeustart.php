<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Neustart des Servers nach Sicherheitsupdates von Ubuntu (Einrichtung → Server → Neustart). Entscheiden, ankündigen und neu starten macht der
 * root-Dienst core/lib/praxisherz/neustart.py; hier stehen Stand, Einstellung und die Ankündigung für alle offenen Seiten.
 */
final class ServerNeustart {
    public static string $ordner = '/var/lib/praxisherz/wartung';
    public static string $unit = '/etc/systemd/system/praxisherz-neustart.timer';
    public const VERSCHIEBEN_MAX = 3;                   // gleich VERSCHIEBEN_MAX in neustart.py (Test)
    public const VORLAUF = 660;
    public const WAHL = ['sofort' => ['Sofort, mit Ankündigung (empfohlen)', 'Zu jeder Uhrzeit. Zehn Minuten vorher steht es auf allen offenen Seiten.'],
        'nachts' => ['Nur nachts', 'Zwischen 2 und 5 Uhr. Bis dahin wirken die Sicherheitsupdates noch nicht.'],
        'nie' => ['Nie von selbst, nur melden', 'Sie starten selbst neu. Praxisherz erinnert auf der Startseite und per E-Mail.']];

    public static function stand(): array {
        $d = json_decode((string)@file_get_contents(self::$ordner . '/neustart.json'), true);
        $d = is_array($d) ? $d : [];
        $nach = is_array($d['nach'] ?? null) ? ['zeit' => (int)($d['nach']['zeit'] ?? 0), 'ok' => ($d['nach']['ok'] ?? false) === true,
            'fehler' => array_values(array_filter((array)($d['nach']['fehler'] ?? []), 'is_string'))] : null;
        return ['wahl' => isset(self::WAHL[$d['einstellung'] ?? '']) ? $d['einstellung'] : 'sofort', 'noetig' => ($d['noetig'] ?? false) === true, 'sicherheit' => ($d['sicherheit'] ?? false) === true,
            'seit' => (int)($d['seit'] ?? 0), 'phase' => in_array($d['phase'] ?? '', ['angekuendigt', 'ruhig', 'laeuft'], true) ? $d['phase'] : '', 'um' => (int)($d['um'] ?? 0),
            'wartet_auf' => mb_substr((string)($d['wartet_auf'] ?? ''), 0, 80), 'verschoben' => (int)($d['verschoben'] ?? 0), 'letzter' => (int)($d['letzter'] ?? 0), 'nach' => $nach,
            'abgelehnt' => is_array($d['abgelehnt'] ?? null) && time() - (int)($d['abgelehnt']['zeit'] ?? 0) < 600 ? mb_substr((string)($d['abgelehnt']['grund'] ?? ''), 0, 80) : '',
            'trotzdem' => ($d['abgelehnt']['trotzdem'] ?? false) === true, 'prueft' => time() - (int)($d['prueft'] ?? 0) < 120];
    }

    /**
     * Was gleich passiert, für die Leiste auf allen offenen Seiten (GET /sitzung/stand, core.js): Neustart des Servers oder Update von Praxisherz.
     * @return ?array{um:int,kennung:string,titel:string,text:string}
     */
    public static function ankuendigung(?int $jetzt = null): ?array {
        $jetzt ??= time();
        $s = self::stand();
        if ($s['phase'] === 'laeuft' && $jetzt - $s['um'] < 300) return ['um' => $s['um'], 'kennung' => 'n' . $s['um'], 'titel' => 'Der Server startet jetzt neu.', 'text' => 'In etwa 3 Minuten geht es weiter.'];
        if ($s['phase'] === 'angekuendigt' && $s['um'] - $jetzt <= self::VORLAUF) {
            if ($s['wartet_auf'] !== '') return ['um' => $s['um'], 'kennung' => 'w' . $s['um'], 'titel' => 'Der Server startet gleich neu, etwa 3 Minuten.', 'text' => 'Er wartet noch auf ' . $s['wartet_auf'] . '. Bitte speichern.'];
            return ['um' => $s['um'], 'kennung' => 'n' . $s['um'], 'titel' => 'Der Server startet um ' . date('H:i', $s['um']) . ' neu, etwa 3 Minuten.', 'text' => 'Bitte speichern. Telefone gehen so lange nicht.'];
        }
        $u = json_decode((string)@file_get_contents(Updates::$state . '/status.json'), true);
        $um = is_array($u) && is_array($u['ankuendigung'] ?? null) ? (int)($u['ankuendigung']['um'] ?? 0) : 0;
        if ($um > $jetzt - 1800) return ['um' => $um, 'kennung' => 'u' . $um, 'titel' => $um > $jetzt ? 'Praxisherz spielt um ' . date('H:i', $um) . ' ein Sicherheitsupdate ein.' : 'Praxisherz spielt gerade ein Sicherheitsupdate ein.',
            'text' => 'Bitte speichern. Die Seiten sind danach einige Minuten nicht erreichbar.'];
        return null;
    }

    /** Karte auf der Seite Server → Neustart; $csrf = verstecktes Feld, $mail = Hinweis, wenn keine E-Mail ankäme (HTML). */
    public static function karte(string $csrf, string $mail = ''): string {
        $s = self::stand();
        $form = static fn(string $art, string $innen): string => '<form method="post" action="/verwaltung/neustart" class="inline">' . $csrf . '<input type="hidden" name="art" value="' . $art . '">' . $innen . '</form>';
        $o = '<section class="card" id="sicherheitsupdates"><div class="kartenkopf"><h2>Neustart nach Sicherheitsupdates</h2>' . V::hilfe('Ubuntu spielt Sicherheitsupdates von selbst ein. Manche, etwa am Kern des Systems, wirken erst nach einem Neustart. '
            . 'Praxisherz wartet, solange telefoniert oder kassiert wird oder eine Sicherung läuft, höchstens eine Stunde; danach kommt die Ankündigung im nächsten ruhigen Augenblick wieder. Von selbst höchstens einmal in 12 Stunden.') . '</div>';
        if (!is_file(self::$unit)) $o .= '<p class="error">Der Dienst dafür ist noch nicht eingerichtet. Bitte den Installer ausführen (unten auf dieser Seite).</p>';
        $jetzt = $form('sofort', '<button class="danger" data-loeschen="Jetzt neu starten?">Jetzt</button>');
        $weg = '<p class="muted small">Telefone und Notfallruf sind dann etwa 3 Minuten weg. Läuft gerade ein Telefonat oder eine Kartenzahlung, fragt Praxisherz vorher nach.</p>';
        if ($s['prueft']) $o .= '<p class="notice">Praxisherz sieht nach, ob gerade etwas läuft …</p>';
        if ($s['abgelehnt'] !== '') $o .= '<p class="error">Nicht neu gestartet: Gerade läuft ' . V::h($s['abgelehnt']) . '.' . ($s['trotzdem'] ? '' : ' Bitte später noch einmal.') . '</p>'
            . ($s['trotzdem'] ? '<p class="actions">' . $form('sofort', '<input type="hidden" name="trotzdem" value="1"><button class="danger" data-loeschen="Abbrechen und neu starten?" title="Bricht ab, was gerade läuft">Trotzdem jetzt</button>') . '</p>' : '');
        if ($s['nach'] && !$s['nach']['ok']) $o .= '<p class="error">Nach dem Neustart am ' . V::date($s['nach']['zeit']) . ' läuft etwas nicht: ' . V::h(implode(', ', $s['nach']['fehler'])) . '. Oft hilft unten „Dienste neu starten“, sonst bitte die IT-Betreuung anrufen.</p>'
            . '<p class="actions">' . $form('pruefen', '<button class="secondary">Noch einmal prüfen</button>') . '</p>';
        if ($s['phase'] === 'angekuendigt') {
            $rest = self::VERSCHIEBEN_MAX - $s['verschoben'];
            $o .= '<p><span class="tag warn">Neustart um ' . date('H:i', $s['um']) . ' Uhr</span>' . ($s['wartet_auf'] !== '' ? ' wartet noch auf ' . V::h($s['wartet_auf']) : '') . '</p><p class="actions">'
                . $jetzt . ' '
                . ($rest > 0 ? $form('verschieben', '<button class="secondary" title="Noch ' . $rest . '-mal möglich">Um 1 Stunde verschieben</button>') : '<span class="muted">Schon dreimal verschoben</span>') . '</p>' . $weg;
        } elseif ($s['phase'] === 'ruhig') {
            $o .= '<p><span class="tag warn">Neustart nötig</span> Er kommt im nächsten ruhigen Augenblick, spätestens nachts.</p><p class="actions">' . $jetzt . '</p>' . $weg;
        } elseif ($s['noetig']) {
            $o .= '<p><span class="tag ' . ($s['sicherheit'] ? 'warn' : 'opt') . '">Neustart nötig</span> ' . ($s['sicherheit'] ? 'Sicherheitsupdates wirken erst danach.' : 'Für Updates, die nicht die Sicherheit betreffen. Das eilt nicht.')
                . '</p><p class="actions">' . $jetzt . '</p>' . $weg;
        } else $o .= '<p><span class="tag ok">✓ kein Neustart nötig</span>' . ($s['nach'] && $s['nach']['ok'] ? ' <span class="muted">Zuletzt am ' . V::date($s['nach']['zeit']) . ', alle Dienste liefen wieder.</span>' : '') . '</p>';
        $o .= '<form method="post" action="/verwaltung/neustart">' . $csrf . '<input type="hidden" name="art" value="einstellung"><h3>Wann darf der Server neu starten?</h3>';
        foreach (self::WAHL as $id => [$titel, $text]) $o .= '<label class="check"><input type="radio" name="wert" value="' . $id . '"' . ($s['wahl'] === $id ? ' checked' : '') . '> <span>' . V::h($titel) . ' <small class="muted">' . V::h($text) . '</small></span></label>';
        return $o . $mail . '<p class="notice warn"><strong>Während des Neustarts sind Telefonanlage und Notfallruf etwa 3 Minuten weg.</strong> Für einen Notruf (112) dann ein Handy nehmen.</p><button>Speichern</button></form></section>';
    }

    /** Zeile für Startseite und Überblick, wenn der Admin etwas tun muss: [Titel, Text] oder null. */
    public static function offen(): ?array {
        $s = self::stand();
        if ($s['nach'] && !$s['nach']['ok']) return ['Nach dem Neustart läuft etwas nicht', implode(', ', $s['nach']['fehler'])];
        if ($s['noetig'] && $s['sicherheit'] && $s['wahl'] === 'nie') return ['Neustart des Servers nötig', 'Sicherheitsupdates von Ubuntu wirken erst danach'];
        return null;
    }
}
