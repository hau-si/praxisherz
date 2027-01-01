<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/** Abschnitt „Dokumente vom Patienten“ am ausgefüllten Fragebogen: ansehen, benennen, geprüft ablegen oder verwerfen (Logik: Anlagen). */
final class AnlagenAnsicht {
    /** $ablegen: schon einem Patienten zugeordnet und Geburtsdatum geklärt; $gruen: Der Knopf ist hier der Hauptknopf der Seite (der Fragebogen selbst ist schon abgelegt). */
    public static function abschnitt(\PraxisherzModul $k, array $e, bool $ablegen, bool $gruen): string {
        $liste = Anlagen::liste($k, (string)$e['id']);
        if (!$liste) return '';
        $o = '';
        foreach ($liste as $a) { $o .= self::eins($a, $ablegen, $gruen); if ($a['stand'] === 'neu') $gruen = false; }
        $offen = array_filter($liste, static fn(array $a): bool => $a['stand'] === 'neu');
        return '<div class="fb-dokumente" id="dokumente"><h3>Dokumente vom Patienten</h3>' . $o
            . ($offen ? '<p class="muted klein">' . ($ablegen ? 'Jedes Dokument wird eine eigene PDF in der Akte, getrennt vom Fragebogen und erst nach Ihrer Prüfung.'
                : ($e['vertretung'] !== '' ? 'In die Akte geht es, sobald der Fragebogen einem Patienten zugeordnet ist.' : 'In die Akte geht es, sobald das Geburtsdatum geprüft ist.'))
                . ' Übernommen sind nur die Seiten, nicht die Datei des Patienten.'
                . (in_array('', array_column($offen, 'viren'), true) ? ' Auf Viren wird nichts geprüft, solange kein Virenschutz eingerichtet ist (Einrichtung → Sicherheit → Virenschutz).' : '') . '</p>' : '') . '</div>';
    }

    private static function umfang(array $a): string {
        $n = (int)$a['seiten'];
        $mb = (int)$a['groesse'] / 1048576;
        return ((int)$a['pdf'] === 1 && (int)$a['groesse'] === 0 ? 'PDF' : ($n === 1 ? '1 Seite' : $n . ' Seiten')) . ((int)$a['groesse'] > 0 ? ' · ' . ($mb < 0.1 ? 'unter 0,1' : str_replace('.', ',', (string)round($mb, 1))) . ' MB' : '');
    }

