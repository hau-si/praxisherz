<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

/**
 * E-Mails des Forums über eine Warteschlange; verschickt wird nach der Antwort an den Browser. Betreff und Text sind fest und nennen nie Titel, Text oder Namen
 * aus dem Forum (nur die Einladung nennt die Praxis, die einlädt), denn ein Postfach ist nicht geschützt. Der Inhalt der Warteschlange ist verschlüsselt.
 */
final class Boten {
    private const VERSUCHE = 3;
    private const FUSS = "\n\nDiese E-Mail kommt vom Praxisherz Forum. Fragen: %s?s=kontakt\n";

    /** @param ?\Closure $senden fn(string $an, string $betreff, string $text): void, $an '' = Herausgeber. null = nicht eingerichtet */
    public function __construct(private Daten $d, private ?\Closure $senden, private string $adresse) {}

    public function bereit(): bool { return $this->senden !== null; }

    /** $konto 0: Empfänger steht in $daten['an'] oder ist der Herausgeber */
    public function legen(string $art, int $konto, array $daten = []): void {
        $this->d->tun('INSERT INTO post (art, konto, daten, zeit) VALUES (?,?,?,?)', $art, $konto, $this->d->verschluesseln(json_encode($daten, JSON_THROW_ON_ERROR)), time());
    }

    /** Höchstens $anzahl E-Mails in $sekunden. @param \Closure $darf fn(int $konto): ?string Adresse, wenn das Konto gerade Zugang hat */
    public function austragen(\Closure $darf, int $anzahl = 10, int $sekunden = 20): int {
        if (!$this->senden) return 0;
        $ende = time() + $sekunden;
        $n = 0;
        while ($n < $anzahl && time() < $ende) {
            $z = $this->d->eins("SELECT * FROM post WHERE frei<=? ORDER BY art<>'code', id LIMIT 1", time());
            if (!$z) break;
            // Erst in Besitz nehmen, dann schicken: zwei Aufrufe zugleich verschicken nichts doppelt
            if ($this->d->tun('UPDATE post SET frei=?, versuche=versuche+1 WHERE id=? AND frei=?', time() + 300 * ($z['versuche'] + 1), $z['id'], $z['frei']) === 0) continue;
            $n++;
            $daten = (array)json_decode($this->d->entschluesseln($z['daten']), true);
            $an = $z['konto'] ? $this->empfaenger($z, $daten, $darf) : (string)($daten['an'] ?? '');
            $veraltet = $z['art'] === 'code' && $z['zeit'] < time() - Zugang::CODE_ZEIT;
            if ($an === null || $veraltet) {
                $this->d->tun('DELETE FROM post WHERE id=?', $z['id']);
                continue;
            }
            try {
                [$betreff, $text] = $this->text($z['art'], (int)$z['konto'], $daten);
                ($this->senden)($an, $betreff, $text . sprintf(self::FUSS, $this->adresse . '/'));
                $this->d->tun('DELETE FROM post WHERE id=?', $z['id']);
                if ($this->d->wert('post_fehler') > 0) foreach (['post_fehler', 'post_seit'] as $x) $this->d->wertSetzen($x, 0);
            } catch (\Throwable $e) {
                error_log('Forum: E-Mail (' . $z['art'] . ') ging nicht heraus, Versuch ' . ($z['versuche'] + 1));       // nie die Adresse
                // Für die Verwaltung: seit wann und wie viele, ohne Adresse
                if (!$this->d->wert('post_fehler')) $this->d->wertSetzen('post_seit', time());
                $this->d->wertSetzen('post_fehler', $this->d->wert('post_fehler') + 1);
                if ($z['versuche'] + 1 >= self::VERSUCHE) $this->d->tun('DELETE FROM post WHERE id=?', $z['id']);
            }
        }
        return $n;
    }

    private function empfaenger(array $z, array $daten, \Closure $darf): ?string {
        $konto = (int)$z['konto'];
        // Hinweise auf Neues nur an Mitglieder mit Zugang, die es noch wollen; eine Entscheidung über Beitrag oder Zugang erfährt auch, wer gesperrt ist
        if ($z['art'] === 'antwort') return $this->d->eins('SELECT 1 FROM folgen WHERE thema=? AND konto=?', (int)$daten['thema'], $konto) ? $darf($konto) : null;
        if ($z['art'] === 'neuigkeit') return $this->d->eins('SELECT 1 FROM konten WHERE id=? AND news_mail=1', $konto) ? $darf($konto) : null;
        return $this->d->eins("SELECT email FROM konten WHERE id=? AND stand<>'weg' AND herausgeber=0", $konto)['email'] ?? null;
    }

