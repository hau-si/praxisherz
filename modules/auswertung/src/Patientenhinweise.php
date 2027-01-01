<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Hinweise je Patient: „fehlt hier etwas?“, „geht das zusammen?“. Reine Rechnung ohne Datenbank, ohne Netz und ohne Uhr. Die Regeln stehen in den Regelpaketen (Regelwerk::hinweise setzt sie zusammen), jede mit Quelle.
 *
 * Grundsätze: Jeder Hinweis ist eine Frage. Diagnosen werden nie vorgeschlagen. Fehlt eine Angabe, bleibt die Regel still. EBM, HZV und Privat werden nie gemischt: Wer eingeschrieben ist
 * (oder es wahrscheinlich ist), bekommt keine EBM-Hinweise. Im Zweifel zählt ein Tag nicht als Kontakt, wo mindestens einer nötig ist, und doch als Kontakt, wo keiner da sein darf.
 *
 * Patient (Lieferung „hinweise“, geprüft von HinweisLieferung, dazu Angaben aus dem Patientenverzeichnis):
 *   faelle  [{q, b: ebm|hzv|goae, v, schein?, raus?, l: [[Tag, Nr. des Kontakts, Ziffern, Kontaktart?]], d: [[ICD, Sicherheit]], gesichert?}]
 *           Nr. des Kontakts ab 1; 0 = Uhrzeit unbekannt, dann bleibt „nicht nebeneinander“ still
 *           Kontaktart = persoenlich|video|telefon|angehoerige|keiner|termin (ein Termin allein ist nicht sicher und zählt wie unbekannt); gesichert = im Fall steht irgendeine gesicherte Diagnose (auch eine, die nicht mitgeliefert wird)
 *   dauer?  [[ICD, Sicherheit]] · letzte? {Ziffer: Monat oder die letzten zwei Monate} · hzv? [[Vertrag, Stand, Quartal]], Stand = aktiv (seit diesem Quartal) | vertretung
 *           (woanders eingeschrieben) | bestaetigt (Vertrag läuft, zuletzt in diesem Quartal bestätigt: nur „noch nicht da“, nie eine Frage nach Ziffern); fehlt = nicht bekannt, leer = nicht eingeschrieben · dmp? [[Programm, Quartal]]
 *   bogen? Angaben des Patienten zu Vorarzt und Vorsorge (Bogenangaben)
 *   geburt? JJJJ-MM-TT · geschlecht? m|w (oder male|female) · heim? bool · kasse_hzv? bool (die Kasse hat hier einen HZV-Vertrag)
 *   vertretung? [[Vertrag, Quartal]] (hier ist die HZV-Vertretung eingetragen) · fremd? [[Vertrag, Quartal]] (vom Modul gemerkt: war dort bei einer anderen Praxis) · fremd_hzv? [nein | Vertrag, Quartal der Angabe] (von Hand)
 * Einstellungen der Praxis:
 *   ab_quartal  ältestes Quartal, dessen Fälle vollständig mitgeliefert werden · seit  Monat JJJJ-MM, so weit reicht „letzte“ zurück
 *   icd  Anfänge der mitgelieferten Diagnosen, ['*'] = alle · qualifikationen  [Kennung], freiwillig _hzv (sonst gelten dieselben), _offen und _hzv_offen (noch nicht beantwortet), _ohne {Kennung: [Vertrag, bei dem sie nicht zählt]}, _ungewiss {Kennung: [davon noch offen]}, _zeit {Kennung: [[ab, bis]]} für die KV · gruppen  {dmp|goae_blut|goae_weg: eigene Ziffern} · aus  [Kennung der Regel]
 */
final class Patientenhinweise {
    public const ARTEN = ['vergessen', 'gestrichen', 'diagnose', 'moeglich', 'chroniker', 'hzv', 'privat'];
    public const VERSORGUNG = ['ebm' => ['ebm'], 'hzv' => ['hzv'], 'kasse' => ['ebm', 'hzv'], 'privat' => ['goae']];
    /** Was die Praxis selbst eintragen muss, damit eine Regel arbeitet. */
    private const EIGENE = ['dmp', 'goae_blut', 'goae_weg'];
    private const BRAUCHT = ['kontaktart', 'diagnosen', 'einschreibung', 'heim', 'dmp', 'qualifikation', 'goae_blut', 'goae_weg', 'zone', 'kasse', 'weg'];
    private const ZEITRAUM = ['tag', 'quartal', '4quartale', '5quartale', 'kalenderjahr', '2kalenderjahre', '3kalenderjahre', '24monate', '36monate', 'saison', 'vorsaison', 'jemals'];
    private const WENN = ['zeitraum', 'ganzer_tag', 'hat', 'hat_nicht', 'jemals_ohne', 'vorquartal_hat', 'vorquartal_ohne', 'vorher', 'vorher_ohne', 'zusammen', 'verschiedene', 'mehr_als', 'andere_als', 'alter_ab', 'alter_bis', 'alter_je_ziffer', 'nicht_wenn',
        'geschlecht', 'diagnose', 'diagnose_nicht', 'diagnose_fehlt', 'diagnose_vorher', 'diagnose_auch', 'diagnose_neu', 'diagnose_quartale_min', 'diagnose_sicherheit', 'diagnose_nicht_sicherheit', 'diagnose_zeitraum', 'diagnose_dauer', 'kontakte_min', 'kontakte_max', 'kontakte_persoenlich_min', 'kontakte_persoenlich_max', 'kontakte_gesehen_min', 'kontakte_gesehen_max', 'diagnose_arten',
        'kontakte_nur_telefon', 'quartale_mit_kontakt_min', 'quartale_mit_kontakt_max', 'quartale_mit_ziffer', 'eingeschrieben', 'kasse_mit_hzv', 'heim', 'qualifikation_fehlt', 'quartal_fertig',
        'zusatz', 'neu_hier', 'quartale_hier_min', 'quartale_hier_max', 'alter_offen', 'kontakt_ersatz', 'serie', 'alter_monate_ab', 'alter_monate_bis', 'alter_ueber_je_ziffer', 'tag_von', 'tag_bis', 'monate', 'abgerechnet_ueber', 'schein', 'grenzen', 'fremd'];
    private const TREFFER = ['andere_als', 'hat', 'zusammen', 'verschiedene', 'mehr_als', 'alter_je_ziffer', 'alter_ueber_je_ziffer', 'serie', 'grenzen'];
    /** Was in einem Teil einer Regel („teile“) stehen darf: nur, was sich ohne Treffer in diesem Quartal prüfen lässt */
    private const TEIL = ['zeitraum', 'hat_nicht', 'kontakte_persoenlich_min', 'jemals_ohne', 'vorher', 'quartale_mit_ziffer', 'alter_ab', 'alter_bis', 'diagnose', 'diagnose_auch', 'diagnose_neu', 'diagnose_nicht', 'diagnose_nicht_sicherheit', 'diagnose_sicherheit'];
    private const DIAGNOSE = ['diagnose', 'diagnose_auch', 'diagnose_nicht', 'diagnose_fehlt', 'diagnose_vorher'];
    /** „Noch nie“ sagt nur etwas, wenn die Zahlen so viele Monate zurückreichen. */
    public const JEMALS = 60;

    /** @var list<array<string,mixed>> jede Regel, wie sie in ihren Verträgen gilt (dieselbe Kennung dann mehrmals); nur was arbeitet, auch ausgeschaltete */
    private array $folge = [];
    /** @var array<string,bool> Tag|Ziffer → keine Genehmigung (ungenehmigt) */
    private array $ohneNachweis = [];
    /** @var ?array<int, array<string,mixed>> null = alle */
    private ?array $wahl = null;
    /** @var array<string,true> von der Praxis ausgeschaltet */
    private array $aus = [];
    /** @var array<int,int> Plätze in $folge: ohne bestimmte Ziffer */
    private array $immer = [];
    /** @var array<string, array<array-key, array<int,int>>> System → Ziffer → Plätze in $folge */
    private array $jeZiffer = [];
    /** @var array<string, array{0:array<int,int>, 1:array<int,bool>}> Versorgung und Einschreibung → Plätze in $folge, die gelten: ohne bestimmte Ziffer, alle */
    private array $faelle = [];
    /** @var array<string,string> Regel → Grund, warum sie bei allen Patienten still ist ('' = arbeitet) */
    private array $lage = [];
    /** @var list<string> dieses und die vier Quartale davor */
    private array $q = [];
    private string $beginn; private string $ende; private string $stichtag;
    /** @var array<string, array<string, bool>> gemerkt: Ziffer entsteht auch ohne Arztkontakt */
    private array $ohne = [];
    /** @var array<string, bool> gemerkt: Diagnosen dieser Gruppe werden mitgeliefert */
    private array $geliefertIcd = [];
    /** @var array<string, array<string, bool>> gemerkt: Ziffer steht in „letzte“ */
    private array $deckung = [];
    /** @var array<string, array<string, bool>> gemerkt: Vertrag des Patienten → Vertrag der Regel → derselbe */
    private array $paare = [];
    /** @var array<string, string> gemerkt: Vertrag → Kennung des Pakets */
    private array $staemme = [];
    /** @var array<string, array<string, bool>> gemerkt: Diagnosegruppe → Code → gehört dazu */
    private array $passend = [];
    /** Fragen, die eine Ziffer nur im Satz nennen: ohne Marke in der Liste, aber nur für Praxen, die sie benutzen */
    public const NACH = ['ebm-versorgung-pruefen' => ['03100'], 'ebm-versorgung-wieder' => ['03100']];
    /** @var array<string,true> in dieser Praxis nicht benutzte Ziffern (ZifferAus) */
    private array $zaus = [];
    /** @var array<string, bool> gemerkt: Bereich|Vertrag|Ziffer → nicht benutzt */
    private array $unbenutzt = [];
    // ---- der gerade geprüfte Patient
    /** @var array<string, array<string, list<array{0:string,1:int,2:string,3:bool,4:bool}>>> System → Ziffer → [Tag, Erfassung, Schreibweise, zählt, eigener Fall] */
    private array $z = [];
    /** @var array<string, array<string, array<int, list<string>>>> System → Tag → Erfassung → Ziffern, nur dieses Quartal, nur Fälle, die abgerechnet werden */
    private array $tage = [];
    /** @var array<string, array<string, bool>> System → Tag → sicherer Kontakt im eigenen Fall, nur dieses Quartal */
    private array $sicher = [];
    /** @var array<string, array{0:bool,1:bool,2:bool}> Quartal → [irgendetwas eingetragen, sicherer Kontakt EBM, sicherer Kontakt HZV] */
    private array $quartale = [];
    /** @var array<string, bool> Quartale mit sicherem Kontakt im eigenen Fall der KV */
    private array $eigenKv = [];
    /** @var array<string, array{0:?string,1:bool}> System|Tag|Erfassung → [Kontaktart, eigener Fall], nur dieses Quartal */
    private array $arten = [];
    private array $p = [];
    /** Verletzte Grenzen des Vertrags, als kurzer Text. @var list<string> */
    private array $saetze = [];
    /** Steht im ganzen Kalenderjahr nur ein Vertrag an den HZV-Ziffern? Sonst lässt sich eine Höchstzahl je Jahr keinem zuordnen. */
    private bool $jahrEins = true;

