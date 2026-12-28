<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Internetadressen der Praxis (Einrichtung → Praxisdaten → Internet): einzige Quelle für Homepage, Impressum, Datenschutz und Terminbuchung.
 * Module lesen sie über PraxisherzModul::internet(). Führt ein Modul noch einen eigenen Wert, meldet es ihn in seiner Auskunft
 * (docs/MODULE-TOML.md, „internet“): Er wird einmal übernommen; weicht er später ab, steht das hier.
 */
final class PraxisInternet {
    public const FELDER = ['homepage' => ['Homepage', 'https://praxis-beispiel.example.org'], 'impressum' => ['Impressum', 'https://praxis-beispiel.example.org/impressum/'],
        'datenschutz' => ['Datenschutzerklärung', 'https://praxis-beispiel.example.org/datenschutz/'], 'termin' => ['Terminbuchung', 'https://termine.example.org/praxis-beispiel']];
    public const MAX = 300;
    private const SCHLUESSEL = 'praxis.internet';
    /** JSON-Liste der Module, deren Einträge übernommen sind, oder „fertig“ */
    private const UEBERNAHME = 'praxis.internet.uebernahme';

    public function __construct(private Database $db) {}

    /** @return array{homepage:string,impressum:string,datenschutz:string,termin:string} */
    public function laden(): array {
        $d = json_decode((string)$this->db->setting(self::SCHLUESSEL), true);
        $out = [];
        foreach (self::FELDER as $k => $_) $out[$k] = is_array($d) && is_string($d[$k] ?? null) && self::gueltig($d[$k]) ? $d[$k] : '';
        return $out;
    }

    /** Leer oder https-Adresse ohne Zugangsdaten, Leerzeichen und Anführungszeichen. */
    public static function gueltig(string $url): bool {
        if ($url === '') return true;
        return strlen($url) <= self::MAX && preg_match('~^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?([/?#][^\s"\'<>\\\\]*)?$~D', $url) === 1;
    }

    /** @throws Problem */
    public function speichern(array $ein): void {
        $out = [];
        foreach (self::FELDER as $k => [$name]) {
            $v = trim((string)($ein[$k] ?? ''));
            if ($v !== '' && !preg_match('~^[a-z][a-z0-9+.-]*:~i', $v)) $v = 'https://' . $v;
            if (!self::gueltig($v)) throw new Problem($name . ': bitte eine Adresse mit https:// eintragen (höchstens ' . self::MAX . ' Zeichen).', 422);
            $out[$k] = $v;
        }
        $this->ablegen($out);
        $this->db->store(self::UEBERNAHME, 'fertig');   // ab jetzt gilt, was hier steht
    }

    /** Ist die einmalige Übernahme noch offen (Praxisdaten → Internet wurde noch nie gespeichert)? */
    public function offen(): bool { return $this->db->setting(self::SCHLUESSEL) === null || $this->uebernommen() !== null; }

    /** Module, deren Einträge schon übernommen sind; null = es wird nichts mehr übernommen. @return ?list<string> */
    private function uebernommen(): ?array {
        $d = json_decode((string)$this->db->setting(self::UEBERNAHME), true);
        return is_array($d) ? array_values(array_filter($d, 'is_string')) : null;
    }

    /**
     * Einmal je Modul: Was es bisher selbst gespeichert hat, füllt hier leere Felder, sobald seine Auskunft da ist. Fehlt die Auskunft eines anderen
     * Moduls, hält das nichts auf. Sobald jemand die Adressen hier speichert, gelten nur noch diese. Liefert die übernommenen Felder.
     */
    public function uebernehmen(array $auskunft): array {
        if (!$this->offen()) return [];
        $fertig = $this->uebernommen() ?? [];
        $werte = $this->laden();
        $neu = [];
        $vorher = count($fertig);
        foreach ($auskunft as $m) {
            if ($m['auskunft'] === null || in_array($m['id'], $fertig, true)) continue;
            $fertig[] = $m['id'];
            foreach (self::FELDER as $k => $_) {
                $w = (string)($m['auskunft']['internet'][$k] ?? '');
                if ($werte[$k] === '' && $w !== '' && self::gueltig($w)) { $werte[$k] = $w; $neu[] = $k; }
            }
        }
        if (count($fertig) === $vorher) return [];
        $this->ablegen($werte);
        $this->db->store(self::UEBERNAHME, json_encode($fertig, JSON_THROW_ON_ERROR));
        return $neu;
    }

    private function ablegen(array $werte): void { $this->db->store(self::SCHLUESSEL, json_encode($werte, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)); }

    /** Module, die einen anderen Wert benutzen. @return array<string,list<array{0:string,1:string}>> Feld → [[Modul, Wert], …] */
    public function abweichend(array $auskunft): array {
        $hier = $this->laden();
        $out = [];
        foreach ($auskunft as $m) foreach (self::FELDER as $k => $_) {
            $w = (string)($m['auskunft']['internet'][$k] ?? '');
            if ($w !== '' && rtrim($w, '/') !== rtrim($hier[$k], '/')) $out[$k][] = [(string)$m['name'], $w];
        }
        return $out;
    }

    /** Karte für Einrichtung → Praxisdaten → Internet; $ein = abgelehnte Eingabe. */
    public function karte(string $csrf, array $auskunft, ?array $ein = null): string {
        $w = $ein !== null ? array_map('strval', $ein) : $this->laden();
        $ab = $this->abweichend($auskunft);
        $o = '<section class="card"><div class="kartenkopf"><h2>Internetadressen</h2>' . V::hilfe('Diese Adressen gelten für alle Module: Homepage (Online-Anfrage), Fragebogen am Handy und weitere. '
            . 'Ein Modul kann in seinen Einstellungen eine andere Adresse führen; dann steht es hier darunter.') . '</div><form method="post" action="/verwaltung/praxis">' . $csrf . '<input type="hidden" name="aktion" value="internet"><div class="form-zwei">';
        foreach (self::FELDER as $k => [$name, $beispiel]) {
            $o .= '<div>' . V::input($k, $name, 'text', (string)($w[$k] ?? ''), 'inputmode="url" maxlength="' . self::MAX . '" placeholder="' . V::h($beispiel) . '"');
            foreach ($ab[$k] ?? [] as [$modul, $wert]) $o .= '<p class="hint"><span class="tag warn">abweichend</span> <span><strong>' . V::h($modul) . '</strong> benutzt eine andere Adresse: ' . V::h($wert) . '</span></p>';
            $o .= '</div>';
        }
        return $o . '</div><button>Speichern</button></form></section>';
    }
}
