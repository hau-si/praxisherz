<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Stripe als Zahlungsdienst (docs/ABO.md). Stripe übernimmt Bezahlseite, Rechnungen, Lastschrift/Karte, Mahnungen, Kundenportal und die
 * anteilige Verrechnung; der Lizenzserver legt nur Kunde und Abo an und verlängert die Lizenz, wenn Stripe eine bezahlte Rechnung meldet.
 * Zahlungsdaten erreichen den Lizenzserver nie.
 *
 * Preise: je Tarif vier Preise bei Stripe (Grundpreis und weitere Viertelstelle, je monatlich und jährlich), netto, Umsatzsteuer als Steuersatz
 * dazu. Ein Abo hat die Posten „Grundpreis“ (Stückzahl 1) und „weitere Viertelstelle“ (Stückzahl = Preis::weitere).
 */
final class StripeApi {
    /** Feste API-Fassung: Form der Antworten und Meldungen ändert sich nicht unbemerkt. Der Webhook wird mit derselben Fassung angelegt. */
    public const VERSION = '2024-06-20';
    public const MUSTER = '/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,250}$/D';

    public function __construct(private string $geheim, private string $basis = 'https://api.stripe.com') {
        if (!preg_match(self::MUSTER, $geheim)) throw new Fehler('Der Stripe-Schlüssel hat nicht die erwartete Form (sk_test_… oder rk_test_…).');
    }

    public function modus(): string { return str_contains($this->geheim, '_live_') ? 'live' : 'test'; }

    /** Werte für Stripe: Wahrheitswerte als true/false, verschachtelte Felder wie a[b][0]=… */
    public static function kodieren(array $daten): string {
        $norm = static function ($v) use (&$norm) {
            if (is_bool($v)) return $v ? 'true' : 'false';
            return is_array($v) ? array_map($norm, $v) : $v;
        };
        return http_build_query($norm($daten), '', '&', PHP_QUERY_RFC1738);
    }

    /**
     * $einmal: Kennung des Vorgangs (Kopfzeile Idempotency-Key). Stripe führt eine Anfrage mit derselben Kennung nur einmal aus; so
     * bleibt eine Wiederholung nach einem Abbruch ohne doppelte Wirkung. Fehler mit Code 503 sind vorübergehend (später erneut).
     */
    public function anfrage(string $methode, string $pfad, array $daten = [], string $einmal = ''): array {
        if (!preg_match('#^/v1/[A-Za-z0-9_/.-]{1,200}$#D', $pfad) || str_contains($pfad, '..')) throw new Fehler('Ungültige Stripe-Adresse.');
        $text = self::kodieren($daten);
        $url = $this->basis . $pfad . ($methode === 'GET' && $text !== '' ? '?' . $text : '');
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array_merge(['Authorization: Bearer ' . $this->geheim, 'Stripe-Version: ' . self::VERSION, 'Content-Type: application/x-www-form-urlencoded'],
                $einmal !== '' && $methode !== 'GET' && preg_match('/^[A-Za-z0-9_-]{1,200}$/D', $einmal) ? ['Idempotency-Key: ' . $einmal] : [])]);
        if ($methode !== 'GET') curl_setopt($c, CURLOPT_POSTFIELDS, $text);
        $roh = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $grund = curl_error($c);
        curl_close($c);
        if ($roh === false) throw new Fehler('Stripe ist nicht erreichbar (' . $grund . ').', 503);
        $j = json_decode((string)$roh, true);
        if (!is_array($j)) throw new Fehler('Stripe hat unerwartet geantwortet (HTTP ' . $code . ').', 502);
        if ($code >= 400) throw new Fehler('Stripe: ' . mb_substr((string)($j['error']['message'] ?? 'Fehler'), 0, 300) . ' (HTTP ' . $code . ')', $code >= 500 || $code === 429 || $code === 409 ? 503 : 502);
        return $j;
    }
}

final class ZahlungStripe implements Zahlung {
    public const EREIGNISSE = ['checkout.session.completed', 'invoice.paid', 'invoice.payment_failed', 'customer.subscription.updated', 'customer.subscription.deleted'];
    private const POSTEN = ['grund_monat', 'grund_jahr', 'viertel_monat', 'viertel_jahr'];

