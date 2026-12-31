<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Fehler;

/** Konten einer Praxis: einladen, entfernen, sperren, auflösen, Daten ausgeben. */
final class Konten {
    public const JE_PRAXIS = 20;

    public function __construct(private Daten $d) {}

    public static function mail(string $s): string { return mb_strtolower(trim($s)); }

    public static function mailGueltig(string $a): bool {
        return strlen($a) <= 200 && preg_match('/^[a-z0-9._+-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/D', $a) === 1 && filter_var($a, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function eins(int $id): ?array { return $this->d->eins('SELECT * FROM konten WHERE id=?', $id); }

    public function derPraxis(int $praxis): array { return $this->d->alle("SELECT * FROM konten WHERE praxis=? AND herausgeber=0 AND stand<>'weg' ORDER BY stand='eingeladen', name, email", $praxis); }

    /** Neues Konto; $stand eingeladen | aktiv */
    public function anlegen(int $praxis, string $email, string $stand): int {
        $this->d->tun('INSERT INTO konten (praxis, email, stand, seit, gelesen_ab) VALUES (?,?,?,?,(SELECT COALESCE(MAX(id),0) FROM beitraege))', $praxis, $email, $stand, time());
        return $this->d->neu();
    }

    // ---- Gesperrte Adressen (gelten in jeder Praxis)

    /** Grund der Sperre, null = nicht gesperrt */
    public function gesperrt(string $email): ?string { return $this->d->eins('SELECT grund FROM sperren WHERE wer=?', $this->d->pruefwert('sperre', $email))['grund'] ?? null; }

    /** Sperren, zu denen es kein Konto mehr gibt */
    public function sperrenOhneKonto(): array {
        $da = array_map(fn(array $k): string => $this->d->pruefwert('sperre', $k['email']), $this->d->alle("SELECT email FROM konten WHERE stand='gesperrt'"));
        return array_values(array_filter($this->d->alle('SELECT * FROM sperren ORDER BY zeit DESC'), static fn(array $s): bool => !in_array($s['wer'], $da, true)));
    }

    /**
     * Einladung noch einmal schicken. Liefert das Konto, an das die E-Mail geht, sonst 0: Ob die Adresse gesperrt ist, erfährt die Praxis nicht;
     * die Person sieht es nach dem richtigen Code.
     */
    public function nochmal(int $praxis, int $nr): int {
        $k = $this->eins($nr);
        if (!$k || $k['praxis'] !== $praxis || $k['stand'] !== 'eingeladen') throw new Fehler('Diese Einladung gibt es nicht mehr.');
        $this->einladenBremse($praxis);
        $this->d->tun('UPDATE konten SET seit=? WHERE id=?', time(), $nr);
        return $this->gesperrt($k['email']) === null ? $nr : 0;
    }

    private function einladenBremse(int $praxis): void { if (!$this->d->versuch('einladen:' . $praxis, 10, 86400)) throw new Fehler('Heute sind keine weiteren Einladungen möglich. Bitte morgen wieder.'); }

    /** Liefert dasselbe wie nochmal() */
    public function einladen(int $praxis, string $email): int {
        $email = self::mail($email);
        if (!self::mailGueltig($email)) throw new Fehler('Bitte eine gültige E-Mail-Adresse eintragen.');
        return $this->d->schreibend(function () use ($praxis, $email): int {
            if ($this->d->eins('SELECT 1 FROM konten WHERE praxis=? AND email=?', $praxis, $email)) throw new Fehler('Diese Adresse ist in Ihrer Praxis schon eingetragen.');
            if (count($this->derPraxis($praxis)) >= self::JE_PRAXIS) throw new Fehler('Je Praxis sind höchstens ' . self::JE_PRAXIS . ' Personen möglich.');
            $this->einladenBremse($praxis);
            $id = $this->anlegen($praxis, $email, 'eingeladen');
            return $this->gesperrt($email) === null ? $id : 0;
        });
    }

    /** Mit dieser Kennung findet der Herausgeber die Beiträge eines gelöschten Kontos wieder. Nur die Person bekommt sie. */
    public function kennung(int $id): string { return $id . '-' . substr($this->d->pruefwert('kennung', (string)$id), 0, 12); }

    public function zurKennung(string $k): int {
        $k = strtolower(trim($k));
        $id = (int)$k;
        if ($id < 1 || !hash_equals($this->kennung($id), $k) || !$this->eins($id)) throw new Fehler('Diese Kennung gibt es nicht. Bitte vollständig aus der E-Mail kopieren.');
        return $id;
    }

    /** Alle Texte einer Person entfernen */
    public function texteEntfernen(int $id): void {
        $this->d->schreibend(function () use ($id): void {
            foreach ($this->d->alle("SELECT id FROM beitraege WHERE konto=? AND weg='' ORDER BY id DESC", $id) as $b) (new Themen($this->d))->leeren((int)$b['id'], 'selbst');
            $this->d->tun("UPDATE moderation SET aufgehoben='' WHERE konto=?", $id);
        });
    }

    /** Konto auflösen. $beitraegeAuch: Beiträge ebenfalls entfernen, sonst bleiben sie als „ehemaliges Mitglied“ stehen. Mit $boten erfährt es die Person per E-Mail. */
    public function entfernen(int $id, bool $beitraegeAuch, ?Boten $boten = null): void {
        $this->d->schreibend(function () use ($id, $beitraegeAuch, $boten): void {
            $k = $this->eins($id);
            if (!$k || $k['herausgeber'] || $k['stand'] === 'weg') return;
            if ($beitraegeAuch) $this->texteEntfernen($id);
            foreach (['sitzungen', 'folgen', 'gelesen', 'post'] as $t) $this->d->tun("DELETE FROM $t WHERE konto=?", $id);
            $this->d->tun('UPDATE stimmen SET konto=0 WHERE konto=?', $id);
            $this->d->tun("UPDATE konten SET email='weg:' || id, praxis=0, name='', stand='weg', grund='', news_mail=0, angemeldet='', war_leitung=0, nutzer='' WHERE id=?", $id);
            // Wer nie angemeldet war, braucht keine Nachricht
            if ($k['regeln'] > 0) $boten?->legen('ende', 0, ['an' => $k['email'], 'kennung' => $this->kennung($id), 'texte' => $beitraegeAuch]);
        });
    }

    public function sperren(int $id, string $grund, Boten $boten): void {
        if ($grund === '') throw new Fehler('Bitte einen Grund angeben. Die Person bekommt ihn per E-Mail.');
        $this->d->schreibend(function () use ($id, $grund, $boten): void {
            if ($this->d->tun("UPDATE konten SET stand='gesperrt', grund=? WHERE id=? AND stand IN ('aktiv','eingeladen') AND herausgeber=0", $grund, $id) === 0) throw new Fehler('Diese Person lässt sich nicht sperren.');
            $email = $this->eins($id)['email'];
            $this->d->tun('INSERT INTO sperren (wer, grund, zeit) VALUES (?,?,?) ON CONFLICT(wer) DO UPDATE SET grund=excluded.grund, zeit=excluded.zeit', $this->d->pruefwert('sperre', $email), $grund, time());
            // Dieselbe Person in einer anderen Praxis
            $this->d->tun('DELETE FROM sitzungen WHERE konto IN (SELECT id FROM konten WHERE email=?)', $email);
            $this->d->tun("INSERT INTO moderation (zeit, was, konto, grund) VALUES (?,'gesperrt',?,?)", time(), $id, $grund);
            $boten->legen('gesperrt', $id, ['grund' => $grund]);
        });
    }

    public function entsperren(int $id): void {
        $this->d->schreibend(function () use ($id): void {
            $email = $this->eins($id)['email'] ?? '';
            $this->d->tun('DELETE FROM sperren WHERE wer=?', $this->d->pruefwert('sperre', $email));
            if ($this->d->tun("UPDATE konten SET stand='aktiv', grund='' WHERE email=? AND stand='gesperrt'", $email)) $this->d->tun("INSERT INTO moderation (zeit, was, konto) VALUES (?,'entsperrt',?)", time(), $id);
        });
    }

    /** Eine Praxis hat eine neue Nummer bekommen (neu angefragt): Konten und Beiträge der alten Nummer übernehmen. */
    public function zuordnen(int $alt, int $neu): void {
        $this->d->schreibend(function () use ($alt, $neu): void {
            foreach ($this->d->alle('SELECT * FROM konten WHERE praxis=? AND herausgeber=0', $alt) as $k) {
                $id = (int)$k['id'];
                $da = $this->d->eins('SELECT * FROM konten WHERE praxis=? AND email=?', $neu, $k['email']);
                if (!$da) {
                    $this->d->tun('UPDATE konten SET praxis=? WHERE id=?', $neu, $id);
                    continue;
                }
                $z = (int)$da['id'];
                foreach (['themen', 'beitraege', 'meldungen', 'moderation'] as $t) $this->d->tun("UPDATE $t SET konto=? WHERE konto=?", $z, $id);
                foreach (['folgen', 'gelesen', 'stimmen'] as $t) $this->d->tun("UPDATE OR IGNORE $t SET konto=? WHERE konto=?", $z, $id);
                $this->d->tun('DELETE FROM stimmen WHERE konto=?', $id);      // dieselbe Person hat schon unter der neuen Nummer abgestimmt
                if ($k['stand'] === 'gesperrt') {
                    $this->d->tun("UPDATE konten SET stand='gesperrt', grund=? WHERE id=?", $k['grund'], $z);
                    $this->d->tun('DELETE FROM sitzungen WHERE konto=?', $z);
                }
                $this->entfernen($id, false);
                $this->d->tun('DELETE FROM konten WHERE id=?', $id);
            }
            $this->d->tun('UPDATE stimmen SET praxis=? WHERE praxis=?', $neu, $alt);
            // Mehr als Themen::STIMMEN je Thema: die ältesten bleiben
            $this->d->tun('DELETE FROM stimmen WHERE praxis=? AND (SELECT COUNT(*) FROM stimmen x WHERE x.thema=stimmen.thema AND x.praxis=stimmen.praxis AND x.rowid<stimmen.rowid) >= ?', $neu, Themen::STIMMEN);
            $this->d->tun('DELETE FROM praxen WHERE nr=?', $alt);
        });
    }

    public function name(int $id, string $name): void {
        $name = Text::zeile($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) throw new Fehler('Bitte einen Anzeigenamen mit 2 bis 40 Zeichen wählen.');
        // Buchstaben, die nur wie lateinische aussehen, täuschen einen anderen Namen vor
        if (!preg_match('/^[\p{N}\p{L} .,\'’()&+-]+$/u', $name) || preg_match('/[^\x{20}-\x{7E}\x{C0}-\x{24F}\x{1E00}-\x{1EFF}’]/u', $name)) throw new Fehler('Bitte nur Buchstaben, Ziffern und einfache Zeichen verwenden.');
        // Niemand soll sich als Herausgeber ausgeben
        $eng = strtr(Text::norm($name), ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's']);
        if (preg_match('/praxisherz|herausgeber|moderat|ehemaligesmitglied/', (string)preg_replace('/[^\p{L}]+/u', '', $eng)) || preg_match('/(?<!\p{L})(?:admin|support)/u', $eng)) throw new Fehler('Dieser Name ist vergeben. Bitte einen anderen wählen.');
        if ($this->d->eins("SELECT 1 FROM konten WHERE praxis=(SELECT praxis FROM konten WHERE id=?) AND id<>? AND name=? COLLATE NOCASE AND stand<>'weg'", $id, $id, $name)) throw new Fehler('In Ihrer Praxis heißt schon jemand so. Bitte einen anderen Namen wählen.');
        $this->d->tun('UPDATE konten SET name=? WHERE id=?', $name, $id);
    }

    /** So viel Inhalt von Dateien passt in eine Auskunft (Bytes) */
    private const AUSKUNFT = 10_000_000;

    /** Alles, was zu einer Person gespeichert ist */
    public function daten(int $id): string {
        $k = $this->eins($id) ?? throw new Fehler('Dieses Konto gibt es nicht.');
        $zeit = static fn(int $t): string => $t > 0 ? date('c', $t) : '';
        $aus = ['erstellt' => date('c'), 'konto' => ['anzeigename' => $k['name'], 'email' => $k['email'], 'praxis' => $this->d->eins('SELECT name FROM praxen WHERE nr=?', (int)$k['praxis'])['name'] ?? '', 'angelegt' => $zeit((int)$k['seit']),
            'stand' => $k['stand'], 'grund_der_sperre' => $k['grund'], 'regeln_bestaetigt' => $zeit((int)$k['regeln_zeit']), 'zuletzt_angemeldet' => $k['angemeldet'], 'neuigkeiten_per_email' => (bool)$k['news_mail'], 'mit_praxisherz_verknuepft' => $k['nutzer'] !== '']];
        $aus['themen'] = $this->d->alle('SELECT id AS nr, bereich, titel, zeit FROM themen WHERE konto=? ORDER BY id', $id);
        $aus['beitraege'] = $this->d->alle('SELECT id AS nr, thema, text, zeit, geaendert, weg AS entfernt, vermerk FROM beitraege WHERE konto=? ORDER BY id', $id);
        $aus['dateien'] = [];
        $platz = self::AUSKUNFT;
        foreach ($this->d->alle('SELECT d.id AS nr, d.beitrag, d.name, d.groesse, d.zeit FROM dateien d JOIN beitraege b ON b.id=d.beitrag WHERE b.konto=? ORDER BY d.id', $id) as $x) {
            $platz -= (int)$x['groesse'];
            $aus['dateien'][] = $x + ($platz >= 0 ? ['inhalt_base64' => base64_encode((string)$this->d->eins('SELECT inhalt FROM dateien WHERE id=?', (int)$x['nr'])['inhalt'])] : ['hinweis' => 'Zu groß für diese Datei. Bitte am Beitrag herunterladen.']);
        }
        $aus['stimmen'] = $this->d->alle('SELECT thema FROM stimmen WHERE konto=?', $id);
        $aus['gefolgt'] = $this->d->alle('SELECT thema FROM folgen WHERE konto=?', $id);
        $aus['gelesen'] = $this->d->alle('SELECT thema, bis AS bis_beitrag FROM gelesen WHERE konto=?', $id);
        $aus['meldungen'] = $this->d->alle('SELECT beitrag, grund, text, zeit, ergebnis FROM meldungen WHERE konto=?', $id);
        $aus['entscheidungen'] = $this->d->alle('SELECT zeit, was, thema, beitrag, grund, aufgehoben FROM moderation WHERE konto=?', $id);
        foreach ($aus as &$l) if (is_array($l) && array_is_list($l)) foreach ($l as &$z) foreach (['zeit', 'geaendert'] as $f) if (isset($z[$f])) $z[$f] = $zeit((int)$z[$f]);
        unset($l, $z);
        return json_encode($aus, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }
}