    /** @param array<string,mixed> $paket Regeln aus Regelwerk::regeln() @param array<string,mixed> $einst */
    public function __construct(private array $paket, private array $einst, string $quartal, string $heute) {
        if (!Quartal::gueltig($quartal)) throw new \InvalidArgumentException('Kein gültiges Quartal.');
        for ($i = 0; $i < 5; $i++) $this->q[] = Quartal::minus($quartal, $i);
        $this->beginn = Quartal::beginn($quartal); $this->ende = Quartal::ende($quartal); $this->stichtag = min($heute, $this->ende);
        foreach (self::EIGENE as $g) $this->paket['gruppen'][$g] = array_values(array_filter((array)($einst['gruppen'][$g] ?? []), 'is_string'));
        // Eine Regel arbeitet, wenn sie in einem ihrer Verträge arbeitet
        // Ausgeschaltete rechnen in roh() mit und fallen erst in fertig() weg: So ist Aus- und Einschalten nur ein Filter
        $this->aus = array_fill_keys(array_filter((array)($einst['aus'] ?? []), 'is_string'), true);
        $this->zaus = (array)($einst['ziffern_aus'] ?? []);
        foreach (Regelwerk::einzeln($paket['regeln']) as $r) {
            $k = $r['kennung']; $g = $this->grund($r, $quartal, $heute); if ($g === '') $this->folge[] = $this->vorbereiten($r);
            if ($r['an'] && isset($this->aus[$k])) $g = 'ausgeschaltet'; if (($this->lage[$k] ?? 'x') !== '') $this->lage[$k] = $g;
        }
        $this->ordnen();
    }
    /** Derselbe Rechner nur mit diesen Regeln. @param array<int,mixed> $wahl Platz (pruefwerte) → … */
    public function nur(array $wahl): self { $x = clone $this; $x->wahl = array_intersect_key($this->folge, $wahl); $x->faelle = []; return $x; }
    /**
     * Wovon es abhängt, was eine Regel für sich zu einem Patienten sagt, außer vom Patienten, vom Tag und von der Fassung des Moduls: Bleiben auch die gleich (Patienten::lauf, „basis“) und der Prüfwert, gilt weiter, was roh() dazu gerechnet hat. Ohne Tag, damit die Pakete am nächsten Tag vergleichbar sind. Lieber etwas zu viel als zu wenig.
     * @return array<int,string> Platz der Regel → Prüfwert
     */
    public function pruefwerte(): array {
        $fuer = [md5(serialize([$this->q[0], $this->paket['kein_kontakt']['ebm'] ?? [], $this->paket['letzte'], $this->paket['woerter'] ?? [], $this->einst['seit'] ?? '', $this->einst['ab_quartal'] ?? '', ($this->einst['icd'] ?? []) === ['*']]))];
        $aus = [];
        foreach ($this->folge as $n => $r) {
            $x = [$fuer, $r]; $gruppen = [];
            array_walk_recursive($r, function (mixed $w) use (&$gruppen): void {
                if (!is_string($w) || $w === '') return;
                if ($w[0] === '@') $gruppen[$w] = $this->paket['gruppen'][substr($w, 1)] ?? null; elseif (isset($this->paket['diagnosegruppen'][$w])) $gruppen[$w] = [$this->paket['diagnosegruppen'][$w], $this->gefragt($w)];
            });
            if (isset($r['wohin'])) $x[] = $this->paket['kranz'][$r['vertrag'][0]] ?? [];
            $aus[$n] = md5(serialize([$x, $gruppen]));
        }
        return $aus;
    }
    /** Welche Ziffern eines HZV-Vertrags keinen Kontakt belegen: Davon hängt bei seinen Patienten jede Regel ab. */
    public function ohneKontaktIn(string $stamm): array { return $this->paket['kein_kontakt']['hzv'][$stamm] ?? []; }
    /** Was erst fertig() ansieht und der Prüfwert deshalb nicht enthält. @return array<int,string> Platz der Regel → ausgeschaltet, Prüfwert der Genehmigungen oder ihre nicht benutzten Ziffern; nur Regeln, bei denen es etwas ausmacht */
    public function erstZumSchluss(): array {
        $quali = md5(serialize([$this->paket['qualifikationen'] ?? [], array_intersect_key($this->einst, ['qualifikationen' => 1, 'qualifikationen_offen' => 1, 'qualifikationen_zeit' => 1])]));
        return array_filter(array_map(fn(array $r): string => isset($this->aus[$r['kennung']]) ? 'aus' : (isset($r['wenn']['qualifikation_fehlt']) ? $quali : '') . $this->ziffernAus($r), $this->folge));
    }
    /** Fragt die Regel nach Ziffern, die nicht dastehen? Nur solche Fragen fallen weg, wenn die Praxis die Ziffer nicht benutzt. */
    public static function bietet(array $r): bool { return ($r['um'] ?? []) || isset($r['um_vorher']) || ($r['um_diagnose'] ?? []) || isset(self::NACH[$r['kennung'] ?? '']); }
    /** Welche nicht benutzten Ziffern diese Regel nennen könnte, als Prüfwert; '' = keine */
    private function ziffernAus(array $r): string {
        if (!$this->zaus || !self::bietet($r)) return '';
        $alle = array_unique(array_map(strval(...), [...$this->auf($r['um'] ?? []), ...$this->auf($r['um_vorher'] ?? []), ...array_keys($r['um_diagnose'] ?? []), ...(self::NACH[$r['kennung']] ?? [])])); $l = []; $v = $r['versorgung'];
        foreach ($alle as $z) if ($v === 'hzv' || $v === 'kasse' ? array_filter($r['vertrag'] ?? array_unique(array_map(static fn(string $k): string => explode('|', $k)[1], array_keys($this->zaus))), fn(string $x): bool => $this->nichtBenutzt($v, $x, $z)) : $this->nichtBenutzt($v, '', $z)) $l[] = $z;
        foreach ($r['vertrag'] ?? [] as $x) foreach ($alle as $z) if ($v === 'hzv' && $this->nichtBenutzt($v, $x, $z)) $l[] = "$x $z";
        return $l ? md5(implode(',', $l)) : '';
    }
    /** @param string $vertrag des Patienten, '' = keiner. Impfungen und was über die KV läuft (kasse) gilt bei Eingeschriebenen auch mit dem Schalter der KV */
    private function nichtBenutzt(string $versorgung, string $vertrag, string $z): bool {
        return $this->unbenutzt["$versorgung|$vertrag|$z"] ??= match ($versorgung) { 'privat' => ZifferAus::ist($this->zaus, 'goae', '', $z), 'ebm' => ZifferAus::ist($this->zaus, 'ebm', '', $z), 'hzv' => $vertrag !== '' && ZifferAus::ist($this->zaus, 'hzv', $vertrag, $z), default => ZifferAus::ist($this->zaus, 'ebm', '', $z) || $vertrag !== '' && ZifferAus::ist($this->zaus, 'hzv', $vertrag, $z) };
    }
    /** Dieselbe Frage nur mit den Ziffern, die die Praxis benutzt; null = keine übrig. @param array<string,mixed> $r @param array<string,mixed> $h @return ?array<string,mixed> */
    private function benutzte(array $r, array $h): ?array {
        $da = fn(array $l): array => array_values(array_filter($l, fn(mixed $z): bool => !$this->nichtBenutzt($r['versorgung'], $h['v'] ?? '', (string)$z)));
        if (isset(self::NACH[$r['kennung']])) return $da(self::NACH[$r['kennung']]) ? $h : null;
        $z = $da($h['ziffern']); if (count($z) === count($h['ziffern'])) return $h; if (!$z) return null;
        if (isset($h['teile'])) $h['teile'] = array_values(array_filter(array_map(static fn(array $t): array => [$t[0], $da($t[1])], $h['teile']), static fn(array $t): bool => $t[1] !== []));
        return ['ziffern' => $z, 'um' => $da($this->auf($h['um'] ?? $r['um'] ?? [])), 'voll' => $h['ziffern']] + $h;
    }
    /** Eine Regel, die eine Ziffer braucht, wird nur bei Patienten geprüft, bei denen eine davon vorkommt */
    private function ordnen(): void {
        $this->immer = $this->jeZiffer = [];
        foreach ($this->folge as $n => $r) {
            $w = $r['wenn']; $k = $r['treffer']; $x = null;
            // „zusammen“ über das Quartal hinaus zählt auch, was nur in „letzte“ steht: nicht eingrenzen
            if ($k !== '') $x = match ($k) { 'hat', 'andere_als' => [$w['hat']], 'mehr_als' => [$w[$k]['ziffern']], 'grenzen' => array_column($w[$k], 'je_ziffern'), 'serie' => [$w[$k]['erste']],
                'zusammen', 'verschiedene' => $w['zeitraum'] === 'tag' || $w['zeitraum'] === 'quartal' ? $w[$k] : null, default => [$this->je(array_map(strval(...), array_keys($w[$k])), $r['sys'])] };
            if ($x === null) $this->immer[$n] = $n; else foreach ($x as $je) foreach ($je as $s => $ziffern) foreach ($ziffern as $z) $this->jeZiffer[$s][$z][$n] = $n;
        }
    }

    /** Warum eine Regel in diesem Quartal bei allen Patienten still ist; '' = sie arbeitet. @return array<string,string> */
    public function lage(): array { return $this->lage; }

    private function grund(array $r, string $q, string $heute): string {
        if (!$r['an']) return 'ab Werk aus';
        if (($r['ab'] !== '' && $q < $r['ab']) || ($r['bis'] !== '' && $q > $r['bis'])) return 'gilt in diesem Quartal nicht';
        if ($q > ($r['geprueft_bis'] ?? $this->paket['geprueft_bis'][$r['versorgung']])) return 'für dieses Quartal noch nicht geprüft';
        if (isset($r['wenn']['quartal_fertig']) && $heute <= $this->ende) return 'erst nach dem Ende des Quartals';
        foreach ($r['braucht'] ?? [] as $b) {
            if ($b === 'zone') return 'Zone wird nicht geliefert';
            if ($b === 'einschreibung' && isset($r['wenn']['fremd']) && !array_diff($r['vertrag'], $this->einst['vertrag_ohne'] ?? [])) return 'kein Arzt der Praxis nimmt am Vertrag teil';
            if ($b === 'diagnosen' && !($this->einst['icd'] ?? [])) return 'Diagnosen werden nicht geliefert';
            if ($b === 'qualifikation' && !self::genehmigt($this->paket, $this->einst) && !array_filter($this->einst['qualifikationen_zeit'] ?? [])) return 'keine Qualifikationen eingetragen';
            if (($b === 'goae_blut' || $b === 'goae_weg') && !$this->paket['gruppen'][$b]) return 'eigene Ziffern nicht eingetragen';
        }
        // „Noch nie“ lässt sich nur sagen, wenn in der Lieferung danach gesucht wurde
        foreach (self::weit($this->paket, $r) as $z) foreach (['ebm', 'hzv'] as $b) if (!($this->deckung[$b][self::norm($z, $b)] ??= self::gedeckt($this->paket['letzte'], $z, $b))) return 'wartet auf die nächste Sicherung';
        // Eine Leistung, für die der Praxis bekanntermaßen die Genehmigung fehlt, wird nicht angesprochen
        if (isset($r['nur_mit']) && !self::hat($this->einst, $r['nur_mit'], $r['vertrag'] ?? [])) { if (!empty($this->paket['qualifikationen'][$r['nur_mit']]['erst_ja'])) return 'noch nicht als vorhanden eingetragen'; if (self::ohneGenehmigung($this->paket, $this->einst, $r['nur_mit'], $r['vertrag'] ?? [])) return 'keine Genehmigung eingetragen'; }
        return '';
    }
    /** Hat die Praxis diese Qualifikation, bei HZV-Regeln in wenigstens einem ihrer Verträge? @param list<string> $vertraege */
    private static function hat(array $einst, string $id, array $vertraege): bool {
        if (!$vertraege) return in_array($id, $einst['qualifikationen'] ?? [], true);
        return in_array($id, $einst['qualifikationen_hzv'] ?? $einst['qualifikationen'] ?? [], true) && array_diff($vertraege, $einst['qualifikationen_ohne'][$id] ?? []) !== [];
    }
    /** Fehlt sie bekanntermaßen? Solange niemand dazu geantwortet hat, nicht. @param list<string> $vertraege leer = Regel der KV */
    public static function ohneGenehmigung(array $paket, array $einst, string $id, array $vertraege): bool {
        if (self::hat($einst, $id, $vertraege) || !empty($paket['qualifikationen'][$id]['erst_ja'])) return false;
        if ($vertraege && array_intersect($vertraege, $einst['qualifikationen_ungewiss'][$id] ?? [])) return false;
        $offen = $einst[$vertraege ? 'qualifikationen_hzv_offen' : 'qualifikationen_offen'] ?? null; return $offen === null ? self::genehmigt($paket, $einst) !== [] : !in_array($id, $offen, true);
    }
    /** Eingetragene Genehmigungen ohne das, wonach erst nach einem Ja gefragt wird („erst_ja“): Wer nur ein Modul ankreuzt, sagt damit nichts über seine Genehmigungen. @return list<string> */
    public static function genehmigt(array $paket, array $einst): array { return array_values(array_filter((array)($einst['qualifikationen'] ?? []), static fn(string $q): bool => empty($paket['qualifikationen'][$q]['erst_ja']))); }

    // ---- Vorbereiten ----------------------------------------------------------------------------------------------------------

    /** Impfziffer (88… und 89…): Dort trägt der Buchstabe die Dosis und bleibt stehen. */
    public const IMPFUNG = '/^8[89]\d{3}[A-Z]$/D';
    /** Einheitliche Schreibweise: HZV ohne führende Nullen; EBM ohne den Buchstaben am Ende (Video, Heim, Nacht), außer bei Impfungen; sonst nur Großbuchstaben ohne Leerzeichen. */
    public static function norm(string $z, string $system): string {
        static $gemerkt = [];
        return $gemerkt[$system][$z] ??= (static function () use ($z, $system): string {
            $n = strtoupper(str_replace(' ', '', $z));
            if ($system === 'hzv') { $n = ltrim($n, '0'); return $n === '' ? '0' : $n; }
            return $system === 'ebm' && preg_match(self::IMPFUNG, $n) !== 1 ? (string)preg_replace('/^(\d{5})[A-Z]$/D', '$1', $n) : $n;
        })();
    }
    /** Ohne den Buchstaben einer Impfziffer. So genau kennt „letzte“ sie nur: Der Agent zählt bei der KV alle Dosen einer Impfung zusammen. */
    private static function grob(string $n): string { return preg_match(self::IMPFUNG, $n) === 1 ? substr($n, 0, 5) : $n; }
    /** Reicht „letzte“ des Pakets für diese Ziffer? Bei der KV genügt irgendeine Dosis derselben Impfung; die Zusätze V bis Z laufen nie über die HZV. Ziffern unter fünf Stellen gibt es nur in der HZV, dort deckt „01640“ auch die „1640“. */
    public static function gedeckt(array $letzte, string $z, string $system): bool {
        if ($system === 'ebm' && preg_match('/^\d{1,4}[A-Z]?$/D', $z) === 1) $system = 'hzv';
        $n = self::norm($z, $system); $grob = $system === 'ebm' || preg_match('/^8[89]\d{3}[V-Z]$/D', $n) === 1;
        foreach ($letzte as $x) { $x = self::norm((string)$x, $system); if ($x === $n || ($grob && self::grob($x) === self::grob($n))) return true; }
        return false;
    }
    /** @param list<string> $l @return list<string> Gruppen (@name) aufgelöst */
    private function auf(array $l): array {
        $aus = [];
        foreach ($l as $z) $z[0] === '@' ? array_push($aus, ...$this->paket['gruppen'][substr($z, 1)]) : $aus[] = $z;
        return $aus;
    }
    /** @return array<string, list<string>> System → Ziffern in einheitlicher Schreibweise */
    private function je(array $l, array $systeme): array {
        $aus = []; $l = $this->auf($l);
        foreach ($systeme as $s) $aus[$s] = array_values(array_unique(array_map(static fn(string $z): string => self::norm($z, $s), $l)));
        return $aus;
    }
    private function vorbereiten(array $r, bool $teil = false): array {
        $w = $r['wenn']; $r['sys'] = $sys = self::VERSORGUNG[$r['versorgung']];
        $r['weit'] = $weit = $r['versorgung'] === 'privat' ? ['goae'] : ['ebm', 'hzv'];      // „war schon“ zählt über KV und HZV, auch nach einem Wechsel
        $lang = !in_array($w['zeitraum'] ?? 'quartal', ['tag', 'quartal'], true);
        foreach (['hat', 'vorquartal_hat'] as $k) if (isset($w[$k])) $w[$k] = $this->je($w[$k], isset($w['abgerechnet_ueber']) ? [$w['abgerechnet_ueber'] === 'hzv' ? 'hzv' : 'ebm'] : $sys);
        if (isset($w['serie'])) foreach (['erste', 'letzte'] as $k) $w['serie'][$k] = $this->je($w['serie'][$k], $weit);
        foreach (['vorquartal_ohne', 'jemals_ohne'] as $k) if (isset($w[$k])) $w[$k] = $this->je($w[$k], $weit);
        if (isset($w['hat_nicht'])) $w['hat_nicht'] = $this->je($w['hat_nicht'], $lang ? $weit : $sys);
        foreach (['vorher' => 'hat', 'vorher_ohne' => 'hat_nicht'] as $k => $n) if (isset($w[$k])) { $w[$k]['dmp'] = $w[$k][$n] === ['@dmp']; $w[$k][$n] = $this->je($w[$k][$n], $k === 'vorher' ? $sys : $weit); }
        if (isset($w['zusammen'])) $w['zusammen'] = array_map(fn(array $l): array => $this->je($l, $sys), $w['zusammen']);
        if (isset($w['verschiedene'])) $w['verschiedene'] = array_map(fn(string $e): array => $this->je(explode('|', $e), $sys), $w['verschiedene']);
        if (isset($w['mehr_als'])) $w['mehr_als'] = ['ziffern' => $this->je($w['mehr_als']['ziffern'], $sys), 'weit' => $this->je($w['mehr_als']['ziffern'], $weit)] + $w['mehr_als'];
        if (isset($w['quartale_mit_ziffer'])) $w['quartale_mit_ziffer']['ziffern'] = $this->je($w['quartale_mit_ziffer']['ziffern'], $sys);
        foreach (['zusatz', 'kontakt_ersatz'] as $k) if (isset($w[$k])) $w[$k]['ziffern'] = $this->je($w[$k]['ziffern'], $sys);
        if (isset($w['grenzen'])) $w['grenzen'] = array_map(function (array $g) use ($sys): array { foreach (['ziffern', 'nicht_mit', 'nur_mit'] as $k) if (isset($g[$k])) $g['je_' . $k] = $this->je($g[$k], $sys); return $g; }, $w['grenzen']);
        if (isset($w['andere_als'])) $w['andere_als'] = array_flip([...$w['andere_als'], ...array_map('strtoupper', $this->paket['gruppen']['goae_weg'])]);
        // Fragen nach Fehlendem nur bei eigenen Fällen, nicht bei Notfall, Überweisung oder Vertretung
        $r['eigen'] = in_array($r['art'], ['vergessen', 'moeglich', 'hzv', 'chroniker'], true) || ($w['schein'] ?? '') === 'eigen';
        $r['wenn'] = $w; $r['treffer'] = array_values(array_intersect(self::TREFFER, array_keys($w)))[0] ?? '';
        // Alter, Geschlecht und Kontakte am Stichtag gleich vorweg (roh); bei einem Teil bleibt die Reihenfolge, weil die Sätze daran hängen
        $r['erst'] = $teil || isset($w['alter_offen']) || isset($w['kontakt_ersatz']) ? [] : array_intersect_key($w, ['kontakte_min' => 1, 'kontakte_max' => 1, 'geschlecht' => 1] + ($r['treffer'] === '' || $r['treffer'] === 'serie' ? ['alter_ab' => 1, 'alter_bis' => 1] : []));
        $r['offen'] = array_diff_key($w, $r['erst'], array_flip([...self::TREFFER, 'zeitraum', 'eingeschrieben', 'fremd', 'schein', 'abgerechnet_ueber', 'tag_von', 'tag_bis', 'diagnose_sicherheit', 'diagnose_dauer', 'diagnose_quartale_min', 'diagnose_nicht_sicherheit', 'diagnose_zeitraum', 'alter_offen', 'kontakt_ersatz', 'qualifikation_fehlt']));
        // Teile, für die der Praxis etwas fehlt (Gerät, Genehmigung), fallen gleich weg; jeder Teil wird für sich geprüft
        foreach ($r['teile'] ?? [] as $i => $t) if (isset($t['nur_mit']) && !self::hat($this->einst, $t['nur_mit'], $r['vertrag'] ?? [])) unset($r['teile'][$i]);
            else $r['teile'][$i] = array_intersect_key($this->vorbereiten(['wenn' => $t['wenn'], 'versorgung' => $r['versorgung'], 'art' => $r['art']], true), ['wenn' => 1, 'offen' => 1]) + $t;
        return $r;
    }