    /** $steuer: Umsatzsteuer in Prozent (0 = keine); $basis: Adresse des Lizenzservers (Rücksprung, wenn der Praxisserver keinen nennt). */
    public function __construct(private StripeApi $api, private Abos $abos, private Protokoll $protokoll, private int $steuer, private string $basis) {}

    private function schluessel(string $name): string { return 'stripe:' . $this->api->modus() . ':' . $name; }

    private static function id(string $praefix, string $id): string {
        if (!preg_match('/^' . $praefix . '_[A-Za-z0-9]{1,200}$/D', $id)) throw new Fehler('Unerwartete Kennung von Stripe.');
        return $id;
    }

    /** Produkt „Praxisherz“ bei Stripe (einmal je Modus angelegt). */
    public function produkt(): string {
        $id = $this->abos->tarife->wert($this->schluessel('produkt'));
        if ($id !== '') return $id;
        $p = $this->api->anfrage('POST', '/v1/products', ['name' => 'Praxisherz', 'description' => 'Software für die Arztpraxis (Abonnement)', 'metadata' => ['quelle' => 'praxisherz-lizenzserver']]);
        $id = self::id('prod', (string)($p['id'] ?? ''));
        $this->abos->tarife->wertSetzen($this->schluessel('produkt'), $id);
        return $id;
    }

    /** Steuersatz bei Stripe (je Prozentsatz einmal angelegt); '' ohne Umsatzsteuer. */
    public function steuersatz(): string {
        if ($this->steuer <= 0) return '';
        $k = $this->schluessel('steuer:' . $this->steuer);
        $id = $this->abos->tarife->wert($k);
        if ($id !== '') return $id;
        $t = $this->api->anfrage('POST', '/v1/tax_rates', ['display_name' => 'USt', 'description' => 'Umsatzsteuer ' . $this->steuer . ' %', 'percentage' => $this->steuer,
            'inclusive' => false, 'country' => 'DE', 'jurisdiction' => 'DE']);
        $id = self::id('txr', (string)($t['id'] ?? ''));
        $this->abos->tarife->wertSetzen($k, $id);
        return $id;
    }

    /** Die vier Preise eines Tarifs bei Stripe (fehlende werden angelegt). */
    public function preise(array $tarif): array {
        $ids = $this->abos->tarife->stripePreise($tarif['id'], $this->api->modus());
        if (count(array_intersect_key($ids, array_flip(self::POSTEN))) === 4) return $ids;
        $produkt = $this->produkt();
        $betrag = ['grund_monat' => $tarif['grund_cent'], 'grund_jahr' => Preis::jahrStueck($tarif['grund_cent'], $tarif['nachlass']),
            'viertel_monat' => $tarif['viertel_cent'], 'viertel_jahr' => Preis::jahrStueck($tarif['viertel_cent'], $tarif['nachlass'])];
        $namen = ['grund' => 'Grundpreis mit der ersten Arztstelle', 'viertel' => 'weitere Arztstelle (je Viertel)'];
        foreach (self::POSTEN as $posten) {
            if (isset($ids[$posten])) continue;
            [$art, $weise] = explode('_', $posten);
            $p = $this->api->anfrage('POST', '/v1/prices', ['product' => $produkt, 'currency' => 'eur', 'unit_amount' => $betrag[$posten], 'tax_behavior' => 'exclusive',
                'recurring' => ['interval' => $weise === 'jahr' ? 'year' : 'month'], 'nickname' => $tarif['name'] . ' (Nr. ' . $tarif['id'] . ') – ' . $namen[$art] . ($weise === 'jahr' ? ', jährlich' : ', monatlich'),
                'metadata' => ['tarif' => (string)$tarif['id'], 'posten' => $posten]]);
            $ids[$posten] = self::id('price', (string)($p['id'] ?? ''));
            $this->abos->tarife->stripePreiseSetzen($tarif['id'], $this->api->modus(), $ids);
        }
        return $ids;
    }

    /** Soll-Posten eines Abos: Preis-Kennung => Stückzahl. */
    public function posten(array $abo): array {
        $p = $this->preise($this->abos->tarif($abo));
        $weise = $abo['zahlweise'] === 'jahr' ? 'jahr' : 'monat';
        $out = [$p['grund_' . $weise] => 1];
        $n = Preis::weitere($abo['stellen']);
        if ($n > 0) $out[$p['viertel_' . $weise]] = $n;
        return $out;
    }

