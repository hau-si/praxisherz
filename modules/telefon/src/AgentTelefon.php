<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Telefonieren direkt im Praxisherz-Agent (Wunsch des Nutzers 23.12.2026): Der Agent meldet sich wie das Telefonfenster an der Anlage an, ohne dass ein
 * Fenster offen ist. Anfragen kommen nur über POST /agent/telefon am Zertifikats-Port (nginx, Web::agentPruefen: Zugang UND eingetragenes Zertifikat);
 * welcher Rechner fragt, sagt allein die Basis ($k->arbeitsplatz()), eine Kennung im Körper zählt nicht.
 *
 * Einschalten darf jeder am Rechner selbst, ohne Freigabe durch einen Admin (Entscheidung des Nutzers). Solche Rechner stehen in pc-selbst.json; Admins sehen
 * und entfernen sie in den Telefon-Einstellungen. Steht am Platz ein Tischtelefon, bekommt der Rechner daneben eine eigene Nebenstelle (Feld tisch):
 * Solange sie angemeldet ist, klingelt der Rechner, sonst das Tischtelefon (lib/anlage.py rechner_anwenden, lib/telefon-ereignisse Platzwechsel).
 */
final class AgentTelefon {
    private const MAX_SELBST = 40;
    private const NEU_JE_STUNDE = 10;
    private const TAGE = 90;                // so lange ungenutzt, dann fällt ein selbst eingeschalteter Rechner weg

    private static function datei(): string { return Anlage::$data . '/pc-selbst.json'; }

    private static function laden(): array {
        $d = is_file(self::datei()) ? json_decode((string)@file_get_contents(self::datei()), true) : null;
        $out = ['format' => 1, 'rechner' => [], 'neu' => []];
        foreach (is_array($d['rechner'] ?? null) ? $d['rechner'] : [] as $pc => $r) {
            if (preg_match('/^(?!-$)[A-Za-z0-9_.-]{1,64}$/D', (string)$pc) && is_array($r)) $out['rechner'][(string)$pc] = ['name' => is_string($r['name'] ?? null) ? $r['name'] : '', 'seit' => (int)($r['seit'] ?? 0), 'zuletzt' => (int)($r['zuletzt'] ?? 0)];
        }
        foreach (is_array($d['neu'] ?? null) ? $d['neu'] : [] as $z) if (is_int($z)) $out['neu'][] = $z;
        return $out;
    }

    private static function speichern(array $d): void {
        Anlage::atomar(self::datei(), (string)json_encode(['format' => 1, 'rechner' => (object)$d['rechner'], 'neu' => $d['neu']], JSON_UNESCAPED_UNICODE), 0600);
    }

    /** Selbst eingeschaltete Rechner: Kennung → {name, seit, zuletzt}. @return array<string, array{name:string,seit:int,zuletzt:int}> */
    public static function rechner(): array { return self::laden()['rechner']; }

    /** Selbst eingeschaltete Rechner: Kennung → Name (für PcTelefon::wunsch). @return array<string,string> */
    public static function wunsch(): array { return array_map(static fn(array $r): string => $r['name'], self::rechner()); }

    /** Rechner merken (neu: mit Obergrenzen) bzw. „zuletzt benutzt“ höchstens einmal am Tag nachtragen. */
    private static function merken(string $pc, string $name, int $jetzt): void {
        $da = self::rechner()[$pc] ?? null;
        if ($da && $da['name'] === $name && $jetzt - $da['zuletzt'] < 86400) return;
        Anlage::gesperrt('pcselbst', static function () use ($pc, $name, $jetzt): void {
            $d = self::laden();
            foreach ($d['rechner'] as $id => $r) if ($id !== $pc && $jetzt - $r['zuletzt'] > self::TAGE * 86400) unset($d['rechner'][$id]);
            if (!isset($d['rechner'][$pc])) {
                $d['neu'] = array_values(array_filter($d['neu'], static fn(int $z): bool => $z > $jetzt - 3600));
                if (count($d['rechner']) >= self::MAX_SELBST) throw new \InvalidArgumentException('Es sind schon ' . self::MAX_SELBST . ' Rechner als Telefon eingeschaltet. In den Telefon-Einstellungen lassen sich ungenutzte entfernen.');
                if (count($d['neu']) >= self::NEU_JE_STUNDE) throw new \InvalidArgumentException('Gerade wurden viele Rechner als Telefon eingeschaltet. Bitte in einer Stunde noch einmal versuchen.');
                $d['neu'][] = $jetzt;
            }
            $d['rechner'][$pc] = ['name' => $name, 'seit' => $d['rechner'][$pc]['seit'] ?? $jetzt, 'zuletzt' => $jetzt];
            self::speichern($d);
        });
    }