    // ---- Patient einlesen -----------------------------------------------------------------------------------------------------

    /** Welche Fälle der KV zählen als eigene bzw. als Vertretung? */
    private const VERTRETUNG = ['eigen', 'vertretung'];
    private function einlesen(array $p): void {
        $this->p = $p; $this->z = $this->tage = $this->sicher = $this->quartale = $this->eigenKv = $this->arten = [];
        foreach ((array)($p['faelle'] ?? []) as $f) {
            $s = $f['b']; $q = $f['q']; $zaehlt = ($f['raus'] ?? false) !== true; $eigen = $zaehlt && ($s !== 'ebm' || ($f['schein'] ?? '') === 'eigen'); $auch = $zaehlt && ($s !== 'ebm' || in_array($f['schein'] ?? '', self::VERTRETUNG, true));
            foreach ($f['l'] as $l) {
                [$tag, $nr, $ziffern] = $l; $art = ($l[3] ?? null) === 'termin' ? null : $l[3] ?? null; $jetzt = $q === $this->q[0]; $kontakt = $art !== null && $art !== 'keiner'; $kk = $this->keinKontakt($s, (string)($f['v'] ?? ''));
                foreach ($ziffern as $z) {
                    $n = self::norm($z, $s);
                    $this->z[$s][$n][] = [$tag, $nr, $z, $zaehlt, $eigen, $auch];
                    if ($jetzt && $zaehlt) $this->tage[$s][$tag][$nr][] = $n;
                    if ($art === null && !$kontakt && $s !== 'goae' && !$this->ohneKontakt($n, $kk)) $kontakt = true;
                }
                $this->quartale[$q] ??= [false, false, false];
                if ($ziffern || $kontakt) $this->quartale[$q][0] = true;
                if ($kontakt && $zaehlt && $s !== 'goae') $this->quartale[$q][$s === 'ebm' ? 1 : 2] = true;
                if ($kontakt && $eigen && $s === 'ebm') $this->eigenKv[$q] = true;
                if ($jetzt) {
                    if ($kontakt && $eigen) $this->sicher[$s][$tag] = true;
                    $k = "$s|$tag|$nr";
                    $this->arten[$k] = [$art ?? $this->arten[$k][0] ?? null, $eigen || ($this->arten[$k][1] ?? false)];
                }
            }
        }
    }
    /** Ziffern, die auch ohne Arztkontakt entstehen (Labor, Kosten, Kennzeichen, Briefe, Besuche der Praxisassistenz). */
    private function ohneKontakt(string $z, string $s): bool {
        if (isset($this->ohne[$s][$z])) return $this->ohne[$s][$z];
        foreach ($s === 'ebm' ? $this->paket['kein_kontakt']['ebm'] : $this->paket['kein_kontakt']['hzv'][$s] ?? [] as $a) if (str_contains($a, '?') ? fnmatch($a . '*', $z) : str_starts_with($z, $a)) return $this->ohne[$s][$z] = true;
        return $this->ohne[$s][$z] = false;
    }
    /** Welche Liste gilt: „ebm“ oder der Vertrag, wie er im Paket heißt */
    private function keinKontakt(string $s, string $v): string { return $s === 'hzv' ? $this->staemme[$v] ??= Gruppen::stamm($v) : $s; }

    /** @return list<array{kennung:string,art:string,bereich:string,wichtigkeit:int,frage:string,ziffern:list<string>,daten:list<array{0:string,1:string}>,grund:string,warum:string,quelle:string}> */
    public function fuer(array $patient): array { return $this->fertig($this->roh($patient)); }
    /**
     * Was jede Regel für sich zu diesem Patienten sagt, auch jede ausgeschaltete. Was die Regeln miteinander zu tun haben, rechnet fertig().
     * @return array<int, array<string,mixed>> Platz der Regel, aufsteigend → ziffern, daten, grund, dazu nur wenn nötig warum (sonst wie in der Regel), statt, um und teile (offene Teile), v (Vertrag des Patienten, wenn die Frage eine Ziffer nennt), weg (woran etwas Drittes träte, siehe neben), leer (keine Ziffer übrig)
     */
    public function roh(array $patient): array {
        $this->einlesen($patient);
        [$bekannt, $vertraege, $wohl, $zuletzt, $fremd, $eingetragen] = $this->einschreibung();
        // Verträge an den HZV-Ziffern dieses Quartals und des Kalenderjahrs
        $je = [[], []]; foreach ((array)($patient['faelle'] ?? []) as $f) if ($f['b'] === 'hzv' && $f['l'] && $f['q'] <= $this->q[0] && substr($f['q'], 0, 4) === substr($this->q[0], 0, 4)) { $je[1][(string)($f['v'] ?? '')] = true; if ($f['q'] === $this->q[0]) $je[0][(string)($f['v'] ?? '')] = true; }
        $belegt = array_map('strval', array_keys($je[0])); $this->jahrEins = count($je[1]) === 1;
        // Welche Regeln nach Versorgung und Einschreibung überhaupt gelten, ist bei vielen Patienten gleich
        $lage = [$bekannt, $vertraege, $wohl, array_keys($zuletzt), $belegt, isset($this->z['ebm']), isset($this->z['hzv']), isset($this->tage['goae']), $fremd, $eingetragen, ($this->p['kasse_hzv'] ?? true) !== false];
        [$wahl, $darf] = $this->faelle[serialize($lage)] ??= (function () use ($lage): array { $d = array_filter(array_map(fn(array $x): bool => $this->darf($x, ...$lage), $this->wahl ?? $this->folge)); return [array_intersect_key($this->immer, $d), $d]; })();
        $dazu = []; foreach ($this->z as $s => $l) foreach ($l as $z => $_) $dazu += $this->jeZiffer[$s][$z] ?? [];
        if ($dazu = array_intersect_key($dazu, $darf)) { $wahl += $dazu; ksort($wahl); }
        $alter = $this->alter($this->stichtag); $geschlecht = $this->geschlecht(); $tage = count($this->alleTage()); $kontakte = array_map(fn(array $x): int => $this->kontakte(['sys' => $x]), self::VERSORGUNG); $aus = [];
        foreach ($wahl as $n) {
            $r = $this->folge[$n];
            // Was für viele Regeln dasselbe ist, einmal je Patient ausgerechnet
            $e = $r['erst'];
            if (isset($e['kontakte_min']) && $kontakte[$r['versorgung']] < $e['kontakte_min'] || isset($e['kontakte_max']) && $tage > $e['kontakte_max'] || isset($e['geschlecht']) && $geschlecht !== $e['geschlecht']
                || (isset($e['alter_ab']) || isset($e['alter_bis'])) && ($alter === null || $alter < ($e['alter_ab'] ?? 0) || $alter > ($e['alter_bis'] ?? $alter))) continue;
            $this->saetze = []; if ($r['versorgung'] === 'hzv' && !$vertraege && $zuletzt && !isset($r['wenn']['grenzen']) && !isset($r['wenn']['fremd'])) $r['warum'] .= ' Die Teilnahme wurde zuletzt im ' . Quartal::name(reset($zuletzt)) . ' bestätigt.';
            $t = $this->trifft($r, $r);
            if ($t !== null && isset($r['teile'])) { $r['teile'] = array_filter($r['teile'], fn(array $x): bool => $this->trifft($r, $x) !== null); if (!$r['teile']) $t = null; else $r['um'] = array_values(array_unique(array_merge(...array_column($r['teile'], 'ziffern')))); }
            // Hausarztwechsel: Der Patient hat es schon beantwortet
            if ($t !== null && in_array($r['kennung'], Bogenangaben::WECHSEL, true) && ($v = Bogenangaben::vorarzt($this->p, Quartal::beginn($this->q[3]))) !== '') { if ($v === 'nein') $t = null; else $this->saetze[] = Bogenangaben::satz($this->p, 'vorarzt'); }
            // Ob nach einer Darmspiegelung ein Test sinnvoll ist, entscheidet der Arzt: nur dazusagen
            if ($t !== null && $r['kennung'] === 'ebm-darm-test' && ($s = Bogenangaben::satz($this->p, 'spiegelung')) !== '') $this->saetze[] = $s;
            if ($t !== null) $aus[$n] = $this->eintrag($n, $r, $t, implode(' · ', $this->saetze), isset($r['wenn']['fremd']) ? $fremd : $vertraege);
        }
        return $aus;
    }
    /** Gilt die Regel nach Versorgung, Vertrag und Einschreibung? @param array<string,mixed> $r @param list<string> $vertraege @param list<array-key> $zuletzt @param list<string> $belegt @param list<string> $fremd Vertrag, in dem der Patient bei einer anderen Praxis eingeschrieben ist @param list<string> $eingetragen Verträge, in denen hier die HZV-Vertretung eingetragen ist */
    private function darf(array $r, bool $bekannt, array $vertraege, bool $wohl, array $zuletzt, array $belegt, bool $ebm, bool $hzv, bool $goae, array $fremd, array $eingetragen, bool $kasse): bool {
        // HZV bei einer anderen Praxis: „aktiv“ = die Vertretung ist in T2med eingetragen (das sagt der Agent, oder es gibt im Quartal schon einen Fall dieses Vertrags), sonst „fehlt“
        if (isset($r['wenn']['fremd'])) return count($fremd) === 1 && $this->passt($r, $fremd) && ($r['versorgung'] === 'hzv' ? $hzv && $this->passt($r, $belegt)
            : $ebm && $kasse && ($r['wenn']['fremd'] === 'aktiv') === ($this->passt($r, $belegt) || $this->passt($r, $eingetragen)));
        $w = $r['wenn']; $ein = !isset($w['eingeschrieben']) || $bekannt && $w['eingeschrieben'] === (bool)$vertraege && ($vertraege || !$wohl); $teil = $vertraege ?: ($r['art'] === 'hzv' && isset($w['kontakte_max']) ? $zuletzt : []);
        return match ($r['versorgung']) {
            'privat' => $goae,
            // Grenzen betreffen nur, was abgerechnet ist: Dafür zählt der Vertrag an der Ziffer, auch bei Vertretung ohne eigene Einschreibung
            'hzv' => isset($w['grenzen']) ? count($belegt) === 1 && $this->passt($r, $belegt) : $bekannt && count($teil) === 1 && ($r['vertrag'] ?? []) && $this->passt($r, $teil),
            'ebm' => (isset($w['eingeschrieben']) ? $ein : !$vertraege && !$wohl) && $ebm && $this->passt($r, $vertraege) && (!isset($r['wohin']) || count($vertraege) === 1),
            default => ($ebm || $hzv || $vertraege) && $ein && $this->passt($r, $vertraege),
        };
    }
    /** Der Hinweis dieser einen Regel zum Patienten. @param list<array{0:string,1:int,2:string}> $t @return array<string,mixed> */
    private function eintrag(int $n, array $r, array $t, string $saetze, array $vertraege): array {
        $warum = $this->folge[$n]['warum'];
        $daten = []; foreach ($t as $x) $daten[$x[0] . '|' . $x[2]] = [$x[0], $x[2]];
        ksort($daten); $daten = array_values($daten);
        $ziffern = $r['um'] ?? array_values(array_unique(array_column($daten, 1)));
        // Ziffern, die es nur zu einer Grundkrankheit gibt: nur die nennen, zu denen eine gesicherte Diagnose dasteht
        $dauer = isset($r['wenn']['diagnose_dauer']); $belegt = fn(array $gruppen): bool => !array_filter($gruppen, fn(string $g): bool => $this->codes([$g], $dauer) === []); $grund = implode(' · ', array_filter([$this->weshalb($r), $saetze])); if (isset($r['wohin'])) $grund = $this->wohin($r['vertrag'][0], $t);
        if (isset($r['um_vorher'])) {
            [$z, $grund] = $this->zuletzt($r, $grund);
            if (!isset($r['um'])) $ziffern = [$z];
            if (isset($r['um_diagnose'][$z]) && !$belegt($r['um_diagnose'][$z])) $r['warum'] .= ' Zur ' . $z . ' steht zurzeit keine passende Grundkrankheit gesichert in der Akte.';
        } else foreach ($r['um_diagnose'] ?? [] as $z => $gruppen) if ($belegt($gruppen)) $ziffern[] = (string)$z;
        $weg = []; foreach ($r['statt'] ?? [] as $v => $l) if (array_filter($vertraege, fn(string $ist): bool => $this->gleicher($ist, (string)$v))) array_push($weg, ...self::hzvNorm($l));
        return ['ziffern' => $ziffern, 'daten' => $daten, 'grund' => $grund] + ($r['warum'] !== $warum ? ['warum' => $r['warum']] : []) + (($s = $this->statt($r, $vertraege)) ? ['statt' => $s] : []) + (isset($r['teile']) ? ['um' => $r['um'], 'teile' => array_map(static fn(array $x): array => [$x['name'], $x['ziffern']], array_values($r['teile']))] : []) + (count($vertraege) === 1 && in_array($r['versorgung'], ['hzv', 'kasse'], true) && self::bietet($r) ? ['v' => (string)reset($vertraege)] : []) + ($weg ? ['weg' => $weg] : []) + (isset($r['um_diagnose']) && !$ziffern ? ['leer' => true] : [])
            // Der Patient hat keinen eigenen Vertrag hier: Um welchen es geht, sagt die Regel (Quelle, Name, Betrag)
            + (isset($r['wenn']['fremd']) ? ['fuer' => (string)$r['vertrag'][0]] : []);
    }
    /** Aus dem, was die Regeln für sich sagen, die Liste für den Patienten: ohne ausgeschaltete, ohne Ziffern, die die Praxis nicht benutzt, ohne was in einer anderen Frage steckt, das Wichtigste zuerst. Braucht den Patienten nicht. @param array<int, array<string,mixed>> $roh aus roh() @return list<array<string,mixed>> wie fuer() */
    public function fertig(array $roh): array {
        // Dieselbe Regel aus zwei Verträgen: die spätere, an der Stelle der ersten
        $aus = []; foreach ($roh as $n => $h) {
            $r = $this->folge[$n]; $k = $r['kennung']; if (isset($this->aus[$k])) continue;
            // Ob eine Genehmigung fehlt, ändert sich mit den Angaben der Praxis, nicht mit dem Patienten: erst hier ansehen
            if (isset($r['wenn']['qualifikation_fehlt'])) { if (!($h['daten'] = array_values(array_filter($h['daten'], fn(array $x): bool => $this->ohneNachweis[$x[0] . '|' . $x[1]] ??= $this->ungenehmigt($x[0], $x[1]))))) continue; $h['ziffern'] = array_values(array_unique(array_column($h['daten'], 1))); }
            if ($this->zaus && self::bietet($r) && ($h = $this->benutzte($r, $h)) === null) continue;
            if (isset($h['teile'])) $h['grund'] .= ($h['grund'] !== '' ? ' · ' : '') . 'offen: ' . implode(', ', array_unique(array_map(static fn(array $x): string => $x[0] . ' (' . implode(', ', $x[1]) . ')', $h['teile'])));
            $aus[$k] = $h + ['n' => $n];
        }
        foreach ($aus as $k => $h) { $r = $this->folge[$h['n']]; foreach ($r['unter'] ?? [] as $o) if (isset($aus[$o]) && (!isset($r['wenn']['grenzen']) || self::enthalten($h['daten'], $aus[$o]['daten']))) { unset($aus[$k]); break; } }
        $liste = [];
        foreach ($aus as $h) {
            if (isset($h['leer'])) continue;
            $r = $this->folge[$h['n']];
            $liste[] = ['kennung' => $r['kennung'], 'art' => $r['art'], 'bereich' => $r['bereich'], 'wichtigkeit' => $r['wichtigkeit'], 'frage' => $r['frage'], 'ziffern' => $h['ziffern'], 'daten' => $h['daten'], 'grund' => $h['grund'], 'warum' => $h['warum'] ?? $r['warum'], 'quelle' => $r['quelle']] + (isset($h['statt']) ? ['statt' => $h['statt']] : []) + (isset($h['voll']) ? ['voll' => $h['voll']] : []) + (isset($h['fuer']) ? ['fuer' => $h['fuer']] : []);
        }
        if (count($liste) < 2) return $liste;
        $liste = $this->neben($liste, $aus);
        // Wichtiges zuerst, dann das Neueste
        usort($liste, static fn(array $a, array $b): int => [$a['wichtigkeit'], $b['daten'] ? end($b['daten'])[0] : '', $a['kennung']] <=> [$b['wichtigkeit'], $a['daten'] ? end($a['daten'])[0] : '', $b['kennung']]);
        return $liste;
    }