    public function start(array $lizenz, array $abo, string $zurueck): string {
        $kunde = $abo['kunde'];
        if ($kunde === '') {
            $k = $this->api->anfrage('POST', '/v1/customers', ['name' => mb_substr((string)($lizenz['praxis'] ?? ''), 0, 120) ?: 'Praxis ' . $abo['lizenz'],
                'preferred_locales' => ['de'], 'metadata' => ['lizenz' => (string)$abo['lizenz']]]);
            $kunde = self::id('cus', (string)($k['id'] ?? ''));
            $this->abos->vertrag($abo['lizenz'], $kunde, $abo['vertrag']);
        }
        $ziel = $zurueck !== '' ? $zurueck : $this->basis . '/zahlung/fertig';
        $posten = [];
        foreach ($this->posten($abo) as $preis => $menge) $posten[] = ['price' => $preis, 'quantity' => $menge];
        $steuer = $this->steuersatz();
        $s = $this->api->anfrage('POST', '/v1/checkout/sessions', ['mode' => 'subscription', 'customer' => $kunde, 'client_reference_id' => (string)$abo['lizenz'], 'line_items' => $posten,
            'subscription_data' => ['metadata' => ['lizenz' => (string)$abo['lizenz']]] + ($steuer !== '' ? ['default_tax_rates' => [$steuer]] : []),
            'metadata' => ['lizenz' => (string)$abo['lizenz']], 'success_url' => $ziel . (str_contains($ziel, '?') ? '&' : '?') . 'abo=bezahlt', 'cancel_url' => $ziel,
            'locale' => 'de', 'allow_promotion_codes' => true, 'billing_address_collection' => 'required', 'tax_id_collection' => ['enabled' => true],
            'customer_update' => ['name' => 'auto', 'address' => 'auto']]);
        $url = (string)($s['url'] ?? '');
        if (!preg_match('#^https://[^\s"<>]{1,1900}$#D', $url)) throw new Fehler('Stripe hat keine Bezahlseite geliefert.', 502);
        $this->protokoll->schreiben('praxis', 'Lizenz ' . $abo['lizenz'] . ': Bezahlseite bei Stripe geöffnet (' . Preis::text($abo['stellen']) . ', ' . ($abo['zahlweise'] === 'jahr' ? 'jährlich' : 'monatlich') . ').');
        return $url;
    }

    /** Posten des laufenden Abos an Stellen und Tarif angleichen (Stripe verrechnet anteilig). */
    public function aendern(array $abo): void {
        if ($abo['vertrag'] === '') return;
        $sub = $this->api->anfrage('GET', '/v1/subscriptions/' . self::id('sub', $abo['vertrag']));
        $soll = $this->posten($abo);
        $items = [];
        foreach ((array)($sub['items']['data'] ?? []) as $it) {
            $preis = (string)($it['price']['id'] ?? '');
            $id = self::id('si', (string)($it['id'] ?? ''));
            if (isset($soll[$preis])) {
                $items[] = ['id' => $id, 'quantity' => $soll[$preis]];
                unset($soll[$preis]);
            } else {
                $items[] = ['id' => $id, 'deleted' => true];
            }
        }
        foreach ($soll as $preis => $menge) $items[] = ['price' => $preis, 'quantity' => $menge];
        $this->api->anfrage('POST', '/v1/subscriptions/' . $abo['vertrag'], ['items' => $items, 'proration_behavior' => 'create_prorations']);
        $this->protokoll->schreiben('praxis', 'Lizenz ' . $abo['lizenz'] . ': Abo bei Stripe angepasst (' . Preis::text($abo['stellen']) . ', Tarif ' . $this->abos->tarif($abo)['name'] . ').');
    }

    public function pausieren(array $abo, bool $pause): void {
        if ($abo['vertrag'] === '') return;
        $this->api->anfrage('POST', '/v1/subscriptions/' . self::id('sub', $abo['vertrag']), ['pause_collection' => $pause ? ['behavior' => 'void'] : '']);
        $this->protokoll->schreiben('praxis', 'Lizenz ' . $abo['lizenz'] . ($pause ? ': Abo pausiert.' : ': Abo fortgesetzt.'));
    }