    /** Admin: selbst eingeschalteten Rechner entfernen. Seine Nebenstelle geht mit (PcTelefon::abgleichen), ein laufender Agent schaltet sich beim nächsten Lebenszeichen ab. */
    public static function entfernen(string $pc): void {
        Anlage::gesperrt('pcselbst', static function () use ($pc): void {
            $d = self::laden();
            if (!isset($d['rechner'][$pc])) throw new \InvalidArgumentException('Dieser Rechner ist nicht mehr eingeschaltet.');
            unset($d['rechner'][$pc]);
            self::speichern($d);
        });
    }

    /** Antwort auf eine Anfrage des Agents. */
    public static function antwort(\PraxisherzModul $k, array $ein, ?int $jetzt = null): array {
        $jetzt ??= time();
        $a = $k->arbeitsplatz();
        if ($a === null || ($a['erkannt'] ?? false) !== true) throw new \InvalidArgumentException(PcTelefon::NICHT_ERKANNT);
        $feld = static fn(string $f): string => is_string($ein[$f] ?? null) ? $ein[$f] : '';
        PcTelefon::abgleichen($k);
        $cfg = Anlage::laden();
        $tisch = Tischtelefon::nebenstelle($cfg, PcTelefon::tisch($cfg, $a['id']));
        $eigen = PcTelefon::nebenstellen($cfg)[$a['id']] ?? null;
        switch ($feld('action')) {
            case 'stand':
                return ['ok' => true, 'moeglich' => Anlage::eingerichtet(), 'eingeschaltet' => $eigen !== null, 'name' => $eigen !== null ? (string)$eigen['name'] : $a['name'], 'nummer' => (string)($eigen['nummer'] ?? '')]
                    + ($tisch !== null ? ['tisch' => ['nummer' => (string)$tisch['nummer'], 'name' => (string)$tisch['name']]] : []);
            case 'einschalten':
                if (!Anlage::eingerichtet()) throw new \InvalidArgumentException('Die Telefonanlage ist noch nicht eingerichtet.');
                // Vom Admin als Telefon festgelegt: steht schon in der Basis, braucht keinen eigenen Eintrag
                if (!isset(((array)(Anrufe::basisPc()['pc_telefone'] ?? []))[$a['id']])) self::merken($a['id'], $a['name'], $jetzt);
                PcTelefon::abgleichen($k, true);
                if (PcTelefon::fehler() !== '') throw new \RuntimeException(PcTelefon::fehler());
                return ['ok' => true] + PcTelefon::zugang($k, Anlage::laden(), $feld('fenster'), '', ($ein['uebernehmen'] ?? false) === true, 'agent');
            case 'da':
                if (isset(self::rechner()[$a['id']])) self::merken($a['id'], $a['name'], $jetzt);
                return ['ok' => true, 'gilt' => PcTelefon::da($k, $cfg, $feld('fenster'), true), 'eingeschaltet' => $eigen !== null];
            case 'aus':
                PcTelefon::geschlossen($feld('fenster'));
                return ['ok' => true];
            case 'telefone':
                if ($eigen === null) throw new \InvalidArgumentException('Dieser Rechner ist nicht als Telefon eingeschaltet.');
                $z = Anrufe::erreichbar($cfg);
                $liste = [];
                foreach ($cfg['nebenstellen'] ?? [] as $n) {
                    if (in_array((string)$n['nummer'], [(string)$eigen['nummer'], (string)($eigen['tisch'] ?? '')], true) || ($n['pc'] ?? '') === PcTelefon::RESERVE || ($n['tisch'] ?? '') !== '') continue;
                    $liste[] = ['nummer' => (string)$n['nummer'], 'name' => (string)$n['name'], 'frei' => in_array($z[(string)$n['nummer']] ?? 'aus', ['frei', 'um'], true)];
                }
                return ['ok' => true, 'telefone' => $liste];
            case 'nummer':      // Rückruf zu einem Eintrag der letzten Anrufer: gewählt wird am Rechner selbst
                if ($eigen === null) throw new \InvalidArgumentException('Dieser Rechner ist nicht als Telefon eingeschaltet.');
                if (Anrufer::pcAus($a['id'])) throw new \InvalidArgumentException('An diesem PC sind die letzten Anrufer ausgeschaltet.');
                $id = preg_match('/^[0-9a-f]{16}$/D', $feld('id')) ? $feld('id') : '';
                $nr = Anrufe::nummerNormal((string)(($id !== '' ? Anrufer::eintrag($k, $id) : null)['nummer'] ?? ''));
                if ($nr === null) throw new \InvalidArgumentException('Zu diesem Anruf ist keine Nummer gespeichert.');
                return ['ok' => true, 'nummer' => $nr];
        }
        throw new \InvalidArgumentException('Unbekannte Anfrage.');
    }
}