    /** Fehlt für diese KV-Ziffer an diesem Tag eine Genehmigung? Jede Leistung an ihrem eigenen Tag: Eine Genehmigung kann mitten im Quartal beginnen oder enden */
    private function ungenehmigt(string $tag, string $ziffer): bool {
        foreach ($this->paket['qualifikationen'] as $id => $x) if (in_array(self::norm($ziffer, 'ebm'), array_map('strval', $x['ziffern']), true) && !in_array($id, $this->einst['qualifikationen_offen'] ?? [], true)) {
            $l = $this->einst['qualifikationen_zeit'][$id] ?? null; if ($l === null ? !in_array($id, $this->einst['qualifikationen'], true) : !array_filter($l, static fn(array $z): bool => $z[0] <= $tag && ($z[1] === '' || $z[1] >= $tag))) return true;
        }
        return false;
    }
    /** Nennt der andere Hinweis schon jeden dieser Einträge? */
    private static function enthalten(array $l, array $andere): bool { $s = static fn(array $x): string => $x[0] . '|' . $x[1]; return !array_diff(array_map($s, $l), array_map($s, $andere)); }
    /** Fragt eine Regel nach einer Ziffer, an deren Stelle nach einer anderen offenen Frage etwas Drittes träte, gehört sie „neben“ diese und wartet, bis sie erledigt ist: Beides zusammen gäbe es nicht. */
    private function neben(array $liste, array $aus): array {
        $weg = array_filter(array_map(static fn(array $h): ?array => $h['weg'] ?? null, $aus)); if (!$weg) return $liste;
        $um = []; foreach ($aus as $k => $h) $um[$k] = self::hzvNorm($this->auf($h['um'] ?? $this->folge[$h['n']]['um'] ?? []));
        foreach ($liste as &$x) foreach ($weg as $k => $l) if ($k !== $x['kennung'] && ($um[$x['kennung']] ?? []) && !array_diff($um[$x['kennung']], $l) && !($um[$k] && isset($weg[$x['kennung']]) && !array_diff($um[$k], $weg[$x['kennung']]))) $x['neben'][] = (string)$k;
        return $liste;
    }
    /** @return list<string> */
    private static function hzvNorm(array $l): array { return array_map(static fn(string $z): string => self::norm($z, 'hzv'), array_map(strval(...), array_values($l))); }
    /** Ziffern dieses Quartals, an deren Stelle die gefragte träte („statt“ je Vertrag): Beim Betrag zählt nur der Unterschied. @return list<string> */
    private function statt(array $r, array $vertraege): array {
        $aus = [];
        foreach ($r['statt'] ?? [] as $v => $l) if (array_filter($vertraege, fn(string $ist): bool => $this->gleicher($ist, (string)$v)))
            foreach ($l as $z) if (array_filter($this->z['hzv'][self::norm($z, 'hzv')] ?? [], fn(array $e): bool => $e[0] >= $this->beginn && $e[0] <= Quartal::ende($this->q[0]))) $aus[] = $z;
        return $aus;
    }
    /** Wohin Ziffern der KV laut Ziffernkranz gehören: „in der Pauschale: 01435 · über die HZV: 01411 (dort 1410)“. @param list<array{0:string,1:int,2:string}> $treffer */
    private function wohin(string $vertrag, array $treffer): string {
        return self::kranzText($this->paket['kranz'][$vertrag] ?? [], array_column($treffer, 2));
    }
    /** Was davon steckt in der Pauschale, was hat in der HZV eine eigene Ziffer? @param array<string, array<string,mixed>> $kranz Pakete::kranz()['ziffern'] @param list<string> $ziffern */
    public static function kranzText(array $kranz, array $ziffern): string {
        $je = [];
        foreach ($ziffern as $x) {
            $z = strtoupper(str_replace(' ', '', (string)$x)); if (($k = $kranz[$z] ?? $kranz[self::norm($z, 'ebm')] ?? null) === null) continue;
            $l = (array)($k['hzv'] ?? []); $mit = isset($k['mit']) ? ' mit ' . $k['mit'] : ''; $dort = implode(' oder ', $l) . $mit;
            // Heißt sie in der HZV genauso, steht sie nur einmal da; nennen die Quellen verschiedene Plätze, stehen beide da
            $selbst = (bool)array_filter($l, static fn(string $h): bool => ltrim($h, '0') === ltrim($z, '0'));
            [$text, $wo] = isset($k['strittig']) ? ['gehört zur HZV, die Quellen nennen Verschiedenes', $z . ' (' . ($l ? $dort : ($k['art'] === 'zuschlag' ? 'Zuschlag' : 'Pauschale')) . ' oder ' . $k['strittig'] . ')']
                : match ($k['art']) { 'pauschale' => ['in der Pauschale', $z], 'zuschlag' => ['mit einem Zuschlag abgegolten', $z], 'enthalten' => ["in der $dort enthalten", $z], default => ['über die HZV', $selbst ? $dort : "$z (dort $dort)"] };
            $je[$text][$z] = $wo;
        }
        ksort($je); return implode(' · ', array_map(static fn(string $t, array $l): string => $t . ': ' . implode(', ', $l), array_keys($je), $je));
    }
    /**
     * Grenzen eines Vertrags: höchstens so oft, nicht nebeneinander, nur neben etwas anderem; am Tag, im Quartal oder im Kalenderjahr. Alle verletzten zusammen sind ein Hinweis, der Grund nennt jede einzeln.
     * @return list<array{0:string,1:int,2:string}>
     */
    private function grenzen(array $grenzen, bool $eigen): array {
        $aus = []; $zeit = ['tag' => 'am Tag', 'quartal' => 'im Quartal', 'kalenderjahr' => 'im Kalenderjahr']; $oder = static fn(array $l): string => count($l) > 1 ? implode(', ', array_slice($l, 0, -1)) . ' oder ' . end($l) : $l[0];
        foreach ($grenzen as $g) {
            if ($g['je'] === 'kalenderjahr' && !$this->jahrEins) continue;
            $a = $this->jetzt($g['je_ziffern'], $eigen); if (!$a) continue;
            $weg = [];
            if (isset($g['hoechstens'])) {
                if ($g['je'] === 'tag') { $je = []; foreach ($a as $x) $je[$x[0]][] = $x; foreach ($je as $l) if (count($l) > $g['hoechstens']) array_push($weg, ...$l); }
                elseif (count($l = $g['je'] === 'quartal' ? $a : $this->zwischen($g['je_ziffern'], $this->fenster($g['je'])[0], false)) > $g['hoechstens']) $weg = $l;
                $satz = implode(' und ', $g['ziffern']) . (count($g['ziffern']) > 1 ? ' zusammen' : '') . ' höchstens ' . $g['hoechstens'] . '-mal ' . $zeit[$g['je']];
            } else {
                $nur = isset($g['nur_mit']); $da = $this->jetzt($g['je_nur_mit'] ?? $g['je_nicht_mit'], $eigen); $sys = array_key_first($g['je_ziffern']);
                foreach ($a as $x) {
                    // Dieselbe Ziffer zweimal ist kein „nebeneinander“
                    $n = array_filter($da, static fn(array $y): bool => ($g['je'] !== 'tag' || $y[0] === $x[0]) && self::norm($y[2], $sys) !== self::norm($x[2], $sys));
                    if ($nur ? !$n : (bool)$n) array_push($weg, $x, ...($nur ? [] : array_values($n)));
                }
                $satz = $g['ziffern'] === ($g['nicht_mit'] ?? []) ? implode(', ', $g['ziffern']) . ' nicht zusammen ' . $zeit[$g['je']] : $oder($g['ziffern']) . ($nur ? ' nur zusammen mit ' . $oder($g['nur_mit']) : ' nicht neben ' . $oder($g['nicht_mit'])) . ' ' . $zeit[$g['je']];
            }
            if ($weg) { array_push($aus, ...$weg); $this->saetze[] = $satz . (isset($g['ausser']) ? ' (' . $g['ausser'] . ')' : ''); }
        }
        return $aus;
    }
    /** Welche der Ziffern stand in den drei Quartalen davor zuletzt? @return array{0:string, 1:string} Ziffer in der Schreibweise des Pakets, Grund */
    private function zuletzt(array $r, string $grund): array {
        $ziffer = $tag = '';
        foreach ($this->auf($r['um_vorher']) as $x) foreach ($r['sys'] as $s) foreach ($this->z[$s][self::norm($x, $s)] ?? [] as $e) if ($e[3] && $e[0] > $tag && $e[0] < $this->beginn && $e[0] >= Quartal::beginn($this->q[3])) [$ziffer, $tag] = [$x, $e[0]];
        $t = ['zuletzt ' . $ziffer . ' im ' . Quartal::name(Quartal::vom($tag))];
        if (isset($r['wenn']['kontakte_max'])) $t[] = ($n = $r['wenn']['kontakte_max'] + 1 - count($this->alleTage())) === 1 ? 'noch 1 Kontakt nötig' : "noch $n Kontakte nötig";
        if ($grund !== '') $t[] = $grund;
        return [$ziffer, implode(' · ', $t)];
    }
    /** Nennt die Regel Verträge, muss der Patient in einem davon eingeschrieben sein. */
    private function passt(array $r, array $vertraege): bool {
        if (!($r['vertrag'] ?? [])) return true;
        foreach ($vertraege as $ist) foreach ($r['vertrag'] as $soll) if ($this->gleicher((string)$ist, $soll)) return true;
        return false;
    }
    private function gleicher(string $ist, string $soll): bool { return $this->paare[$ist][$soll] ??= self::vertrag($ist, $soll); }
    public static function vertrag(string $ist, string $soll): bool { $v = Gruppen::stamm($ist); return $v === $soll || ($v === Gruppen::ohneFassung($ist) && str_starts_with($ist, $soll . '_')); }
    /**
     * Vertretungspatienten: Laut T2med hier eingeschrieben („aktiv“) geht immer vor. Sonst gilt die Angabe von Hand (fremd_hzv: [nein | Vertrag, Quartal der Angabe]) ab ihrem Quartal, bis T2med in einem
     * späteren Quartal wieder eine andere Praxis nennt. Dieselbe Reihenfolge wie Symbole::handZaehlt in der Basis.
     * @return array{0:bool,1:list<string>,2:bool,3:array<string,string>,4:list<string>,5:list<string>} bekannt, sichere Verträge in diesem Quartal, wahrscheinlich eingeschrieben (woanders, nur früher bestätigt oder
     *         HZV-Ziffer in den letzten vier Quartalen, obwohl keine Einschreibung bekannt ist), früher bestätigte Verträge mit ihrem Quartal, Vertrag bei einer anderen Praxis in diesem Quartal, hier eingetragene HZV-Vertretung in diesem Quartal
     */
    private function einschreibung(): array {
        $jetzt = $this->q[0]; $bekannt = is_array($this->p['hzv'] ?? null); $v = $zuletzt = $fremd = $da = []; $wohl = false; [$hand, $ab] = $this->p['fremd_hzv'] ?? ['', ''];
        foreach ((array)($this->p['vertretung'] ?? []) as [$name, $q]) if ($q === $jetzt) $da[$name] = true;
        foreach ((array)($this->p['fremd'] ?? []) as [$name, $q]) if ($q === $jetzt) $fremd[$name] = true;
        foreach ($bekannt ? $this->p['hzv'] : [] as [$name, $stand, $q]) if ($q <= $jetzt) { if ($stand === 'aktiv') $v[$name] = true; elseif ($stand === 'bestaetigt') $zuletzt[$name] = $q; elseif ($q === $jetzt) $fremd[$name] = true; else $wohl = true; }
        $da = array_map('strval', array_keys($da));
        if ($hand !== '' && !$v && $ab <= $jetzt && ($ab === $jetzt || !$fremd)) { if ($hand !== 'nein') return [true, [], true, [], [$hand], $da]; $fremd = []; $wohl = false; }
        $wohl = $wohl || $fremd || $zuletzt; $ab = $bekannt ? $jetzt : $this->q[3];
        if (!$v) foreach ((array)($this->p['faelle'] ?? []) as $f) if ($f['b'] === 'hzv' && $f['l'] && $f['q'] >= $ab && $f['q'] <= $jetzt) $wohl = true;
        return [$bekannt, array_map('strval', array_keys($v)), $wohl, $zuletzt, $v ? [] : array_map('strval', array_keys($fremd)), $da];
    }

    // ---- Bedingungen ----------------------------------------------------------------------------------------------------------