    public function portal(array $abo, string $zurueck): string {
        if ($abo['kunde'] === '') throw new Fehler('Zu diesem Abo gibt es noch keinen Kunden bei Stripe.');
        $konfig = $this->abos->tarife->wert($this->schluessel('portal'));
        $s = $this->api->anfrage('POST', '/v1/billing_portal/sessions', ['customer' => self::id('cus', $abo['kunde']), 'return_url' => $zurueck !== '' ? $zurueck : $this->basis . '/zahlung/fertig', 'locale' => 'de']
            + ($konfig !== '' ? ['configuration' => $konfig] : []));
        $url = (string)($s['url'] ?? '');
        if (!preg_match('#^https://[^\s"<>]{1,1900}$#D', $url)) throw new Fehler('Stripe hat kein Kundenportal geliefert.', 502);
        return $url;
    }

    /** Gratismonat als Guthaben beim Kunden (wird mit der nächsten Rechnung verrechnet; Guthaben gilt für den Bruttobetrag). */
    public function gutschrift(array $abo, int $cent, string $kennung = ''): void {
        if ($abo['kunde'] === '' || $cent <= 0) return;
        $brutto = intdiv($cent * (100 + max(0, $this->steuer)) + 50, 100);
        $this->api->anfrage('POST', '/v1/customers/' . self::id('cus', $abo['kunde']) . '/balance_transactions', ['amount' => -$brutto, 'currency' => 'eur',
            'description' => 'Gratismonat – Praxis wirbt Praxis', 'metadata' => ['lizenz' => (string)$abo['lizenz']]], $kennung);
        $this->protokoll->schreiben('stripe', 'Lizenz ' . $abo['lizenz'] . ': Gratismonat als Guthaben gutgeschrieben (' . Preis::euro($brutto) . ' brutto).');
    }

    /**
     * Einrichten bei Stripe: Produkt, Steuersatz, Preise des Standardtarifs, Kundenportal und Webhook. Liefert das Geheimnis des Webhooks
     * (nur jetzt sichtbar; der Aufrufer legt es in den Einstellungen ab). Ein früher angelegter Webhook wird ersetzt.
     */
    public function einrichten(string $webhookAdresse): string {
        $this->produkt();
        $this->steuersatz();
        $this->preise($this->abos->tarife->standard());
        $portal = $this->api->anfrage('POST', '/v1/billing_portal/configurations', ['business_profile' => ['headline' => 'Praxisherz – Abo, Zahlungsart und Rechnungen'],
            'features' => ['invoice_history' => ['enabled' => true], 'payment_method_update' => ['enabled' => true],
                'customer_update' => ['enabled' => true, 'allowed_updates' => ['name', 'email', 'address', 'tax_id']],
                'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end']], 'metadata' => ['quelle' => 'praxisherz-lizenzserver']]);
        $this->abos->tarife->wertSetzen($this->schluessel('portal'), self::id('bpc', (string)($portal['id'] ?? '')));
        $alt = $this->abos->tarife->wert($this->schluessel('webhook'));
        if ($alt !== '') {
            try { $this->api->anfrage('DELETE', '/v1/webhook_endpoints/' . self::id('we', $alt)); } catch (Fehler) { /* schon gelöscht */ }
        }
        $w = $this->api->anfrage('POST', '/v1/webhook_endpoints', ['url' => $webhookAdresse, 'enabled_events' => self::EREIGNISSE, 'api_version' => StripeApi::VERSION,
            'description' => 'Praxisherz-Lizenzserver']);
        $this->abos->tarife->wertSetzen($this->schluessel('webhook'), self::id('we', (string)($w['id'] ?? '')));
        $geheim = (string)($w['secret'] ?? '');
        if (!preg_match('/^whsec_[A-Za-z0-9]{10,200}$/D', $geheim)) throw new Fehler('Stripe hat kein Webhook-Geheimnis geliefert.', 502);
        $this->protokoll->schreiben('verwaltung', 'Stripe eingerichtet (' . $this->api->modus() . '): Produkt, Preise, Kundenportal, Webhook ' . $webhookAdresse . '.');
        return $geheim;
    }
}

/** Meldungen von Stripe an /zahlung/stripe: Signatur prüfen, jede Meldung nur einmal verarbeiten, Lizenz verlängern bzw. Abo beenden. */
final class StripeMeldungen {
    public const TOLERANZ = 300;

    public function __construct(private string $geheim, private Abos $abos, private AboDienst $dienst, private Protokoll $protokoll, private ?StripeApi $api = null) {}

