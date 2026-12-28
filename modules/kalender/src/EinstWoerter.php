<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einstellungen → Anlässe und Notfall- und Krisenwörter. */
final class EinstWoerter extends Ansicht {
    private const ANLASS_SYMBOLE = ['notiz', 'thermometer', 'lunge', 'magen', 'schmerz', 'tropfen', 'puls', 'pflaster', 'tablette', 'spritze', 'virus', 'kind', 'info'];

    /** Notfall- und Krisenwörter: ergänzen frei, entfernen mit Rückfrage. @return array{0:string, 1:string} Inhalt, Zustand */
    public static function woerter(): array {
        $o = '<p>Tippt ein Patient online eines dieser Wörter, steht sofort groß die 112 da, bei einer seelischen Krise auch die Telefonseelsorge. Bitte ärztlich prüfen.</p><div class="form-zwei">';
        foreach (Woerter::LISTEN as $was => $name) {
            $l = Woerter::liste($was);
            $o .= '<div class="kal-woerter"><h3>' . $name . '</h3><ul>';
            foreach ($l['woerter'] as $w) $o .= '<li>' . self::h((string)$w) . self::form('woerter-entfernen', ['liste' => $was, 'wort' => (string)$w], '<button class="ib rot" title="Entfernen" aria-label="' . self::h((string)$w) . ' entfernen" data-loeschen="Wirklich entfernen?">' . self::ico('schliessen') . '</button>', 'inline') . '</li>';
            $o .= '</ul>' . self::form('woerter-ergaenzen', ['liste' => $was], '<input name="woerter" maxlength="400" required autocomplete="off" placeholder="Wort oder mehrere mit Komma" aria-label="Wörter ergänzen"><button class="secondary">Ergänzen</button>', 'kal-wort-neu')
                . '<p class="muted">' . ($l['name'] !== '' ? 'Zuletzt geändert am ' . Zeit::datum(Zeit::tagVon((int)$l['zeit'])) . ', ' . Zeit::uhrVon((int)$l['zeit']) . ' von ' . self::h((string)$l['name']) : 'Wie mitgeliefert.') . '</p></div>';
        }
        $h = Online::woerterHaken();
        return [$o . '</div><p class="muted">Mehrere Wörter wie „schwanger und blutung“ zählen nur zusammen. Kleine Tippfehler erkennt die Seite von selbst.</p>', $h ? 'geprüft am ' . Zeit::datum(Zeit::tagVon($h['zeit'])) : 'noch nicht geprüft'];
    }