    private static function eins(array $a, bool $ablegen, bool $gruen): string {
        $id = (string)$a['id'];
        $marke = Anlagen::marke($a);
        $frage = $a['stand'] === 'neu' && ($marke->unklar(time()) || ($marke->unklar() && !$marke->laeuft(time())));
        $tag = match ($a['stand']) { 'wartet' => Ansicht::tag('wird geholt', 'warn'), 'neu' => Ansicht::tag($frage ? 'In T2med nachsehen' : 'zu prüfen', $frage ? 'err' : 'warn'),
            'fehlt' => Ansicht::tag($a['grund'] === 'virus' ? 'Virus gefunden' : ($a['grund'] === 'gross' ? 'zu groß' : 'nicht lesbar'), 'err'), 'abgelegt' => Ansicht::tag('in der Akte', 'ok'), default => Ansicht::tag('verworfen') };
        $wer = in_array($a['stand'], ['abgelegt', 'verworfen'], true) ? ($a['stand'] === 'abgelegt' ? 'geprüft und abgelegt ' : 'verworfen ') . Ansicht::wann((int)$a['zeit']) . ((string)$a['wer'] !== '' ? ' von ' . $a['wer'] : '') : '';
        $da = in_array($a['stand'], ['neu', 'abgelegt'], true);
        $ohne = $a['viren'] === 'ungeprueft' && $da;
        $o = '<div class="fb-dok" data-fb-dok><p class="fb-dok-kopf"><b>' . fb_h((string)$a['name']) . '</b> ' . $tag . ($ohne ? ' ' . Ansicht::tag('nicht auf Viren geprüft', 'err') : '') . '<small>' . fb_h(self::umfang($a) . ($a['viren'] === 'sauber' && $da ? ' · auf Viren geprüft' : '') . ($wer !== '' ? ' · ' . $wer : '')) . '</small></p>';
        $text = match (true) {
            $a['stand'] === 'fehlt' => Anlagen::GRUENDE[$a['grund']] ?? Anlagen::GRUENDE['unlesbar'],
            $a['stand'] === 'wartet' && ($was = Dokumentbau::fehlt((int)$a['pdf'] === 1 ? 'pdf' : 'jpg')) !== '' => 'Auf dem Praxisserver fehlt das Paket „' . $was . '“. Bitte den Admin, das Modul Fragebogen zu aktualisieren (Einrichtung → Updates).',
            $a['stand'] === 'wartet' && str_starts_with((string)$a['viren'], 'seit:') => 'Der Virenschutz des Servers antwortet gerade nicht. Das Dokument wartet bis zu ' . intdiv(Virenscan::WARTEN, 60) . ' Minuten und kommt danach ungeprüft, mit Hinweis.',
            $a['stand'] === 'wartet' && (int)$a['erstellt'] < time() - 7200 => 'Ließ sich noch nicht holen. Bitte den Admin, die Verbindung zu prüfen (Einstellungen → Briefkasten).',
            $a['stand'] === 'wartet' => 'Kommt in ein bis zwei Minuten. Danach die Seite neu laden.',
            $a['stand'] !== 'neu' => '',
            $a['grund'] === 'neu' => 'Die PDF enthielt Programmteile oder eingebettete Dateien. Praxisherz hat nur ihre Seiten übernommen.',
            str_starts_with((string)$a['grund'], 'seiten:') => 'Nicht lesbar: ' . (($n = (int)substr((string)$a['grund'], 7)) === 1 ? 'eine Seite' : $n . ' Seiten') . '. Dort steht ein Hinweis statt des Fotos.',
            default => '',
        };
        if ($ohne && $a['stand'] === 'neu') $o .= '<p class="fb-hinweis">Der Virenschutz des Servers antwortete nicht, als das Dokument kam. Übernommen sind trotzdem nur die Seiten.</p>';
        if ($text !== '') $o .= '<p class="' . ($a['stand'] === 'wartet' ? 'muted klein' : 'fb-hinweis') . '">' . fb_h($text) . '</p>';
        if ($frage) $o .= '<div class="fb-kontaktfrage" role="group" aria-label="' . \PraxisherzMarke::FRAGE . '"><p><b>' . \PraxisherzMarke::FRAGE . '</b></p><p>' . fb_h(\PraxisherzMarke::HINWEIS) . '</p><div class="fb-aktionen">'
            . Ansicht::form('anlage-nachgesehen', ['id' => $a['einladung'], 'anlage' => $id, 'stand' => $marke->kennung(), 'wahl' => 'ja'], 'inline') . '<button class="secondary mit-icon">' . Ansicht::ico('haken') . \PraxisherzMarke::JA . '</button></form>'
            . Ansicht::form('anlage-nachgesehen', ['id' => $a['einladung'], 'anlage' => $id, 'stand' => $marke->kennung(), 'wahl' => 'nein'], 'inline') . '<button class="secondary">Nein</button></form></div></div>';
        $knoepfe = '';
        if (in_array($a['stand'], ['neu', 'abgelegt'], true)) $knoepfe .= '<a class="button secondary mit-icon" href="' . fb_h(Ansicht::u('/anlage/' . $id)) . '" target="_blank" rel="noopener">' . Ansicht::ico('auge') . 'Ansehen</a>';
        if ($a['stand'] === 'neu' && $ablegen && !$frage) $knoepfe .= Ansicht::form('anlage-ablegen', ['id' => $a['einladung'], 'anlage' => $id, 'name' => $a['name']], 'inline') . '<input type="hidden" name="kontext" value="" data-fb-kontext><button class="' . ($gruen ? 'primary' : 'secondary') . ' mit-icon">'
            . Ansicht::ico('hoch') . 'Geprüft, in T2med ablegen</button></form>';
        if (in_array($a['stand'], ['neu', 'fehlt'], true) && !$frage) $knoepfe .= Ansicht::form('anlage-verwerfen', ['id' => $a['einladung'], 'anlage' => $id], 'inline') . ($a['stand'] === 'fehlt' ? '<button class="secondary mit-icon">' . Ansicht::ico('haken') . 'Erledigt</button></form>'
            : '<button class="danger" data-loeschen="„' . fb_h((string)$a['name']) . '“ verwerfen? Die Datei wird gelöscht.">Verwerfen</button></form>');
        if ($knoepfe !== '') $o .= '<div class="fb-aktionen">' . $knoepfe . '</div>';
        if ($a['stand'] === 'neu' && !$frage) $o .= '<details class="how"><summary>Bezeichnung ändern</summary>' . Ansicht::form('anlage-name', ['id' => $a['einladung'], 'anlage' => $id], 'fb-dok-name')
            . '<label>Bezeichnung in der Akte<input name="name" maxlength="' . Anlagen::NAME_MAX . '" required value="' . fb_h((string)$a['name']) . '"></label><button class="secondary">Speichern</button></form></details>';
        return $o . '</div>';
    }
}