    /** Kopf „Stripe-Signature: t=…,v1=…“: HMAC-SHA256 über „t.Körper“ mit dem Webhook-Geheimnis, höchstens 5 Minuten alt. */
    public static function signaturPruefen(string $roh, string $kopf, string $geheim, int $jetzt): bool {
        if ($geheim === '') return false;
        $t = 0;
        $v1 = [];
        foreach (explode(',', $kopf) as $teil) {
            [$k, $v] = array_pad(explode('=', trim($teil), 2), 2, '');
            if ($k === 't' && preg_match('/^\d{1,12}$/D', $v)) $t = (int)$v;
            elseif ($k === 'v1' && preg_match('/^[0-9a-f]{64}$/D', $v)) $v1[] = $v;
        }
        if ($t === 0 || $v1 === [] || abs($jetzt - $t) > self::TOLERANZ) return false;
        $soll = hash_hmac('sha256', $t . '.' . $roh, $geheim);
        foreach ($v1 as $v) if (hash_equals($soll, $v)) return true;
        return false;
    }

    public function verarbeiten(string $roh, string $kopf): string {
        if (!self::signaturPruefen($roh, $kopf, $this->geheim, time())) throw new Fehler('Signatur ungültig.', 400);
        $e = json_decode($roh, true);
        if (!is_array($e) || !preg_match('/^evt_[A-Za-z0-9]{1,200}$/D', (string)($e['id'] ?? '')) || !is_array($e['data']['object'] ?? null)) throw new Fehler('Meldung ungültig.', 400);
        $id = (string)$e['id'];
        if ($this->abos->ereignisBekannt($id)) return 'schon verarbeitet';
        $o = $e['data']['object'];
        $typ = (string)($e['type'] ?? '');
        // Buchung und Merker „verarbeitet“ gelingen zusammen oder gar nicht: Scheitert die Verarbeitung vorübergehend (Datenbank
        // gesperrt, Stripe nicht erreichbar), bleibt nichts halb gebucht, die Antwort ist 503 und Stripe schickt die Meldung erneut.
        try {
            return $this->abos->transaktion(function () use ($typ, $o, $id): string {
                $ergebnis = match ($typ) {
                    'checkout.session.completed' => $this->checkout($o),
                    'invoice.paid' => $this->bezahlt($o),
                    'invoice.payment_failed' => $this->fehlgeschlagen($o),
                    'customer.subscription.updated' => $this->geaendert($o),
                    'customer.subscription.deleted' => $this->beendet($o),
                    default => 'übergangen',
                };
                $this->abos->ereignisMerken($id);
                return $ergebnis;
            });
        } catch (Fehler $f) {
            $this->protokoll->schreiben('stripe', $typ . ': ' . $f->getMessage() . ($f->getCode() === 503 ? ' Stripe schickt die Meldung erneut.' : ''));
            if ($f->getCode() === 503) throw $f;
            $this->abos->ereignisMerken($id);      // dauerhafter Fehler (z. B. unbekanntes Abo): Wiederholen ändert nichts
            return 'Fehler: ' . $f->getMessage();
        } catch (\Throwable $f) {
            error_log('Lizenzserver, Stripe-Meldung ' . $typ . ': ' . $f->getMessage());
            throw new Fehler('Die Meldung konnte gerade nicht verarbeitet werden.', 503);
        }
    }

    private static function text(mixed $v): string { return is_string($v) && preg_match('/^[A-Za-z0-9_]{1,200}$/D', $v) ? $v : ''; }

    private function praxis(int $lizenz): string { return 'Lizenz ' . $lizenz . ($this->abos->praxis($lizenz) !== '' ? ' (' . $this->abos->praxis($lizenz) . ')' : ''); }

    private function checkout(array $o): string {
        $lizenz = (int)($o['client_reference_id'] ?? 0);
        $sub = self::text($o['subscription'] ?? null);
        if (($o['mode'] ?? '') !== 'subscription' || $sub === '' || !$this->abos->lizenzDa($lizenz)) return 'übergangen';
        $this->abos->vertrag($lizenz, self::text($o['customer'] ?? null), $sub);
        $this->protokoll->schreiben('stripe', $this->praxis($lizenz) . ': Abo bei Stripe abgeschlossen.');
        return 'Abo zugeordnet';
    }