    /** Treffer der Regel; null = trifft nicht zu oder ist nicht prüfbar. @return ?list<array{0:string,1:int,2:string}> */
    private function trifft(array $r, array $teil): ?array {
        $w = $teil['wenn'];
        // Erst das Billige: ohne die Ziffer dieses Quartals ist die Regel erledigt
        $treffer = [];
        if ($r['treffer'] !== '' && isset($w[$r['treffer']])) { $treffer = $this->treffer($r['treffer'], $w, $r); if (!$treffer) return null; }
        foreach (['tag_von' => 1, 'tag_bis' => -1] as $k => $x) if (isset($w[$k])) { $treffer = array_values(array_filter($treffer, static fn(array $t): bool => ($t[0] <=> $w[$k]) !== -$x)); if (!$treffer) return null; }
        if (isset($w['hat_nicht']) && ($w['zeitraum'] ?? '') === 'tag') { $treffer = array_values(array_filter($treffer, fn(array $x): bool => !$this->amTag($w['hat_nicht'], $x[0]))); if (!$treffer) return null; }
        foreach ($teil['offen'] as $k => $v) if ($this->gilt($k, $v, $w, $r, $treffer) !== true) return null;
        return $treffer;
    }

    /** Eine Bedingung: true, false oder null (nicht prüfbar). */
    private function gilt(string $k, mixed $v, array $w, array $r, array $treffer): ?bool {
        $am = isset($w['serie']) ? [] : array_column($treffer, 0);      // Alter am Tag der Leistung; bei einer begonnenen Impfserie heute
        return match ($k) {
            'hat_nicht' => $w['zeitraum'] === 'tag' ? true : $this->ohne($v, $w['zeitraum']),
            'jemals_ohne' => $this->ohne($v, 'jemals'),
            'vorquartal_hat' => $this->stand($v, Quartal::beginn($this->q[1]), Quartal::ende($this->q[1])),
            'vorquartal_ohne' => $this->fehlt($v, Quartal::beginn($this->q[1]), Quartal::ende($this->q[1])),
            'vorher' => $v['dmp'] ? $this->dmp($v['hat'], !empty($v['mit_laufend'])) : ($v['zeitraum'] === 'vorsaison' ? $this->stand($v['hat'], ...$this->fenster('vorsaison')) : $this->stand($v['hat'], Quartal::beginn($this->q[$v['zeitraum'] === '5quartale' ? 4 : 3]), empty($v['mit_laufend']) ? Quartal::ende($this->q[1]) : $this->ende)),
            'vorher_ohne' => $v['dmp'] ? $this->nicht($this->dmp($v['hat_nicht'], true)) : $this->ohne($v['hat_nicht'], $v['zeitraum']),
            'alter_ab' => ($a = $this->alter($am ? min($am) : $this->stichtag)) === null ? (isset($w['alter_offen']) ? true : null) : $a >= $v,
            'alter_bis' => ($a = $this->alter($am ? max($am) : $this->stichtag)) === null ? null : $a <= $v,
            'alter_monate_ab' => ($a = $this->monate($am ? min($am) : $this->stichtag)) === null ? null : $a >= $v,
            'alter_monate_bis' => ($a = $this->monate($am ? max($am) : $this->stichtag)) === null ? null : $a <= $v,
            'monate' => in_array((int)substr($this->stichtag, 5, 2), $v, true),
            'geschlecht' => ($g = $this->geschlecht()) === null ? null : $g === $v,
            'nicht_wenn' => $this->nichtWenn($v, $treffer),
            'kontakte_min' => $this->kontakte($r) + $this->ersatz($w['kontakt_ersatz'] ?? null) >= $v,
            'kontakte_max' => count($this->alleTage()) <= $v,
            'kontakte_persoenlich_min' => $this->persoenlich($r, true) >= $v,
            'kontakte_persoenlich_max' => ($n = $this->persoenlich($r, false)) === null ? null : $n <= $v,
            'kontakte_gesehen_min' => $this->persoenlich($r, true, ['persoenlich', 'video']) >= $v,
            'kontakte_gesehen_max' => ($n = $this->persoenlich($r, false, ['persoenlich', 'video'])) === null ? null : $n <= $v,
            'kontakte_nur_telefon' => $this->nurTelefon($r) === $v,
            'quartale_mit_kontakt_min' => $this->quartaleMit($r, true) >= $v,
            'quartale_mit_kontakt_max' => $this->geliefert(Quartal::beginn($this->q[3])) ? $this->quartaleMit($r, false) <= $v : null,
            'quartale_mit_ziffer' => ($n = count(array_filter(array_slice($this->q, 0, $v['quartale'] ?? 5), fn(string $q): bool => $this->stand($v['ziffern'], Quartal::beginn($q), Quartal::ende($q))))) >= ($v['min'] ?? 0) && $n <= ($v['max'] ?? 5),
            'zusatz' => $this->zusatz($v) === $v['wie'],
            'neu_hier' => ($x = $this->neuHier()) === null ? null : $x === $v,
            'quartale_hier_min', 'quartale_hier_max' => $this->hierSeit($v, $k === 'quartale_hier_min'),
            'kasse_mit_hzv' => isset($this->p['kasse_hzv']) ? $this->p['kasse_hzv'] === $v : null,
            'heim' => isset($this->p['heim']) ? $this->p['heim'] === $v : null,
            'diagnose' => isset($w['diagnose_dauer']) ? ($this->steht($v, 'G', [], true) ? true : ($this->gefragt($v) ? false : null)) : (isset($w['diagnose_quartale_min']) ? $this->diagnoseQuartale($v, $w['diagnose_sicherheit'], [0, 1, 2, 3]) >= $w['diagnose_quartale_min'] : $this->diagnose($v, $w['diagnose_sicherheit'], 0)),
            'diagnose_auch' => $this->diagnose($v, $w['diagnose_sicherheit'], 0),
            'diagnose_neu' => $this->diagnoseNeu($w['diagnose'], $v),
            'diagnose_arten' => $this->diagnoseArten($v),
            'diagnose_nicht' => $this->diagnoseUeberall($v, $w['diagnose_nicht_sicherheit'] ?? null),
            'diagnose_fehlt' => $this->nicht($v === '*' ? $this->irgendeine($w) : $this->diagnose($v, $w['diagnose_sicherheit'], ($w['diagnose_zeitraum'] ?? '') === 'vorquartal' ? 1 : 0)),
            'diagnose_vorher' => $this->diagnoseQuartale($v, 'G', [1, 2, 3]) >= 2 && (($w['diagnose_zeitraum'] ?? '') !== 'vorquartal' || $this->steht($v, 'G', [1], false)),
            default => true,       // Treffer, Zeitraum, Zusatz zu einer Diagnose, Einschreibung und Quartalsende sind schon geprüft
        };
    }
    private function nicht(?bool $x): ?bool { return $x === null ? null : !$x; }

    // ---- Ziffern

    /** @return list<array{0:string,1:int,2:string}> Einträge, an denen sich der Hinweis festmacht; mindestens einer liegt in diesem Quartal */
    private function treffer(string $k, array $w, array $r): array {
        $tag = ($w['zeitraum'] ?? '') === 'tag'; $eigen = $r['eigen'];
        if ($k === 'hat') return $this->jetzt($w['hat'], $eigen, ($w['schein'] ?? '') === 'eigen_vertretung');
        if ($k === 'serie') return $this->serie($w[$k]);
        if ($k === 'grenzen') return $this->grenzen($w[$k], $eigen);
        if ($k === 'alter_je_ziffer' || $k === 'alter_ueber_je_ziffer') {
            $aus = [];
            foreach ($w[$k] as $z => $ab) foreach ($this->jetzt($this->je([(string)$z], $r['sys']), $eigen) as $x) { $a = $this->alter($x[0]); if ($a !== null && ($k === 'alter_je_ziffer' ? $a < $ab : $a > $ab)) $aus[] = $x; }
            return $aus;
        }
        if ($k === 'andere_als') {
            $aus = [];
            foreach ($this->tage['goae'] ?? [] as $t => $je) foreach ($je as $nr => $l) {
                // Nur amtliche Nummern und Buchstaben; eigene Ziffern der Praxis sagen nichts
                $fremd = array_filter($l, static fn(string $z): bool => !isset($w['andere_als'][$z]) && preg_match('/^(\d{1,4}[A-Z]?|[A-K]\d?)$/D', $z) === 1);
                if ($nr !== 0 && array_intersect($w['hat']['goae'], $l) && $fremd) array_push($aus, ...$this->bei('goae', $t, $nr, [...$w['hat']['goae'], ...$fremd]));
            }
            return $aus;
        }
        if ($k === 'mehr_als') return $this->mehrAls($w['mehr_als'], $w['zeitraum'], $eigen);
        $gruppen = $w[$k];      // zusammen: aus jeder Liste eine; verschiedene: aus mindestens zwei Einträgen eine
        $genug = $k === 'zusammen' ? count($gruppen) : 2;
        if ($tag) {
            $aus = [];
            // „Gehen nicht nebeneinander“ meint denselben Kontakt; ohne Uhrzeit (Nr. 0) ist er nicht bekannt. Mit „ganzer_tag“ zählt der ganze Tag
            foreach ($r['sys'] as $s) foreach ($this->tage[$s] ?? [] as $t => $je) foreach (isset($w['ganzer_tag']) ? [-1 => array_merge(...array_values($je))] : $je as $nr => $l) {
                if ($nr === 0) continue;
                $da = array_filter($gruppen, static fn(array $g): bool => (bool)array_intersect($g[$s], $l));
                if (count($da) >= $genug) array_push($aus, ...$this->bei($s, $t, $nr, array_merge(...array_values(array_column($da, $s)))));
            }
            return $aus;
        }
        [$von] = $this->fenster($w['zeitraum']); $aus = []; $da = 0;
        foreach ($gruppen as $g) { $x = $von < $this->beginn ? $this->zwischen($g, $von) : $this->jetzt($g, $eigen); if ($x) $da++; array_push($aus, ...$x); }
        return $da >= $genug && max(array_column($aus, 0)) >= $this->beginn ? $aus : [];
    }
    /** Einträge dieses Quartals. @return list<array{0:string,1:int,2:string}> */
    private function jetzt(array $je, bool $eigen, bool $vertretung = false): array {
        $aus = [];
        $zaehlt = $eigen ? 4 : ($vertretung ? 5 : 3);
        foreach ($je as $s => $l) if (isset($this->z[$s])) foreach ($l as $z) foreach ($this->z[$s][$z] ?? [] as $x) if ($x[$zaehlt] && $x[0] >= $this->beginn && $x[0] <= $this->ende) $aus[] = [$x[0], $x[1], $x[2]];
        return $aus;
    }
    /** Einträge seit $von bis zum Ende dieses Quartals, ältere nur mit dem Monat; ohne „letzte“, wo der Vertrag zählt, denn dort steht keiner. @return list<array{0:string,1:int,2:string}> */
    private function zwischen(array $je, string $von, bool $letzte = true): array {
        $aus = []; $monate = [];
        foreach ($je as $s => $l) foreach ($l as $z) foreach ($this->z[$s][$z] ?? [] as $x) if ($x[0] <= $this->ende) { $monate[ltrim((string)$z, '0') . '|' . substr($x[0], 0, 7)] = true; if ($x[3] && $x[0] >= $von) $aus[] = [$x[0], $x[1], $x[2]]; }
        foreach ($letzte ? $this->letzte($je) : [] as [$z, $m]) if (preg_match(self::IMPFUNG, $z) !== 1 && !isset($monate[ltrim($z, '0') . '|' . $m]) && $m . '-01' >= $von && $m . '-01' <= $this->ende) $aus[] = [$m, 0, $z];
        // Laut Patient in einer anderen Praxis; im selben Jahr hier abgerechnet ist es dieselbe
        [$m, $z] = $letzte ? Bogenangaben::anderswo($this->p, $je) : ['', ''];
        if ($m !== '' && $m . '-01' >= $von && $m . '-01' < $this->beginn && !array_filter([...array_column($aus, 0), ...array_column($this->letzte($je), 1)], static fn(string $x): bool => substr($x, 0, 4) === substr($m, 0, 4))) { $aus[] = [$m, 0, $z]; $this->saetze['bogen'] = 'Untersuchung davor laut Patient, in einer anderen Praxis'; }
        return $aus;
    }
    /** @return list<array{0:string,1:string}> [Ziffer, Monat] */
    private function letzte(array $je): array {
        $aus = [];
        foreach ((array)($this->p['letzte'] ?? []) as $z => $m) foreach ($je as $s => $l) {
            $n = self::norm((string)$z, $s); $g = self::grob($n);
            if (in_array($n, $l, true) || ($g !== $n || str_starts_with($n, '8') ? (bool)array_filter($l, static fn(string $y): bool => self::grob($y) === $g) : false)) { foreach ((array)$m as $x) $aus[] = [$n, $x]; break; }
        }
        return $aus;
    }
    /**
     * Begonnene Impfserie: Die jüngste Ziffer aus „erste“ liegt zwischen n und m Monaten zurück, danach steht keine aus „letzte“. Welche Dosis es war, zeigen nur die Fälle; was nur in „letzte“ steht, beendet
     * deshalb die Serie, fängt aber nie eine an. @return list<array{0:string,1:int,2:string}>
     */
    private function serie(array $s): array {
        $erste = [];
        foreach ($s['erste'] as $sys => $l) foreach ($l as $z) foreach ($this->z[$sys][$z] ?? [] as $x) if ($x[3] && $x[0] <= $this->stichtag && (!$erste || $x[0] > $erste[0])) $erste = [$x[0], $x[1], $x[2]];
        if (!$erste || $erste[0] > self::zurueck($this->stichtag, $s['monate_ab']) || $erste[0] < self::zurueck($this->stichtag, $s['monate_bis'])) return [];
        foreach ($s['letzte'] as $sys => $l) foreach ($l as $z) foreach ($this->z[$sys][$z] ?? [] as $x) if ($x[0] >= $erste[0]) return [];
        foreach ($this->letzte($s['letzte']) as [, $m]) if ($m > substr($erste[0], 0, 7)) return [];
        return [$erste];
    }
    private function bei(string $s, string $tag, int $nr, array $ziffern): array {
        $aus = [];
        foreach (array_unique($ziffern) as $z) foreach ($this->z[$s][$z] ?? [] as $x) if ($x[3] && $x[0] === $tag && ($nr < 0 || $x[1] === $nr)) $aus[] = [$tag, $x[1], $x[2]];
        return $aus;
    }
    private function amTag(array $je, string $tag): bool {
        foreach ($je as $s => $l) foreach ($l as $z) foreach ($this->z[$s][$z] ?? [] as $x) if ($x[0] === $tag) return true;
        return false;
    }
    private function mehrAls(array $m, string $zeitraum, bool $eigen): array {
        $jetzt = $this->jetzt($m['ziffern'], $eigen); $aus = [];
        if (!$jetzt) return [];
        if ($zeitraum === 'tag') {
            $je = []; foreach ($jetzt as $x) $je[$x[0]][] = $x;
            foreach ($je as $l) if (count($l) > $m['anzahl']) array_push($aus, ...$l);
            return $aus;
        }
        if ($zeitraum === 'quartal') return count($jetzt) > $m['anzahl'] ? $jetzt : [];
        // Weiter zurück: gemessen ab dem letzten Eintrag dieses Quartals, nicht ab heute. Von älteren ist nur der Monat bekannt, deshalb zählt er nur, wenn er ganz im Zeitraum liegt.
        $bis = max(array_column($jetzt, 0)); $von = $zeitraum === 'jemals' ? '0000' : (str_ends_with($zeitraum, 'monate') ? self::zurueck($bis, (int)$zeitraum) : $this->fenster($zeitraum)[0]);
        $sys = array_key_first($m['ziffern']);
        foreach (empty($m['je_ziffer']) ? [$m['weit']] : array_map(static fn(string $z): array => array_map(static fn(array $l): array => [$z], $m['weit']), $m['ziffern'][$sys]) as $je) {
            $l = array_values(array_filter($this->zwischen($je, $von), static fn(array $x): bool => $x[0] <= $bis));
            if (count($l) > $m['anzahl'] && max(array_column($l, 0)) >= $this->beginn) array_push($aus, ...$l);
        }
        return $aus;
    }

