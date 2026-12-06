<?php
declare(strict_types=1);
namespace KienzleKasse;

/**
 * Rechnungsversand: Versandweg je Patient (Post oder verschlüsselte E-Mail, bei Post mit oder ohne Duplikat) und Sammelversand
 * markierter Rechnungen nach diesen Angaben bzw. der Regel aus den Einstellungen.
 * Der Patient wird nur über einen Prüfwert aus Name und Geburtsdatum wiedererkannt (kein Klartext); E-Mail-Adresse und
 * Handynummer liegen verschlüsselt in der Datenbank.
 */
final class Versand {
    public const STANDARD = ['none' => 'Auslassen (nur Patienten mit gespeichertem Versandweg)', 'post' => 'Per Post'];
    public const MAX = 50;

    public function __construct(private Config $config, private Database $db, private Letterxpress $post, private RechnungMail $mail) {}

    private function geheim(): string { return hex2bin((string)$this->config->get('app', 'encryption_key')); }

    public function schluessel(string $name, string $geburt): string {
        return hash_hmac('sha256', 'versand|' . T2medInvoice::name($name) . '|' . $geburt, $this->geheim());
    }

    private function kontaktLesen(string $cipher): array {
        $roh = base64_decode($cipher, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $klar = $roh !== false && strlen($roh) > $n ? sodium_crypto_secretbox_open(substr($roh, $n), substr($roh, 0, $n), $this->geheim()) : false;
        $d = $klar !== false ? json_decode($klar, true) : null;
        return ['email' => is_array($d) && is_string($d['email'] ?? null) ? $d['email'] : '', 'handy' => is_array($d) && is_string($d['handy'] ?? null) ? $d['handy'] : ''];
    }

    private function rechnung(string $id): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Rechnung.', 422);
        return $this->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$id]) ?? throw new Problem('Diese Rechnung gibt es nicht (mehr).', 404);
    }

    /**
     * Versandweg des Patienten dieser Rechnung: gespeichert oder die Vorgabe aus den Einstellungen.
     * @return array{weg:string,duplikat:bool,email:string,handy:string,gespeichert:bool}
     */
    public function wahl(array $row): array {
        $g = $this->db->one('SELECT * FROM patient_versand WHERE schluessel=?', [$this->schluessel((string)$row['patient_name'], (string)$row['patient_birthdate'])]);
        if ($g !== null) return ['weg' => (string)$g['weg'], 'duplikat' => (bool)$g['duplikat'], 'gespeichert' => true] + $this->kontaktLesen((string)$g['kontakt']);
        return ['weg' => $this->config->get('versand', 'standard', 'none') === 'post' ? 'post' : '', 'duplikat' => (bool)$this->config->get('versand', 'duplikat', false),
            'email' => '', 'handy' => '', 'gespeichert' => false];
    }

    public function wahlZurRechnung(string $id): array { return $this->wahl($this->rechnung($id)); }

    /** Versandweg dauerhaft für den Patienten dieser Rechnung speichern (weg: '' = keiner, post, mail). */
    public function merken(string $id, array $eingabe): array {
        $row = $this->rechnung($id);
        if ((string)$row['patient_name'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$row['patient_birthdate'])) {
            throw new Problem('Auf dieser Rechnung fehlen Name oder Geburtsdatum; der Versandweg lässt sich dem Patienten nicht zuordnen.', 409);
        }
        $weg = (string)($eingabe['weg'] ?? '');
        if (!in_array($weg, ['', 'post', 'mail'], true)) throw new Problem('Unbekannter Versandweg.', 422);
        $email = trim((string)($eingabe['email'] ?? ''));
        $handyRoh = trim((string)($eingabe['handy'] ?? ''));
        if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254)) throw new Problem('Bitte eine gültige E-Mail-Adresse eingeben.', 422);
        $handy = RechnungMail::handy($handyRoh);
        if ($handyRoh !== '' && $handy === '') throw new Problem('Bitte die Handynummer mit Vorwahl eingeben, z. B. 0170 1234567.', 422);
        if ($weg === 'mail' && $email === '') throw new Problem('Für den Versand per E-Mail fehlt die E-Mail-Adresse.', 422);
        if ($weg === 'mail' && $this->mail->weg() === 'sms' && $handy === '') throw new Problem('Für das Passwort per SMS fehlt die Handynummer.', 422);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $kontakt = $email === '' && $handy === '' ? '' : base64_encode($nonce . sodium_crypto_secretbox((string)json_encode(['email' => $email, 'handy' => $handy]), $nonce, $this->geheim()));
        $this->db->query('INSERT INTO patient_versand(schluessel,weg,duplikat,kontakt,updated_at) VALUES(?,?,?,?,?) ON CONFLICT(schluessel) DO UPDATE SET weg=excluded.weg,duplikat=excluded.duplikat,kontakt=excluded.kontakt,updated_at=excluded.updated_at',
            [$this->schluessel((string)$row['patient_name'], (string)$row['patient_birthdate']), $weg, !empty($eingabe['duplikat']) ? 1 : 0, $kontakt, time()]);
        return $this->wahl($row);
    }

    /** Gespeicherten Versandweg des Patienten dieser Rechnung löschen (es gilt wieder die Vorgabe). */
    public function vergessen(string $id): array {
        $row = $this->rechnung($id);
        $this->db->query('DELETE FROM patient_versand WHERE schluessel=?', [$this->schluessel((string)$row['patient_name'], (string)$row['patient_birthdate'])]);
        return $this->wahl($row);
    }

    /**
     * Was beim Sammelversand mit dieser Rechnung geschähe: weg post|mail oder '' mit Grund.
     * @return array{weg:string,duplikat:bool,grund:string,gespeichert:bool}
     */
    public function plan(array $row): array {
        $w = $this->wahl($row);
        $aus = fn(string $weg, string $grund = ''): array => ['weg' => $weg, 'duplikat' => $weg === 'post' && $w['duplikat'], 'grund' => $grund, 'gespeichert' => $w['gespeichert']];
        $postGrund = match (true) {
            !$this->post->enabled() => 'Versand per Post ist nicht eingeschaltet.',
            $row['pdf'] === null => 'Original-PDF liegt nicht mehr vor.',
            Letterxpress::locked($row) => 'Bereits per Post gesendet.',
            default => '',
        };
        if ($w['weg'] === 'mail') {
            $grund = ($row['mail_status'] ?? '') === 'sent' ? 'Bereits per E-Mail gesendet.' : $this->mail->hindernis($row, $w['email'], $w['handy']);
            if ($grund === '') return $aus('mail');
            $ersatz = $this->config->get('versand', 'ersatz', false) && ($row['mail_status'] ?? '') !== 'sent';
            return $ersatz && $postGrund === '' ? $aus('post') : $aus('', $grund);
        }
        if ($w['weg'] === 'post') return $postGrund === '' ? $aus('post') : $aus('', $postGrund);
        return $aus('', 'Kein Versandweg für diesen Patienten gespeichert.');
    }

    /** Kurzfassung für Listen (ohne Kontaktdaten). */
    public function planKurz(array $row): array {
        $w = $this->wahl($row);
        return $this->plan($row) + ['wunsch' => $w['weg']];
    }

    /** Eine Rechnung nach Plan versenden. */
    public function senden(string $id): array {
        $row = $this->rechnung($id);
        $plan = $this->plan($row);
        if ($plan['weg'] === '') throw new Problem('Rechnung ' . $row['invoice_number'] . ': ' . $plan['grund'], 409);
        if ($plan['weg'] === 'post') return ['weg' => 'post'] + $this->post->send($id, $plan['duplikat']);
        $w = $this->wahl($row);
        return ['weg' => 'mail'] + $this->mail->send($id, $w['email'], $w['handy']);
    }

    /** Sammelversand: jede Rechnung einzeln, Fehler werden gesammelt statt abzubrechen. */
    public function sammel(array $ids): array {
        $ids = array_values(array_unique(array_filter($ids, 'is_string')));
        if (!$ids) throw new Problem('Keine Rechnung ausgewählt.', 422);
        if (count($ids) > self::MAX) throw new Problem('Bitte höchstens ' . self::MAX . ' Rechnungen auf einmal auswählen.', 422);
        $post = $mail = 0;
        $fehler = [];
        foreach ($ids as $id) {
            try {
                $e = $this->senden($id);
                if (($e['status'] ?? '') === 'unknown') $fehler[] = (string)$e['message'];
                elseif ($e['weg'] === 'post') $post++;
                else $mail++;
            } catch (Problem $p) {
                $fehler[] = $p->getMessage();
            }
        }
        $teile = [];
        if ($post) $teile[] = $post . ' per Post';
        if ($mail) $teile[] = $mail . ' per E-Mail';
        $text = $teile ? 'Versendet: ' . implode(', ', $teile) . '.' : 'Es wurde nichts versendet.';
        if ($fehler) $text .= ' Nicht versendet: ' . count($fehler) . ' (' . mb_substr(implode(' ', array_unique($fehler)), 0, 500) . ')';
        return ['post' => $post, 'mail' => $mail, 'fehler' => count($fehler), 'message' => $text];
    }
}
