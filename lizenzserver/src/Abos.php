<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Abonnements (Plan: docs/ABO.md). Diese Klasse kennt keinen bestimmten Zahlungsdienst: Sie hält je Lizenz die Stellen, die Zahlweise und den
 * Stand fest und verlängert die Lizenz, sobald der Zahlungsdienst eine Zahlung meldet (Zahlung::… ruft bezahlt()).
 *
 * Stand: '' (kein Abo) | offen (Bezahlvorgang begonnen) | aktiv | pausiert | gekuendigt.
 * Pause: nichts wird abgebucht, die Lizenz meldet „pausiert“ (die Basis sperrt sofort, Telefon und Fax laufen); Fortsetzen hebt das auf.
 * Praxis wirbt Praxis: Hat die geworbene Praxis WERBUNG_MONATE Monate bezahlt, bekommen beide einen Monat gutgeschrieben (je geworbener Praxis einmal).
 */
final class Abos {
    public const PUFFER_TAGE = 5;      // so lange gilt die Lizenz über den bezahlten Zeitraum hinaus (Lastschriften brauchen einige Tage)
    private \PDO $db;
    public readonly Tarife $tarife;
    public readonly Partner $partner;

    public function __construct(string $datei, private Lizenzen $lizenzen, ?Tarife $tarife = null, ?Partner $partner = null) {
        $this->tarife = $tarife ?? new Tarife($datei);
        $this->partner = $partner ?? new Partner($datei);
        $this->db = Lizenzen::verbindung($datei);
        $this->db->exec('CREATE TABLE IF NOT EXISTS abos (lizenz INTEGER PRIMARY KEY, stand TEXT NOT NULL DEFAULT \'\', stellen TEXT NOT NULL DEFAULT \'{}\', zahlweise TEXT NOT NULL DEFAULT \'monat\',
            bezahlt_bis INTEGER NOT NULL DEFAULT 0, monate INTEGER NOT NULL DEFAULT 0, code TEXT NOT NULL UNIQUE, geworben_von INTEGER NOT NULL DEFAULT 0, werbung_erledigt INTEGER NOT NULL DEFAULT 0,
            gutschrift_monate INTEGER NOT NULL DEFAULT 0, kunde TEXT NOT NULL DEFAULT \'\', vertrag TEXT NOT NULL DEFAULT \'\', geaendert INTEGER NOT NULL DEFAULT 0)');
        // Spalten seit Lizenzserver 0.1.0-beta.12: Tarif (0 = Standard) und Vertriebspartner.
        $spalten = array_column($this->db->query('PRAGMA table_info(abos)')->fetchAll(), 'name');
        if (!in_array('tarif', $spalten, true)) $this->db->exec('ALTER TABLE abos ADD COLUMN tarif INTEGER NOT NULL DEFAULT 0');
        if (!in_array('partner', $spalten, true)) $this->db->exec('ALTER TABLE abos ADD COLUMN partner INTEGER NOT NULL DEFAULT 0');
        // Bezahlte Rechnungen (Nettobetrag für Übersicht und Partner-Provision; keine Zahlungsdaten). beleg = Rechnungsnummer beim Zahlungsdienst.
        $this->db->exec('CREATE TABLE IF NOT EXISTS zahlungen (id INTEGER PRIMARY KEY, lizenz INTEGER NOT NULL, zeit INTEGER NOT NULL, netto_cent INTEGER NOT NULL, beleg TEXT NOT NULL DEFAULT \'\',
            partner INTEGER NOT NULL DEFAULT 0, art TEXT NOT NULL DEFAULT \'\')');
    }

    /** Abo-Zeile einer Lizenz (legt sie mit eigenem Empfehlungscode an, falls es sie noch nicht gibt). */
    public function von(int $lizenz): array {
        $q = $this->db->prepare('SELECT * FROM abos WHERE lizenz=?');
        $q->execute([$lizenz]);
        $a = $q->fetch();
        if (!$a) {
            $code = '';
            for ($i = 0; $i < 8; $i++) $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
            $this->db->prepare('INSERT INTO abos (lizenz, code, geaendert) VALUES (?,?,?)')->execute([$lizenz, $code, time()]);
            return $this->von($lizenz);
        }
        $a['stellen'] = json_decode((string)$a['stellen'], true) ?: [];
        foreach (['lizenz', 'bezahlt_bis', 'monate', 'geworben_von', 'werbung_erledigt', 'gutschrift_monate', 'tarif', 'partner'] as $k) $a[$k] = (int)$a[$k];
        return $a;
    }

    private function setzen(int $lizenz, array $werte): void {
        $this->von($lizenz);
        $werte['geaendert'] = time();
        $this->db->prepare('UPDATE abos SET ' . implode(',', array_map(static fn($k) => $k . '=?', array_keys($werte))) . ' WHERE lizenz=?')->execute([...array_values($werte), $lizenz]);
    }

