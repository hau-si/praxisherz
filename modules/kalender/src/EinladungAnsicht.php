<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einladung auf den Seiten: Zeile am Termin („Blutabnahme fehlt“), „Fragebogen da, Termin fehlt“ unter „Bitte klären“. Warum jemand eingeladen ist, weiß der Kalender nicht. */
final class EinladungAnsicht extends Ansicht {
    /** Unter dem Termin in der Tagesliste */
    public static function zeile(array $t): string {
        if (!in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) return '';
        $kann = !empty(self::$r['kalender']); $f = ['id' => $t['id'], 'von_tag' => $t['tag']];
        $zeile = static fn(string $text, string $knoepfe = ''): string => '<small class="kal-bogen-offen" data-kal-p><span class="kal-mit-ico">' . self::ico('kalender') . '<span>' . $text . '</span></span>' . ($kann ? $knoepfe : '') . '</small>';
        if ($d = Einladung::fehltDavor($t)) return $zeile('<strong>' . self::h($d['name']) . ' fehlt</strong>, ' . Mehrere::spanneText($d['von'], $d['bis']) . ' vorher', self::form('davor-vergeben', $f, '<button class="secondary small">Termin davor vergeben</button>', 'inline') . self::form('davor-ohne', $f, '<button class="secondary small">Nicht nötig</button>', 'inline'));
        if ($t['verbund'] && ($d = Mehrere::davor($t['id'])) && in_array($d['stand'], ['gebucht', 'vorgemerkt'], true) && (($n = Zeit::abstand($d['tag'], $t['tag'])) < $d['von'] || $n > $d['bis']))
            return $zeile(self::h($d['name']) . ' am ' . Zeit::kurz($d['tag']) . ': ' . ($n > 0 ? Mehrere::abstandText($n, 'tage') . ' vorher' : 'nicht davor') . ', gewünscht ' . Mehrere::spanneText($d['von'], $d['bis']) . '.', self::form('davor-verlegen', $f, '<button class="secondary small">' . self::h($d['name']) . ' verlegen</button>', 'inline'));
        return $t['verbund'] && Mehrere::ohneHaupt($t['id']) ? $zeile('Der Termin danach ist abgesagt.') : '';
    }

    /** „Bitte klären“: je Patient, der den Fragebogen ausgefüllt, aber keinen Termin hat, eine Zeile (li) */
    public static function klaeren(\PraxisherzModul $k): string {
        $o = '';
        foreach (Einladung::ohneTermin($k) as $e) {
            $p = Einladung::patient($k, $e); $f = ['kennung' => $e['kennung']];
            $o .= '<li id="e' . substr((string)$e['kennung'], 0, 8) . '"><div><strong>Fragebogen da, Termin fehlt:</strong> ' . ($p ? self::name($p['nachname'] . ', ' . $p['vorname']) : 'nicht mehr im Verzeichnis') . ' <span class="muted">' . Zeit::kurz(Zeit::tagVon((int)$e['bogen_zeit'])) . '</span>' . ((int)$e['achtung'] ? ' <span class="tag err" data-kal-p>Warnzeichen im Fragebogen</span>' : '') . '</div><div class="kal-knoepfe">'
                . ($p && !empty(self::$r['kalender']) ? self::form('einladung-termin', $f, '<button class="small">Termin vergeben</button>', 'inline') : '') . self::form('einladung-erledigt', $f, '<button class="secondary small">Erledigt</button>', 'inline') . '</div></li>';
        }
        return $o;
    }

    /** Zeilen für Seitenleiste und Startseite, nie mit Patient. @return list<array<string,mixed>> */
    public static function hinweise(\PraxisherzModul $k, string $base): array {
        $n = count(Einladung::ohneTermin($k));
        return $n ? [['titel' => 'Fragebogen da, Termin fehlt', 'text' => $n === 1 ? '1 Patient wartet auf einen Termin' : $n . ' Patienten warten auf einen Termin', 'marke' => 'Termin', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/#klaeren']] : [];
    }
}