    /** Zeitraum bis zum Ende dieses Quartals. @return array{0:string,1:string} */
    private function fenster(string $zeitraum): array {
        $jahr = (int)substr($this->beginn, 0, 4);
        // Impfsaison zum Zählen: 1. Juli bis 30. Juni, keine amtliche Frist
        if ($zeitraum === 'saison' || $zeitraum === 'vorsaison') { $j = $jahr - ($this->beginn < "$jahr-07-01" ? 1 : 0); return $zeitraum === 'saison' ? ["$j-07-01", $this->ende] : [($j - 1) . '-07-01', "$j-06-30"]; }
        return [match ($zeitraum) { 'tag', 'quartal' => $this->beginn, '4quartale' => Quartal::beginn($this->q[3]), '5quartale' => Quartal::beginn($this->q[4]), 'kalenderjahr' => "$jahr-01-01", '2kalenderjahre' => ($jahr - 1) . '-01-01', '3kalenderjahre' => ($jahr - 2) . '-01-01', 'jemals' => self::zurueck($this->stichtag, self::JEMALS),
            default => self::zurueck($this->stichtag, (int)$zeitraum) }, $this->ende];
    }
    private static function zurueck(string $tag, int $monate): string {
        $m = (int)substr($tag, 0, 4) * 12 + (int)substr($tag, 5, 2) - 1 - $monate;
        return sprintf('%04d-%02d-%s', intdiv($m, 12), $m % 12 + 1, substr($tag, 8, 2));       // nur zum Vergleichen, der 31. eines kurzen Monats stört nicht
    }
    private function ohne(array $je, string $zeitraum): ?bool { [$von, $bis] = $this->fenster($zeitraum); return $this->fehlt($je, $von, $bis, $zeitraum === 'jemals', !in_array($zeitraum, ['tag', 'quartal'], true)); }
    /** Steht eine der Ziffern im Zeitraum? Auch nicht abgerechnete Fälle zählen nur bei fehlt(). */
    private function stand(array $je, string $von, string $bis): bool {
        foreach ($je as $s => $l) if (isset($this->z[$s])) foreach ($l as $z) foreach ($this->z[$s][$z] ?? [] as $x) if ($x[3] && $x[0] >= $von && $x[0] <= $bis) return true;
        return false;
    }
    /** Steht keine der Ziffern im Zeitraum? null = so weit zurück liegen keine Zahlen vor. $laut = Was laut Patient in einer anderen Praxis war, zählt mit; nie bei Fragen zu einem einzelnen Quartal, da geht es um die eigene Abrechnung. */
    private function fehlt(array $je, string $von, string $bis, bool $jemals = false, bool $laut = false): ?bool {
        foreach ($je as $s => $l) if (isset($this->z[$s])) foreach ($l as $z) foreach ($this->z[$s][$z] ?? [] as $x) if ($x[0] <= $bis && ($jemals || $x[0] >= $von)) return false;
        if ($laut && (($m = Bogenangaben::anderswo($this->p, $je)[0]) !== '' && $m <= substr($bis, 0, 7) && ($jemals || $m >= substr($von, 0, 7)) || $jemals && Bogenangaben::schon($this->p, $je))) return false;
        if ($von >= $this->beginn) return true;
        foreach ($this->letzte($je) as [, $m]) if ($m <= substr($bis, 0, 7) && ($jemals || $m >= substr($von, 0, 7))) return false;
        if ($this->geliefert($von)) return true;
        // Weiter zurück als die Fälle: nur mit „letzte“, und nur für Ziffern, die dort verlangt werden
        if (!is_array($this->p['letzte'] ?? null) || ($this->einst['seit'] ?? '9999') > substr($von, 0, 7)) return null;
        foreach ($je as $s => $l) foreach ($l as $z) if (!($this->deckung[$s][$z] ??= self::gedeckt($this->paket['letzte'], $z, $s))) return null;
        return true;
    }
    private function geliefert(string $von): bool { $ab = $this->einst['ab_quartal'] ?? null; return Quartal::gueltig($ab) && Quartal::beginn($ab) <= $von; }
    /** Steht in den letzten vier Quartalen etwas zu einem Behandlungsprogramm? */
    private function dmp(array $ziffern, bool $laufend): ?bool {
        $eigene = (bool)array_filter($ziffern);
        if ($eigene && $this->stand($ziffern, Quartal::beginn($this->q[3]), $laufend ? $this->ende : Quartal::ende($this->q[1]))) return true;
        if (is_array($this->p['dmp'] ?? null)) { foreach ($this->p['dmp'] as [, $q]) if ($q >= $this->q[3] && $q <= $this->q[$laufend ? 0 : 1]) return true; return false; }
        return $eigene && $this->geliefert(Quartal::beginn($this->q[3])) ? false : null;
    }

    // ---- Person

    /** Vollendete Lebensjahre am Tag. */
    private function alter(string $tag): ?int {
        $g = $this->p['geburt'] ?? '';
        if (!is_string($g) || preg_match('/^(1[89]|20)\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/D', $g) !== 1 || $g > $tag) return null;
        if (strlen($tag) === 7) $tag .= '-01';
        return (int)substr($tag, 0, 4) - (int)substr($g, 0, 4) - (substr($tag, 5) < substr($g, 5) ? 1 : 0);
    }
    /** Vollendete Lebensmonate am Tag. */
    private function monate(string $tag): ?int {
        if (($j = $this->alter($tag)) === null) return null;
        $g = $this->p['geburt']; $m = ((int)substr($tag, 0, 4) - (int)substr($g, 0, 4)) * 12 + (int)substr($tag, 5, 2) - (int)substr($g, 5, 2);
        return max($j * 12, $m - (substr($tag, 8, 2) < substr($g, 8, 2) ? 1 : 0));
    }
    private function geschlecht(): ?string { return ['m' => 'm', 'male' => 'm', 'w' => 'w', 'female' => 'w'][$this->p['geschlecht'] ?? ''] ?? null; }
    /** Ausnahme der Regel: gilt nur, wenn alles darin zutrifft. Eine Angabe, die sicher nicht passt, genügt. */
    private function nichtWenn(array $v, array $treffer): ?bool {
        $a = $this->alter(min(array_column($treffer, 0))); $g = $this->geschlecht();
        $teile = [];
        if (isset($v['alter_ab'])) $teile[] = $a === null ? null : $a >= $v['alter_ab'];
        if (isset($v['geschlecht'])) $teile[] = $g === null ? null : $g === $v['geschlecht'];
        return in_array(false, $teile, true) ? true : (in_array(null, $teile, true) ? null : false);
    }

    // ---- Kontakte

    /** Tage mit sicherem Arztkontakt im eigenen Fall. */
    private function kontakte(array $r): int { $t = []; foreach ($r['sys'] as $s) $t += $this->sicher[$s] ?? []; return count($t); }
    /** Tage dieses Quartals, an denen überhaupt etwas steht, gleich in welchem System. */
    private function alleTage(): array { $t = []; foreach ($this->arten as $k => $x) $t[explode('|', $k)[1]] = true; return $t; }
    /** Tage mit persönlichem Kontakt (oder einer anderen der genannten Arten); bei „höchstens“ null, sobald eine Kontaktart fehlt. @param list<string> $welche */
    private function persoenlich(array $r, bool $mindestens, array $welche = ['persoenlich']): ?int {
        $t = [];
        foreach ($this->arten as $k => [$art, $eigen]) { [$s, $tag] = explode('|', $k); if (!in_array($s, $r['sys'], true) || ($mindestens && !$eigen)) continue; if ($art === null && !$mindestens) return null; if (in_array($art, $welche, true)) $t[$tag] = true; }
        return count($t);
    }
    private function nurTelefon(array $r): ?bool {
        $da = false;
        foreach ($this->arten as $k => [$art]) { if (!in_array(explode('|', $k)[0], $r['sys'], true)) continue; if ($art === null) return null; if ($art === 'keiner') continue; if ($art !== 'telefon' && $art !== 'angehoerige') return false; $da = true; }
        return $da;
    }
    /** Besuche der Praxisassistenz, die einen Kontakt ersetzen: höchstens einen, und nur bei genug Besuchstagen. */
    private function ersatz(?array $v): int { return $v !== null && count(array_unique(array_column($this->jetzt($v['ziffern'], true), 0))) >= $v['anzahl'] ? 1 : 0; }
    /** Stehen die Ziffern in diesem Quartal (mit „vorher“: in den drei davor) mit einem der Buchstaben, ohne oder teils mit, teils ohne? Überall sonst gilt „03220H“ als „03220“. */
    private function zusatz(array $v): string {
        $von = Quartal::beginn($this->q[empty($v['vorher']) ? 0 : 3]); $bis = empty($v['vorher']) ? $this->ende : Quartal::ende($this->q[1]); $mit = $ohne = [];
        foreach ($v['ziffern'] as $s => $l) foreach ($l as $z) foreach ($this->z[$s][$z] ?? [] as $x) if ($x[3] && $x[0] >= $von && $x[0] <= $bis) if (strpbrk(substr(strtoupper($x[2]), -1), $v['buchstabe']) !== false) $mit[$z] = true; else $ohne[$z] = true;
        return empty($v['vorher']) && $mit && $ohne ? 'beides' : ($mit ? 'mit' : 'ohne');
    }
    /**
     * Liegt der erste eigene Kontakt über die KV mindestens bzw. höchstens so viele Quartale zurück, dieses mitgezählt? War der Patient im gelieferten Zeitraum über die HZV hier, gilt „mindestens“ erst mit drei
     * eigenen Quartalen bei der KV: Kontakte aus der HZV zählen dort nicht wie eigene. null = die Lieferung reicht nicht weit genug zurück.
     */
    private function hierSeit(int $v, bool $mindestens): ?bool {
        $da = array_keys(array_intersect_key(array_flip($this->q), $this->eigenKv)); sort($da); $n = $da ? array_search($da[0], $this->q, true) + 1 : 0;
        if (!$mindestens) return $n > $v ? false : ($this->geliefert(Quartal::beginn($this->q[$v])) ? true : null);
        if ($n < $v || (array_filter($this->q, fn(string $q): bool => $this->quartale[$q][2] ?? false) && count(array_diff($da, [$this->q[4]])) < 3)) return false;
        $this->saetze[] = 'über die KV hier mindestens seit dem ' . Quartal::name($da[0]);
        return true;
    }
    /** Erst seit weniger als vier Quartalen hier und höchstens in zwei davon? Ob der Patient vor der Lieferung schon einmal da war, zeigen nur einzelne Vorsorgeziffern; „neu“ darf eine Frage deshalb nicht behaupten. null, wenn die Lieferung oder die Sicherung dafür nicht weit genug zurückreicht. */
    private function neuHier(): ?bool {
        $von = Quartal::beginn($this->q[3]);
        if (!$this->geliefert($von) || ($this->einst['seit'] ?? '9999') > substr($von, 0, 7)) return null;
        $da = array_keys(array_filter($this->quartale, fn(array $x, string $q): bool => $x[0] && $q <= $this->q[0], ARRAY_FILTER_USE_BOTH)); sort($da);
        if (!$da || $da[0] <= $this->q[3] || count($da) > 2) return false;
        foreach ((array)($this->p['letzte'] ?? []) as $l) foreach ((array)$l as $m) if ($m < substr(Quartal::beginn($da[0]), 0, 7)) return false;
        $this->saetze[] = 'in den letzten vier Quartalen zuerst da: ' . Quartal::name($da[0]);
        return true;
    }
    private function quartaleMit(array $r, bool $sicher): int {
        $n = 0;
        foreach (array_slice($this->q, 0, 4) as $q) { $x = $this->quartale[$q] ?? [false, false, false]; if ($sicher ? (in_array('ebm', $r['sys'], true) && $x[1]) || (in_array('hzv', $r['sys'], true) && $x[2]) : $x[0]) $n++; }
        return $n;
    }

    // ---- Diagnosen: nur nachsehen, nie vorschlagen