    /** Tarif eines Abos (unbekannt oder 0 = Standardtarif). */
    public function tarif(array $abo): array { return $this->tarife->fuer($abo['tarif']); }

    /** Preis des Abos in Cent (netto) je Zahlweise bzw. je Monat. */
    public function preis(array $abo): int { return $abo['stellen'] === [] ? 0 : Preis::fuer($abo['stellen'], $abo['zahlweise'], $this->tarif($abo)); }
    public function monatspreis(array $abo): int { return $abo['stellen'] === [] ? 0 : Preis::monat($abo['stellen'], $this->tarif($abo)); }

    /**
     * Was die Praxis sieht (geht signiert an den Praxisserver): Stand, Stellen, Zahlweise, Preis, eigener Empfehlungscode und die Preisangaben des Tarifs
     * (damit der Rechner der Basis richtig rechnet). Keine Kundennummern.
     */
    public function auskunft(int $lizenz): array {
        $a = $this->von($lizenz);
        $hat = $a['stellen'] !== [];
        return ['stand' => $a['stand'], 'stellen' => $hat ? Preis::pruefen($a['stellen']) : (object)[], 'zahlweise' => $a['zahlweise'], 'bezahlt_bis' => $a['bezahlt_bis'],
            'preis_cent' => $this->preis($a), 'code' => $a['code'], 'gutschrift_monate' => $a['gutschrift_monate'], 'tarif' => Preis::satz($this->tarif($a))];
    }

    /** Bezahlvorgang beginnen: Angaben merken (Stand „offen“). Den Vorgang selbst legt der Zahlungsdienst an. */
    public function beginnen(int $lizenz, array $stellen, string $zahlweise, string $empfehlung = ''): array {
        $stellen = Preis::pruefen($stellen);
        if (!in_array($zahlweise, ['monat', 'jahr'], true)) throw new Fehler('Zahlweise unbekannt (monatlich oder jährlich).');
        $a = $this->von($lizenz);
        if (in_array($a['stand'], ['aktiv', 'pausiert'], true)) throw new Fehler('Für diese Lizenz läuft schon ein Abo. Stellen lassen sich dort ändern.');
        // Code: Empfehlungscode einer anderen Praxis (Praxis wirbt Praxis) oder Code eines Vertriebspartners.
        $werber = 0;
        $partner = 0;
        $empfehlung = strtoupper(trim($empfehlung));
        if ($empfehlung !== '') {
            $werber = $this->zuCode($empfehlung);
            $partner = $werber === 0 ? (int)($this->partner->zuCode($empfehlung)['id'] ?? 0) : 0;
            if (($werber === 0 && $partner === 0) || $werber === $lizenz) throw new Fehler('Der Empfehlungscode ist nicht bekannt.');
        }
        // Tarif: einer Lizenz von Hand zugeteilter Tarif bleibt, sonst der Standardtarif zum Zeitpunkt des Abschlusses.
        $tarif = $a['tarif'] > 0 && $this->tarife->eine($a['tarif']) ? $a['tarif'] : $this->tarife->standard()['id'];
        $this->setzen($lizenz, ['stand' => 'offen', 'stellen' => json_encode($stellen), 'zahlweise' => $zahlweise, 'tarif' => $tarif]
            + ($a['monate'] === 0 ? ['geworben_von' => $werber] + ($a['partner'] === 0 ? ['partner' => $partner] : []) : []));
        return $this->von($lizenz);
    }

    public function lizenzDa(int $lizenz): bool { return $lizenz > 0 && $this->lizenzen->eine($lizenz) !== null; }

    public function praxis(int $lizenz): string { return (string)($this->lizenzen->eine($lizenz)['praxis'] ?? ''); }

    /** Meldung des Zahlungsdienstes schon verarbeitet? (Stripe schickt Meldungen bei Bedarf mehrfach.) */
    public function ereignisBekannt(string $id): bool {
        $this->db->exec('CREATE TABLE IF NOT EXISTS ereignisse (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL)');
        $q = $this->db->prepare('SELECT 1 FROM ereignisse WHERE id=?');
        $q->execute([$id]);
        return $q->fetchColumn() !== false;
    }

    /** Meldung als verarbeitet merken (90 Tage). */
    public function ereignisMerken(string $id): void {
        $this->db->prepare('INSERT OR IGNORE INTO ereignisse (id, zeit) VALUES (?,?)')->execute([$id, time()]);
        if (random_int(1, 100) === 1) $this->db->prepare('DELETE FROM ereignisse WHERE zeit < ?')->execute([time() - 90 * 86400]);
    }

