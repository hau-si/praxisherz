<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Bereich „DMP“ der Einstellungen (nur Admin): Zieltage, was zu einer Einladung gehört, und ob Praxisherz von selbst einlädt. */
final class DmpEinst extends Ansicht {
    public static function karte(\PraxisherzModul $k): string {
        $zahl = static fn(string $n, int $w, int $von, int $bis): string => '<input type="number" name="' . $n . '" value="' . $w . '" min="' . $von . '" max="' . $bis . '" inputmode="numeric" required>'; $s = DmpEinladung::vonSelbst();
        $o = self::form('dmp-einst', [], '<div class="form-zwei"><label>Reserve vor der Frist, in Praxistagen' . $zahl('abstand', max(0, min(DmpZiel::ABSTAND_MAX, (int)Einst::lesen('dmp.abstand', DmpZiel::ABSTAND))), 0, DmpZiel::ABSTAND_MAX) . '</label><label>Höchstens einladen, je Woche' . $zahl('woche', DmpEinladung::jeWoche(), 1, Uebergabe::MAX) . '</label>'
            . '<label>Verschickt, aber ohne Quittung melden nach Praxistagen' . $zahl('wartet', max(DmpDaten::WARTET[1], min(DmpDaten::WARTET[2], (int)Einst::lesen('dmp.wartet', DmpDaten::WARTET[0]))), DmpDaten::WARTET[1], DmpDaten::WARTET[2]) . '</label></div><label class="check"><input type="checkbox" name="zaehler" value="1"' . (Dmp::mitZaehler() ? ' checked' : '') . '> Zahl am Knopf „DMP“, im Menü und auf „Mein Überblick“ zeigen</label><p><button class="primary">Speichern</button></p>');
        $o .= '<div class="kartenkopf"><h3>Was zu einer Einladung gehört</h3>' . \PraxisherzModul::hilfe("Je Programm die Terminart aus dem Kalender, der Fragebogen zum Ausfüllen vorab und, wenn nötig, die Blutabnahme einige Tage vorher.\n\nWer in mehreren Programmen ist, bekommt einen Termin. Die Terminart mit Lungenfunktion geht vor, dazu kommen alle Bögen und eine Blutabnahme.\n\nIn der Nachricht steht nie, um welches Programm es geht.") . '</div>' . self::zuordnung();
        $bereit = Uebergabe::zweck($k, 'dmp') !== null; $o .= '<h3>Von selbst einladen</h3><p>' . ($s ? 'Einmal in der Woche gibt Praxisherz die nächste Gruppe an Praxis → Recall.' : 'Ausgeschaltet. Eingeladen wird nur, wenn jemand unter „DMP“ klickt.') . '</p>'
            . ($bereit ? '<p class="muted">Verschickt wird erst, wenn unter Praxis → Recall auch der Anlass „DMP-Kontrolle“ auf „von selbst“ steht. Bei wem es die letzte Gelegenheit ist, kommt zuerst dran. Wer nur zu einem Programm passen könnte, wird nie von selbst angeschrieben.</p>' . self::form('dmp-selbst', ['an' => $s ? '0' : '1'], '<button class="' . ($s ? 'secondary' : 'primary') . '" data-frage="' . ($s ? 'Ausschalten?' : 'Jede Woche einladen?') . '">' . ($s ? 'Ausschalten' : 'Einschalten') . '</button>') : '<p class="muted">Dafür bitte zuerst Praxisherz aktualisieren.</p>');
        return $o;
    }
    private static function bogen(string $pfad, int $id, string $text): string { return '<a class="dm-l dm-bogen" href="' . self::h(rtrim($pfad, '/') . '/vorlagen?id=' . $id) . '">' . self::ico('ansehen') . $text . '</a>'; }
    private static function zuordnung(): string {
        $arten = DmpEinladung::arten(); $boegen = DmpEinladung::boegen(); $pfad = array_search('fragebogen', aw_modul()->menue()['ids'], true);
        if (!$arten) return '<p class="muted">Terminarten sind nicht bekannt. Sie kommen aus dem Modul Kalender, sobald dort die Online-Terminwahl eingerichtet ist und Praxisherz aktualisiert wurde. Bis dahin geht nur die Erinnerung über Praxis → Recall hinaus, ohne Fragebogen und Blutabnahme.</p>';
        $wahl = static function (string $n, string $titel, string $leer, array $l, string $w): string { $o = '<label>' . $titel . '<select name="' . $n . '"><option value="' . ($l && is_int(array_key_first($l)) ? '0' : '') . '">' . $leer . '</option>'; foreach ($l as $id => $t) $o .= '<option value="' . self::h((string)$id) . '"' . ((string)$id === $w ? ' selected' : '') . '>' . self::h($t) . '</option>'; return $o . '</select></label>'; };
        $o = $boegen ? '' : '<p class="muted">' . ($pfad === false ? 'Fragebögen brauchen das Modul Fragebogen.' : 'Unter Fragebogen → Vorlagen ist noch kein Bogen eingeschaltet, oder Praxisherz ist dort noch nicht aktualisiert.') . '</p>'; foreach (DmpEinladung::zuordnung() as $p => $x) {
            $n = 'z[' . $p . ']'; $tage = static fn(string $f, string $t): string => '<input type="number" name="' . $n . '[' . $f . ']" value="' . $x[$f] . '" min="1" max="28" inputmode="numeric" aria-label="' . DmpStand::name($p) . ', Blutabnahme ' . $t . ' Tage vorher">';
            $o .= '<fieldset class="dm-zu"><legend>' . self::h(DmpStand::name($p)) . ($x['art'] === '' ? ' <span class="tag warn">Terminart fehlt</span>' : '') . '</legend>' . $wahl($n . '[art]', 'Terminart', 'keine', $arten, $x['art']) . $wahl($n . '[bogen]', 'Fragebogen', $boegen ? 'keiner' : 'nicht bekannt', $boegen, (string)$x['bogen']) . $wahl($n . '[vor]', 'Blutabnahme', 'keine', $arten, $x['vor'])
                . '<label class="dm-tage">Tage vorher<span>' . $tage('von', 'von') . ' bis ' . $tage('bis', 'bis') . '</span></label>' . ($pfad === false ? '' : ($x['bogen'] > 0 ? self::bogen((string)$pfad, $x['bogen'], 'Bogen durchsehen') : (($m = DmpEinladung::muster($p)) > 0 ? self::bogen((string)$pfad, $m, 'Muster durchsehen und einschalten') : ''))) . '</fieldset>';
        }
        return self::form('dmp-zuordnung', [], $o . '<p><button class="primary">Speichern</button></p>');
    }
}