    /** @return array{string,string} */
    private function text(string $art, int $konto, array $w): array {
        $forum = $this->adresse . '/';
        $thema = $forum . '?t=' . (int)($w['thema'] ?? 0);
        $grund = Text::zeile((string)($w['grund'] ?? ''));
        return match ($art) {
            'code' => ['Praxisherz Forum: Ihr Code', "Guten Tag,\n\nIhr Code für das Forum:\n\n" . substr($w['code'], 0, 4) . ' ' . substr($w['code'], 4)
                . "\n\nEr gilt 10 Minuten und nur in dem Browser, in dem Sie ihn angefordert haben. Bitte geben Sie ihn nicht weiter.\n\nNicht angefordert? Dann tun Sie bitte nichts."],
            'einladung' => ['Praxisherz Forum: Einladung Ihrer Praxis', "Guten Tag,\n\ndie Praxis „" . Text::zeile((string)($w['praxis'] ?? '')) . "“ hat Sie in das Praxisherz Forum eingeladen. Dort helfen sich Praxen, die mit Praxisherz arbeiten.\n\n"
                . "So geht es:\n1. $forum öffnen.\n2. Diese E-Mail-Adresse eintragen.\n3. Den Code aus der nächsten E-Mail eintragen.\n\nDie Einladung gilt " . Daten::EINLADUNG . ' Tage. Sie möchten nicht? Dann tun Sie bitte nichts.'],
            'antwort' => ['Praxisherz Forum: neue Antwort', "Guten Tag,\n\nin einem Thema, dem Sie folgen, gibt es eine neue Antwort:\n$thema\n\nBis Sie das Thema gelesen haben, schreiben wir Ihnen dazu nicht noch einmal.\n\n"
                . "Keine E-Mails mehr zu diesem Thema:\n" . $forum . '?s=ab&k=' . $this->abwert($konto, (int)$w['thema'])],
            'neuigkeit' => ['Praxisherz Forum: Neuigkeit', "Guten Tag,\n\nim Forum gibt es eine Neuigkeit:\n$thema\n\nKeine Neuigkeiten mehr per E-Mail:\n" . $forum . '?s=ab&k=' . $this->abwert($konto, 0)],
            'entfernt' => ['Praxisherz Forum: Ihr Beitrag', "Guten Tag,\n\nwir haben einen Beitrag von Ihnen entfernt.\nGrund: $grund\n\nSie sehen das anders? Schreiben Sie uns bitte. Den Weg nennt die Seite „Kontakt“."],
            'gesperrt' => ['Praxisherz Forum: Ihr Zugang', "Guten Tag,\n\nwir haben Ihren Zugang zum Forum gesperrt.\nGrund: $grund\n\nSie sehen das anders? Schreiben Sie uns bitte. Den Weg nennt die Seite „Kontakt“."],
            'ende' => ['Praxisherz Forum: Ihr Konto', "Guten Tag,\n\nIhr Konto im Forum ist gelöscht. Sie können sich damit nicht mehr anmelden.\n\n"
                . (empty($w['texte']) ? 'Ihre Beiträge stehen noch dort, aber ohne Ihren Namen und ohne Ihre Praxis. Möchten Sie eine Kopie Ihrer Daten, oder sollen wir die Beiträge löschen? Schreiben Sie uns bitte. Den Weg nennt die Seite „Kontakt“.'
                    . "\n\nNennen Sie dabei diese Kennung, nur damit finden wir Ihre Beiträge:\n" . $w['kennung'] : 'Ihre Beiträge sind ebenfalls gelöscht.')],
            'meldung' => ['Praxisherz Forum: neue Meldung (Nr. ' . (int)$w['nr'] . ')', "Guten Tag,\n\nein Beitrag im Forum wurde gemeldet. Bitte sehen Sie nach:\nVerwaltung → Forum → „Forum als Herausgeber öffnen“ → Meldungen."],
            'erledigt' => ['Praxisherz Forum: Ihre Meldung', "Guten Tag,\n\ndanke für Ihre Meldung. Wir haben sie geprüft.\nErgebnis: " . $grund],
            default => throw new \RuntimeException('Unbekannte Art'),
        };
    }

    // ---- Abbestellen ohne Anmeldung ($thema 0 = Neuigkeiten)

    public function abwert(int $konto, int $thema): string { return "$konto.$thema." . substr($this->d->pruefwert('ab', "$konto.$thema"), 0, 32); }

    /** @return ?array{int,int} */
    public function abpruefen(string $k): ?array {
        return preg_match('/^(\d{1,9})\.(\d{1,9})\.[0-9a-f]{32}$/D', $k, $m) && hash_equals($this->abwert((int)$m[1], (int)$m[2]), $k) ? [(int)$m[1], (int)$m[2]] : null;
    }

    public function abbestellen(int $konto, int $thema): void {
        if ($thema) $this->d->tun('DELETE FROM folgen WHERE konto=? AND thema=?', $konto, $thema);
        else $this->d->tun('UPDATE konten SET news_mail=0 WHERE id=?', $konto);
    }
}