    /** Mehrere Änderungen zusammen: alle oder keine. Innerhalb einer laufenden Transaktion läuft $tun einfach mit. */
    public function transaktion(callable $tun): mixed {
        if ($this->db->inTransaction()) return $tun();
        $this->db->beginTransaction();
        try {
            $ergebnis = $tun();
            $this->db->commit();
            return $ergebnis;
        } catch (\Throwable $f) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $f;
        }
    }

    /** Abo-Zeile einer gelöschten Lizenz entfernen. Bezahlte Rechnungen (zahlungen) bleiben für die Übersicht. */
    public function entfernen(int $lizenz): void { $this->db->prepare('DELETE FROM abos WHERE lizenz=?')->execute([$lizenz]); }

    /** Lizenz zu einem Empfehlungscode einer Praxis (0 = keiner). */
    public function zuCode(string $code): int {
        $q = $this->db->prepare('SELECT lizenz FROM abos WHERE code=?');
        $q->execute([strtoupper(trim($code))]);
        return (int)($q->fetchColumn() ?: 0);
    }

    public function vertrag(int $lizenz, string $kunde, string $vertrag): void { $this->setzen($lizenz, ['kunde' => $kunde, 'vertrag' => $vertrag]); }

    /** Tarif einer Lizenz von Hand setzen (Verwaltung). Bei laufendem Abo stellt der Aufrufer den Zahlungsdienst um. */
    public function tarifSetzen(int $lizenz, int $tarif): array {
        $this->tarife->eine($tarif) ?? throw new Fehler('Tarif nicht gefunden.');
        $this->setzen($lizenz, ['tarif' => $tarif]);
        return $this->von($lizenz);
    }

    /** Lizenzen, deren Abo auf einem bestimmten Tarif steht (0 = alle mit Abo). */
    public function aufTarif(int $tarif): array {
        $q = $this->db->prepare("SELECT lizenz FROM abos WHERE stellen != '{}'" . ($tarif > 0 ? ' AND tarif=?' : ''));
        $q->execute($tarif > 0 ? [$tarif] : []);
        return array_map('intval', $q->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Anzahl laufender Abos (aktiv, pausiert, offen) je Tarif; Tarif 0 zählt zum Standard (Aufrufer). */
    public function jeTarif(): array {
        $out = [];
        foreach ($this->db->query("SELECT tarif, COUNT(*) AS n FROM abos WHERE stand IN ('offen','aktiv','pausiert') GROUP BY tarif")->fetchAll() as $z) $out[(int)$z['tarif']] = (int)$z['n'];
        return $out;
    }

    /** Alle Abos mit Stand (für die Verwaltung), je Lizenz. */
    public function alle(): array {
        $out = [];
        foreach ($this->db->query('SELECT lizenz FROM abos')->fetchAll(\PDO::FETCH_COLUMN) as $l) $out[(int)$l] = $this->von((int)$l);
        return $out;
    }

    /** Praxis wirbt Praxis: geworbene Lizenzen mit Werber, bezahlten Monaten und ob die Gutschrift schon erteilt ist. */
    public function empfehlungen(): array {
        return array_map(static fn(array $z): array => array_map('intval', $z),
            $this->db->query('SELECT lizenz, geworben_von, monate, werbung_erledigt FROM abos WHERE geworben_von > 0 ORDER BY geaendert DESC')->fetchAll());
    }

    /** Bezahlte Rechnung festhalten (Übersicht, Partner-Provision). $art: erste|folge|sonstige. Eine Rechnungsnummer zählt nur einmal. */
    public function zahlungMerken(int $lizenz, int $nettoCent, string $beleg, string $art): bool {
        if ($beleg !== '') {
            $q = $this->db->prepare('SELECT COUNT(*) FROM zahlungen WHERE beleg=?');
            $q->execute([$beleg]);
            if ((int)$q->fetchColumn() > 0) return false;
        }
        $this->db->prepare('INSERT INTO zahlungen (lizenz, zeit, netto_cent, beleg, partner, art) VALUES (?,?,?,?,?,?)')
            ->execute([$lizenz, time(), max(0, $nettoCent), mb_substr($beleg, 0, 100), $this->von($lizenz)['partner'], $art]);
        return true;
    }

    /** Bezahlte Rechnungen, neueste zuerst; $partner > 0: nur die Praxen dieses Partners. */
    public function zahlungen(int $partner = 0, int $anzahl = 500): array {
        $q = $this->db->prepare('SELECT * FROM zahlungen' . ($partner > 0 ? ' WHERE partner=?' : '') . ' ORDER BY zeit DESC, id DESC LIMIT ' . max(1, min(100000, $anzahl)));
        $q->execute($partner > 0 ? [$partner] : []);
        return $q->fetchAll();
    }

    /** Anzahl der Praxen je Partner. */
    public function jePartner(): array {
        $out = [];
        foreach ($this->db->query('SELECT partner, COUNT(*) AS n FROM abos WHERE partner > 0 GROUP BY partner')->fetchAll() as $z) $out[(int)$z['partner']] = (int)$z['n'];
        return $out;
    }

    public function zuVertrag(string $vertrag): int {
        if ($vertrag === '') return 0;
        $q = $this->db->prepare('SELECT lizenz FROM abos WHERE vertrag=?');
        $q->execute([$vertrag]);
        return (int)($q->fetch()['lizenz'] ?? 0);
    }

    /**
     * Der Zahlungsdienst meldet eine bezahlte Rechnung: Abo aktiv, bezahlter Zeitraum und Lizenz verlängert. $bis = Ende des bezahlten Zeitraums
     * (0 = selbst rechnen: ab dem bisherigen Ende bzw. ab jetzt einen Monat oder ein Jahr). $nettoCent < 0: Preis des Abos.
     * Liefert die Lizenzen, die eine Werbe-Gutschrift bekommen.
     */
    public function bezahlt(int $lizenz, int $bis = 0, int $nettoCent = -1, string $beleg = ''): array {
        return $this->transaktion(fn(): array => $this->bezahltBuchen($lizenz, $bis, $nettoCent, $beleg));
    }

    private function bezahltBuchen(int $lizenz, int $bis, int $nettoCent, string $beleg): array {
        $a = $this->von($lizenz);
        if ($a['stellen'] === []) throw new Fehler('Für diese Lizenz wurde kein Abo begonnen.');
        if (!$this->zahlungMerken($lizenz, $nettoCent < 0 ? $this->preis($a) : $nettoCent, $beleg, $a['monate'] === 0 ? 'erste' : 'folge')) return [];
        if ($bis <= 0) $bis = (new \DateTimeImmutable('@' . max(time(), $a['bezahlt_bis'])))->modify($a['zahlweise'] === 'jahr' ? '+1 year' : '+1 month')->getTimestamp();
        $monate = $a['monate'] + ($a['zahlweise'] === 'jahr' ? 12 : 1);
        $this->setzen($lizenz, ['stand' => $a['stand'] === 'pausiert' ? 'pausiert' : 'aktiv', 'bezahlt_bis' => $bis, 'monate' => $monate]);
        $this->lizenzen->laufzeit($lizenz, $bis + self::PUFFER_TAGE * 86400);
        $gutschrift = [];
        if ($a['geworben_von'] > 0 && $a['werbung_erledigt'] === 0 && $monate >= Preis::WERBUNG_MONATE) {
            $this->setzen($lizenz, ['werbung_erledigt' => 1]);
            foreach ([$lizenz, $a['geworben_von']] as $wer) {
                if (!$this->lizenzen->eine($wer)) continue;
                $this->db->prepare('UPDATE abos SET gutschrift_monate = gutschrift_monate + 1 WHERE lizenz=?')->execute([$wer]);
                $gutschrift[] = $wer;
            }
        }
        return $gutschrift;
    }

    /** Stellen ändern (laufendes Abo). Die anteilige Verrechnung macht der Zahlungsdienst. */
    public function aendern(int $lizenz, array $stellen): array {
        $a = $this->von($lizenz);
        if (!in_array($a['stand'], ['aktiv', 'pausiert'], true)) throw new Fehler('Es läuft kein Abo, das sich ändern ließe.');
        $this->setzen($lizenz, ['stellen' => json_encode(Preis::pruefen($stellen))]);
        return $this->von($lizenz);
    }

    public function pausieren(int $lizenz, bool $pause): array {
        $a = $this->von($lizenz);
        if ($pause && $a['stand'] !== 'aktiv') throw new Fehler('Nur ein laufendes Abo lässt sich pausieren.');
        if (!$pause && $a['stand'] !== 'pausiert') throw new Fehler('Das Abo ist nicht pausiert.');
        $this->setzen($lizenz, ['stand' => $pause ? 'pausiert' : 'aktiv']);
        return $this->von($lizenz);
    }

    /** Kündigung oder endgültig ausgebliebene Zahlung: nichts wird mehr verlängert; die Lizenz läuft zum bezahlten Ende aus. */
    public function beenden(int $lizenz): void { $this->setzen($lizenz, ['stand' => 'gekuendigt', 'vertrag' => '']); }

    /** Gutgeschriebenen Gratismonat einlösen (macht der Zahlungsdienst bei der nächsten Rechnung; hier wird er nur abgezogen). */
    public function gutschriftEinloesen(int $lizenz): bool {
        $q = $this->db->prepare('UPDATE abos SET gutschrift_monate = gutschrift_monate - 1 WHERE lizenz=? AND gutschrift_monate > 0');
        $q->execute([$lizenz]);
        return $q->rowCount() === 1;
    }
}