    /** Lizenz zu einem Abo bei Stripe; unbekannt (Meldungen kommen nicht immer in Reihenfolge): über die Kennzeichnung des Abos bei Stripe. */
    private function lizenz(string $sub, string $kunde, array $meta): int {
        $lizenz = $this->abos->zuVertrag($sub);
        if ($lizenz > 0) return $lizenz;
        $lizenz = (int)($meta['lizenz'] ?? 0);
        if ($lizenz === 0 && $this->api) $lizenz = (int)($this->api->anfrage('GET', '/v1/subscriptions/' . $sub)['metadata']['lizenz'] ?? 0);
        if ($lizenz === 0 || !$this->abos->lizenzDa($lizenz)) return 0;
        $this->abos->vertrag($lizenz, $kunde, $sub);
        return $lizenz;
    }

    private function bezahlt(array $o): string {
        $sub = self::text($o['subscription'] ?? ($o['parent']['subscription_details']['subscription'] ?? null));
        if ($sub === '') return 'übergangen (Rechnung ohne Abo)';
        $meta = (array)($o['subscription_details']['metadata'] ?? ($o['parent']['subscription_details']['metadata'] ?? []));
        $lizenz = $this->lizenz($sub, self::text($o['customer'] ?? null), $meta);
        if ($lizenz === 0) {
            $this->protokoll->schreiben('stripe', 'Bezahlte Rechnung zu einem unbekannten Abo übergangen.');
            return 'unbekanntes Abo';
        }
        $bis = 0;
        foreach ((array)($o['lines']['data'] ?? []) as $zeile) $bis = max($bis, (int)($zeile['period']['end'] ?? 0));
        $netto = (int)($o['total_excluding_tax'] ?? $o['subtotal'] ?? 0);
        $beleg = self::text($o['id'] ?? null);
        $grund = (string)($o['billing_reason'] ?? '');
        if (in_array($grund, ['subscription_create', 'subscription_cycle'], true)) {
            $gut = $this->dienst->bezahlt($lizenz, $bis > time() ? $bis : 0, $netto, $beleg);
            // Guthaben (Gratismonat) mit dieser Rechnung verrechnet: in der Anzeige der Praxis als eingelöst zählen.
            if ((int)($o['starting_balance'] ?? 0) < 0 && $grund === 'subscription_cycle') $this->abos->gutschriftEinloesen($lizenz);
            $this->protokoll->schreiben('stripe', $this->praxis($lizenz) . ': Rechnung bezahlt (' . Preis::euro($netto) . ' netto), Lizenz verlängert'
                . ($bis > 0 ? ' bis ' . date('d.m.Y', $bis) : '') . '.' . ($gut ? ' Gratismonat für Lizenz ' . implode(', ', $gut) . '.' : ''));
            return 'verlängert';
        }
        $this->abos->zahlungMerken($lizenz, $netto, $beleg, 'sonstige');
        $this->protokoll->schreiben('stripe', $this->praxis($lizenz) . ': weitere Rechnung bezahlt (' . Preis::euro($netto) . ' netto, ' . ($grund !== '' ? $grund : 'ohne Grund') . ').');
        return 'gemerkt';
    }

    private function fehlgeschlagen(array $o): string {
        $lizenz = $this->abos->zuVertrag(self::text($o['subscription'] ?? ($o['parent']['subscription_details']['subscription'] ?? null)));
        $this->protokoll->schreiben('stripe', ($lizenz ? $this->praxis($lizenz) : 'Unbekanntes Abo') . ': Zahlung fehlgeschlagen (Versuch ' . (int)($o['attempt_count'] ?? 0) . '). Stripe versucht es erneut.');
        return 'gemerkt';
    }

    private function geaendert(array $o): string {
        $lizenz = $this->abos->zuVertrag(self::text($o['id'] ?? null));
        if ($lizenz === 0) return 'übergangen';
        if (($o['cancel_at_period_end'] ?? false) === true) $this->protokoll->schreiben('stripe', $this->praxis($lizenz) . ': Kündigung zum Ende des bezahlten Zeitraums vorgemerkt.');
        return 'gemerkt';
    }

    private function beendet(array $o): string {
        $lizenz = $this->abos->zuVertrag(self::text($o['id'] ?? null));
        if ($lizenz === 0) return 'übergangen';
        $this->abos->beenden($lizenz);
        $this->protokoll->schreiben('stripe', $this->praxis($lizenz) . ': Abo beendet. Die Lizenz läuft zum bezahlten Ende aus.');
        return 'beendet';
    }
}
