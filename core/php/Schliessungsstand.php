<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Kommt der Urlaub überall an? (Wunsch des Nutzers 24.12.2026) Je Schließung der Stand der Telefonansage, der Homepage und des Google-Unternehmensprofils.
 * Telefon und Homepage melden in ihren Ordner der Verbindung „arbeitsplatz“ (ansagen.json, homepage.json; docs/MODUL-SCHNITTSTELLE.md, „Stand der Schließungen“),
 * Google steht im Ergebnis der letzten Übertragung. Jede Angabe wird geprüft; hier wird nur gelesen.
 *
 * Ein Eintrag gilt erst als fertig, wenn die gemeldete Fassung (Prüfwert) die jetzige ist. Solange etwas übernommen oder gesprochen wird, steht „in Arbeit“ da –
 * das ist keine Störung. „Fehlt“ heißt: Es kommt ohne Zutun nicht an.
 */
final class Schliessungsstand {
    /** So viele Praxistage vor der Schließung soll alles stehen. */
    public const TAGE = 2;
    private const MAX_BYTES = 262144;
    /** Meldungen, die älter sind, gelten als unbekannt (Modul steht oder Server war aus): kein Alarm aus altem Stand. */
    private const ALT = 3600;
    private const NAMEN = ['telefon' => 'Telefonansage', 'homepage' => 'Homepage', 'google' => 'Google'];

    /**
     * @param array<string,string> $nutzer installierte Module mit den Öffnungszeiten (Modul-ID → Name)
     * @param ?array $google Zustand der Google-Verbindung (Connections::status()['google']) oder null
     * @param ?array $fehler letzter gescheiterter Versuch des Verteilens (zeiten_fehler) oder null
     * @param array<string,string> $pfade Webpfad der Module, die diese Person öffnen darf (für „Anhören“)
     * @param list<string> $verwaltet Module bzw. „basis“, deren Einstellungen diese Person ändern darf (für „Beheben“)
     */
    public function __construct(private Zeiten $z, private string $praxis, private array $nutzer, private ?array $google = null, private ?array $fehler = null, private array $pfade = [], private array $verwaltet = [], private ?int $jetzt = null) {}