    public static function icd(string $code, array $gruppe): bool { foreach ($gruppe as $g) if (str_ends_with($g, '*') ? str_starts_with($code, substr($g, 0, -1)) : $code === $g) return true; return false; }
    /** Gesicherte Diagnosen dieses Quartals und Dauerdiagnosen aus den Gruppen. @param list<string> $gruppen @param bool $dauer nur Dauerdiagnosen @return list<string> */
    private function codes(array $gruppen, bool $dauer = false): array {
        $aus = []; $l = [$this->p['dauer'] ?? []];
        if (!$dauer) foreach ((array)($this->p['faelle'] ?? []) as $f) if ($f['b'] !== 'goae' && $f['q'] === $this->q[0]) $l[] = $f['d'];
        foreach ($l as $x) foreach ($x as [$c, $s]) if ($s === 'G') foreach ($gruppen as $g) if (self::icd($c, $this->paket['diagnosegruppen'][$g])) $aus[$c] = true;
        ksort($aus);
        return array_map('strval', array_keys($aus));
    }
    /** Worauf sich eine Frage nach einer Diagnose stützt: „74 Jahre, gesichert: Demenz (F01.1)“. Nur, was schon in der Akte steht. */
    private function weshalb(array $r): string {
        $w = $r['wenn']; $gruppen = [];
        foreach ([$w, ...array_column($r['teile'] ?? [], 'wenn')] as $x) if (($x['diagnose_sicherheit'] ?? '') === 'G') { array_push($gruppen, ...array_values(array_intersect_key($x, ['diagnose' => 1, 'diagnose_auch' => 1]))); foreach (['alter_ab', 'alter_bis'] as $k) if (isset($x[$k])) $w[$k] = $x[$k]; }
        if (!$gruppen) return '';
        $je = []; $n = 0;
        foreach ($this->codes([...$gruppen, ...array_merge(...array_values($r['um_diagnose'] ?? []))], isset($w['diagnose_dauer'])) as $c) { if (++$n > 4) break; $wort = ''; foreach ($this->paket['woerter'] ?? [] as $a => $x) if (str_starts_with($c, (string)$a)) $wort = $x; $je[$wort][] = $c; }
        $t = []; foreach ($je as $wort => $c) $t[] = $wort === '' ? implode(', ', $c) : $wort . ' (' . implode(', ', $c) . ')';
        $a = isset($w['alter_ab']) || isset($w['alter_bis']) ? $this->alter($this->stichtag) : null;
        return ($a !== null ? $a . ' Jahre, ' : '') . ($t ? 'gesichert: ' . implode(', ', $t) : '');
    }
    /** Wurden die Diagnosen dieser Gruppe überhaupt mitgeliefert? */
    private function gefragt(string $gruppe): bool { return $this->geliefertIcd[$gruppe] ??= $this->icdGeliefert($gruppe); }
    private function icdGeliefert(string $gruppe): bool {
        $ein = $this->einst['icd'] ?? [];
        if ($ein === ['*']) return true;
        foreach ($this->paket['diagnosegruppen'][$gruppe] as $g) { $g = rtrim($g, '*'); if (!array_filter($ein, static fn(string $a): bool => str_starts_with($g, $a))) return false; }
        return true;
    }
    /** @param list<int> $q Quartale zurück */
    private function steht(string $gruppe, ?string $sicher, array $q, bool $dauer): bool {
        $quellen = [];
        foreach ((array)($this->p['faelle'] ?? []) as $f) if ($f['b'] !== 'goae' && in_array(array_search($f['q'], $this->q, true), $q, true)) $quellen[] = $f['d'];
        if ($dauer) $quellen[] = $this->p['dauer'] ?? [];
        foreach ($quellen as $l) foreach ($l as [$c, $s]) if (($sicher === null || $s === $sicher) && ($gruppe === '*' || ($this->passend[$gruppe][$c] ??= self::icd($c, $this->paket['diagnosegruppen'][$gruppe])))) return true;
        return false;
    }
    private function diagnose(string $gruppe, string $sicher, int $zurueck): ?bool { return $this->steht($gruppe, $sicher, [$zurueck], $sicher === 'G') ? true : ($this->gefragt($gruppe) ? false : null); }
    /** true = nirgends etwas aus dieser Gruppe; $sicher = 'G': Ein Verdacht zählt nicht */
    private function diagnoseUeberall(string $gruppe, ?string $sicher = null): ?bool { return $this->steht($gruppe, $sicher, [0, 1, 2, 3, 4], true) ? false : ($this->gefragt($gruppe) ? true : null); }
    private function diagnoseQuartale(string $gruppe, string $sicher, array $q): int { return count(array_filter($q, fn(int $n): bool => $this->steht($gruppe, $sicher, [$n], false))); }
    /**
     * Wie viele verschiedene Krankheiten? Jede Gruppe zählt als eine. „höchstens“: Im Zweifel zählt eine Gruppe mit, auch bei einem Verdacht oder nur als Dauerdiagnose; fehlt eine Gruppe in der Lieferung: null.
     * „mindestens“: Es zählt nur, was in so vielen der letzten vier Quartale gesichert am Fall steht.
     */
    private function diagnoseArten(array $v): ?bool {
        if (isset($v['hoechstens'])) {
            if (count(array_filter($v['gruppen'], fn(string $g): bool => $this->steht($g, null, [0, 1, 2, 3], true))) > $v['hoechstens']) return false;
            return array_filter($v['gruppen'], fn(string $g): bool => !$this->gefragt($g)) ? null : true;
        }
        $da = array_values(array_filter($v['gruppen'], fn(string $g): bool => $this->diagnoseQuartale($g, 'G', [0, 1, 2, 3]) >= $v['quartale'])); if (count($da) < $v['mindestens']) return false;
        $aus = []; foreach ((array)($this->p['faelle'] ?? []) as $f) if ($f['b'] !== 'goae' && in_array($f['q'], array_slice($this->q, 0, 4), true)) foreach ($f['d'] as [$c, $s]) if ($s === 'G') foreach ($da as $g) if (self::icd($c, $this->paket['diagnosegruppen'][$g])) $aus[$c] = true;
        ksort($aus); $this->saetze[] = 'mehrfach gesichert: ' . implode(', ', array_slice(array_map('strval', array_keys($aus)), 0, 4)) . (count($aus) > 4 ? ' und weitere' : '');
        return true;
    }
    /**
     * Steht die Diagnose erst seit höchstens $n Quartalen da? Im Quartal davor war der Patient hier und sie stand noch nicht gesichert da und nicht als „Zustand nach“; ein Verdacht zählt nicht. Eine Dauerdiagnose, die an keinem Fall
     * steht, sagt nichts über ihr Alter: null.
     */
    private function diagnoseNeu(string $gruppe, int $n): ?bool {
        if (!$this->steht($gruppe, 'G', range(0, $n), false) || !$this->gefragt($gruppe) || !$this->geliefert(Quartal::beginn($this->q[$n + 1])) || !($this->quartale[$this->q[$n + 1]][0] ?? false)) return null;
        foreach (['G', 'Z'] as $s) if ($this->steht($gruppe, $s, range($n + 1, 4), false)) return false;
        return true;
    }
    /** Irgendeine gesicherte Diagnose im Quartal? Mitgeliefert wird nur ein Teil, deshalb gilt „keine“ nur mit der ausdrücklichen Angabe je Fall oder wenn alle geliefert werden. */
    private function irgendeine(array $w): ?bool {
        $n = ($w['diagnose_zeitraum'] ?? '') === 'vorquartal' ? 1 : 0;
        if ($this->steht('*', $w['diagnose_sicherheit'], [$n], true)) return true;
        $alle = ($this->einst['icd'] ?? []) === ['*']; $da = false;
        foreach ((array)($this->p['faelle'] ?? []) as $f) if ($f['q'] === $this->q[$n] && $f['b'] !== 'goae') { $da = true; if (($f['gesichert'] ?? null) === true) return true; if (!$alle && !isset($f['gesichert'])) return null; }
        return $da || $this->geliefert(Quartal::beginn($this->q[$n])) ? false : null;
    }

    // ---- Paket ----------------------------------------------------------------------------------------------------------------

    /** Diagnosen, nach denen die eingeschalteten Regeln fragen (für die Vorgaben an den Agent), ohne die gesperrten. @return list<string> */
    public static function diagnoseAnfaenge(array $paket): array {
        $aus = [];
        foreach (Regelwerk::einzeln([...$paket['regeln'], ...self::neue($paket)]) as $r) if ($r['an']) foreach (self::alleWenn($r) as $w) foreach ([...array_values(array_intersect_key($w, array_flip(self::DIAGNOSE))), ...($w['diagnose_arten']['gruppen'] ?? [])] as $n) if ($n !== '*') foreach ($paket['diagnosegruppen'][$n] as $g) {
            $g = rtrim($g, '*'); if (!array_filter($paket['gesperrt'], static fn(string $s): bool => str_starts_with($g, $s))) $aus[$g] = true;
        }
        foreach (Regelwerk::einzeln($paket['regeln']) as $r) if ($r['an']) foreach (array_merge(...array_values($r['um_diagnose'] ?? [])) as $n) foreach ($paket['diagnosegruppen'][$n] as $g) $aus[rtrim($g, '*')] = true;
        // Für die Kandidaten zu den Behandlungsprogrammen (DmpKandidaten), auch wenn keine Regel danach fragt
        foreach ($paket['dmp_programme'] ?? [] as $x) foreach ($x['icd'] ?? [] as $g) { $g = rtrim($g, '*'); if (!array_filter($paket['gesperrt'], static fn(string $s): bool => str_starts_with($g, $s))) $aus[$g] = true; }
        // Ein kürzerer Anfang deckt die längeren ab
        foreach (array_keys($aus) as $g) for ($i = 3; $i < strlen((string)$g); $i++) if (isset($aus[substr((string)$g, 0, $i)])) { unset($aus[$g]); break; }
        ksort($aus);
        return array_map('strval', array_keys($aus));
    }
    /** Vorgaben für die Lieferung „hinweise“ (lib/hinweise-vorgaben.schema.json), als Text wie bei den Summen. $q = laufendes Quartal */
    public static function vorgaben(array $paket, string $q, ?array $termine = null, bool $dmp2 = false, bool $vertretung = false): string {
        $zuschlag = []; foreach ($paket['zuschlag'] ?? [] as $v => $z) $zuschlag[] = ['v' => (string)$v, 'z' => $z];
        return (string)json_encode(['format' => 1, 'ab' => Quartal::minus($q, 4), 'icd' => self::diagnoseAnfaenge($paket), 'gesperrt' => $paket['gesperrt'], 'letzte' => $paket['letzte'], 'zuschlag' => $zuschlag] + ($termine !== null ? ['termine' => $termine] : []) + ($dmp2 ? ['dmp2' => true] : []) + ($vertretung ? ['vertretung' => true] : []) + $paket['kontaktart'], JSON_THROW_ON_ERROR);
    }
    /** Ziffern, nach denen eingeschaltete Regeln weiter zurück fragen, als die Fälle reichen; sie müssen in „letzte“ stehen (gedeckt). @return list<string> */
    public static function weitZurueck(array $paket): array {
        $aus = []; foreach (Regelwerk::einzeln($paket['regeln']) as $r) if ($r['an']) foreach (self::weit($paket, $r) as $n) $aus[$n] = true;
        ksort($aus);
        return array_map('strval', array_keys($aus));
    }
    /** @return list<string> */
    private static function weit(array $paket, array $r): array {
        $aus = [];
        foreach (self::alleWenn($r) as $w) foreach ([...(in_array($w['zeitraum'] ?? '', ['2kalenderjahre', '3kalenderjahre', '24monate', '36monate', 'jemals'], true) ? [...($w['hat_nicht'] ?? []), ...($w['mehr_als']['ziffern'] ?? [])] : []), ...($w['jemals_ohne'] ?? [])] as $z) array_push($aus, ...($z[0] === '@' ? $paket['gruppen'][substr($z, 1)] : [$z]));
        return array_map('strval', $aus);
    }

    /** Die Bedingung einer Regel und die ihrer Teile. @return list<array<string,mixed>> */
    private static function alleWenn(array $r): array { return [$r['wenn'], ...array_values(array_column($r['teile'] ?? [], 'wenn'))]; }