    /** @param list<array<string,mixed>> $arten @return array{0:string, 1:string} Inhalt, Zustand */
    public static function anlaesse(array $arten, ?\PraxisherzModul $k = null): array {
        $wahl = static function (?string $da) use ($arten): string {
            if (count($arten) < 2 && $da === null) return '';
            $o = '<select name="terminart" aria-label="Gilt für"><option value="">alle Terminarten</option>';
            foreach ($arten as $a) $o .= '<option value="' . $a['kennung'] . '"' . ($a['kennung'] === $da ? ' selected' : '') . '>' . self::h((string)$a['name']) . '</option>';
            return $o . '</select>';
        };
        $symbol = static function (string $da): string {
            $o = '<span class="kal-symbole klein" role="group" aria-label="Symbol">';
            foreach (array_unique([$da, ...self::ANLASS_SYMBOLE]) as $s) $o .= '<label title="' . self::h($s) . '"><input type="radio" name="symbol" value="' . self::h($s) . '"' . ($s === $da ? ' checked' : '') . ' aria-label="' . self::h($s) . '">' . self::ico($s) . '</label>';
            return $o . '</span>';
        };
        $boegen = Terminbogen::liste();
        // Dauer und Fragebogen: leer = wie die Terminart, kein Fragebogen. Ohne das Modul Fragebogen bleibt stehen, was gewählt war
        $mehr = static function (array $a) use ($boegen): string {
            $o = '<label>Dauer in Minuten <small class="muted">leer = wie die Terminart</small><input type="number" name="dauer" min="' . Terminarten::DAUER_MIN . '" max="' . Terminarten::DAUER_MAX . '" step="5" value="' . self::h((string)$a['dauer']) . '"></label>';
            if (!$boegen && !$a['bogen']) return $o;
            $liste = array_column($boegen, 'titel', 'id') + ($a['bogen'] ? [(int)$a['bogen'] => (string)$a['bogen_titel'] . ' (gerade nicht verfügbar)'] : []);
            $o .= '<label>Fragebogen <small class="muted">geht nach dem Vergeben per SMS hinaus</small><select name="bogen"><option value="">keiner</option>';
            foreach ($liste as $id => $t) $o .= '<option value="' . $id . '"' . ((int)$a['bogen'] === $id ? ' selected' : '') . '>' . self::h((string)$t) . '</option>';
            return $o . '</select></label>';
        };
        $woerter = Woerter::anlaesse();
        $o = '<p>Gründe zum Antippen beim Vergeben. Sie stehen nie in der SMS. Team und Patienten suchen sie über den Namen oder die Schlagwörter. Eine eigene Dauer gilt nur, wenn das Team vergibt.</p><ul class="kal-anlaesse">';
        $zahl = 0;
        foreach (Terminarten::anliegen('', false) as $a) {
            $zahl += (int)$a['aktiv'];
            $id = (int)$a['id'];
            $werte = ['id' => $id, 'name' => (string)$a['name'], 'symbol' => (string)$a['symbol'], 'terminart' => (string)$a['terminart'], 'pos' => (int)$a['pos']];
            $o .= '<li>' . self::ico((string)$a['symbol']) . '<details class="kal-anlass"><summary>' . self::h((string)$a['name']) . (($z = implode(', ', array_filter([$a['dauer'] ? $a['dauer'] . ' Min.' : '', $a['bogen'] ? 'Fragebogen' : '']))) !== '' ? ' <small class="muted">' . $z . '</small>' : '') . '</summary>' . self::form('anlass-speichern', ['id' => $id, 'aktiv' => (int)$a['aktiv']], '<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required aria-label="Anlass">' . $wahl($a['terminart'] === null ? null : (string)$a['terminart'])
                . '<label>Reihenfolge<input type="number" name="pos" min="0" max="999" value="' . (int)$a['pos'] . '"></label>' . $mehr($a) . '<label class="kal-schlagwoerter">Schlagwörter <small class="muted">wie Patienten es nennen, mit Komma</small><textarea name="woerter" rows="2" maxlength="2000">' . self::h(implode(', ', $woerter[$id] ?? [])) . '</textarea></label>' . $symbol((string)$a['symbol']) . '<button>Speichern</button>') . '</details>'
                . self::form('anlass-speichern', $werte + ['aktiv' => (int)$a['aktiv'] ? 0 : 1], '<button class="schalter' . ((int)$a['aktiv'] ? ' an' : '') . '" title="' . ((int)$a['aktiv'] ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . self::h((string)$a['name']) . ((int)$a['aktiv'] ? ' ausschalten' : ' einschalten') . '"></button>')
                . self::form('anlass-loeschen', ['id' => $id], '<button class="ib rot" title="Anlass löschen" aria-label="Anlass löschen" data-loeschen="Anlass löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</li>';
        }
        return [$o . '</ul>' . ($k ? AnlassAnsicht::einstellungen($k) : '') . self::form('anlass-speichern', ['id' => 0, 'pos' => 99], '<h3>Neuer Anlass</h3><input name="name" maxlength="60" required aria-label="Neuer Anlass">' . (count($arten) > 1 ? $wahl('') : '') . $symbol('notiz') . '<button>Hinzufügen</button>', 'kal-anlass-neu'), self::n($zahl, 'Anlass', 'Anlässe')];
    }
}