    /** Prüfwert eines Eintrags des Pakets (gleich Ansagenstand::pruef im Telefon und Zeiten::pruef in der Homepage, Test). */
    public static function pruef(array $e): string {
        $x = []; foreach (['id', 'von', 'bis', 'stunden', 'ansage', 'satz', 'hinweis', 'vertretung'] as $f) $x[] = $e[$f] ?? null;
        return substr(hash('sha256', (string)json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 0, 16);
    }

    /** @var array<string,?array> */
    private array $gelesen = [];

    /** Meldung eines Moduls: Kennung → [pruef, stand, grund]; null = noch nichts gemeldet oder veraltet. */
    private function meldung(string $modul, string $datei): ?array {
        if (array_key_exists($modul, $this->gelesen)) return $this->gelesen[$modul];
        $f = Bereiche::ordner($modul) . '/' . $datei;
        $this->gelesen[$modul] = null;
        if (!@is_file($f) || is_link($f) || (int)@filesize($f) > self::MAX_BYTES || ($this->jetzt ?? time()) - (int)@filemtime($f) > self::ALT) return null;
        $d = json_decode((string)@file_get_contents($f), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_array($d['ereignisse'] ?? null)) return null;
        $o = [];
        foreach (array_slice($d['ereignisse'], 0, 150, true) as $id => $x) {
            if (!is_array($x) || !is_string($x['pruef'] ?? null) || !in_array($x['stand'] ?? null, ['aus', 'spaeter', 'fertig', 'laeuft', 'fehlt'], true)) continue;
            $o[(string)$id] = ['pruef' => $x['pruef'], 'stand' => $x['stand'], 'grund' => is_string($x['grund'] ?? null) && preg_match('/^[a-z]{0,12}$/D', $x['grund']) ? $x['grund'] : ''];
        }
        return $this->gelesen[$modul] = $o;
    }

    private ?array $paket = null;
    /** Eintrag, wie ihn die Module bekommen. */
    private function eintrag(string $id): ?array {
        $this->paket ??= $this->z->paket($this->praxis);
        foreach ($this->paket['ereignisse'] as $e) if ($e['id'] === $id) return $e;
        return null;
    }

    /**
     * Stand einer Schließung, eine Zeile je Ziel. Ziele, die es in der Praxis nicht gibt, fehlen.
     * @return list<array{ziel:string,name:string,stand:string,text:string,link:string,hoeren:string}> stand: fertig|laeuft|spaeter|fehlt|aus|unbekannt
     */
    public function fuer(string $id): array {
        $e = $this->eintrag($id);
        if ($e === null) return [];
        $p = self::pruef($e);
        $out = [];
        foreach (['telefon' => 'ansagen.json', 'homepage' => 'homepage.json'] as $ziel => $datei) {
            if (!isset($this->nutzer[$ziel])) continue;
            $pfad = $this->pfade[$ziel] ?? '';
            $z = ['ziel' => $ziel, 'name' => self::NAMEN[$ziel], 'stand' => 'unbekannt', 'text' => 'Stand noch nicht bekannt', 'link' => '', 'hoeren' => ''];
            $m = $this->meldung($ziel, $datei)[$id] ?? null;
            if ($e[$ziel] !== true) $z = ['stand' => 'aus', 'text' => 'nicht gewählt'] + $z;
            elseif ($this->fehler !== null) $z = ['stand' => 'fehlt', 'text' => 'nicht verteilt'] + $z;
            elseif ($m !== null) {
                $stand = $m['pruef'] === $p ? $m['stand'] : 'laeuft';      // das Modul kennt noch die vorige Fassung
                $z['stand'] = $stand;
                $z['text'] = match (true) {
                    $stand === 'fertig' => $ziel === 'telefon' ? 'fertig' : 'übertragen',
                    $stand === 'laeuft' => $ziel === 'telefon' ? 'wird gesprochen …' : 'wird übertragen …',
                    $stand === 'spaeter' => 'kommt später',
                    $stand === 'aus' => $m['grund'] === 'menue' ? 'Sprachmenü ist aus' : ($m['grund'] === 'verbindung' ? 'nicht verbunden' : 'aus'),
                    $m['grund'] === 'stimme' => 'keine Stimme eingerichtet',
                    default => $ziel === 'telefon' ? 'ließ sich nicht sprechen' : 'nicht übertragen',
                };
                if ($pfad !== '' && $stand === 'fehlt' && ($ziel === 'homepage' || in_array($ziel, $this->verwaltet, true))) $z['link'] = $pfad . ($ziel === 'telefon' ? '/einstellungen?b=sprachmenue' : '/');
                if ($pfad !== '' && $ziel === 'telefon' && $stand === 'fertig') $z['hoeren'] = $pfad . '/ansage-schliessung/' . rawurlencode($id) . '.wav';
            }
            $out[] = $z;
        }
        if ($this->google !== null && ($this->google['ort'] ?? '') !== '') {
            $l = is_array($this->google['letzte'] ?? null) ? $this->google['letzte'] : null;
            $z = ['ziel' => 'google', 'name' => self::NAMEN['google'], 'stand' => 'laeuft', 'text' => 'wird übertragen …', 'link' => '', 'hoeren' => ''];
            if (($e['google'] ?? false) !== true) $z = ['stand' => 'aus', 'text' => 'nicht gewählt'] + $z;
            elseif (($this->google['special'] ?? true) !== true) $z = ['stand' => 'aus', 'text' => 'Sondertage sind aus'] + $z;
            elseif ($this->fehler !== null) $z = ['stand' => 'fehlt', 'text' => 'nicht verteilt'] + $z;
            elseif ($l !== null && ($l['ok'] ?? false) !== true) $z = ['stand' => 'fehlt', 'text' => 'nicht übertragen', 'link' => in_array('basis', $this->verwaltet, true) ? '/verwaltung/verbindungen?v=google' : ''] + $z;
            elseif ($l !== null && ($l['stand'] ?? '') === $this->paket['stand']) $z = ['stand' => 'fertig', 'text' => 'übertragen'] + $z;
            $out[] = $z;
        }
        return $out;
    }

    /** Ab wann soll alles stehen: der Tag, der TAGE Praxistage vor der Schließung liegt. */
    private function ab(array $e): string {
        $d = $e['von'];
        for ($i = 0, $n = 0; $i < 60; $i++) {
            $d = Zeiten::plus($d, -1);
            if ($this->z->offenAm($d, $e['id']) && ++$n === self::TAGE) return $d;
        }
        return Zeiten::plus($e['von'], -self::TAGE);
    }

    /**
     * Für die Startseite: Schließungen, die in höchstens zwei Praxistagen beginnen (oder laufen) und irgendwo nicht ankommen.
     * @return list<array{id:string,titel:string,text:string,link:string}>
     */
    public function offen(): array {
        $heute = Zeiten::heute();
        $out = [];
        foreach ($this->z->ereignisse() as $e) {
            if (!in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) || $e['bis'] < $heute || $e['von'] > Zeiten::plus($heute, 60) || $heute < $this->ab($e)) continue;
            $fehlt = array_values(array_filter($this->fuer($e['id']), static fn($z) => $z['stand'] === 'fehlt'));
            if (!$fehlt) continue;
            $titel = $e['art'] === 'urlaub' && $e['titel'] === '' ? 'Praxisurlaub' : Zeiten::titel($e);
            $namen = array_column($fehlt, 'name');
            $letzter = array_pop($namen);
            $out[] = ['id' => $e['id'], 'titel' => $titel . ($e['von'] > $heute ? ' ab ' . Zeiten::kurz($e['von']) : ' läuft') . ': ' . ($namen ? implode(', ', $namen) . ' und ' : '') . $letzter . (count($fehlt) === 1 ? ' fehlt' : ' fehlen'),
                'text' => ucfirst(count($fehlt) === 1 ? $fehlt[0]['text'] : implode(', ', array_map(static fn($z) => $z['name'] . ' ' . $z['text'], $fehlt))) . '.',
                'link' => count($fehlt) === 1 && $fehlt[0]['link'] !== '' ? $fehlt[0]['link'] : '/verwaltung/zeiten#k-' . $e['id']];
        }
        return $out;
    }
}