    /** Einträge aus „neu“ (Ziffern, die eine Praxis noch nie abgerechnet hat) mit einer Bedingung als Regeln: So lässt sich nennen, für wen sie infrage kämen. @return list<array<string,mixed>> */
    public static function neue(array $paket): array {
        return array_map(static fn(array $n): array => ['kennung' => $n['kennung'], 'art' => 'moeglich', 'wichtigkeit' => 3, 'um' => $n['ziffern'], 'vertrag' => $n['vertrag'] ?? null, 'braucht' => $n['braucht'] ?? []]
            + array_intersect_key($n, ['bereich' => 1, 'versorgung' => 1, 'wenn' => 1, 'teile' => 1, 'frage' => 1, 'warum' => 1, 'quelle' => 1, 'sicher' => 1, 'an' => 1, 'ab' => 1, 'bis' => 1, 'geprueft_bis' => 1]), array_values(array_filter(Regelwerk::einzeln($paket['neu'] ?? []), static fn(array $n): bool => ($n['an'] ?? false) === true && isset($n['wenn']))));
    }
    /** Zusatzlisten des Pakets: Impfungen für die Suche und noch nie abgerechnete Ziffern. @return list<string> */
    private static function pruefenDazu(array $p): array {
        $f = []; $da = static fn(array $l): bool => !array_filter($l, static fn(mixed $z): bool => !is_string($z) || $z === '' || ($z[0] === '@' && !isset($p['gruppen'][substr($z, 1)])));
        foreach ((array)($p['impfungen'] ?? []) as $n => $x) if (!is_array($x) || !is_string($x['name'] ?? null) || !is_string($x['satz'] ?? null) || !is_string($x['quelle'] ?? null) || !($x['ziffern'] ?? []) || !$da($x['ziffern']) || !in_array($x['zeitraum'] ?? '', ['immer', 'saison'], true)
            || array_diff(array_keys($x), ['name', 'alter_ab', 'alter_bis', 'ziffern', 'zeitraum', 'monate', 'vorher', 'satz', 'hinweis', 'quelle'])) $f[] = "Impfung $n unvollständig.";
        foreach (Regelwerk::einzeln((array)($p['neu'] ?? [])) as $x) {
            $n = is_array($x) ? (string)($x['kennung'] ?? '?') : '?';
            foreach (['name', 'frage', 'was', 'voraussetzung', 'haeufigkeit', 'warum', 'quelle', 'bereich'] as $k) if (!is_string($x[$k] ?? null) || $x[$k] === '') $f[] = "$n: $k fehlt.";
            if (!str_starts_with($n, 'neu-') || !in_array($x['rang'] ?? 0, [1, 2, 3], true) || !in_array($x['versorgung'] ?? '', ['ebm', 'hzv', 'privat'], true) || !($x['ziffern'] ?? []) || !$da($x['ziffern']) || !is_int($x['quartale_min'] ?? null) || !is_bool($x['an'] ?? null) || (($x['versorgung'] ?? '') === 'hzv' && !($x['vertrag'] ?? []))) $f[] = "$n: unvollständig.";
            if ($u = array_diff(array_keys((array)$x), ['kennung', 'rang', 'bereich', 'versorgung', 'vertrag', 'ziffern', 'quartale_min', 'qualifikation', 'eingeschrieben', 'form', 'wenn', 'teile', 'braucht', 'name', 'frage', 'was', 'voraussetzung', 'haeufigkeit', 'euro', 'warum', 'quelle', 'sicher', 'an', 'ab', 'bis', 'geprueft_bis'])) $f[] = "$n: unbekannt " . implode(', ', $u);
            if (array_intersect((array)($x['ziffern'] ?? []), $p['nie'])) $f[] = "$n: nennt eine Ziffer, die die KV selbst zusetzt.";
        }
        return $f;
    }
    /** @return list<string> */
    private static function pruefenNeu(string $n, array $w): array {
        $f = []; $da = static fn(mixed $l): bool => is_array($l) && array_is_list($l) && $l !== [] && !array_filter($l, static fn(mixed $z): bool => !is_string($z) || $z === '');
        if (isset($w['zusatz']) && (!is_array($x = $w['zusatz']) || array_diff(array_keys($x), ['ziffern', 'buchstabe', 'wie', 'vorher']) || !$da($x['ziffern'] ?? null) || preg_match('/^[A-Z]{1,3}$/D', (string)($x['buchstabe'] ?? '')) !== 1 || !in_array($x['wie'] ?? '', isset($x['vorher']) ? ['mit', 'ohne'] : ['mit', 'ohne', 'beides'], true) || ($x['vorher'] ?? true) !== true)) $f[] = "$n: „zusatz“ falsch.";
        if (isset($w['neu_hier']) && !is_bool($w['neu_hier'])) $f[] = "$n: „neu_hier“ falsch.";
        foreach (['quartale_hier_min', 'quartale_hier_max'] as $k) if (isset($w[$k]) && (!is_int($w[$k]) || $w[$k] < 1 || $w[$k] > ($k === 'quartale_hier_min' ? 5 : 4))) $f[] = "$n: „{$k}“ falsch.";
        if (isset($w['alter_offen']) && ($w['alter_offen'] !== true || !isset($w['alter_ab']))) $f[] = "$n: „alter_offen“ falsch.";
        if (isset($w['kontakt_ersatz']) && (!is_array($x = $w['kontakt_ersatz']) || array_diff(array_keys($x), ['ziffern', 'anzahl']) || !$da($x['ziffern'] ?? null) || !is_int($x['anzahl'] ?? null) || $x['anzahl'] < 1 || !isset($w['kontakte_min']))) $f[] = "$n: „kontakt_ersatz“ falsch.";
        if (isset($w['diagnose_neu']) && (!is_int($w['diagnose_neu']) || $w['diagnose_neu'] < 0 || $w['diagnose_neu'] > 3 || !isset($w['diagnose']))) $f[] = "$n: „diagnose_neu“ falsch.";
        if (isset($w['diagnose_arten']) && (!is_array($x = $w['diagnose_arten']) || !$da($x['gruppen'] ?? null) || count($x['gruppen']) < 2 || !in_array(array_diff(array_keys($x), ['gruppen']), [[1 => 'hoechstens'], [1 => 'mindestens', 2 => 'quartale']], true)
            || array_filter($x, static fn(mixed $y, string $k): bool => $k !== 'gruppen' && (!is_int($y) || $y < 1 || $y > 4), ARRAY_FILTER_USE_BOTH))) $f[] = "$n: „diagnose_arten“ falsch.";
        foreach (['kontakte_gesehen_min' => 1, 'kontakte_gesehen_max' => 0] as $k => $ab) if (isset($w[$k]) && (!is_int($w[$k]) || $w[$k] < $ab)) $f[] = "$n: „{$k}“ falsch.";
        if (isset($w['diagnose_nicht_sicherheit']) && ($w['diagnose_nicht_sicherheit'] !== 'G' || !isset($w['diagnose_nicht']))) $f[] = "$n: „diagnose_nicht_sicherheit“ falsch.";
        return $f;
    }
    /** Teile einer Regel: jeder mit Ziffern, einem kurzen Namen und seiner Bedingung. @return list<string> */
    private static function pruefenTeile(string $n, array $r, array $p): array {
        $f = []; if (!is_array($r['teile']) || !$r['teile'] || isset($r['um_vorher']) || isset($r['um_diagnose'])) return ["$n: „teile“ falsch."];
        foreach ($r['teile'] as $t) {
            $w = $t['wenn'] ?? null;
            if (!is_array($w) || array_diff(array_keys($t), ['ziffern', 'name', 'nur_mit', 'wenn']) || array_diff(array_keys($w), self::TEIL) || !is_string($t['name'] ?? null) || $t['name'] === '' || mb_strlen($t['name']) > 30 || !($t['ziffern'] ?? [])
                || array_filter($t['ziffern'], static fn(mixed $z): bool => !is_string($z) || preg_match('/^\d{1,5}[A-Z]?$/D', $z) !== 1) || array_diff($t['ziffern'], $r['um'] ?? []) || array_intersect($t['ziffern'], $p['nie'])) { $f[] = "$n: Teil unvollständig oder mit unbekannter Bedingung."; continue; }
            if (isset($w['hat_nicht']) && (!in_array($w['zeitraum'] ?? '', self::ZEITRAUM, true) || in_array($w['zeitraum'], ['tag', 'vorsaison'], true))) $f[] = "$n: Zeitraum in einem Teil falsch.";
            if (isset($w['vorher']) && !in_array($w['vorher']['zeitraum'] ?? '', ['4quartale', '5quartale'], true)) $f[] = "$n: Zeitraum bei vorher falsch.";
            foreach (self::DIAGNOSE as $k) if (isset($w[$k]) && !isset($p['diagnosegruppen'][$w[$k]])) $f[] = "$n: Diagnosegruppe unbekannt.";
            if ((isset($w['diagnose']) || isset($w['diagnose_auch'])) && ($w['diagnose_sicherheit'] ?? '') !== 'G') $f[] = "$n: Ein Teil fragt nur nach gesicherten Diagnosen.";
            if (isset($t['nur_mit']) && !isset($p['qualifikationen'][$t['nur_mit']])) $f[] = "$n: Verweis ins Leere.";
            array_push($f, ...self::pruefenNeu($n, $w));
            array_walk_recursive($w, static function (mixed $x) use ($p, $n, &$f): void { if (is_string($x) && str_starts_with($x, '@') && !isset($p['gruppen'][substr($x, 1)])) $f[] = "$n: Gruppe $x unbekannt."; });
        }
        if (array_diff($r['um'] ?? [], array_merge([], ...array_map(static fn(mixed $t): array => (array)($t['ziffern'] ?? []), $r['teile'])))) $f[] = "$n: Zu einer Ziffer fehlt der Teil.";
        return $f;
    }
    /** Aufbau prüfen: Ein unbekannter Schlüssel ist ein Fehler, damit ein Tippfehler nie eine Bedingung verschluckt. @return list<string> Fehler */
    public static function pruefen(mixed $p): array {
        if (!is_array($p) || ($p['format'] ?? 0) !== 1 || ($p['art'] ?? '') !== 'hinweise') return ['Kein Paket mit Hinweisen.'];
        foreach (['geprueft_bis', 'gruppen', 'diagnosegruppen', 'gesperrt', 'qualifikationen', 'nie', 'letzte', 'kein_kontakt', 'zuschlag', 'kontaktart', 'regeln'] as $k) if (!is_array($p[$k] ?? null)) return ["$k fehlt."];
        if ($f = self::pruefenDazu($p)) return $f;
        foreach (array_keys(self::VERSORGUNG) as $v) if (!Quartal::gueltig($p['geprueft_bis'][$v] ?? null)) $f[] = "geprueft_bis: $v fehlt.";
        $kennungen = [...array_column($p['regeln'], 'kennung'), ...array_column($p['neu'] ?? [], 'kennung')];
        if (count($kennungen) !== count(array_unique($kennungen)) || count($kennungen) !== count($p['regeln']) + count($p['neu'] ?? [])) $f[] = 'Kennungen fehlen oder sind doppelt.';
        foreach (Regelwerk::einzeln([...$p['regeln'], ...self::neue($p)]) as $r) {
            $n = (string)($r['kennung'] ?? '?'); $w = $r['wenn'] ?? null;
            foreach (['bereich', 'frage', 'warum', 'quelle'] as $k) if (!is_string($r[$k] ?? null) || trim($r[$k]) === '') $f[] = "$n: $k fehlt.";
            if ($x = array_diff(array_keys($r), ['kennung', 'art', 'wichtigkeit', 'bereich', 'versorgung', 'vertrag', 'wenn', 'teile', 'braucht', 'um', 'um_diagnose', 'um_vorher', 'statt', 'unter', 'nach', 'nein', 'nur_mit', 'frage', 'warum', 'quelle', 'sicher', 'an', 'ab', 'bis', 'geprueft_bis', 'kurz', 'nur_arzt', 'wohin', 'tun'])) $f[] = "$n: unbekannt " . implode(', ', $x);
            // „kurz“ steht im Fenster am PC, das andere sehen können: nie eine Diagnose
            if (isset($r['kurz']) && (!is_string($r['kurz']) || !str_ends_with($r['kurz'], '?') || mb_strlen($r['kurz']) > 60 || preg_match('/palliativ|diabet|demenz|geriatr/iu', $r['kurz']) === 1)) $f[] = "$n: „kurz“ braucht ein Fragezeichen, höchstens 60 Zeichen und keine Diagnose.";
            if (preg_match('/^[a-z0-9-]{3,40}$/D', $n) !== 1 || !in_array($r['art'] ?? '', self::ARTEN, true) || !isset(self::VERSORGUNG[$r['versorgung'] ?? '']) || !in_array($r['wichtigkeit'] ?? -1, [0, 1, 2, 3, 4], true) || !is_bool($r['an'] ?? null)) $f[] = "$n: Art, Versorgung oder Schalter falsch.";
            foreach (['ab', 'bis'] as $k) if (($r[$k] ?? null) !== '' && !Quartal::gueltig($r[$k] ?? null)) $f[] = "$n: $k ist kein Quartal.";
            if (($r['sicher'] ?? '') !== 'belegt' && ($r['an'] ?? true)) $f[] = "$n: nicht belegt, aber eingeschaltet.";
            if (($r['versorgung'] ?? '') === 'hzv' && !($r['vertrag'] ?? [])) $f[] = "$n: Vertrag fehlt.";
            if (array_diff($r['braucht'] ?? [], self::BRAUCHT) || array_diff([...$r['unter'] ?? [], ...$r['nach'] ?? []], $kennungen) || in_array($n, $r['nach'] ?? [], true) || (isset($r['nur_mit']) && !isset($p['qualifikationen'][$r['nur_mit']]))) $f[] = "$n: Verweis ins Leere.";
            if (($r['vertrag'] ?? []) && ($r['versorgung'] ?? '') !== 'hzv' && ($w['eingeschrieben'] ?? null) !== true && !isset($w['fremd'])) $f[] = "$n: Vertrag ohne „eingeschrieben“.";
            if (!is_array($w) || array_diff(array_keys($w), self::WENN)) { $f[] = "$n: unbekannte Bedingung."; continue; }
            $treffer = array_intersect(self::TREFFER, array_keys($w));
            if (count($treffer) > 1 && !isset($w['andere_als'])) $f[] = "$n: mehrere Bedingungen, an denen Treffer hängen.";
            foreach ([...(isset($w['serie']) && !isset($w['zeitraum']) ? [] : [$w['zeitraum'] ?? null]), ...array_column(array_intersect_key($w, ['vorher' => 1, 'vorher_ohne' => 1]), 'zeitraum')] as $z) if (!in_array($z, self::ZEITRAUM, true)) $f[] = "$n: Zeitraum falsch.";
            if (($w['zeitraum'] ?? '') === 'vorsaison') $f[] = "$n: „vorsaison“ gilt nur bei „vorher“.";
            if (isset($w['serie']) && (array_diff(['erste', 'letzte', 'monate_ab', 'monate_bis'], array_keys($w['serie'])) || count($w['serie']) !== 4 || !is_int($w['serie']['monate_ab']) || !is_int($w['serie']['monate_bis']) || $w['serie']['monate_ab'] >= $w['serie']['monate_bis'])) $f[] = "$n: Impfserie unvollständig.";
            if (isset($w['abgerechnet_ueber']) && (!in_array($w['abgerechnet_ueber'], ['hzv', 'kv'], true) || !isset($w['hat']) || !in_array('weg', $r['braucht'] ?? [], true))) $f[] = "$n: Abrechnungsweg falsch.";
            if (isset($r['wohin']) && ($r['wohin'] !== true || !isset($p['kranz'][$r['vertrag'][0] ?? '']))) $f[] = "$n: „wohin“ braucht einen Ziffernkranz.";
            if (isset($w['schein']) && $w['schein'] !== 'eigen' && !($w['schein'] === 'eigen_vertretung' && isset($w['hat'], $w['fremd']))) $f[] = "$n: schein falsch.";
            if (isset($w['fremd']) && (!in_array($w['fremd'], ['fehlt', 'aktiv'], true) || !($r['vertrag'] ?? []) || !in_array($r['versorgung'] ?? '', $w['fremd'] === 'fehlt' ? ['ebm'] : ['ebm', 'hzv'], true) || isset($w['eingeschrieben']) || !in_array('einschreibung', $r['braucht'] ?? [], true))) $f[] = "$n: „fremd“ falsch.";
            if (isset($r['tun']) && (!is_string($r['tun']) || trim($r['tun']) === '')) $f[] = "$n: tun falsch.";
            if (($r['wichtigkeit'] ?? 1) === 0 && !isset($w['fremd'])) $f[] = "$n: Wichtigkeit 0 (Warnung) gibt es nur bei „fremd“.";
            foreach ((array)($w['grenzen'] ?? []) as $g) {
                $l = static fn(string $k): bool => is_array($g[$k] ?? null) && array_is_list($g[$k]) && $g[$k] !== [] && !array_filter($g[$k], static fn(mixed $z): bool => !is_string($z) || preg_match('/^\d{4,5}(\.\d|_?[A-Z])?$/D', $z) !== 1);
                if (!is_array($g) || array_diff(array_keys($g), ['ziffern', 'je', 'hoechstens', 'nicht_mit', 'nur_mit', 'ausser']) || !$l('ziffern') || !in_array($g['je'] ?? '', isset($g['hoechstens']) ? ['tag', 'quartal', 'kalenderjahr'] : ['tag', 'quartal'], true)
                    || count(array_intersect_key($g, ['hoechstens' => 1, 'nicht_mit' => 1, 'nur_mit' => 1])) !== 1 || (isset($g['hoechstens']) ? !is_int($g['hoechstens']) || $g['hoechstens'] < 1 : !$l(isset($g['nicht_mit']) ? 'nicht_mit' : 'nur_mit')) || (isset($g['ausser']) && !is_string($g['ausser']))) $f[] = "$n: grenzen falsch.";
            }
            if (isset($w['monate']) && (!is_array($w['monate']) || array_diff($w['monate'], range(1, 12)))) $f[] = "$n: Monate falsch.";
            foreach (['tag_von', 'tag_bis'] as $k) if (isset($w[$k]) && (preg_match('/^20\d\d-\d\d-\d\d$/D', (string)$w[$k]) !== 1 || !isset($w['hat']))) $f[] = "$n: $k falsch.";
            foreach (['vorher' => ['4quartale', '5quartale', 'vorsaison'], 'vorher_ohne' => ['quartal', '4quartale', '5quartale']] as $k => $z) if (isset($w[$k]) && !in_array($w[$k]['zeitraum'], $z, true)) $f[] = "$n: Zeitraum bei $k falsch.";
            array_push($f, ...self::pruefenNeu($n, $w));
            if (isset($w['quartale_mit_ziffer']) && (!array_intersect(['min', 'max'], array_keys($w['quartale_mit_ziffer'])) || array_diff(array_keys($w['quartale_mit_ziffer']), ['ziffern', 'min', 'max', 'quartale']) || !in_array($w['quartale_mit_ziffer']['quartale'] ?? 5, [1, 2, 3, 4, 5], true))) $f[] = "$n: „quartale_mit_ziffer“ falsch.";
            if (isset($r['teile'])) array_push($f, ...self::pruefenTeile($n, $r, $p));
            if (isset($w['ganzer_tag']) && ($w['zeitraum'] ?? '') !== 'tag') $f[] = "$n: ganzer Tag ohne Tag.";
            if (isset($w['hat']) && !in_array($w['zeitraum'] ?? '', ['tag', 'quartal'], true)) $f[] = "$n: „hat“ gilt nur für Tag oder Quartal.";
            if (($w['zeitraum'] ?? '') === 'tag' && isset($w['hat_nicht']) && !isset($w['hat'])) $f[] = "$n: Am Tag fehlt etwas nur neben einer Ziffer.";
            foreach (self::DIAGNOSE as $k) if (isset($w[$k]) && $w[$k] !== '*' && !isset($p['diagnosegruppen'][$w[$k]])) $f[] = "$n: Diagnosegruppe unbekannt.";
            foreach ((array)($w['diagnose_arten']['gruppen'] ?? []) as $g) if (!is_string($g) || !isset($p['diagnosegruppen'][$g])) $f[] = "$n: Diagnosegruppe unbekannt.";
            foreach ($r['um_diagnose'] ?? [] as $l) foreach ((array)$l as $g) if (!isset($p['diagnosegruppen'][$g])) $f[] = "$n: Diagnosegruppe unbekannt.";
            array_walk_recursive($w, static function (mixed $x) use ($p, $n, &$f): void { if (is_string($x) && str_starts_with($x, '@') && !isset($p['gruppen'][substr($x, 1)])) $f[] = "$n: Gruppe $x unbekannt."; });
            if (isset($r['statt']) && (($r['versorgung'] ?? '') !== 'hzv' || !is_array($r['statt']) || array_diff(array_keys($r['statt']), $r['vertrag'] ?? []) || array_filter($r['statt'], static fn(mixed $l): bool => !is_array($l) || !$l || array_filter($l, static fn(mixed $z): bool => !is_string($z) || preg_match('/^\d{1,5}[A-Z]?$/D', $z) !== 1)))) $f[] = "$n: „statt“ falsch.";
            if (isset($r['um_vorher']) && !isset($w['vorher'])) $f[] = "$n: „um_vorher“ ohne „vorher“.";
            if (isset($r['nein']) && (!is_array($r['nein']) || count($r['nein']) !== 3 || !is_string($r['nein']['text'] ?? null) || preg_match('/^[a-z-]{3,40}$/D', $r['nein']['kreis'] ?? '') !== 1 || !in_array($r['nein']['nach'] ?? '', ['ziffern', 'grund', 'vertrag'], true))) $f[] = "$n: „nein“ unvollständig.";
            if (array_intersect($r['um'] ?? [], $p['nie'])) $f[] = "$n: fragt nach einer Ziffer, die die KV selbst zusetzt.";
        }
        return $f;
    }
}
