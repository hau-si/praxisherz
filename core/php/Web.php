<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Webinterface der Basis: Anmeldung, Konto, Benutzerverwaltung und die Prüfung für nginx (/_auth/<modul>).
 * Jede Antwort bekommt Schutz-Kopfzeilen; jede POST-Anfrage braucht die eigene Herkunft und (mit Sitzung) die CSRF-Marke.
 */
final class Web {
    /** @var callable(string): ?string otpauth-URI → SVG des QR-Codes oder null */
    private $qr;
    private ?string $token = null;
    private ?array $session = null;
    private ?Request $req = null;

    public function __construct(
        private Config $config, private Database $db, private Users $users, private Auth $auth, private ?Passkeys $passkeys,
        private Modules $modules, private AuditLog $audit, ?callable $qr = null, private ?Firewall $firewall = null, private ?Updates $updates = null,
        private ?Connections $connections = null, private ?Backup $backup = null, private ?Overview $overview = null, private ?Printers $printers = null, private ?Oidc $oidc = null, private ?Server $server = null,
        private ?ModuleAdmin $store = null, private ?Starter $starter = null,
    ) {
        $this->qr = $qr ?? static function (string $uri): ?string {
            if (!is_executable('/usr/bin/qrencode')) return null;
            try { $r = Command::run(['/usr/bin/qrencode', '-t', 'SVG', '-l', 'M', '-m', '2', '-o', '-', $uri], '', 5, 262144); } catch (Problem) { return null; }
            return $r['code'] === 0 && str_starts_with(ltrim($r['output']), '<?xml') ? $r['output'] : null;
        };
    }

    public function handle(Request $req): Response {
        $this->req = $req;
        $this->ov = $this->zugaenge = $this->pcHier = $this->druckplatz = null;
        V::$starterMap = $this->modules->starterMap();
        Qualifikationen::$modul = $this->modules->has('personal');
        try {
            $response = $this->route($req);
        } catch (Problem $e) {
            // Abgelehntes Formular: zurück auf die Seite mit dem Formular, die Meldung steht dort beim Knopf (core.js) – keine Sackgasse.
            $zurueck = $req->method === 'POST' && ($this->session['stage'] ?? '') === 'full' && in_array($e->http, [400, 403, 409, 422, 429], true)
                && !str_contains($req->header('accept'), 'application/json') && str_contains($req->header('accept'), 'text/html') ? $this->herkunft($req) : '';
            if ($zurueck !== '') { $this->flash($e->getMessage(), true); return self::secure(Response::redirect($zurueck)); }
            $response = str_starts_with($req->path, '/_') || str_starts_with($req->path, '/unterwegs/api/') || str_contains($req->header('accept'), 'application/json') || str_contains($req->path, '/passkey')
                ? Response::json(['error' => $e->getMessage()], $e->http)
                : Response::html(V::page('Hinweis', V::error($e->getMessage()) . '<p><a href="/">Zur Startseite</a></p>', $this->nav(), $this->config->practice), $e->http);
        }
        return self::secure($this->applyFlash($req, $this->protokollHinweis($req, $this->offenKasten($req, $response))));
    }

    private ?Lizenz $lizenz = null;

    private function liz(): Lizenz { return $this->lizenz ??= new Lizenz($this->db); }

    private function lizenzPage(?string $error = null): Response {
        $l = $this->liz();
        $s = $l->stand();
        $csrf = V::csrf($this->session['csrf']);
        $opts = ['werkzeuge' => V::reiter('/verwaltung/updates', 'Updates', 'st:hoch', false) . V::reiter('/verwaltung/lizenz', 'Lizenz', '/verwaltung/sicherheit', true)];
        $body = V::error($error) . '<section class="card"><h2>Praxisherz ist Open Source</h2><p>Praxisherz steht unter der MIT-Lizenz. Es ist kostenlos und braucht keinen Lizenzschlüssel. Updates kommen direkt von GitHub.</p>'
            . '<p><a class="button secondary" href="https://github.com/hau-si/praxisherz" target="_blank" rel="noopener noreferrer">Quelltext und Lizenz ansehen</a></p></section>';
        if ($s['zustand'] !== 'aus') {
            $gueltig = $s['status'] === 'gueltig';
            $zeilen = $s['schluessel'] === '' ? ['Kein Schlüssel eingetragen. Das ist in Ordnung.'] : array_filter(['Schlüssel: ' . V::h($s['schluessel']), $s['praxis'] !== '' ? 'Ausgestellt für: ' . V::h($s['praxis']) : '',
                $gueltig ? 'Gültig bis: ' . ($s['gueltig_bis'] ? date('d.m.Y', $s['gueltig_bis']) : 'unbefristet') : V::h($s['grund'])]);
            $body = ($s['wartet'] ? V::laeuft(3, 'Der Schlüssel wird geprüft …', 'Das Ergebnis erscheint gleich hier.') : '') . $body
                . (!$s['service'] ? '<p class="error">Der Lizenz-Dienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>' : '')
                . '<details class="fold" id="schluessel-zuordnung"' . ($error || $s['schluessel'] !== '' ? ' open' : '') . '><summary><h2>Schlüssel für die Zuordnungsdatei</h2></summary>'
                . '<p>Haben Sie schon einen Schlüssel, gilt er weiter. Neue gibt es nicht mehr: Fragen Sie stattdessen eine <a href="' . Freischaltung::HIER . '">Freischaltung</a> an.</p><p class="muted">' . implode(' · ', $zeilen) . '</p>'
                . ($s['fehler'] !== '' ? '<p class="muted">Letzte Meldung der Prüfung: ' . V::h($s['fehler']) . '</p>' : '')
                . ($s['schluessel'] !== '' ? '<form method="post" action="/verwaltung/lizenz">' . $csrf . '<input type="hidden" name="aktion" value="pruefen"><button class="secondary"' . ($s['wartet'] ? ' disabled' : '') . '>Jetzt prüfen</button></form>' : '')
                . '<form method="post" action="/verwaltung/lizenz" class="box">' . $csrf . '<input type="hidden" name="aktion" value="schluessel">'
                . V::input('schluessel', 'Schlüssel', 'text', '', 'id="schluessel" required autocomplete="off" spellcheck="false" maxlength="40" placeholder="PH-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX"')
                . '<p class="muted">Praxisherz prüft ihn einmal im Monat beim Herausgeber. Übertragen werden nur der Schlüssel, eine zufällige Kennung dieses Servers und die Version, keine Praxis- oder Patientendaten.</p>'
                . '<button' . ($s['wartet'] ? ' disabled' : '') . '>Schlüssel speichern und prüfen</button></form></details>';
        }
        return Response::html(V::page('Lizenz', $body, $this->nav(), $this->config->practice, 'Einrichtung', $opts), $error ? 409 : 200);
    }

    private function lizenzAction(Request $r, string $admin): Response {
        try {
            switch ($r->field('aktion', 20)) {
                case 'pruefen': $this->liz()->check(); $this->audit->write($admin, 'lizenz-pruefen'); break;
                case 'schluessel': $this->liz()->setKey($r->field('schluessel', 60)); $this->audit->write($admin, 'lizenz-schluessel'); break;   // Schlüssel nie protokollieren
                default: throw new Problem('Unbekannte Aktion.', 422);
            }
        } catch (Problem $e) {
            return $this->lizenzPage($e->getMessage());
        }
        $this->flash($r->field('aktion', 20) === 'schluessel' ? 'Schlüssel gespeichert. Er wird jetzt geprüft.' : 'Der Schlüssel wird jetzt geprüft.');
        return Response::redirect('/verwaltung/lizenz');
    }

    /**
     * Rückmeldung nach „Absenden → Weiterleitung“: Der Server merkt sich den Text zur Sitzung und setzt ihn auf der nächsten Seite
     * oben in main (core.js rückt ihn dann direkt hinter den angeklickten Knopf). Ohne diese Meldung bliebe die Seite stumm.
     */
    private function flash(string $text, bool $fehler = false): void {
        if (!$this->token) return;
        $key = 'flash:' . substr(hash('sha256', $this->token), 0, 24);
        $this->db->query("DELETE FROM settings WHERE key LIKE 'flash:%' AND updated_at < ?", [time() - 3600]);
        $this->db->store($key, json_encode(['t' => mb_substr($text, 0, $fehler ? 1000 : 300), 'f' => $fehler, 'at' => time()], JSON_UNESCAPED_UNICODE));
    }

    private function applyFlash(Request $req, Response $response): Response {
        // Eine im Hintergrund nachgeladene Seite (core.js) nimmt der sichtbaren die Meldung nicht weg
        if (!$this->token || $req->method !== 'GET' || $req->header('x-praxisherz-hintergrund') === '1' || $response->status !== 200 || !str_starts_with((string)$response->header('Content-Type'), 'text/html')) return $response;
        $key = 'flash:' . substr(hash('sha256', $this->token), 0, 24);
        $raw = $this->db->setting($key);
        if ($raw === null) return $response;
        $this->db->query('DELETE FROM settings WHERE key=?', [$key]);
        $f = json_decode($raw, true);
        if (!is_array($f) || time() - (int)($f['at'] ?? 0) > 120 || !is_string($f['t'] ?? null) || $f['t'] === '') return $response;
        $meldung = !empty($f['f']) ? V::error($f['t']) : V::notice($f['t']);
        $response->body = (string)preg_replace_callback('#<main\b[^>]*>(?:<header class="seitenkopf">.*?</header>)?#s', static fn(array $m): string => $m[0] . $meldung, $response->body, 1);
        return $response;
    }

    private function route(Request $r): Response {
        if ($r->path === '/_health') return $this->health();
        // Am Zertifikats-Port der Agents (nginx setzt dort immer PRAXISHERZ_AGENT_ZERT) schickt der Agent „name:8444“.
        if (!$this->config->ownHost($r->header('host'), $r->agentZert !== null ? self::AGENT_PORT : 443)) throw new Problem('Unbekannter Servername.', 421);
        if ($r->path === '/_starter-pruefen' || str_starts_with($r->path, '/_starter-pruefen/')) return $this->starterPruefen($r);
        if (str_starts_with($r->path, '/_agent-pruefen/')) return $this->agentPruefen($r, substr($r->path, 16));
        if (str_starts_with($r->path, '/agent/')) return $this->agentApi($r);
        // Starterprogramm am PC (mit dem Starter-Schlüssel): einmaliger Code, mit dem der Browser seinen Arbeitsplatz erfährt.
        if ($r->path === '/starter-arbeitsplatz') return $this->starterArbeitsplatz($r);
        // Notfallruf: Knopf und Fenster des Praxisherz-Agents (Starter-Schlüssel) und Ersatzweg für den Datei-Stand (sonst liefert ihn nginx ohne PHP).
        if ($r->path === '/starter-notruf') return $this->starterNotruf($r);
        if (preg_match('#^/notruf-stand/([0-9a-f]{32})$#D', $r->path, $m)) return $this->notrufStand($m[1]);
        if (preg_match('#^/_auth/([a-z][a-z0-9-]{1,28})$#D', $r->path, $m)) return $this->forward($r, $m[1]);
        // OpenID Connect: Abfragen der Dienste selbst (ohne Cookie, ohne Origin des Browsers).
        if ($this->oidc && ($r->path === '/.well-known/openid-configuration' || in_array($r->path, ['/oidc/jwks', '/oidc/token', '/oidc/userinfo'], true))) return $this->oidcApi($r);
        if ($r->method === 'POST') $this->checkOrigin($r);
        elseif ($r->method !== 'GET' && $r->method !== 'HEAD') throw new Problem('Methode nicht erlaubt.', 405);
        // „Unterwegs“ (Hausbesuche am Handy): eigene kleine Web-App mit eigenem Zugang. Das Anmelde-Cookie wird hier weder gelesen noch gesetzt.
        if ($r->path === '/unterwegs' || str_starts_with($r->path, '/unterwegs/')) return $this->unterwegs($r);

        $this->token = $r->cookie(Auth::COOKIE);
        $this->kartenSperren();
        $this->kartenAbgleich($r, $this->token);
        if ($r->path === '/sitzung/stand' && $r->method === 'GET') return $this->sessionState($r);
        if ($r->path === '/notruf') return $this->notruf($r);
        $this->session = $this->auth->session($this->token, null);
        $stage = $this->session['stage'] ?? null;
        $get = $r->method !== 'POST';

        // Seiten ohne vollständige Anmeldung
        switch ($r->path) {
            case '/anmelden': return $get ? $this->loginPage() : $this->login($r);
            case '/anmelden/karte': if (!$get) return $this->kartenAnmeldung($r); break;
            case '/anmelden/passkey/optionen': return $this->passkeyLoginOptions();
            case '/anmelden/passkey': return $this->passkeyLogin($r);
            case '/passwort-vergessen': return $get ? $this->forgotPage() : $this->forgot($r);
            case '/einrichten': return $get ? $this->setupPage($r->get('t', 60)) : $this->setup($r);
            case '/abmelden': if (!$get) return $this->logout($r); break;
            case '/wechseln': if ($get) return $this->switchUser($r); break;
            case '/hilfe/arbeitsplatz': if ($get) return $this->workstationHelp(); break;
            case '/hilfe/handy': if ($get) return $this->handyHilfe($r); break;
            case '/hilfe/praxisherz.mobileconfig': if ($get) return $this->handyProfil(); break;
            case '/arbeitsplatz/koppeln': if ($get) return $this->arbeitsplatzKoppeln($r); break;
            case '/uhrzeit/korrigieren': if (!$get && $this->session) return $this->clockFix($r); break;
            case '/uhrzeit/abgleichen': if (!$get && $this->session) return $this->uhrAktion($r); break;
            case '/uhrzeit/stellen': if (!$get && $this->session) return $this->uhrAktion($r); break;
            case '/oidc/authorize': if ($get && $this->oidc && $stage !== 'full') return Response::redirect('/anmelden?weiter=/oidc/fortsetzen/' . $this->oidc->park($r->query)); break;
            case '/oidc/abmelden': if ($this->oidc && $stage !== 'full') return Response::redirect($this->oidc->logoutTarget($r->get('client_id', 100) ?: $this->oidc->clientFromIdToken($r->get('id_token_hint', 4000)), $r->get('post_logout_redirect_uri', 300)) ?? '/anmelden'); break;
        }
        if ($stage === 'otp') return $r->path === '/anmelden/code' ? ($get ? $this->codePage() : $this->code($r)) : ($r->path === '/anmelden/code/sms' && !$get ? $this->smsCodeSend() : Response::redirect('/anmelden/code'));
        if ($stage === 'enroll') return $r->path === '/konto/otp' ? ($get ? $this->enrollPage() : $this->enroll($r)) : Response::redirect('/konto/otp');
        if ($stage !== 'full') return Response::redirect('/anmelden' . ($get && $r->path !== '/' ? '?weiter=' . rawurlencode($this->mitAbfrage($r)) : ''));
        // „Akte öffnen“ aus Modulseiten: JSON mit der CSRF-Marke des Moduls (die Seite kennt nur diese).
        if ($r->path === '/arbeitsplatz/akte' && !$get) return $this->akteOeffnen($r);
        if ($r->path === '/arbeitsplatz/auswertung-lesen' && !$get) return $this->sicherungLesen($r);
        if ($r->path === '/arbeitsplatz/auswertung-stand' && $get) return $this->sicherungLesestand($r);
        if ($r->path === '/patienten/karte' && !$get) return $this->patientenKarte($r);
        if ($r->path === '/patienten/akte' && !$get) return $this->patientenAkte($r);
        if ($r->path === '/patienten/suche' && !$get) return $this->patientenSuche($r);
        if ($r->path === '/patienten/kim-suche' && !$get) return $this->kimSuche($r);
        if ($r->path === '/patienten/kim-uebernehmen' && !$get) return $this->kimUebernehmen($r);
        if ($r->path === '/arbeitsplatz/stand' && $get) return $this->akteStand($r);
        if (!$get) $this->checkCsrf($r);

        $routes = [
            'GET /' => fn() => $this->start(),
            'GET /konto' => fn() => $this->account(),
            'POST /neu/gelesen' => fn() => $this->neuGelesen(),
            'POST /konto/hinweise' => fn() => $this->saveTon($r),
            'POST /erste-schritte/ausblenden' => fn() => $this->ersteSchritteAus(),
            'POST /tour/gesehen' => fn() => $this->tourGesehen(),
            'POST /notruf/hinweis' => fn() => $this->notrufHinweisWeg(),
            'GET /patient-oeffnen' => fn() => $this->patientOeffnen(),
            'GET /hilfe' => fn() => $this->hilfeUebersicht($r->get('suche', 80)),
            'POST /konto/passwort' => fn() => $this->changePassword($r),
            'GET /konto/otp' => fn() => $this->enrollPage(),
            'POST /konto/otp' => fn() => $this->enroll($r),
            'POST /konto/codes' => fn() => $this->newCodes(),
            'POST /konto/farbe' => fn() => $this->saveFarbe($r),
            'POST /konto/email' => fn() => $this->saveEmail($r),
            'POST /konto/handy' => fn() => $this->saveHandy($r),
            'POST /konto/t2med' => fn() => $this->saveT2med($r),
            'POST /konto/arbeitsplatz' => fn() => $this->meinArbeitsplatz($r),
            'POST /konto/drucken' => fn() => $this->heuteDrucken($r),
            'POST /konto/name' => fn() => $this->saveName($r),
            'POST /konto/email-code' => fn() => $this->confirmEmail($r),
            'POST /konto/geraete' => fn() => $this->revoke($r),
            'POST /konto/passkey/optionen' => fn() => $this->passkeyRegisterOptions(),
            'POST /konto/passkey' => fn() => $this->passkeyRegister($r),
            'POST /konto/passkey/entfernen' => fn() => $this->passkeyRemove($r),
            'GET /bestaetigen' => fn() => $this->confirmPage($r->get('weiter')),
            'GET /forum' => fn() => $this->forumSeite($r),
            'POST /forum' => fn() => $this->forumStarten(),
            'POST /bestaetigen' => fn() => $this->confirm($r),
            'POST /bestaetigen/passkey/optionen' => fn() => $this->passkeyConfirmOptions(),
            'POST /bestaetigen/passkey' => fn() => $this->passkeyConfirm($r),
        ];
        $key = ($get ? 'GET' : 'POST') . ' ' . $r->path;
        if (isset($routes[$key])) return $routes[$key]();
        if ($this->oidc && $get && $r->path === '/oidc/authorize') return Response::redirect($this->oidc->authorize($r->query, $this->session));
        if ($this->oidc && $get && preg_match('#^/oidc/fortsetzen/([0-9a-f]{32})$#D', $r->path, $m)) return Response::redirect($this->oidc->authorize($this->oidc->unpark($m[1]), $this->session));
        if ($this->oidc && $r->path === '/oidc/abmelden') return $get ? $this->oidcLogoutPage($r) : $this->oidcLogout($r);
        if ($get && preg_match('#^/hilfe/([a-z][a-z0-9-]{1,39})$#D', $r->path, $m)) return $this->hilfeSeite($m[1]);
        if ($r->path === '/verwaltung/zeiten') return $this->zeiten($r, $get);
        if (str_starts_with($r->path, '/verwaltung/patienten')) return $this->patienten($r, $get);
        if (str_starts_with($r->path, '/verwaltung/recall')) return $this->recall($r, $get);
        if (str_starts_with($r->path, '/verwaltung/hausbesuche')) return $this->hausbesuche($r, $get);
        if (!$get && $r->path === '/verwaltung/entfernung') return $this->entfernung($r);
        if ($r->path === '/verwaltung/texte') return $this->texte($r, $get);
        if ($r->path === '/verwaltung/verarbeitungen') return $this->verarbeitungen($r, $get);
        if ($r->path === '/patienten/wahl' && $get) return $this->patientenWahl($r);
        if (str_starts_with($r->path, '/patienten/ausdruck/') && $get) return $this->ausdruck($r);
        if ($r->path === '/verwaltung/zeiten/aushang.pdf' && $get) return $this->aushangPdf($r);
        if ($r->path === '/verwaltung/zeiten/vertretung.pdf' && $get) return $this->vertretungPdf($r);
        if (str_starts_with($r->path, '/verwaltung/')) return $this->admin($r, $get);
        throw new Problem('Seite nicht gefunden.', 404);
    }

    // ---- Hilfe (/hilfe, /hilfe/<name>; Dateien core/hilfe/*.md) – für jede angemeldete Person ------------------------

    private function hilfe(): HilfeSeite {
        if (($this->session['stage'] ?? '') !== 'full') return new HilfeSeite(false, [], []);      // ohne Anmeldung keine Links ins Programm
        $pfade = array_map(fn($id) => $this->modules->webPath((string)$id), array_keys($this->users->access((int)$this->session['user_id'])));
        return new HilfeSeite((int)$this->session['user_admin'] === 1, $this->users->basisRechte((int)$this->session['user_id']), array_values(array_filter($pfade)));
    }

    private function hilfeUebersicht(string $suche): Response {
        $forum = trim($suche) === '' && $this->frei()->forumDa() ? '<section class="card"><h2>Praxisherz Forum</h2><p>Fragen an andere Praxen, Wünsche und Vorlagen. Beim ersten Mal melden Sie sich dort mit Ihrer E-Mail-Adresse und einem Code an, danach geht es auf Wunsch ohne Code.</p>'
            . '<form method="post" action="/forum" target="_blank">' . $this->hidden('forum') . '<button class="primary">Forum öffnen</button></form></section>' : '';
        return Response::html(V::page('Hilfe', $forum . $this->hilfe()->uebersicht($suche), $this->nav(), $this->config->practice));
    }

    // ---- Einsprung ins Forum (Freischaltung::einsprung, docs/LIZENZ.md) – für jede angemeldete Person ------------------------

    /** Ablage der Marke: je Sitzung, nur bis sie gelesen ist */
    private function forumAblage(): string { return 'forum-einsprung:' . substr(hash('sha256', (string)$this->token), 0, 24); }

    private function forumStarten(): Response {
        try {
            $this->db->query("DELETE FROM settings WHERE key LIKE 'forum-einsprung:%' AND updated_at < ?", [time() - 600]);
            return Response::redirect('/forum?w=' . $this->frei()->einsprung((int)$this->session['user_id'], $this->forumAblage()));
        } catch (Problem $e) { return $this->forumHinweis($e->getMessage()); }
    }

    private function forumHinweis(string $fehler): Response {
        return Response::html(V::page('Praxisherz Forum', V::error($fehler) . '<form method="post" action="/forum">' . $this->hidden('forum') . '<button class="primary">Noch einmal versuchen</button></form><p>Das Forum geht auch direkt, mit E-Mail-Adresse und Code: <a href="' . V::h(Freischaltung::FORUM) . '" target="_blank" rel="noopener">Forum ohne automatische Anmeldung öffnen</a></p>', $this->nav(), $this->config->practice), 409);
    }

    /** Wartet auf den Lizenz-Dienst; dann schickt ein Formular die Marke ans Forum (core.js: form[data-sofort]). Nur diese Seite darf ein Formular dorthin schicken. */
    private function forumSeite(Request $r): Response {
        $id = $r->get('w', 16);
        if (!preg_match('/^[0-9a-f]{16}$/D', $id)) return $this->forumHinweis('Bitte auf „Forum öffnen“ klicken.');
        $s = $this->frei()->einsprungStand($this->forumAblage(), $id);
        if ($s === null) return Response::html(V::page('Praxisherz Forum', '<section class="card"><p>Einen Moment, Praxisherz meldet Sie im Forum an …</p></section>', $this->nav(), $this->config->practice))->with('Refresh', '1; url=/forum?w=' . $id);
        if (isset($s['fehler'])) return $this->forumHinweis($s['fehler']);
        $ziel = Freischaltung::FORUM;
        $ursprung = (string)preg_replace('#^(https://[^/]+).*$#', '$1', $ziel);
        return Response::html(V::page('Praxisherz Forum', '<section class="card"><p>Weiter zum Forum …</p><form method="post" action="' . V::h($ziel) . '" data-sofort><input type="hidden" name="aktion" value="einsprung"><input type="hidden" name="marke" value="' . V::h($s['marke']) . '">'
            . '<button class="primary">Weiter zum Forum</button></form></section>', $this->nav(), $this->config->practice))
            ->with('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self' " . $ursprung . "; frame-ancestors 'none'; base-uri 'none'")
            ->with('Referrer-Policy', 'no-referrer')->with('Cache-Control', 'no-store');
    }

    private function hilfeSeite(string $name): Response {
        $s = Hilfe::seite($name);
        if ($s === null) throw new Problem('Diese Hilfeseite gibt es nicht.', 404);
        $h = $this->hilfe();
        return Response::html(V::page($s['titel'], $h->anleitung($s), $this->nav(), $this->config->practice, 'Hilfe', ['werkzeuge' => $h->werkzeuge($s)]));
    }

    // ---- Handy oder Tablet verbinden (HandySeite; Text in core/hilfe/handy.md) – ohne Anmeldung, vorher vertraut das Handy Praxisherz nicht ----

    private function handy(): HandySeite {
        $ips = $this->serverIps();
        $hier = (string)($_SERVER['SERVER_ADDR'] ?? '');
        $ip = in_array($hier, $ips, true) ? $hier : ($ips[0] ?? '');
        return new HandySeite($this->serverUrl(), $ip !== '' ? 'https://' . $ip : '');
    }

    private function handyGeraet(): string { return HandySeite::geraet((string)$this->req?->header('user-agent'), (string)$this->req?->get('geraet', 10)); }

    private function handyHilfe(Request $r): Response {
        $s = Hilfe::seite('handy');
        if ($s === null) throw new Problem('Diese Hilfeseite gibt es nicht.', 404);
        $h = $this->hilfe();
        $nav = $this->nav();
        return Response::html(V::page($s['titel'], $this->handy()->seite($h, $s, $this->handyGeraet(), $this->qr, $r->header('user-agent')), $nav, $this->config->practice, 'Hilfe', $nav ? ['werkzeuge' => $h->werkzeuge($s)] : []));
    }

    /** Zertifikat der Praxis als Profil für iPhone und iPad; so öffentlich wie /ca.crt. */
    private function handyProfil(): Response {
        $p = HandySeite::profil((string)@file_get_contents(self::$caFile), $this->config->practice);
        if ($p === null) throw new Problem('Das Zertifikat des Servers ist noch nicht da.', 404);
        return new Response(200, $p, [['Content-Type', 'application/x-apple-aspen-config'], ['Content-Disposition', 'inline; filename="Praxisherz.mobileconfig"']]);
    }

    // ---- Texte und Signatur (Praxis → Texte und Signatur; Basis-Admins und Recht „core:texte“) ---------------------

    /**
     * Einmalige Übernahme aus den Modulen und Verteilen an sie. Läuft bei jedem Seitenaufruf mit; ohne offene Übernahme und Änderung sind das nur
     * Blicke in die Einstellungen. $gleich = nach dem Speichern sofort verteilen.
     */
    private function texteAbgleich(bool $gleich = false): Texte {
        $t = new Texte($this->db);
        $nutzer = [];
        foreach ($this->modules->all() as $id => $m) if (in_array('texte', array_column($m['connections'] ?? [], 'id'), true)) $nutzer[] = (string)$id;
        if (!$nutzer) return $t;
        if ($offen = $t->offen($nutzer)) {
            $a = $this->ov()->auskunft();
            $t->uebernehmen($a);
            // Nach dem Update steht noch die frühere Auskunft da: neu fragen (höchstens alle zwei Minuten), die Übernahme folgt beim nächsten Aufruf.
            if (array_intersect($offen, $t->offen($nutzer)) && time() - (int)$this->db->setting('praxis.texte.gefragt') >= 120 && !$this->ov()->pruefung()) {
                $this->db->store('praxis.texte.gefragt', (string)time());
                try { $this->ov()->refresh(); } catch (Problem) { /* beim nächsten Mal */ }
            }
        }
        $t->verteilen($this->connections, $this->config->practice, $this->address()['contact'], $gleich);
        return $t;
    }

    private function texte(Request $r, bool $get): Response {
        if (!in_array('texte', $this->users->basisRechte((int)$this->session['user_id']), true)) throw new Problem('Für die Texte fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $t = $this->texteAbgleich();
        $p = TexteSeite::PFAD;
        $weg = $get ? $r->get('weg', 5) : $r->field('weg', 5);
        if (!isset(Texte::WEGE[$weg])) $weg = '';
        $id = $get ? $r->get('id', 30) : $r->field('id', 30);
        $fehler = null;
        $eingabe = null;
        if (!$get) {
            $aktion = $r->field('aktion', 30);
            try {
                $wartet = $t->wartend(array_keys($this->modules->all()));
                if ($wartet && in_array($aktion, ['ordnen', 'speichern', 'loeschen', 'signatur'], true)) throw new Problem(TexteSeite::wartetText($wartet), 422);
                switch ($aktion) {
                    case 'ordnen': $t->ordnen($r->list('ids')); break;
                    case 'speichern': $id = $t->speichern($id, $r->post); break;
                    case 'loeschen': $t->loeschen($id); $id = ''; break;
                    case 'fest': $t->festSpeichern($id, $r->field('betreff', 500), $r->field('text', 5000)); break;
                    case 'fest-vorgabe': $t->festZuruecksetzen($id); break;
                    case 'signatur': $t->signaturSpeichern($r->field('signatur', 3000)); break;
                    case 'rueck':
                        $t->rueckSpeichern($r->field('rueck', 3));
                        Verzeichnis::rueckMerken($t->laden()['rueck']);          // Anforderungen der Einwilligung liegen dort (das Modul Fragebogen liest nur)
                        break;
                    case 'nennen':          // was Nachrichten nennen dürfen: nur Admin, einschalten nur mit angekreuzter Bestätigung
                        if ((int)$this->session['user_admin'] !== 1) throw new Problem('Das kann nur ein Admin ändern.', 403);
                        $an = $r->field('an', 1) === '1';
                        $t->nennenSetzen($r->field('was', 20), $an, $r->field('bestaetigt', 1) === '1', (string)($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : (string)$this->session['login']);
                        $this->audit->write((string)$this->session['login'], 'nachrichten-nennen', $r->field('was', 20) . ' ' . ($an ? 'an' : 'aus'));
                        break;
                    default: throw new Problem('Unbekannte Aktion.', 400);
                }
                $this->texteAbgleich(true);
                if ($aktion === 'ordnen') return Response::json(['ok' => true]);
                $this->flash(['loeschen' => 'Gelöscht.', 'fest-vorgabe' => 'Vorgabe wiederhergestellt.'][$aktion] ?? 'Gespeichert.');
                return Response::redirect(TexteSeite::adresse($weg, $id) . (['signatur' => '#signatur', 'rueck' => '#rueckgaengig', 'nennen' => '#nennen'][$aktion] ?? ''));
            } catch (Problem $e) {
                if ($aktion === 'ordnen') return Response::json(['ok' => false, 'fehler' => $e->getMessage()], $e->http);
                if (!in_array($e->http, [404, 422], true)) throw $e;
                $fehler = $e->getMessage();
                $eingabe = ['aktion' => $aktion] + $r->post;
            }
        }
        $module = array_filter(array_unique([...array_keys(Texte::ORTE), ...array_column(Texte::FEST, 'modul')]), fn($m) => $m === 'karte' || $this->modules->has($m));
        $seite = new TexteSeite($t, (string)$this->session['csrf'], $this->config->practice, array_values($module), Texte::telefonAus($this->address()['contact']), (int)$this->session['user_admin'] === 1);
        $st = $this->connections?->status();
        if ($get && $st && $st['service'] && !$st['pending'] && $t->veraltet((string)($st['texte']['stand'] ?? ''))) { $t->nochmal(); $this->texteAbgleich(true); }
        $neu = $get ? $r->get('neu', 2) === '1' : ($eingabe['aktion'] ?? '') === 'speichern' && $id === '';
        return Response::html(V::page('Texte und Signatur', V::error($fehler) . $seite->seite($weg, $id, $neu, $eingabe), $this->nav(), $this->config->practice, 'Praxis'), $fehler ? 422 : 200);
    }

    // ---- Öffnungszeiten (Praxis → Öffnungszeiten; Basis-Admins und Recht „core:zeiten“, z. B. MFA) ---------------------

    /** Kommen Schließungen bei Telefon, Homepage und Google an? Mit den Wegen, die diese Person gehen darf. */
    private function schliessungsstand(Zeiten $z, int $uid): Schliessungsstand {
        $pfade = []; $verwaltet = (int)($this->session['user_admin'] ?? 0) === 1 ? ['basis'] : [];
        foreach ($this->users->access($uid) as $id => $a) {
            if (($p = $this->modules->webPath((string)$id)) !== null) $pfade[(string)$id] = $p;
            if ($a['admin']) $verwaltet[] = (string)$id;
        }
        $st = $this->connections?->status();
        return new Schliessungsstand($z, $this->config->practice, $this->zeitenNutzer(), is_array($st['google'] ?? null) ? $st['google'] : null,
            $st !== null && !$st['pending'] && is_array($st['zeiten_fehler'] ?? null) ? $st['zeiten_fehler'] : null, $pfade, $verwaltet);
    }

    /** Module, die die Öffnungszeiten bekommen ([[connections]] id = "zeiten"). @return array<string,string> */
    private function zeitenNutzer(): array {
        $out = [];
        foreach ($this->modules->all() as $id => $m) foreach ($m['connections'] ?? [] as $c) if (($c['id'] ?? '') === 'zeiten') $out[$id] = $this->modules->name($id);
        return $out;
    }

    // ---- Verzeichnis (Praxis → Verzeichnis; Recht „core:patienten“, MFA vorgewählt) ------------------------------------

    /** Module mit der Verbindung „patienten“ (lesen das Verzeichnis). @return array<string,string> */
    private function patientenNutzer(): array {
        $out = [];
        foreach ($this->modules->all() as $id => $m) foreach ($m['connections'] ?? [] as $c) if (($c['id'] ?? '') === 'patienten') $out[$id] = $this->modules->name($id);
        return $out;
    }

    private function darfPatienten(): bool { return in_array('patienten', $this->users->basisRechte((int)$this->session['user_id']), true); }

    /** Patientenwahl der Module (core.js Praxisherz.telefonbuchSuche): nur Nummer, Namen und Geburtsdatum, nie Telefonnummern. */
    private function patientenWahl(Request $r): Response {
        if (!$this->darfPatienten()) return Response::json(['ok' => false, 'fehler' => 'Für das Verzeichnis fehlt das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        return Response::json(['ok' => true, 'verzeichnis' => Verzeichnis::stand()['patienten'] > 0, 'treffer' => Verzeichnis::patientWahl($r->get('q', 100), 10)]);
    }

    /**
     * Suche links in der Leiste (core.js, auf jeder Seite der Basis und der Module): höchstens sechs Patienten mit Name und Geburtsdatum, nie Telefonnummern.
     * Der Suchtext steht im Körper der Anfrage, nie in der Adresse; die Antwort nennt nur die Kennung im Verzeichnis. Liest nur. Statt einer CSRF-Marke
     * (die Module kennen die der Basis nicht) der eigene Kopf X-Praxisherz-Suche: Den kann eine fremde Seite nicht mitschicken.
     */
    private function patientenSuche(Request $r): Response {
        if (!self::eigeneSuche($r) || !$this->darfPatienten()) return Response::json(['ok' => false], 403);
        $j = json_decode($r->body, true);
        $q = trim(mb_substr(is_array($j) && is_string($j['q'] ?? null) ? $j['q'] : '', 0, 100));
        $treffer = mb_strlen($q) < 3 ? [] : Verzeichnis::patientWahl($q, 6);
        return Response::json(['ok' => true, 'treffer' => array_map(static fn(array $t): array => ['id' => $t['rid'], 'name' => trim($t['nachname'] . ', ' . $t['vorname'], ', '), 'geburt' => $t['geburt']], $treffer)]);
    }

    private static function eigeneSuche(Request $r): bool {
        return ($r->headers['x-praxisherz-suche'] ?? '') === '1' && in_array($r->headers['sec-fetch-site'] ?? 'same-origin', ['same-origin', 'none'], true);
    }

    /** Suche im KIM-Verzeichnis nur mit dem Recht auf das Verzeichnis und wenn sie eingerichtet ist; null = erlaubt. */
    private function kimSperre(Request $r): ?Response {
        if (!self::eigeneSuche($r)) return Response::json(['ok' => false], 403);
        if (!$this->darfPatienten()) return Response::json(['ok' => false, 'fehler' => 'Für das Verzeichnis fehlt das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        return KimSuche::an() ? null : Response::json(['ok' => false, 'fehler' => 'Die Suche im KIM-Verzeichnis ist nicht eingerichtet (Einrichtung → Verbindungen → KIM → Konnektor).'], 409);
    }

    /** Treffer für den Browser: Anschrift und Symbol wie bei einer Neuanlage, je Adresse der Eintrag, an dem sie schon steht. */
    private static function kimTreffer(array $liste): array {
        $adressen = [];
        foreach ($liste as $t) foreach ($t['kim'] as $k) $adressen[] = (string)$k['adresse'];
        $da = Verzeichnis::kimEingetragen($adressen);
        return array_map(static fn(array $t): array => ['name' => $t['name'], 'anschrift' => self::kimAnschrift($t), 'fach' => $t['fach'], 'art' => $t['art'], 'symbol' => Verzeichnis::kimSymbol($t),
            'kim' => array_map(static fn(array $k): array => ['adresse' => $k['adresse'], 'zusatz' => $k['zusatz'] ?? '', 'eingetragen' => $da[mb_strtolower((string)$k['adresse'])] ?? null], $t['kim'])], $liste);
    }

    private static function kimAnschrift(array $t): string { return implode("\n", array_filter([trim((string)$t['strasse']), trim($t['plz'] . ' ' . $t['ort'])], 'strlen')); }

    /**
     * POST /patienten/kim-suche: {name, ort} oder {kim} startet eine Suche im KIM-Verzeichnis und liefert ihre Nummer, {nummer} fragt den Stand ab. Was gesucht wird,
     * steht nur im Körper. Schreibt nichts ins Verzeichnis.
     */
    private function kimSuche(Request $r): Response {
        if ($nein = $this->kimSperre($r)) return $nein;
        $j = json_decode($r->body, true);
        $t = static fn(string $k, int $max = 120): string => is_array($j) && is_string($j[$k] ?? null) ? trim(mb_substr($j[$k], 0, $max)) : '';
        $suche = new KimSuche((string)$this->session['token_hash']);
        try {
            $nummer = $t('nummer', 64);
            if ($nummer === '') return Response::json(['ok' => true, 'stand' => 'wartet', 'nummer' => $suche->starten($t('kim') !== '' ? ['kim' => $t('kim')] : ['name' => $t('name'), 'ort' => $t('ort')])]);
            $s = $suche->stand($nummer);
        } catch (Problem $e) {
            return Response::json(['ok' => false, 'fehler' => $e->getMessage()], $e->http);
        } catch (\InvalidArgumentException $e) {
            return Response::json(['ok' => false, 'fehler' => $e->getMessage()], 422);
        }
        return Response::json(['ok' => true, 'nummer' => $nummer, 'stand' => $s['stand'], 'satz' => $s['satz'] ?? '', 'mehr' => !empty($s['mehr']), 'treffer' => $s['stand'] === 'fertig' ? self::kimTreffer($s['treffer']) : []]);
    }

    /**
     * POST /patienten/kim-uebernehmen: {nummer, treffer, adresse} und entweder rid, bid (0 = die Einrichtung selbst), vorher (die gezeigte alte Adresse) oder neu = true mit telefon, fax,
     * email, trotzdem. Name, Anschrift und Adresse kommen aus dem gemerkten Ergebnis, nie aus dem Browser. Antwort stand: ok | ersetzen (dort steht „alt“) | gibt | aehnlich.
     */
    private function kimUebernehmen(Request $r): Response {
        if ($nein = $this->kimSperre($r)) return $nein;
        $j = json_decode($r->body, true);
        $j = is_array($j) ? $j : [];
        $text = static fn(string $k): string => is_string($j[$k] ?? null) ? mb_substr($j[$k], 0, 200) : '';
        $zahl = static fn(string $k): int => is_int($j[$k] ?? null) ? $j[$k] : 0;
        $wer = (string)($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : (string)$this->session['login'];
        try {
            $s = (new KimSuche((string)$this->session['token_hash']))->stand($text('nummer'));
            $t = $s['stand'] === 'fertig' && is_int($j['treffer'] ?? null) ? $s['treffer'][$j['treffer']] ?? null : null;
            $kim = '';
            foreach ($t['kim'] ?? [] as $k) if (hash_equals((string)$k['adresse'], $text('adresse'))) $kim = (string)$k['adresse'];
            if ($kim === '') throw new \InvalidArgumentException('Das Suchergebnis ist nicht mehr da. Bitte noch einmal suchen.');
            if (($j['neu'] ?? false) === true) {
                $o = Verzeichnis::kimAnlegen(['name' => $t['name'], 'anschrift' => self::kimAnschrift($t), 'symbol' => Verzeichnis::kimSymbol($t), 'fach' => $t['fach'], 'kim' => $kim, 'telefon' => $text('telefon'), 'fax' => $text('fax'), 'email' => $text('email')], ($j['trotzdem'] ?? false) === true, $wer);
                return Response::json(['ok' => true, 'kim' => $kim] + ($o['stand'] === 'neu' ? ['stand' => 'ok', 'neu' => true] : []) + $o);
            }
            $alt = Verzeichnis::kimSetzen($zahl('rid'), $zahl('bid'), $kim, isset($j['vorher']) ? $text('vorher') : null, $wer);
            if ($alt !== '') return Response::json(['ok' => true, 'stand' => 'ersetzen', 'alt' => $alt]);
            return Response::json(['ok' => true, 'stand' => 'ok', 'kim' => $kim, 'neu' => false] + Verzeichnis::wegVon($zahl('rid'), $zahl('bid')));
        } catch (\InvalidArgumentException $e) {
            return Response::json(['ok' => false, 'fehler' => $e->getMessage()], 422);
        }
    }

    /**
     * Aufruf „Patientenübersicht“ aus T2med (Modul Telefon, aktion telefon-patient): weiter an das Telefon; der Code steht hinter dem # und bleibt im
     * Browser. Wer das Telefon nicht öffnen darf, bekommt hier eine Erklärung statt der Fehlerseite des Webservers.
     */
    private function patientOeffnen(): Response {
        $pfad = $this->modules->starterMap()[self::TEL_MODUL] ?? '';
        if ($pfad !== '' && isset($this->users->access((int)$this->session['user_id'])[self::TEL_MODUL])) return Response::redirect($pfad . '/patient');
        $body = '<section class="card" data-launch-ende><h2>Patientenübersicht aus T2med</h2><p class="error" role="alert">' . ($pfad === ''
            ? 'Dafür muss das Modul Telefon installiert sein. Es liest den Patienten aus der geöffneten Akte. ' . V::ziel('modul', self::TEL_MODUL, null, (int)$this->session['user_admin'] === 1)
            : 'Dafür fehlt Ihnen der Zugang zum Modul Telefon. Der Admin vergibt ihn unter Einrichtung → Benutzer und Gruppen.') . '</p>'
            . ($this->darfPatienten() ? '<p><a class="button" href="' . PatientenSeite::PFAD . '">Patient im Verzeichnis suchen</a></p>' : '') . '</section>';
        return Response::html(V::page('Patientenübersicht', $body, $this->nav(), $this->config->practice));
    }

    private function patienten(Request $r, bool $get): Response {
        if (!$this->darfPatienten()) throw new Problem('Für das Verzeichnis fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $p = PatientenSeite::PFAD;
        $wer = (string)($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : (string)$this->session['login'];
        $liste = [$p . '/einlesen' => 'alle', $p . '/privat' => 'privat', $p . '/hzv' => 'hzv'][$r->path] ?? null;       // ganze Patientenliste | nur die Privat- oder HZV-Patienten
        if (!$get && ($liste !== null || $r->path === $p . '/einlesen/lesen' || $r->path === $p . '/privat/lesen' || $r->path === $p . '/hzv/lesen')) {
            try {
                if ($liste === null) return Response::json(['ok' => true] + Verzeichnis::importLesen(0.7));
                return Response::json(['ok' => true] + Verzeichnis::importTeil($r->body, (int)$r->get('von', 12), (int)$r->get('gesamt', 12), null, $liste));
            } catch (\InvalidArgumentException $e) {
                return Response::json(['ok' => false, 'fehler' => $e->getMessage()], 422);
            }
        }
        if ($r->path === $p . '/liste-druck' && $get) {          // „Für den nächsten Kontakt“ zum Mitnehmen; in der Adresse nur die Kennung
            $e = Verzeichnis::eintrag((int)$r->get('id', 12));
            if (!$e || $e['art'] !== 'patient') throw new Problem('Diesen Patienten gibt es im Verzeichnis nicht mehr.', 404);
            return Response::html(PatientenSeite::listeDruck($e, $this->listenBuch(false)?->punkte((int)$e['rid'], null, true) ?? [], $this->config->practice));
        }
        if ($r->path === $p . '/auskunft' && $get) return $this->auskunftPdf((int)$r->get('id', 12), (int)$r->get('a', 12));
        if ($r->path === $p . '/auskunft') return $this->auskunftTeil($r, $wer);
        if ($r->path !== $p) throw new Problem('Seite nicht gefunden.', 404);
        $art = $r->get('art', 10) === 'fest' || $r->field('art', 10) === 'fest' ? 'fest' : 'patient';
        $fehler = null;
        $eingabe = null;
        if (!$get) {
            $aktion = $r->field('aktion', 30);
            $rid = (int)$r->field('rid', 12);
            $aid = (int)$r->field('aid', 12);
            $ziel = $p . ($art === 'fest' ? '?art=fest' : '');
            try {
                switch ($aktion) {
                    case 'speichern':
                        $neu = $art === 'patient' ? Besuchsdaten::pruefen($r->post, $this->darfHausbesuche()) : [];          // zuerst prüfen: Eine falsche Angabe speichert gar nichts
                        $rid = Verzeichnis::speichern($rid, $r->post, $art, $wer);
                        if ($neu) $this->hausbesuchBuch()->daten()->speichern($rid, $neu, $wer);
                        $alles = '';
                        if ($art === 'patient') {
                            Verzeichnis::einwilligungenAusFormular($rid, $r->post, $wer);
                            if ($r->field('alles', 2) === '1') $alles = ' ' . Verzeichnis::allesMuendlich($rid, $wer);
                        }
                        $this->flash('Gespeichert.' . $alles);
                        return Response::redirect($p . '?' . http_build_query(array_filter(['art' => $art === 'fest' ? 'fest' : '', 'id' => $rid])));
                    case 'bereich-speichern':
                        $bid = Verzeichnis::bereichSpeichern($rid, (int)$r->field('bid', 12), $r->post, $wer);
                        if (isset($r->post['stock'])) $this->hausbesuchBuch()->daten()->stockwerkSetzen($bid, $r->post['stock']);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?' . http_build_query(['art' => 'fest', 'id' => $rid, 'b' => $bid]));
                    case 'bereich-loeschen':
                        Verzeichnis::bereichLoeschen($rid, (int)$r->field('bid', 12), $wer);
                        $this->besucheAufraeumen();
                        $this->flash('Bereich gelöscht.');
                        return Response::redirect($p . '?' . http_build_query(['art' => 'fest', 'id' => $rid]));
                    case 'ausdruck-zuordnen': case 'ausdruck-loesen': case 'ausdruck-art': case 'ausdruck-loeschen': return $this->ausdruckAktion($r, $aktion, $wer);
                    case 'bewohner':
                        Verzeichnis::heimSetzen((int)$r->field('patient', 12), $rid, (int)$r->field('heim_bereich', 12), $r->field('zimmer', Verzeichnis::ZIMMER_MAX), $wer);
                        $this->flash('Als Bewohner eingetragen.');
                        return Response::redirect($p . '?' . http_build_query(['art' => 'fest', 'id' => $rid]) . '#bewohner');
                    case 'heim-daten':
                        if ((Verzeichnis::eintrag($rid)['art'] ?? '') !== 'fest') throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
                        $this->hausbesuchBuch()->daten()->heimSpeichern($rid, Besuchsdaten::heimPruefen($r->post), $wer);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?' . http_build_query(['art' => 'fest', 'id' => $rid]) . '#heimdaten');
                    case 'auskunft-speichern':
                        $aid = Verzeichnis::auskunftSpeichern($rid, $aid, $r->post, $wer);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?id=' . $rid . '&a=' . $aid . '#auskunft');
                    case 'auskunft-widerrufen':
                        Verzeichnis::auskunftWiderrufen($rid, $aid, $wer, $r->field('tag', 10));
                        $this->flash('Vermerkt: Diese Person bekommt keine Auskunft mehr.');
                        return Response::redirect($p . '?id=' . $rid . '#auskunft');
                    case 'auskunft-zurueck':
                        Verzeichnis::auskunftWiderrufen($rid, $aid, $wer, '', true);
                        $this->flash('Widerruf zurückgenommen.');
                        return Response::redirect($p . '?id=' . $rid . '&a=' . $aid . '#auskunft');
                    case 'auskunft-loeschen':
                        Verzeichnis::auskunftLoeschen($rid, $aid, $wer);
                        $this->flash('Auskunftsperson gelöscht.');
                        return Response::redirect($p . '?id=' . $rid . '#auskunft');
                    case 'auskunft-pdf-loeschen':
                        Verzeichnis::auskunftPdfLoeschen($rid, $aid, $wer);
                        $this->flash('PDF gelöscht.');
                        return Response::redirect($p . '?id=' . $rid . '&a=' . $aid . '#auskunft');
                    case 'auskunft-pad':
                        if (!$this->auskunftPad()) throw new \InvalidArgumentException('Für Unterschriften am Pad braucht es das Modul Signatur mit eingerichtetem Pad und Ihr Recht darauf.');
                        return Response::redirect($this->modules->starterMap()['signatur'] . '/?auskunft=' . Auskunft::padAuftrag($rid, $aid, $wer));
                    case 'loeschen':
                        Verzeichnis::entfernen($rid, $wer);
                        $this->besucheAufraeumen();
                        $this->listenBuch(false)?->aufraeumen();
                        $this->audit->write((string)$this->session['login'], 'verzeichnis-eintrag-geloescht', '');
                        $this->flash('Gelöscht.');
                        return Response::redirect($ziel);
                    case 'kontakt-stimmt':          // Nummer oder Adresse aus Anliegen oder Fragebogen: ab jetzt hinterlegt
                        Verzeichnis::kontaktBestaetigen($rid, $r->field('feld', 10), $r->field('wert', Verzeichnis::EMAIL_MAX), $wer);
                        $this->flash('Bestätigt.');
                        return Response::redirect($p . '?id=' . $rid);
                    case 'selbst-aus':
                        $this->db->store('verzeichnis.selbst.aus.' . (int)$this->session['user_id'], '1');
                        $this->flash('Ausgeblendet. Die Liste bleibt unter Einstellungen.');
                        return Response::redirect($p);
                    case 'fremd-entfernen':
                        Verzeichnis::fremdenKontaktEntfernen($rid, $r->field('wert', Verzeichnis::EMAIL_MAX), $wer);
                        $this->flash('Entfernt. Der andere Eintrag bleibt unverändert.');
                        return Response::redirect($p . '?id=' . $rid);
                    case 'vertretung':          // Vertretungspatient: setzen (nach Rückfrage auf der Seite) oder zurücknehmen
                        if ($r->field('an', 3) === 'hzv') {          // dazu: HZV bei anderem Arzt
                            [$war, $ab] = Verzeichnis::vertretungHzv(['rid' => $rid]); $hzv = $r->field('hzv', 40);
                            if (!is_string($r->post['hzv'] ?? null) || ($r->post['war'] ?? null) !== $war) throw new \InvalidArgumentException('Hier hat sich etwas geändert. Bitte die Seite neu laden.');
                            // Dieselbe Antwort noch einmal: nur dann etwas Neues, wenn T2med seitdem eine andere Praxis nennt; sonst bleibt das Quartal der ersten Angabe
                            $laut = is_file($this->config->dataDir . '/hausbesuche.sqlite') ? Verzeichnis::hzvLaut($this->hausbesuchBuch()->daten()->patient($rid), '')['erkannt'][2] : '';
                            $gleich = $hzv === $war && ($war === '' || $laut <= $ab);
                            $this->flash($gleich || !Verzeichnis::vertretungHzvSetzen($rid, $hzv, $wer) ? 'Steht schon so da.' : ($hzv === '' ? 'Angabe zur HZV zurückgenommen.' : 'HZV bei anderem Arzt: ' . ($hzv === 'nein' ? 'nein' : Verzeichnis::hzvName($hzv)) . '.'));
                            return Response::redirect(PatientenSeite::uebersichtAdresse($rid));
                        }
                        if (!in_array($r->field('an', 1), ['0', '1'], true)) throw new \InvalidArgumentException('Ungültige Auswahl.');
                        $an = $r->field('an', 1) === '1';
                        $neu = Verzeichnis::vertretungSetzen($rid, $an, $wer);
                        if ($neu && is_file($this->config->dataDir . '/recall.sqlite')) { $buch = $this->recallBuch(); $buch->ruhen(); $buch->merken(); }
                        if ($neu) $this->listenBuch(false)?->merken();
                        $this->flash(!$neu ? ($an ? 'War schon als Vertretungspatient markiert.' : 'War schon zurückgenommen.') : ($an ? 'Als Vertretungspatient markiert.' : 'Zurückgenommen: kein Vertretungspatient mehr.'));
                        return Response::redirect(PatientenSeite::uebersichtAdresse($rid));
                    case 'einwilligung':
                        Verzeichnis::einwilligungSetzen($rid, $r->field('stand', 12), $r->field('quelle', 12), $wer, null, $r->field('fuer', 12) ?: 'email');
                        $this->flash('Vermerkt.');
                        return Response::redirect($p . '?id=' . $rid);
                    case 'geprueft':
                        Verzeichnis::geprueftSetzen($rid, $wer);
                        $this->flash('Vermerkt: Daten geprüft.');
                        return Response::redirect($p . '?id=' . $rid);
                    case 'pruefung':
                        Verzeichnis::pruefungSpeichern($r->field('zahl', 5), $r->field('einheit', 10));
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen#pruefung');
                    case 'anfordern':
                        Verzeichnis::anfordern($rid, $wer);
                        $this->flash('Der Fragebogen wird gleich verschickt.');
                        return Response::redirect($p . '?id=' . $rid);
                    case 'anfordern-zurueck':
                        if (!Verzeichnis::anfordernZurueck($rid, $wer)) throw new Problem('Zu spät: Der Fragebogen ist schon unterwegs.');
                        $this->flash('Zurückgenommen: Es wurde nichts verschickt.');
                        return Response::redirect($p . '?id=' . $rid);
                    case 'import-anwenden':
                        $regel = Verzeichnis::regeln()['abweichend'];
                        $erg = Verzeichnis::abgleich(true, $r->field('wahl', 10) ?: ($regel !== 'fragen' ? $regel : 't2med'), $r->field('fehlende', 2) === '1', $wer);
                        $this->besucheAufraeumen();
                        $this->listenBuch(false)?->aufraeumen();
                        $this->audit->write((string)$this->session['login'], 'verzeichnis-eingelesen', (string)$erg['zeilen']);
                        $this->flash('Eingelesen: ' . $erg['neu'] . ' neu, ' . $erg['geaendert'] . ' geändert.' . ($erg['ersetzt'] > 0 ? ' Bei ' . $erg['ersetzt'] . ($erg['ersetzt'] === 1 ? ' Patientennummer' : ' Patientennummern') . ' steht jetzt eine andere Person, die früheren Angaben sind entfernt.' : ''));
                        return Response::redirect($p);
                    case 'versliste-anwenden':
                        $erg = Verzeichnis::versListe(true, $wer);
                        $n = $erg['setzen'];
                        $this->audit->write((string)$this->session['login'], 'verzeichnis-versliste', $erg['ziel'] . ' ' . $n);
                        $wort = '„' . Verzeichnis::VERSICHERUNG[$erg['ziel']] . '“';
                        $this->flash($n === 0 ? 'Es gab nichts zu ändern.' : ($n === 1 ? '1 Patient ist jetzt als ' . $wort . ' markiert.' : $n . ' Patienten sind jetzt als ' . $wort . ' markiert.'));
                        return Response::redirect($p . '?filter=' . $erg['ziel']);
                    case 'import-abbrechen':
                        Verzeichnis::importAbbrechen();
                        return Response::redirect($p . '?ansicht=einlesen');
                    case 'einstellungen':
                        Verzeichnis::einstellungenSpeichern($r->post);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen');
                    case 'antwortvorgabe':
                        Verzeichnis::antwortVorgabeSpeichern($r->post['antwortweg'] ?? null);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen#antworten');
                    case 'liste-einst':
                        Kontaktliste::einstellungenSpeichern($this->db, $r->post);
                        $this->listenBuch(false)?->merken();
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen#kontaktliste');
                    case 'liste-warten': case 'liste-erledigt':          // Seite „Überfällig“; in der Adresse stehen nur Kennung und Fassung
                        $lid = (int)$r->field('id', 12);
                        $o = $aktion === 'liste-warten' ? $this->listenBuch()->warten($lid) : $this->listenBuch()->erledigen($lid, $wer);
                        if (!$o) $this->flash('Das war schon erledigt.');
                        return Response::redirect($p . '?ansicht=ueberfaellig' . ($o ? '&rueck=' . $o[0][0] . '.' . $o[0][1] : ''));
                    case 'liste-zurueck':
                        $this->flash($this->listenBuch()->zurueck([[(int)$r->field('id', 12), (int)$r->field('fassung', 9)]]));
                        return Response::redirect($p . '?ansicht=ueberfaellig');
                    case 'regeln':
                        if (!((int)$this->session['user_admin'] === 1)) throw new Problem('Diese Einstellung kann nur ein Admin ändern.', 403);
                        Verzeichnis::regelnSpeichern($r->post);
                        $this->flash('Regeln gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen#regeln');
                    case 'alle-loeschen':
                        if (!((int)$this->session['user_admin'] === 1)) throw new Problem('Diese Einstellung kann nur ein Admin ändern.', 403);
                        if (trim($r->field('bestaetigung', 40)) !== PatientenSeite::LOESCHEN_TEXT) throw new \InvalidArgumentException('Zum Löschen bitte genau „' . PatientenSeite::LOESCHEN_TEXT . '“ eintippen.');
                        Verzeichnis::loeschen();
                        if ($this->va()->stand()['bestaetigt'] || VerzeichnisAbgleich::wartet($this->db)) $this->va()->verwerfenAlles();          // sonst käme in der nächsten Nacht alles von selbst zurück
                        if (is_file($this->config->dataDir . '/hausbesuche.sqlite')) $this->hausbesuchBuch()->leeren();
                        $this->listenBuch(false)?->leeren();
                        $this->unterwegsBuch()?->alleSperren((string)$this->session['login']);
                        $this->audit->write((string)$this->session['login'], 'verzeichnis-patienten-geloescht', '');
                        $this->flash('Alle Patienten gelöscht.');
                        return Response::redirect($p . '?ansicht=einstellungen');
                    default:
                        throw new Problem('Unbekannte Aktion.', 400);
                }
            } catch (\InvalidArgumentException $e) {
                $fehler = $e->getMessage();
                $bidF = (int)$r->field('bid', 12);
                if (str_starts_with($aktion, 'auskunft-')) $eingabe = ['aid' => $aktion === 'auskunft-speichern' ? $aid : -1, 'werte' => $r->post];      // die Seite trägt sie selbst wieder ein, nie der Browser
                $apOffen = $aid;
                $r = new Request('GET', $p, array_filter(['art' => $art === 'fest' ? 'fest' : '', 'id' => $rid > 0 ? (string)$rid : '', 'neu' => $rid > 0 ? '' : ($aktion === 'speichern' ? '1' : ''),
                    'b' => $aktion === 'bereich-speichern' && $bidF > 0 ? (string)$bidF : '', 'bneu' => $aktion === 'bereich-speichern' && $bidF === 0 ? '1' : '',
                    'ansicht' => str_starts_with($aktion, 'ausdruck-') ? 'uebersicht' : (in_array($aktion, ['liste-warten', 'liste-erledigt', 'liste-zurueck'], true) ? 'ueberfaellig' : (in_array($aktion, ['einstellungen', 'pruefung', 'regeln', 'liste-einst', 'alle-loeschen', 'import-anwenden', 'versliste-anwenden'], true) ? (in_array($aktion, ['import-anwenden', 'versliste-anwenden'], true) ? 'pruefen' : 'einstellungen') : ''))]));
            }
        }
        $ansicht = $r->get('ansicht', 20);
        $fb = isset($this->patientenNutzer()['fragebogen']);
        // Knopf „Geri-Assessment“ der Übersicht: nur mit Modul Fragebogen und dem Recht auf die Scores
        $geri = $fb && $ansicht === 'uebersicht' && in_array('scores', $this->users->access((int)$this->session['user_id'])['fragebogen']['rights'] ?? [], true);
        $seite = new PatientenSeite((string)$this->session['csrf'], ((int)$this->session['user_admin'] === 1), $fb, $geri, $this->entfernungZeile(...));
        $seite->abgleich = VerzeichnisAbgleich::weg($this->db);
        $seite->kimNachricht = $this->kimNachricht();
        $seite->land = (new Zeiten($this->db))->feiertage()['land'];
        $seite->teilnahme = fn(int $rid): array => is_file($this->config->dataDir . '/hausbesuche.sqlite') ? $this->hausbesuchBuch()->daten()->patient($rid) : [];
        $seite->daten = new BesuchsdatenSeite(is_file($this->config->dataDir . '/hausbesuche.sqlite') ? $this->hausbesuchBuch()->daten() : null, $this->darfHausbesuche(), (string)$this->session['csrf']);
        $seite->daten->vertraege = VerzeichnisAbgleich::vertraege($this->db);
        $st = Verzeichnis::stand();
        if ($ansicht === 'pruefen' && Verzeichnis::importOffen()) {
            try { $body = Verzeichnis::importArt() === 'recall' ? $seite->einlesen($st) : (isset(Verzeichnis::VERSLISTE[Verzeichnis::importArt()]) ? $seite->pruefenVers(Verzeichnis::versListe()) : $seite->pruefen(Verzeichnis::abgleich())); } catch (\InvalidArgumentException $e) { $fehler ??= $e->getMessage(); $body = $seite->einlesen($st); }
        } elseif ($ansicht === 'einlesen' || $ansicht === 'pruefen') $body = $seite->einlesen($st);
        elseif ($ansicht === 'einstellungen') $body = $seite->einstellungen($st, array_values($this->patientenNutzer()), Kontaktliste::einstellungen($this->db));
        elseif ($ansicht === 'nummern') $body = $seite->nummern(Verzeichnis::vonSelbst());
        elseif ($ansicht === 'ueberfaellig') {
            $l = $this->listenBuch(false);
            $rueck = $l && $get && preg_match('/^(\d{1,12})\.(\d{1,9})$/D', $r->get('rueck', 24), $m) ? $l->rueckLeiste((int)$m[1], (int)$m[2]) : [];
            if ($rueck['erledigt'] ?? false) $rueck['text'] = $this->kartenBasis()->erledigtText($l->quelle($rueck['id']));
            $body = $seite->ueberfaellig($l?->ueberfaellig(array_keys($this->users->access((int)$this->session['user_id']))) ?? [], $rueck, Kontaktliste::einstellungen($this->db)['wochen']);
        }
        elseif ($ansicht === 'uebersicht') {
            $eintrag = Verzeichnis::eintrag((int)$r->get('id', 12));
            if (!$eintrag || $eintrag['art'] !== 'patient') throw new Problem('Diesen Patienten gibt es im Verzeichnis nicht mehr.', 404);
            $akte = $this->akteKarte($eintrag, self::moduleCsrf((string)$this->session['csrf'], 'core'));
            if (is_file($this->config->dataDir . '/hausbesuche.sqlite') && $this->darfAkte()) {
                $h = $this->hausbesuchBuch();
                if ($get) $h->drucke($this->users->secrets())->einsammeln();
                $akte .= $this->ausdruckSeite($h)->karte($eintrag, null, $akte !== '');
            }
            $body = $seite->uebersicht($eintrag, $this->kartenBasis()->listeStand((int)$eintrag['rid']), $akte);
        } else {
            $id = (int)$r->get('id', 12);
            $eintrag = $id > 0 ? Verzeichnis::eintrag($id) : null;
            if ($eintrag && $eintrag['art'] !== $art) $eintrag = null;
            $filter = $r->get('filter', 10);
            $d = ['art' => $art, 'q' => $r->get('q', 100), 'filter' => isset(Verzeichnis::FILTER[$filter]) ? $filter : '', 'gruppe' => $r->get('gruppe', 40), 'gruppen' => Verzeichnis::gruppen(),
                'zahlen' => Verzeichnis::zahlen(), 'stand' => $st, 'eintrag' => $eintrag, 'neu' => $r->get('neu', 2) === '1', 'verlauf' => $eintrag ? Verzeichnis::verlauf($id) : [],
                'pad' => $eintrag && $art === 'patient' && $this->auskunftPad(), 'auskunft' => $apOffen ?? (int)$r->get('a', 12), 'auskunft_eingabe' => $eingabe,
                'bereich' => (int)$r->get('b', 12), 'bneu' => $r->get('bneu', 2) === '1', 'vor' => ['name' => $r->get('name', 80), 'fax' => $r->get('fax', 40), 'symbol' => $r->get('symbol', 20)]];
            if ($art === 'patient' && !$eintrag && $d['q'] === '' && $this->db->setting('verzeichnis.selbst.aus.' . (int)$this->session['user_id']) !== '1') $d['selbst'] = count(Verzeichnis::vonSelbst());
            $d['liste'] = Verzeichnis::liste($art, $d['q'], $d['gruppe'], 200, $d['filter']);
            $body = $seite->liste($d);
        }
        return Response::html(V::page($ansicht === 'uebersicht' ? 'Patient' : 'Verzeichnis', V::error($fehler) . $body, $this->nav(), $this->config->practice, 'Praxis',
            ['werkzeuge' => PatientenSeite::werkzeuge($ansicht === 'uebersicht' ? '' : $ansicht, $art, Kontaktliste::stand($this->db)), 'breit' => true]), $fehler ? 422 : 200);
    }

    /** Anfang der Adresse einer neuen KIM-Nachricht im Modul Dokumente (dahinter <rid>-<bid>); '' ohne Modul oder ohne das Recht, dort zu senden. */
    private function kimNachricht(): string {
        $z = $this->users->access((int)$this->session['user_id'])['dokumente'] ?? null;
        $pfad = $z !== null && ($z['admin'] || in_array('fax', $z['rights'], true)) ? $this->modules->webPath('dokumente') : null;
        return $pfad === null ? '' : $pfad . '/ausgang?kim=neu&an=';
    }

    /** Unterschrift der Auskunft am Pad anbieten? Nur mit Modul Signatur, gemeldetem Pad und dem Recht, dort Vorgänge anzulegen. */
    private function auskunftPad(): bool {
        $z = $this->users->access((int)$this->session['user_id'])['signatur'] ?? null;
        return $z !== null && ($z['admin'] || in_array('vorgaenge', $z['rights'], true)) && isset($this->modules->starterMap()['signatur']) && Auskunft::padDa();
    }

    /** Unterschriebenes PDF einer Auskunftsperson ansehen (nur mit dem Recht auf das Verzeichnis; Adresse und Dateiname ohne Angaben zur Person). */
    private function auskunftPdf(int $rid, int $aid): Response {
        $datei = Verzeichnis::auskunftDatei($rid, $aid);
        if ($datei === null) throw new Problem('Hier ist kein unterschriebenes PDF hinterlegt.', 404);
        return new Response(200, (string)file_get_contents($datei), [['Content-Type', 'application/pdf'], ['Content-Disposition', 'inline; filename="Auskunft.pdf"'],
            ['Cache-Control', 'no-store'], ['X-Content-Type-Options', 'nosniff']]);
    }

    /** Ein Teil des unterschriebenen PDFs (core.js, [data-ap-hochladen]); wie beim AVV Base64 im Feld „daten“, nie multipart. */
    private function auskunftTeil(Request $r, string $wer): Response {
        try {
            $daten = base64_decode(strtr($r->field('daten', 800000), '-_', '+/'), true);
            if ($daten === false) throw new \InvalidArgumentException('Ungültiger Teil der Datei.');
            $fertig = Auskunft::teil((int)$r->field('rid', 12), (int)$r->field('aid', 12), (int)$r->field('von', 12), (int)$r->field('gesamt', 12), $daten, $wer, (string)$this->session['csrf']);
        } catch (\InvalidArgumentException $e) {
            return Response::json(['ok' => false, 'meldung' => $e->getMessage()], 422);
        }
        if ($fertig) $this->flash('Unterschriebenes PDF gespeichert.');
        return Response::json(['ok' => true, 'fertig' => $fertig]);
    }

    // ---- Recall (Praxis → Recall; Recht „core:recall“, MFA vorgewählt) ------------------------------------------------

    private function darfRecall(): bool { return in_array('recall', $this->users->basisRechte((int)$this->session['user_id']), true); }

    private function recallBuch(): Recall { return new Recall($this->db, new Zeiten($this->db), $this->config->dataDir, Recall::praxis($this->db, $this->config->practice)); }

    private function recall(Request $r, bool $get): Response {
        if (!$this->darfRecall()) throw new Problem('Für den Recall fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $p = RecallSeite::PFAD;
        if (!$get && in_array($r->path, ['/verwaltung/recall/einlesen', '/verwaltung/recall/einlesen/lesen'], true)) {
            try {
                return Response::json(['ok' => true] + ($r->path === '/verwaltung/recall/einlesen' ? Verzeichnis::importTeil($r->body, (int)$r->get('von', 12), (int)$r->get('gesamt', 12), null, 'recall') : Verzeichnis::importLesen(0.7)));
            } catch (\InvalidArgumentException $e) {
                return Response::json(['ok' => false, 'fehler' => $e->getMessage()], 422);
            }
        }
        if ($r->path !== $p) throw new Problem('Seite nicht gefunden.', 404);
        $recall = $this->recallBuch();
        $wer = (string)($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : (string)$this->session['login'];
        $q = $get ? fn(string $k, int $max = 12): string => $r->get($k, $max) : fn(string $k, int $max = 12): string => $r->field($k, $max);
        if ($get) { $recall->sonoMeldungen(); $recall->briefMeldungen(); $recall->auswahlMeldungen(); $recall->anlaesseMelden(); }          // sonst jede Minute im Dienst praxisherz-recall
        $anlass = (int)$q('anlass');
        if ($anlass > 0 && !isset($recall->anlaesse()[$anlass])) $anlass = 0;
        $ansicht = $get ? $r->get('ansicht', 20) : '';
        $fehler = null;
        $eingabe = [];
        $bearbeiten = $get ? $r->get('bearbeiten', 12) : '';
        $rid = (int)$q('rid');
        $vorschlag = $get ? (int)$r->get('vorschlag', 12) : 0;
        if (!$get) {
            $aktion = $r->field('aktion', 30);
            $liste = $p . '?' . http_build_query(($anlass > 0 ? ['anlass' => $anlass] : []) + ['gruppe' => $r->field('gruppe', 12)]);
            try {
                switch ($aktion) {
                    case 'schicken':
                        $n = $recall->schicken($anlass, $wer, (int)$r->field('id', 12));
                        $this->audit->write((string)$this->session['login'], 'recall-warteliste', (string)$n);
                        $fertig = $recall->fertig();
                        $ohne = $recall->uebersprungen;
                        $ohne = $ohne === 0 ? '' : ($ohne === 1 ? '1 Erinnerung geht' : $ohne . ' Erinnerungen gehen') . ' nicht hinaus: Nummer oder Adresse gehört nicht dem Patienten. Mehr dazu unter „Bitte anrufen“.';
                        if ($n === 0 && $ohne !== '') $this->flash($ohne);
                        else $this->flash(($n === 0 ? 'Es war niemand mehr fällig.' : ($n === 1 ? '1 Erinnerung steht' : $n . ' Erinnerungen stehen') . ' in der Warteliste.' . ($fertig > 0 && $recall->angehalten() === '' ? ' Fertig etwa ' . date('d.m., H:i', $fertig) . ' Uhr.' : '')) . ($ohne !== '' ? ' ' . $ohne : ''));
                        return Response::redirect($r->field('id', 12) !== '' ? $liste : $p);
                    case 'schritt':
                        $id = (int)$r->field('id', 12);
                        if ($r->field('was', 12) === 'sms') {          // nach einer zurückgekommenen E-Mail: gleich in die Warteliste
                            $recall->schritt($id, 'nochmal', $wer);
                            $n = $recall->schicken(0, $wer, $id);
                            $this->flash($n > 0 ? 'Die SMS steht in der Warteliste.' : 'Es geht keine SMS an diesen Patienten.');
                            return Response::redirect($liste);
                        }
                        $this->flash($recall->schritt($id, $r->field('was', 12), $wer, $r->field('datum', 12), isset($r->post['abstand']) ? $r->field('abstand', 8) : null));
                        return Response::redirect($r->field('heim', 2) === '1' ? $p : $liste);
                    case 'heute-nicht':
                        $n = $recall->heuteNicht();
                        $this->flash($n === 0 ? 'Zu spät: Die Erinnerungen sind schon unterwegs.' : 'Heute geht nichts von selbst hinaus. Am nächsten Praxistag stehen dieselben wieder auf der Liste.');
                        return Response::redirect($p);
                    case 'vorschlag': case 'vorschlag-weg':
                        $rids = array_values(array_filter(array_map('intval', array_slice(is_array($r->post['rids'] ?? null) ? $r->post['rids'] : [], 0, 200))));
                        if ($anlass === 0) throw new \InvalidArgumentException('Diesen Anlass gibt es nicht mehr.');
                        $n = $aktion === 'vorschlag' ? $recall->vorschlagVormerken($anlass, $rids, $r->field('faellig', 12), $wer) : $recall->vorschlagWeg($anlass, $rids);
                        $this->audit->write((string)$this->session['login'], 'recall-' . $aktion, (string)$n);
                        $this->flash($aktion === 'vorschlag' ? ($n === 0 ? 'Schon vorgemerkt.' : $n . ' vorgemerkt. ' . ((int)($recall->anlaesse()[$anlass]['auto'] ?? 0) ? 'Dieser Anlass geht von selbst hinaus, wenn er fällig ist.' : 'Verschickt wird dadurch noch nichts.')) : $n . ' werden dafür nicht mehr vorgeschlagen.');
                        return Response::redirect($p . '?vorschlag=' . $anlass);
                    case 'anhalten': case 'weiter':
                        if ($aktion === 'weiter' && $recall->zurueckgeholt()) {
                            if ((int)$this->session['user_admin'] !== 1) throw new \InvalidArgumentException('Die Daten kommen aus einer Sicherung. Weiter geht es erst, wenn ein Admin bestätigt.');
                            $this->audit->write((string)$this->session['login'], 'recall-nach-sicherung', 'bestätigt');
                        }
                        $recall->anhalten($aktion === 'anhalten');
                        $this->flash($aktion === 'anhalten' ? 'Angehalten. Es geht nichts mehr hinaus, bis Sie weiter verschicken.' : 'Der Versand läuft wieder.');
                        return Response::redirect($p);
                    case 'sono-gesehen':
                        $recall->sonoGesehen($r->field('woher', 5) === 'brief' ? 'brief' : 'sono');
                        return Response::redirect($p);
                    case 'zurueck-alle':
                        $this->flash($recall->allesZurueck() . ' zurückgenommen. Sie stehen wieder unter „fällig“.');
                        return Response::redirect($p);
                    case 'vormerken':
                        $recall->vormerken($rid, $anlass, $r->field('faellig', 12), $wer);
                        $this->flash('Vorgemerkt.');
                        return Response::redirect($p . '?anlass=' . $anlass);
                    case 'import':
                        $erg = $recall->ausListe($anlass, true, $r->field('faellig', 12), $wer);
                        $n = $erg['mail'] + $erg['sms'] + $erg['anrufen'] + $erg['ohne'] + $erg['nein'];
                        $this->audit->write((string)$this->session['login'], 'recall-liste', (string)$n);
                        $this->flash($n . ' vorgemerkt. ' . ((int)($recall->anlaesse()[$anlass]['auto'] ?? 0) ? 'Wer fällig ist, steht am nächsten Praxistag auf der Tagesliste und geht dann von selbst hinaus.' : 'Verschickt wird erst, wenn Sie auf „schicken“ drücken.'));
                        return Response::redirect($p . '?anlass=' . $anlass);
                    case 'import-abbrechen':
                        if (Verzeichnis::importArt() === 'recall') Verzeichnis::importAbbrechen();
                        return Response::redirect($p);
                    case 'anlass':
                        $recall->anlassSpeichern((int)$r->field('id', 12), $r->post, (int)$this->session['user_admin'] === 1);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p);
                    case 'anlass-vorschlag':
                        $recall->anlassAnlegen($r->field('fuer', 8));
                        $this->flash('Anlass angelegt. Vorgemerkt ist dadurch noch niemand.');
                        return Response::redirect($p . '?ansicht=einstellungen#anlaesse');
                    case 'anlass-loeschen':
                        $recall->anlassLoeschen((int)$r->field('id', 12));
                        $this->flash('Anlass gelöscht.');
                        return Response::redirect($p);
                    case 'einstellungen':
                        $recall->einstellungenSpeichern($r->post);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen');
                    default: throw new Problem('Unbekannte Aktion.', 400);
                }
            } catch (\InvalidArgumentException $e) {
                $fehler = $e->getMessage();
                if ($aktion === 'einstellungen') { $ansicht = 'einstellungen'; $eingabe = array_map(static fn($x) => is_string($x) ? $x : '', $r->post); }
                elseif ($aktion === 'anlass') { $bearbeiten = (int)$r->field('id', 12) > 0 ? $r->field('id', 12) : 'neu'; $eingabe = array_map(static fn($x) => is_string($x) ? $x : '', $r->post); }
                elseif ($aktion === 'import') $ansicht = 'einlesen';
                elseif (str_starts_with($aktion, 'vorschlag')) $vorschlag = $anlass;
            }
        }
        $tel = $this->users->access((int)$this->session['user_id'])[self::TEL_MODUL] ?? null;
        $seite = new RecallSeite($recall, (string)$this->session['csrf'], $tel !== null && ($tel['admin'] || in_array('waehlen', $tel['rights'], true)), $this->darfPatienten(),
            (int)$this->session['user_admin'] === 1, isset($this->patientenNutzer()['fragebogen']), $this->bereiche()->pruefgeraete() !== [], Recall::mitAuswertung() && isset($this->patientenNutzer()['auswertung']));
        if ($bearbeiten !== '') $body = $seite->anlass((int)$bearbeiten, $eingabe);
        elseif ($ansicht === 'einstellungen') $body = $seite->einstellungen($eingabe);
        elseif (isset($recall->anlaesse()[$vorschlag])) $body = $seite->vorschlag($vorschlag);
        elseif ($ansicht === 'verlauf') $body = $seite->verlauf();
        elseif ($ansicht === 'einlesen') $body = $seite->einlesen($anlass, Verzeichnis::importOffen() && Verzeichnis::importArt() === 'recall' ? $recall->ausListe($anlass) : null);
        elseif ($rid > 0 || $q('neu', 2) === '1') $body = $seite->neu($rid, $anlass, $get ? $r->get('q', 100) : '');
        elseif ($anlass > 0 || $q('gruppe') !== '') $body = $seite->liste($anlass, $q('gruppe'));
        else $body = $seite->start();
        $recall->merken();
        return Response::html(V::page('Recall', V::error($fehler) . $body, $this->nav(), $this->config->practice, 'Praxis', ['werkzeuge' => RecallSeite::werkzeuge($ansicht)]), $fehler ? 422 : 200);
    }

    // ---- Hausbesuche (Praxis → Hausbesuche; Recht „core:hausbesuche“, MFA vorgewählt) ----------------------------------

    private function darfHausbesuche(): bool { return in_array('hausbesuche', $this->users->basisRechte((int)$this->session['user_id']), true); }

    /** Patienten gelöscht oder andere Person hinter der Nummer: ihre Besuche, Gründe und Aufgaben gehen gleich mit (der Dienst räumt nur einmal am Tag auf). */
    private function besucheAufraeumen(): void { if (is_file($this->config->dataDir . '/hausbesuche.sqlite')) $this->hausbesuchBuch()->aufraeumen(); }

    /** Listen „Für den nächsten Kontakt“; $anlegen = false: null, solange noch nie etwas darauf stand. */
    private function listenBuch(bool $anlegen = true): ?Kontaktliste { return $anlegen || is_file($this->config->dataDir . '/kontaktliste.sqlite') ? new Kontaktliste($this->db, $this->config->dataDir) : null; }

    private function hausbesuchBuch(): Hausbesuche { return new Hausbesuche($this->db, new Zeiten($this->db), $this->config->dataDir); }

    /** Zeile bei der Anschrift im Verzeichnis. Nur für den einen geöffneten Eintrag – nie für eine Liste, sonst gingen viele Anschriften auf einmal an die Adresssuche. */
    private function entfernungZeile(string $anschrift, string $vers): string {
        $da = Entfernung::an($this->db) || is_file($this->config->dataDir . '/hausbesuche.sqlite');
        return EntfernungSeite::zeile($da ? $this->hausbesuchBuch()->entfernung()->fuer($anschrift) : ['stand' => trim($anschrift) === '' ? 'leer' : 'aus'], $vers, (int)$this->session['user_admin'] === 1);
    }

    /** Knöpfe an der Zeile „Entfernung“: von Hand eintragen, Handeintrag entfernen, noch einmal suchen. Die Anschrift kommt immer vom Eintrag (r…) bzw. Hausbesuch (b…), nie aus dem Formular. */
    private function entfernung(Request $r): Response {
        if (!preg_match('/^([rb])(\d{1,12})$/D', $r->field('von', 14), $m)) throw new Problem('Ungültige Anfrage.', 400);
        if (!($m[1] === 'r' ? $this->darfPatienten() : $this->darfHausbesuche())) throw new Problem('Dafür fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $h = $this->hausbesuchBuch();
        $e = $m[1] === 'r' ? Verzeichnis::eintrag((int)$m[2]) : $h->besuch((int)$m[2]);
        if (!$e) throw new Problem('Diesen Eintrag gibt es nicht mehr.', 404);
        $anschrift = $m[1] === 'r' ? Verzeichnis::anschriftVon($e) : (string)$e['anschrift'];
        try {
            switch ($r->field('aktion', 10)) {
                case 'hand':
                    if (trim($r->field('km', 12)) === '' && $r->field('zone', 4) === '') throw new \InvalidArgumentException('Bitte Kilometer oder Zone eintragen.');
                    $h->entfernung()->handSetzen($anschrift, $r->field('km', 12), $r->field('zone', 4), (string)($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : (string)$this->session['login']);
                    $this->flash('Entfernung von Hand eingetragen.');
                    break;
                case 'weg':
                    $h->entfernung()->handSetzen($anschrift, '', '', '');
                    $this->flash('Handeintrag entfernt.');
                    break;
                case 'neu':
                    $h->entfernung()->neu($anschrift);
                    $this->flash('Die Anschrift wird noch einmal gesucht.');
                    break;
                default: throw new Problem('Unbekannte Aktion.', 400);
            }
        } catch (\InvalidArgumentException $x) {
            $this->flash($x->getMessage(), true);
        }
        return Response::redirect($m[1] === 'b' ? HausbesuchSeite::PFAD . '?id=' . $m[2] . ($e['stand'] === 'erledigt' ? '&ansicht=erledigt' : '') : PatientenSeite::PFAD . '?' . ($e['art'] === 'fest' ? 'art=fest&' : '') . 'id=' . $m[2]);
    }

    /** Hausbesuche am Handy (Unterwegs); null, solange die Funktion aus ist und es nie ein Handy gab. */
    private function unterwegsBuch(): ?Unterwegs { return Unterwegs::an($this->db) || Unterwegs::bekannt($this->db) ? new Unterwegs($this->db, $this->users, $this->audit) : null; }

    /** /unterwegs/…: Hülle ohne Anmeldung (immer gleich, ohne Daten) und die Schnittstelle mit dem Zugang des Handys. */
    private function unterwegs(Request $r): Response {
        $u = $this->unterwegsBuch() ?? throw new Problem('Seite nicht gefunden.', 404);
        if ($r->path === '/unterwegs') return Response::redirect(Unterwegs::PFAD);
        $name = substr($r->path, strlen(Unterwegs::PFAD));
        if (str_starts_with($name, 'api/')) return $r->method === 'POST' ? $u->api(substr($name, 4), $r, $this->auth->throttle, $this->hausbesuchBuch(), $this->listenBuch(false)) : Response::json(['format' => Unterwegs::FORMAT, 'zeit' => time(), 'error' => 'Methode nicht erlaubt.'], 405);
        if ($r->method === 'POST') throw new Problem('Methode nicht erlaubt.', 405);
        return Unterwegs::huelle($name) ?? throw new Problem('Seite nicht gefunden.', 404);
    }

    private function hausbesuche(Request $r, bool $get): Response {
        if (!$this->darfHausbesuche()) throw new Problem('Für die Hausbesuche fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $p = HausbesuchSeite::PFAD;
        $h = $this->hausbesuchBuch();
        $uid = (int)$this->session['user_id'];
        $zugang = $this->users->access($uid);
        $tel = $zugang[self::TEL_MODUL] ?? null;
        $recall = $this->darfRecall() && is_file($this->config->dataDir . '/recall.sqlite') ? $this->recallBuch() : null;
        $seite = new HausbesuchSeite($h, (string)$this->session['csrf'], $tel !== null && ($tel['admin'] || in_array('waehlen', $tel['rights'], true)), $this->darfPatienten(), $recall, array_keys($zugang), $this->kartenBasis()->listeStand(...),
            (int)$this->session['user_admin'] === 1, Entfernung::an($this->db));
        $seite->akte = $this->akteKarte(...);
        $seite->besucher = [Besuchsdaten::besucher($this->db), Besuchsdaten::vorwahl($this->db, $uid)];
        $zf = Hausbesuche::ziffernEinst($this->db);
        $ziffern = fn(): ZiffernSeite => new ZiffernSeite($h, (string)$this->session['csrf'], $zf, [Besuchsdaten::besucher($this->db), Besuchsdaten::vorwahl($this->db, $uid)], array_keys($zugang), $this->darfPatienten());
        if ($zf['an']) $seite->ziffern = $ziffern();
        $adm = (int)$this->session['user_admin'] === 1;
        $handy = $this->unterwegsBuch();
        $berichte = $h->berichte($this->users->secrets(), $this->listenBuch(false));
        if ($handy) $berichte->nachholen($handy->geladen(...));
        $seite->unterwegs = $us = new UnterwegsSeite($handy, $berichte, (string)$this->session['csrf'], $uid, $adm, Unterwegs::an($this->db), in_array(Unterwegs::RECHT, $this->users->basisRechte($uid), true));
        $dokus = $h->dokus($this->users->secrets());
        // In die Akte schreibt das Modul Telefon (Besuchsakte dort); ohne Modul oder Recht bleibt Kopieren
        $aktenMarke = $tel !== null && ($tel['admin'] || in_array('vorgaenge', $tel['rights'], true)) ? self::moduleCsrf((string)$this->session['csrf'], self::TEL_MODUL) : '';
        $seite->doku = $ds = new BesuchsdokuSeite($h, $dokus, (string)$this->session['csrf'], $aktenMarke, Unterwegs::einheit($this->db));
        $ausdrucke = $this->ausdruckSeite($h);
        $seite->drucke = fn(array $e, array $b, bool $t2med): string => $ausdrucke->karte($e, $b + ($handy && $this->darfAkte() ? ['handy' => $handy->druckHinweis($b['id'], $h->drucke($this->users->secrets()))] : []), $t2med);
        $kopplung = '';
        if ($get && $r->path === $p . '/druck' && ($dok = (int)$r->get('doku', 12)) > 0) return Response::html($ds->druck($dok, $this->config->practice));
        if ($get && $r->path === $p . '/druck') return Response::html($seite->druck($r->get('ansicht', 10), $this->config->practice));
        if ($r->path !== $p) throw new Problem('Seite nicht gefunden.', 404);
        $wer = (string)($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : (string)$this->session['login'];
        $ansicht = $get ? $r->get('ansicht', 20) : '';
        $id = (int)($get ? $r->get('id', 12) : $r->field('id', 12));
        $rid = (int)($get ? $r->get('rid', 12) : $r->field('rid', 12));
        $neu = $get && $r->get('neu', 2) === '1';
        $fehler = null; $eingabe = [];
        if (!$get) {
            [$aktion, $wert] = explode(':', $r->field('aktion', 30), 2) + [1 => ''];
            $still = $r->field('still', 1) === '1';          // im Hintergrund gespeichert bzw. sortiert (core.js): JSON statt Weiterleitung
            // Zurück zur Liste, mit „Rückgängig“ für genau diesen Schritt; in der Adresse stehen nur Kennung und Fassung
            $dann = fn(int $id, int $fassung, array $q = []): Response => Response::redirect($p . '?' . http_build_query($q + ($fassung > 0 ? ['rueck' => $id . '.' . $fassung] : [])));
            $doku = fn(int $id): string => $p . ($id > 0 ? '?id=' . $id . (($h->besuch($id)['stand'] ?? '') === 'erledigt' ? '&ansicht=erledigt' : '') . '#doku' : '');
            try {
                $schon = $aktion === 'erledigt' && ($h->besuch($id)['stand'] ?? '') === 'erledigt';          // Doppelklick oder zweites Gerät: nur Bescheid sagen
                if (!$schon && in_array($aktion, ['speichern', 'erledigt', 'tag'], true) && isset($r->post['grund'])) $h->speichern($id, $r->post, is_array($r->post['vorher'] ?? null) ? $r->post['vorher'] : []);
                if (!$schon && isset($r->post['von']) && $r->post['von'] !== ($r->post['vorher']['von'] ?? '')) Besuchsdaten::vorwahlMerken($this->db, $uid, $r->field('von', 20));          // gilt für diese Person bis zum Abend
                switch ($aktion) {
                    case 'speichern':
                        if ($still) return Response::json(['ok' => true, 'vorher' => Hausbesuche::vorher($r->post)] + ($seite->ziffern?->zeigt($h->besuch($id) ?? ['stand' => '']) ? ['ziffern' => $ziffern()->karte($id)] : []));
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?id=' . $id);
                    case 'erledigt':
                        $o = $h->erledigen($id, $wer, Besuchsdaten::vorwahl($this->db, $uid));
                        $this->audit->write((string)$this->session['login'], 'hausbesuch-erledigt', '');
                        if ($o['fassung'] === 0) $this->flash('Der Besuch war schon erledigt.');
                        if ($schon && trim($r->field('danach', 1000)) !== '' && ($h->besuch($id)['danach'] ?? '') === '') $h->danachSetzen($id, $r->field('danach', 1000));          // am zweiten Gerät eingetragen: nicht verlieren
                        return $dann($id, $o['fassung']);
                    case 'tag':
                        $wahl = $wert !== '' ? $wert : $r->field('wert', 12);
                        $o = $h->tagSetzen($id, match ($wahl) { 'datum' => $r->field('datum', 12) ?: throw new \InvalidArgumentException('Bitte einen Tag wählen.'), 'ohne' => '', default => $wahl });
                        return $dann($id, $o[0], $wert !== '' ? ['id' => $id] : []);
                    case 'tag-alle':
                        $n = $h->tagAlle(array_map('intval', explode(',', $r->field('ids', 2000))), 'heute');
                        $this->flash($n === 1 ? '1 Besuch steht jetzt bei heute.' : $n . ' Besuche stehen jetzt bei heute.');
                        return Response::redirect($p);
                    case 'zurueck':
                        $this->flash($h->zurueck($id, (int)$r->field('fassung', 9)));
                        return Response::redirect($p . ($h->besuch($id) ? '?id=' . $id . ($h->besuch($id)['stand'] === 'offen' ? '' : '&ansicht=erledigt') : ''));
                    case 'besucht':
                        $vorVon = (string)($h->besuch($id)['von'] ?? '');
                        $h->besuchtSetzen($id, $r->post);
                        if (isset($r->post['von']) && $r->field('von', 20) !== $vorVon) Besuchsdaten::vorwahlMerken($this->db, $uid, $r->field('von', 20));
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?id=' . $id . '&ansicht=erledigt');
                    case 'platz':          // Stockwerk, Tür, Klingel, Weg: gleich vor Ort ergänzt
                        if (!$this->darfPatienten()) throw new Problem('Dafür fehlt das Recht auf das Verzeichnis (Einrichtung → Benutzer und Gruppen).', 403);
                        $b = $h->besuch($id) ?? throw new \InvalidArgumentException('Diesen Besuch gibt es nicht mehr.');
                        $h->daten()->speichern((int)$b['rid'], Besuchsdaten::pruefen(($b['wohnt'] ? ['wohnform' => 'heim', 'heim' => (string)$b['wohnt']['rid']] : []) + array_intersect_key($r->post, ['ang' => 1, 'ang_vorher' => 1]), false), $wer);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?id=' . $id . ($b['stand'] === 'offen' ? '' : '&ansicht=erledigt'));
                    case 'ausdruck-zuordnen': case 'ausdruck-loesen': case 'ausdruck-art': case 'ausdruck-loeschen': return $this->ausdruckAktion($r, $aktion, $wer);
                    case 'ausdruck-einst':
                        if (!$adm) throw new Problem('Diese Einstellung kann nur ein Admin ändern.', 403);
                        Unterwegs::ausdruckeSchalten($this->db, $r->field('handy', 1) === '1');
                        $this->audit->write((string)$this->session['login'], 'ausdruck-einstellung', '');
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen#ausdrucke');
                    case 'weg': return $dann($id, $h->loeschen($id));
                    case 'oeffnen':
                        $h->oeffnen($id);
                        $this->flash('Der Besuch steht wieder bei heute.');
                        return Response::redirect($p . '?id=' . $id);
                    case 'danach':
                        $h->danachSetzen($id, $r->field('danach', 1000));
                        $this->flash(trim($r->field('danach', 1000)) !== '' ? 'Die Aufgabe steht bei der Anmeldung.' : 'Gespeichert.');
                        return Response::redirect($p);
                    case 'danach-erledigt': return $dann($id, $h->danachErledigt($id, $wer));
                    case 'anschrift':
                        if (!$this->darfPatienten()) throw new Problem('Dafür fehlt das Recht auf das Verzeichnis (Einrichtung → Benutzer und Gruppen).', 403);
                        $b = $h->besuch($id) ?? throw new \InvalidArgumentException('Diesen Besuch gibt es nicht mehr.');
                        Verzeichnis::anschriftSetzen((int)$b['rid'], $r->field('anschrift', 300), $wer);
                        $this->flash('Anschrift im Verzeichnis eingetragen.');
                        return Response::redirect($p . '?id=' . $id);
                    case 'neu':
                        $wahl = $r->field('wert', 10);
                        $o = $h->vormerken($rid, ['tag' => match ($wahl) { 'datum' => $r->field('datum', 12) ?: throw new \InvalidArgumentException('Bitte einen Tag wählen.'), 'ohne' => '', default => $wahl }] + $r->post, $wer);
                        $this->flash($o['neu'] ? 'Vorgemerkt.' : 'Für diesen Patienten war schon ein Besuch vorgemerkt. Der Grund ist ergänzt.');
                        return Response::redirect($p . '?id=' . $o['id']);
                    case 'dazunehmen':
                        $o = $h->vormerken($rid, ['tag' => $r->field('wert', 12), 'grund' => 'Fällig: ' . implode(', ', $recall?->faelligVon([$rid])[$rid] ?? ['Kontrolle'])], $wer);
                        return $dann($o['id'], $o['fassung']);
                    case 'ort': case 'reihe':
                        $orte = array_column($h->uebersicht()[$r->field('abschnitt', 10)] ?? [], 'ort');
                        if ($aktion === 'reihe') $orte = array_values(array_intersect($r->list('orte'), $orte));
                        elseif (($i = array_search($r->field('ort', 200), $orte, true)) !== false) {
                            $j = max(0, min(count($orte) - 1, $i + ($r->field('wohin', 6) === 'hoch' ? -1 : 1)));
                            [$orte[$i], $orte[$j]] = [$orte[$j], $orte[$i]];
                        }
                        $h->reihenfolge($orte);
                        return $still ? Response::json(['ok' => true]) : Response::redirect($p);
                    case 'einstellungen':
                        $h->einstellungenSpeichern($r->post);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen');
                    case 'ziffern':          // ein Klick in der Karte „Ziffern“ oder in der Liste der Tour; nichts davon ins Protokoll
                        if (!$zf['an']) throw new \InvalidArgumentException('Die Ziffernvorschläge sind ausgeschaltet.');
                        $befehl = $r->field('befehl', 60);
                        if ($befehl === '' && ($k = $r->field('angabe', 20)) !== '') $befehl = 'ang:' . $k . ':' . $r->field('zahl', 6);
                        $b = $h->besuch($id) ?? throw new \InvalidArgumentException('Diesen Besuch gibt es nicht mehr.');
                        if (str_starts_with($befehl, 'vers:')) {
                            if (!$this->darfPatienten()) throw new Problem('Dafür fehlt das Recht auf das Verzeichnis (Einrichtung → Benutzer und Gruppen).', 403);
                            [$vers, $hzv] = explode('-', substr($befehl, 5), 2) + ['', ''];
                            if (!in_array($vers, ['gesetzlich', 'privat', 'hzv'], true) || ($vers === 'hzv') !== ($hzv !== '') || !isset(Besuchsdaten::HZV[$hzv])) throw new \InvalidArgumentException('Ungültige Auswahl.');
                            Verzeichnis::versicherungSetzen((int)$b['rid'], $vers, $wer);
                            if ($hzv !== '') $h->daten()->speichern((int)$b['rid'], ['hzv' => $hzv], $wer);
                            if ($b['stand'] === 'erledigt') $h->ziffernNeu($id);
                        } else {
                            $h->ziffernKlick($id, $befehl, $wer, Besuchsdaten::vorwahl($this->db, $uid));
                            if (str_starts_with($befehl, 'von:')) Besuchsdaten::vorwahlMerken($this->db, $uid, substr($befehl, 4));
                        }
                        $tour = $r->field('wo', 5) === 'tour';
                        if ($still) return Response::json(['ok' => true, 'html' => $tour ? $ziffern()->tour() : $ziffern()->karte($id), 'offen' => $h->ziffernOffen()]);
                        return Response::redirect($p . ($tour ? '?ansicht=ziffern' : '?id=' . $id . ($b['stand'] === 'offen' ? '' : '&ansicht=erledigt') . '#ziffern'));
                    case 'ziffern-einst':
                        if ((int)$this->session['user_admin'] !== 1) throw new Problem('Das kann nur ein Admin ändern.', 403);
                        $h->ziffernEinstellen($an = $r->field('an', 1) === '1', $r->field('trenner', 10));
                        $this->audit->write((string)$this->session['login'], 'ziffern-einstellung', $an ? 'ein' : 'aus');
                        $this->flash($an === $zf['an'] ? 'Gespeichert.' : ($an ? 'Eingeschaltet. Die Ziffern stehen jetzt bei den Hausbesuchen von heute.' : 'Ausgeschaltet.'));
                        return Response::redirect($p . '?ansicht=einstellungen#ziffern-einst');
                    case 'entfernung': case 'entfernung-praxis':
                        if ((int)$this->session['user_admin'] !== 1) throw new Problem('Das kann nur ein Admin ändern.', 403);
                        $war = Entfernung::an($this->db);
                        if ($aktion === 'entfernung-praxis') $h->entfernung()->praxisNeu();
                        else $h->entfernung()->einstellen($r->field('an', 1) === '1', $r->field('breite', 20), $r->field('laenge', 20));
                        $an = Entfernung::an($this->db);
                        $this->audit->write((string)$this->session['login'], 'entfernung-einstellung', $an ? 'ein' : 'aus');
                        $this->flash($aktion === 'entfernung-praxis' ? 'Die Lage der Praxis wird neu gesucht.' : ($an !== $war ? ($an ? 'Eingeschaltet. Bitte unten die Lage der Praxis prüfen.' : 'Ausgeschaltet. Es geht keine Anschrift mehr hinaus.') : 'Gespeichert.'));
                        return Response::redirect(EntfernungSeite::EINSTELLUNG);
                    // -- „Unterwegs“: Handys und was von ihnen kommt --
                    case 'unterwegs':
                        if (!$adm) throw new Problem('Diese Einstellung kann nur ein Admin ändern.', 403);
                        ($handy ?? new Unterwegs($this->db, $this->users, $this->audit))->schalten($r->field('an', 1) === '1', $r->field('einheit', 10), (string)$this->session['login']);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen#unterwegs');
                    case 'handy-koppeln':
                        $ansicht = 'handy';
                        if (!$this->auth->confirmedRecently($this->session)) return $this->needConfirm($p . '?ansicht=handy');
                        $kopplung = $handy?->codeFuer($uid) ?? throw new \InvalidArgumentException('„Unterwegs“ ist ausgeschaltet.');
                        break;
                    case 'handy-sperren':
                        $handy?->sperren($r->field('handy', 40), (string)$this->session['login'], $adm ? 0 : $uid);
                        $this->flash('Gesperrt. Gelöscht wird, sobald das Handy die Praxis erreicht.');
                        return Response::redirect($p . '?ansicht=handy');
                    // -- Dokumentation; gelungene Übergaben stehen nicht im Protokoll (wer und wann steht am Besuch), nur „von Hand“ --
                    case 'doku-speichern': {
                        $z = $dokus->speichern($id, $r->post, is_array($r->post['vorher'] ?? null) ? $r->post['vorher'] : [], $r->field('doku', 16), $wer, Unterwegs::einheit($this->db));
                        if ($still) return Response::json(['ok' => true, 'doku' => $z['kennung'] ?? '', 'n' => $z['n'] ?? 0, 'vorher' => Besuchsdoku::flach($z['d'] ?? Besuchsdoku::leer()), 'fremd' => (object)($z['fremd'] ?? [])]);
                        $this->flash('Gespeichert.');
                        return Response::redirect($doku($id));
                    }
                    case 'doku-bereit': return Response::json($dokus->bereit($r->field('doku', 16), (int)$r->field('n', 9)));
                    case 'doku-stand':
                        $dokus->melden($r->field('doku', 16), $stand = $r->field('stand', 12), $r->field('text', 600), $wer);
                        if ($stand === 'fertig' && !$still) $this->audit->write((string)$this->session['login'], 'hausbesuch-akte', 'von Hand');      // „Steht in T2med“ nach unklarem Ausgang
                        return $still ? Response::json(['ok' => true]) : Response::redirect($doku($id));
                    case 'doku-hand':
                        $dokus->vonHand($r->field('doku', 16), (int)$r->field('n', 9), $wer);
                        $this->audit->write((string)$this->session['login'], 'hausbesuch-akte', 'von Hand');
                        $this->flash('Vermerkt: Die Dokumentation steht in T2med.');
                        return Response::redirect($doku($id));
                    case 'doku-weg':
                        $dokus->verwerfen($r->field('doku', 16), (int)$r->field('n', 9));
                        $this->flash('Dokumentation verworfen.');
                        return Response::redirect($doku($id));
                    case 'doku-einst':
                        $h->dokuEinstellen($r->post);
                        $this->flash('Gespeichert.');
                        return Response::redirect($p . '?ansicht=einstellungen#textbausteine');
                    case 'bericht-doku':
                        $dokus->ausBericht($berichte->einer((int)$r->field('bericht', 12), (int)$r->field('n', 9)), $wer);
                        $berichte->uebernehmen((int)$r->field('bericht', 12), (int)$r->field('n', 9), $wer);
                        $this->flash('In die Dokumentation übernommen. Bitte durchsehen.');
                        return Response::redirect($doku($id));
                    case 'bericht-uebernommen':
                        $berichte->uebernehmen((int)$r->field('bericht', 12), (int)$r->field('n', 9), $wer);
                        $this->flash('Übernommen.');
                        return Response::redirect($p . ($id > 0 ? '?id=' . $id : ''));
                    case 'bericht-zuordnen':
                        $berichte->zuordnen((int)$r->field('bericht', 12), $id);
                        $this->flash('Der Bericht steht jetzt am Besuch.');
                        return Response::redirect($p . '?id=' . $id);
                    case 'wunsch-erledigt':
                        $berichte->wunschErledigt((int)$r->field('bericht', 12), $wer);
                        $this->flash('Aufgabe erledigt.');
                        return Response::redirect($p);
                    default: throw new Problem('Unbekannte Aktion.', 400);
                }
            } catch (\InvalidArgumentException $e) {
                if ($e instanceof DokuKonflikt) $ds->andere = $e->andere;
                if ($aktion === 'doku-speichern' && !$still) $ds->eingabe = $r->post;
                if ($still) return Response::json(['error' => $e->getMessage()] + ($e instanceof DokuKonflikt ? ['andere' => $e->andere, 'vorher' => $e->stand, 'fremd' => (object)$e->fremd, 'doku' => $dokus->offen($id)['kennung'] ?? ''] : []) + ($aktion === 'ziffern' && $zf['an'] && $h->besuch($id) ? ['html' => $r->field('wo', 5) === 'tour' ? $ziffern()->tour() : $ziffern()->karte($id), 'offen' => $h->ziffernOffen()] : []), 422);          // Ziffern: gleich mit dem Stand von jetzt
                $fehler = $e->getMessage();
                $eingabe = array_filter($r->post, 'is_string');
                if (in_array($aktion, ['einstellungen', 'entfernung', 'doku-einst', 'ausdruck-einst'], true)) $ansicht = 'einstellungen';
                if (str_starts_with($aktion, 'ausdruck-') && $r->field('wo', 12) === 'liste') $ansicht = 'ausdrucke';
                $neu = $aktion === 'neu';
            }
        } else { $h->drucke($this->users->secrets())->einsammeln(); $h->aufraeumen(orte: false); $handy?->aufraeumen(); }
        $seite->kasten = $ausdrucke->kasten(Besuchsdruck::verworfen($this->db));
        if ($ansicht === 'ausdrucke' && !$this->darfAkte()) throw new Problem('Für Ausdrucke aus T2med fehlt das Recht „Akte“ (Einrichtung → Benutzer und Gruppen).', 403);
        if ($ansicht === 'ziffern' && !$zf['an']) return Response::redirect($p . '?ansicht=einstellungen#ziffern-einst');          // aus der Suche, noch ausgeschaltet
        if ($ansicht === 'einstellungen') $body = $seite->einstellungen(($eingabe['aktion'] ?? '') === 'doku-einst' ? [] : $eingabe) . $ds->einstellung(($eingabe['aktion'] ?? '') === 'doku-einst' ? $eingabe : []) . $us->einstellungen(Unterwegs::einheit($this->db)) . ($adm ? BesuchsdruckSeite::einstellung(Unterwegs::mitAusdrucken($this->db), (string)$this->session['csrf']) : '') . ZiffernSeite::einstellung($zf, (int)$this->session['user_admin'] === 1, (string)$this->session['csrf'], $seite->besucher[0]);
        elseif ($ansicht === 'ziffern' && $seite->ziffern) $body = $seite->ziffern->tour();
        elseif ($ansicht === 'ausdrucke') $body = $ausdrucke->seite($get ? $r->get('d', 32) : $r->field('ausdruck', 32));
        elseif ($ansicht === 'handy') $body = $us->handy($kopplung, $this->serverUrl(), $this->qr);
        elseif ($neu) {
            if ($get && $rid > 0 && ($da = $h->offenFuer($rid))) { $this->flash('Für diesen Patienten ist schon ein Besuch vorgemerkt.'); return Response::redirect($p . '?id=' . $da['id']); }
            $body = $seite->neu($rid, $get ? $r->get('q', 100) : '', $eingabe);
        } else {
            $rueck = [];
            if ($get && preg_match('/^(\d{1,12})\.(\d{1,9})$/D', $r->get('rueck', 24), $m)) $rueck = $h->rueckLeiste((int)$m[1], (int)$m[2]);
            // Was auf der Liste noch offen ist, bleibt nach dem Besuch stehen; das sagt die Leiste
            if (($rueck['art'] ?? '') === 'erledigt' && ($b = $h->besuch($rueck['id'])) && ($n = $this->darfPatienten() ? (int)$this->listenBuch(false)?->offen((int)$b['rid']) : 0) > 0)
                $rueck['text'] .= $n === 1 ? ' 1 Punkt bleibt auf der Liste für den nächsten Kontakt.' : " $n Punkte bleiben auf der Liste für den nächsten Kontakt.";
            $body = $seite->start($id, $ansicht, $rueck, $eingabe);
        }
        return Response::html(V::page('Hausbesuche', V::error($fehler) . $body, $this->nav(), $this->config->practice, 'Praxis', ['werkzeuge' => HausbesuchSeite::werkzeuge($neu ? 'neu' : $ansicht, $zf['an'] ? $h->ziffernOffen() : null, $us->reiter())]), $fehler ? 422 : 200);
    }

    private function zeiten(Request $r, bool $get, ?string $fehler = null, ?array $eingabe = null): Response {
        $uid = (int)$this->session['user_id'];
        if (!in_array('zeiten', $this->users->basisRechte($uid), true)) {
            // Ohne Recht: nur die Liste der Urlaube ansehen (alle Angemeldeten), nichts ändern.
            if (!$get || $r->get('ansicht', 20) !== 'urlaube') throw new Problem('Für die Öffnungszeiten fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
            $seite = new ZeitenSeite(new Zeiten($this->db), (string)$this->session['csrf']);
            return Response::html(V::page('Urlaube', $seite->urlaubeSeite(true), $this->nav(), $this->config->practice, 'Praxis', ['werkzeuge' => ' ']));
        }
        $z = new Zeiten($this->db);
        if (!$get && $fehler === null) {
            $aktion = $r->field('aktion', 30);
            $ziel = '/verwaltung/zeiten';
            if ($aktion === 'vorschau') {
                // Formular „Schließung“: Ansage und Homepage-Text beim Tippen, nichts wird gespeichert.
                try {
                    return Response::json(['ok' => true] + $z->vorschau($r->post));
                } catch (Problem $e) {
                    if ($e->http >= 500) throw $e;
                    return Response::json(['ok' => false, 'fehler' => $e->getMessage()]);
                }
            }
            try {
                switch ($aktion) {
                    case 'ereignis':
                        $in = $r->post;
                        $id = $z->ereignisSpeichern($in);
                        // Formular des gespeicherten Eintrags schließen (sonst überschreibt der nächste Urlaub ihn): leeres Formular, Kalender im Monat des Eintrags.
                        $ziel .= '?neu=1&monat=' . substr((string)($z->ereignis($id)['von'] ?? Zeiten::heute()), 0, 7);
                        $text = 'Gespeichert.';
                        break;
                    case 'ereignis-loeschen':
                        $z->ereignisLoeschen($r->field('id', 40));
                        $text = 'Eintrag gelöscht.';
                        break;
                    case 'woche':
                        $z->wocheSpeichern($this->tageListe($r->list('sprech')), $this->tageListe($r->list('telefon')));
                        $ziel .= '?ansicht=woche';
                        $text = 'Regelmäßige Zeiten gespeichert.';
                        break;
                    case 'feiertage':
                        $z->feiertageSpeichern($r->field('land', 4), $r->list('gezeigt'), $r->list('haken'), $r->field('f_telefon') === '1', $r->field('f_homepage') === '1', $r->field('f_google') === '1');
                        $ziel .= '?ansicht=feiertage' . (ctype_digit($r->field('jahr', 4)) ? '&jahr=' . $r->field('jahr', 4) : '');
                        $text = 'Feiertage gespeichert.';
                        break;
                    case 'dienst':
                        $id = $z->dienstSpeichern($r->post);
                        $ziel .= '?ansicht=dienst';
                        $text = 'Bereitschaftsdienst gespeichert.';
                        break;
                    case 'dienst-loeschen':
                        $z->dienstLoeschen($r->field('id', 40));
                        $ziel .= '?ansicht=dienst';
                        $text = 'Eintrag gelöscht.';
                        break;
                    case 'notdienst':
                        $z->notdienstSpeichern($r->field('notdienst', 200));
                        $ziel .= '?ansicht=dienst';
                        $text = 'Hinweis gespeichert.';
                        break;
                    case 'praxis':
                        $id = $z->praxisSpeichern($r->post);
                        $ziel .= '?ansicht=praxen&p=' . $id;
                        $text = 'Vertretungspraxis gespeichert.';
                        break;
                    case 'praxis-loeschen':
                        $z->praxisLoeschen($r->field('id', 40));
                        $ziel .= '?ansicht=praxen';
                        $text = 'Vertretungspraxis gelöscht.';
                        break;
                    case 'schliessen':
                        // Jahresplaner: Zeitraum gewählt, „Praxis geschlossen“ – danach öffnet der Eintrag (Vertretung, Aushang).
                        $id = $z->ereignisSpeichern(['art' => $r->field('art', 20), 'von' => $r->field('von', 20), 'bis' => $r->field('bis', 20), 'titel' => $r->field('titel', 100),
                            'homepage' => $r->field('homepage') === '1' ? '1' : '', 'telefon' => $r->field('telefon') === '1' ? '1' : '', 'google' => $r->field('google') === '1' ? '1' : '']);
                        $ziel .= '?e=' . $id;
                        $text = 'Eingetragen. Vertretung und Aushang können Sie jetzt ergänzen.';
                        break;
                    case 'vertreten':
                        $ids = $z->vertretenEintragen($r->field('von', 20), $r->field('bis', 20), $r->list('praxen'), $r->field('neue_praxis', 120), $r->field('notiz', 220));
                        $ziel .= '?tag=' . Zeiten::datum($r->field('von', 20), 'Von');
                        $text = count($ids) === 1 ? 'Vertretung eingetragen.' : 'Vertretung für ' . count($ids) . ' Praxen eingetragen.';
                        break;
                    case 'vertreten-weg':
                        $z->vertretenZeitraumLoeschen($r->field('id', 40), $r->field('von', 20), $r->field('bis', 20));
                        $text = 'Zeitraum entfernt.';
                        break;
                    case 'vertreten-notiz':
                        $z->vertretenNotiz($r->field('id', 40), $r->field('notiz', 220));
                        $v = $z->vertretung($r->field('id', 40));
                        if ($v) $ziel .= '?tag=' . $v['zeitraeume'][0]['von'];
                        $text = 'Notiz gespeichert.';
                        break;
                    case 'vertretung-senden':
                        [$text, $faxe] = $this->vertretungSenden($z, $r);
                        $ziel .= '?ansicht=vertretung' . ($faxe ? '&fax=' . implode(',', $faxe) : '');
                        break;
                    case 'vertretung-antwort':
                        $e = $z->ereignis($r->field('a', 40)) ?? throw new Problem('Eintrag nicht gefunden.', 404);
                        $weg = 'hand';
                        foreach (Zeiten::anfragen($e) as $x) if ($x['praxis'] === $r->field('p', 40)) $weg = $x['weg'];
                        $z->antwortEintragen($e['id'], $r->field('p', 40), $r->field('stand', 10), $r->list('tage'), $r->field('notiz', 320), $weg);
                        $ziel .= '?ansicht=vertretung';
                        $text = 'Antwort eingetragen.';
                        break;
                    case 'aushang':
                        (new Aushang($this->db, $z))->speichern($r->post, $this->aushangDrucker());
                        $ziel .= '?ansicht=aushang';
                        $text = 'Aushang gespeichert.';
                        break;
                    case 'aushang-drucken':
                        $e = $z->ereignis($r->field('id', 40));
                        if (!$e || !in_array($e['art'], Zeiten::SCHLIESSUNGEN, true)) throw new Problem('Eintrag nicht gefunden.', 404);
                        $a = new Aushang($this->db, $z);
                        $drucker = $a->einstellungen()['drucker'];
                        if ($drucker !== '' && !in_array($drucker, $this->aushangDrucker(), true)) throw new Problem('Den Drucker „' . $drucker . '“ gibt es nicht mehr. Bitte unter Einstellungen → Aushang einen anderen wählen.', 422);
                        $n = $a->drucken($e, ['name' => $this->config->practice] + $this->address(), $r->field('gesehen', 20));
                        $ziel .= $r->field('zurueck', 10) === 'aushang' ? '?ansicht=aushang' : '?e=' . $e['id'];
                        $text = $n . ' Stück an den Drucker „' . $drucker . '“ geschickt.';
                        break;
                    default:
                        throw new Problem('Unbekannte Aktion.', 400);
                }
            } catch (Problem $e) {
                if ($e->http >= 500 || $e->http === 400) throw $e;
                $q = match ($aktion) { 'woche' => ['ansicht' => 'woche'], 'feiertage' => ['ansicht' => 'feiertage'], 'aushang' => ['ansicht' => 'aushang'], 'aushang-drucken' => $r->field('zurueck', 10) === 'aushang' ? ['ansicht' => 'aushang'] : ['e' => $r->field('id', 40)],
                    'praxis', 'praxis-loeschen' => ['ansicht' => 'praxen', 'p' => $r->field('id', 40)],
                    'dienst', 'dienst-loeschen', 'notdienst' => ['ansicht' => 'dienst', 'd' => $r->field('id', 40)],
                    'schliessen', 'vertreten' => ['von' => $r->field('von', 20), 'bis' => $r->field('bis', 20)],
                    'vertreten-weg', 'vertreten-notiz' => [],
                    'vertretung-senden' => ['ansicht' => 'vertretung'],
                    'vertretung-antwort' => ['ansicht' => 'vertretung', 'a' => $r->field('a', 40), 'p' => $r->field('p', 40)],
                    default => ['e' => $r->field('id', 40)] };
                $ein = match ($aktion) {
                    'woche' => ['sprech' => $this->tageListe($r->list('sprech')), 'telefon' => $this->tageListe($r->list('telefon'))],
                    'dienst' => ['id' => $r->field('id', 40), 'wann' => $r->field('wann', 20), 'datum' => $r->field('datum', 20), 'jaehrlich' => $r->field('jaehrlich') === '1', 'von' => $r->field('von', 10), 'bis' => $r->field('bis', 10), 'praxis' => $r->field('praxis', 40)],
                    'praxis' => ['vz' => $r->field('vz', 120), 'id' => $r->field('id', 40), 'name' => $r->field('name', 120), 'strasse' => $r->field('strasse', 100), 'ort' => $r->field('ort', 100), 'telefon' => $r->field('telefon', 60), 'zusatz' => $r->field('zusatz', 150),
                        'email' => $r->field('email', 140), 'fax' => $r->field('fax', 60), 'hzv' => $r->field('hzv') === '1', 'stil' => $r->field('stil', 20), 'anrede' => $r->field('anrede', 100)],
                    'ereignis' => ['id' => $r->field('id', 40), 'art' => $r->field('art', 20), 'titel' => $r->field('titel', 100), 'von' => $r->field('von', 20), 'bis' => $r->field('bis', 20),
                        'zeiten' => $r->field('zeiten', 80), 'stunden' => $r->field('stunden', 80), 'aushang' => (string)($r->post['aushang'] ?? ''), 'hinweis' => $r->field('hinweis', 220), 'homepage' => $r->field('homepage') === '1', 'telefon' => $r->field('telefon') === '1',
                        'google' => $r->field('google') === '1', 'vertretung' => []],
                    'aushang' => ['vorlage' => (string)($r->post['vorlage'] ?? ''), 'gross' => $r->field('gross') === '1', 'tage' => (int)$r->field('tage', 3), 'anzahl' => $r->field('anzahl', 4), 'drucker' => $r->field('drucker', 40)],
                    default => null };
                return $this->zeitenSeite($z, new Request('GET', $r->path, $q), $e->getMessage(), $ein);
            }
            $this->audit->write((string)$this->session['login'], 'zeiten-' . $aktion, '');
            if ($this->connections) $z->verteilen($this->connections, $this->config->practice);
            $this->flash($text);
            return Response::redirect($ziel);
        }
        return $this->zeitenSeite($z, $r, $fehler, $eingabe);
    }

    /** Echte Drucker der Praxis (Einrichtung → Drucker), ohne die virtuellen Drucker der Module. @return list<string> */
    private function aushangDrucker(): array {
        if (!$this->printers) return [];
        return array_values(array_map(fn($q) => $q['name'], array_filter($this->printers->status()['queues'], fn($q) => !$q['managed'])));
    }

    /** Praxisaushang als PDF (Eintrag oder erfundenes Beispiel); Recht wie die Öffnungszeiten. */
    private function aushangPdf(Request $r): Response {
        if (!in_array('zeiten', $this->users->basisRechte((int)$this->session['user_id']), true)) throw new Problem('Für die Öffnungszeiten fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $z = new Zeiten($this->db);
        $id = $r->get('e', 40);
        $e = $id === 'beispiel' ? Aushang::beispiel($z) : $z->ereignis($id);
        if (!$e || $e['art'] === 'sonder') throw new Problem('Eintrag nicht gefunden.', 404);
        $pdf = (new Aushang($this->db, $z))->pdf($e, ['name' => $this->config->practice] + $this->address());
        return new Response(200, $pdf, [['Content-Type', 'application/pdf'], ['Content-Disposition', 'inline; filename="aushang-' . $e['von'] . '.pdf"'], ['Cache-Control', 'no-store']]);
    }

    /**
     * „Gewählte anfragen“: Notizen speichern, je Praxis die angekreuzten Urlaube als offen vermerken, E-Mail im Ton der Praxis verschicken
     * (Praxen ohne E-Mail oder ohne eingerichteten E-Mail-Versand: Fax-Bogen). @return array{0:string, 1:list<string>} Meldung, Praxen mit Fax-Bogen
     */
    private function vertretungSenden(Zeiten $z, Request $r): array {
        $va = new Vertretungsanfrage($z, $this->db);
        $notizen = is_array($r->post['notiz'] ?? null) ? $r->post['notiz'] : [];
        foreach ($notizen as $eid => $notiz) {
            $e = $z->ereignis((string)$eid);
            if ($e && is_string($notiz) && trim($notiz) !== (string)($e['vnotiz'] ?? '')) $z->vertretungsNotiz($e['id'], $notiz);
        }
        $gruppen = [];
        foreach ($r->list('w') as $wahl) {
            [$eid, $pid] = array_pad(explode('|', (string)$wahl, 2), 2, '');
            $e = $z->ereignis($eid);
            if (!$e || !in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) || !$z->praxis($pid)) throw new Problem('Auswahl ungültig – bitte die Seite neu laden.', 422);
            $gruppen[$pid][$eid] = true;
        }
        if (!$gruppen) return [$notizen ? 'Notizen gespeichert.' : 'Nichts gewählt.', []];
        $ein = $va->einstellungenSpeichern($r->field('absender', 100), $r->field('fax', 60), (int)$r->field('tage', 3));
        $mailBereit = $this->connections !== null && $this->connections->status()['mail'] !== null;
        // Mit dem Modul Fragebogen geht die E-Mail mit Link zur Antwortseite (Antwort kommt von selbst in den Urlaub); sonst schreibt die Basis selbst.
        $ueberFragebogen = $mailBereit && Vertretungsanfrage::fragebogenDa($this->modules);
        $frist = Zeiten::plus(Zeiten::heute(), $ein['tage']);
        $mails = 0; $faxe = [];
        foreach ($gruppen as $pid => $eids) {
            $p = $z->praxis((string)$pid);
            $weg = $p['email'] !== '' && $mailBereit ? 'mail' : ($p['fax'] !== '' ? 'fax' : '');
            if ($weg === '') throw new Problem($p['name'] . ': ' . ($p['email'] !== '' ? 'Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail). Oder eine Faxnummer eintragen'
                : 'Bitte E-Mail-Adresse oder Faxnummer eintragen') . ' (Praxis → Öffnungszeiten → Vertretungspraxen).', 422);
            if ($weg === 'mail' && $ueberFragebogen) {
                foreach (array_keys($eids) as $eid) $z->anfrageMerken((string)$eid, (string)$pid, $weg);
                $kennung = $va->auftrag($p, $va->offeneFuer((string)$pid), $ein['absender'], $frist, $this->config->practice, $ein['fax']);
                foreach (array_keys($eids) as $eid) $z->anfrageMerken((string)$eid, (string)$pid, $weg, $kennung);
                $mails++;
                continue;
            }
            foreach (array_keys($eids) as $eid) $z->anfrageMerken((string)$eid, (string)$pid, $weg);
            if ($weg === 'mail') {
                $b = $va->brief($p, $va->offeneFuer((string)$pid), 'mail', $ein['absender'], $frist, $this->config->practice, $ein['fax']);
                $this->connections->sendMail($p['email'], $b['betreff'], $b['text']);
                $mails++;
            } else {
                $faxe[] = (string)$pid;
            }
        }
        $text = implode(' ', array_filter([$mails ? ($mails === 1 ? 'Eine E-Mail' : $mails . ' E-Mails') . ($ueberFragebogen ? ' mit Antwortseite gehen in einer Minute hinaus.' : ' verschickt.') : '',
            $faxe ? (count($faxe) === 1 ? 'Ein Fax-Bogen' : count($faxe) . ' Fax-Bögen') . ' bereit – bitte unten faxen.' : '']));
        return [$text, $faxe];
    }

    /** Fax-Bogen der Vertretungsanfrage an eine Praxis (alle Urlaube mit offener Anfrage an sie); Recht wie die Öffnungszeiten. */
    private function vertretungPdf(Request $r): Response {
        if (!in_array('zeiten', $this->users->basisRechte((int)$this->session['user_id']), true)) throw new Problem('Für die Öffnungszeiten fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $z = new Zeiten($this->db);
        $va = new Vertretungsanfrage($z, $this->db);
        $p = $z->praxis($r->get('p', 40)) ?? throw new Problem('Praxis nicht gefunden.', 404);
        $urlaube = $va->offeneFuer($p['id']);
        if (!$urlaube) throw new Problem('An diese Praxis ist keine Anfrage offen.', 404);
        $ein = $va->einstellungen();
        $pdf = $va->pdf($p, $urlaube, $ein['absender'], Zeiten::plus(Zeiten::heute(), $ein['tage']), ['name' => $this->config->practice] + $this->address(), $ein['fax']);
        return new Response(200, $pdf, [['Content-Type', 'application/pdf'], ['Content-Disposition', 'inline; filename="vertretungsanfrage.pdf"'], ['Cache-Control', 'no-store']]);
    }

    /** Request ordnet Listenfelder neu (sprech[mo] … sprech[so] kommen als Liste); die Felder stehen in der Reihenfolge der Wochentage. */
    private function tageListe(array $l): array {
        return count($l) === 7 ? array_combine(array_keys(Zeiten::TAGE), array_map('strval', array_values($l))) : [];
    }

    private function zeitenSeite(Zeiten $z, Request $r, ?string $fehler, ?array $eingabe): Response {
        // Stand und Antworten der Vertretungsanfragen (über den Fragebogen) übernehmen; geänderte Aufträge neu verteilen.
        if ((new Vertretungsanfrage($z, $this->db))->einsammeln() && $this->connections) $z->verteilen($this->connections, $this->config->practice);
        if ((new FesteEintraege($this->db))->nachziehen($z) && $this->connections) $z->verteilen($this->connections, $this->config->practice);
        // Wartende Verteilung (anderer Auftrag lief gerade) oder neuer Tag: still nachholen.
        $googleDa = $this->connections && is_array($this->connections->status()['google']) && ($this->connections->status()['google']['ort'] ?? '') !== '';
        if ($this->connections && ($z->ausstehend() || $this->db->setting('zeiten.verteilt') === null) && ($this->zeitenNutzer() || $googleDa)) $z->verteilen($this->connections, $this->config->practice);
        // Haben die Module einen anderen Stand, obwohl nichts mehr wartet und kein Fehler gemeldet ist (z. B. ein früherer Dienst lehnte
        // das Paket ab und wurde inzwischen aktualisiert): erneut verteilen, statt bis morgen „wird verteilt …“ zu zeigen.
        elseif ($this->connections && $this->connections->status()['service'] && ($this->zeitenNutzer() || $googleDa)) {
            $st = $this->connections->status();
            if (!$st['pending'] && $st['zeiten_fehler'] === null && ($st['zeiten']['stand'] ?? '') !== $z->paket($this->config->practice)['stand']) $z->verteilen($this->connections, $this->config->practice);
        }
        $verteilt = null;
        if ($this->connections && $this->connections->status()['service']) {
            $st = $this->connections->status()['zeiten'];
            $verteilt = !$z->ausstehend() && is_array($st) && ($st['stand'] ?? '') === $z->paket($this->config->practice)['stand'];
        }
        $g = $this->connections ? $this->connections->status()['google'] : null;
        $seite = new ZeitenSeite($z, (string)$this->session['csrf'], $this->zeitenNutzer(), $verteilt, is_array($g) && ($g['ort'] ?? '') !== '', is_array($g['letzte'] ?? null) ? $g['letzte'] : null);
        $seite->aushang = new Aushang($this->db, $z);
        $seite->stand = $this->schliessungsstand($z, (int)$this->session['user_id']);
        $seite->ebenen = Kalenderebenen::lesen();
        if ($this->modules->webPath('kalender') !== null) $seite->terminzeiten = Terminzeiten::lesen();
        foreach ([...($seite->ebenen['team'] ?? []), ...($seite->ebenen['personen'] ?? []), ...($seite->ebenen['dienste'] ?? [])] as $e) {
            if ($e['login'] !== '' && !isset($seite->farben[$e['login']])) $seite->farben[$e['login']] = ($u = $this->users->byLogin($e['login'])) ? $this->users->farbe((int)$u['id']) : 0;
        }
        if ($verteilt === false && $this->connections) {
            $st = $this->connections->status();
            if (!$st['pending'] && is_array($st['zeiten_fehler'])) $seite->verteilFehler = $st['zeiten_fehler'];
        }
        $seite->drucker = $this->aushangDrucker();
        $ansicht = $r->get('ansicht', 20);
        $body = $z->amStueck(fn(): string => match ($ansicht) {
            'woche' => $seite->wocheSeite($fehler, $eingabe),
            'feiertage' => $seite->feiertageSeite($r->query, $fehler),
            'praxen' => $seite->praxenSeite($r->query, $fehler, $eingabe),
            'dienst' => $seite->dienstSeite($r->query, $fehler, $eingabe),
            'aushang' => $seite->aushangSeite($fehler, $eingabe),
            'urlaube' => $seite->urlaubeSeite(),
            'vertretung' => $seite->vertretungSeite($r->query, $fehler, new Vertretungsanfrage($z, $this->db), $this->connections !== null && $this->connections->status()['mail'] !== null,
                $this->modules->webPath('dokumente') !== null && isset($this->users->access((int)$this->session['user_id'])['dokumente']), (string)($this->session['display'] ?: $this->session['login'])),
            default => $seite->kalenderSeite($r->query, $fehler, $eingabe),
        });
        $reiter = in_array($ansicht, ['urlaube', 'vertretung', 'woche', 'feiertage', 'praxen', 'dienst', 'aushang'], true) ? $ansicht : '';
        return Response::html(V::page('Öffnungszeiten', $body, $this->nav(), $this->config->practice, 'Praxis', ['werkzeuge' => ZeitenSeite::werkzeuge($reiter)]), $fehler ? 422 : 200);
    }

    // ---- Servername ---------------------------------------------------------------------------------------------
    private function srv(): Server { return $this->server ?? new Server($this->db, $this->config); }

    public static string $caFile = '/etc/praxisherz/ca/ca.crt';

    /** Anleitung für die Arbeitsplätze: Zertifizierungsstelle und Servername. Ohne Anmeldung erreichbar (vorher vertraut der Browser von Praxisherz noch nicht). */
    private function workstationHelp(?string $error = null, ?string $notice = null): Response {
        $offen = ($this->req?->query['einrichten'] ?? '') === 'zertifikat';
        $pem = @file_get_contents(self::$caFile);
        $fp = '';
        if (is_string($pem) && preg_match('/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s', $pem, $m)) {
            $der = (string)base64_decode((string)preg_replace('/\s+/', '', $m[1]));
            $fp = implode(':', str_split(strtoupper(hash('sha256', $der)), 2));
        }
        $ips = array_values(array_filter($this->config->hostnames, fn($n) => filter_var($n, FILTER_VALIDATE_IP)));
        $name = array_values(array_filter($this->config->hostnames, fn($n) => !filter_var($n, FILTER_VALIDATE_IP)))[0] ?? 'praxisherz';
        $ip = $ips[0] ?? '192.0.2.10';
        if (str_ends_with($name, '.fritz.box')) {
            $routerText = '<p>Der Name <code>' . V::h($name) . '</code> endet auf „.fritz.box“: Eine FRITZ!Box kennt Geräte im Netz automatisch unter ihrem Rechnernamen. '
                . 'Dann muss der Rechnername des Servers genau zu diesem Namen passen (Einrichtung → Server).</p>'
                . '<p>Anderer Router oder ein eigener DNS-Server: den Namen <code>' . V::h($name) . '</code> mit der Adresse <code>' . V::h($ip) . '</code> eintragen (meist die IT).</p>';
        } else {
            $routerText = '<p>Den Namen <code>' . V::h($name) . '</code> mit der Adresse <code>' . V::h($ip) . '</code> im Router oder einem eigenen DNS-Server eintragen (meist die IT). '
                . 'Manche Router kennen Geräte im Netz auch automatisch unter ihrem Rechnernamen mit einer eigenen Endung; dann unter Einrichtung → Server genau diesen Namen mit der Endung des Routers wählen.</p>';
        }
        $lead = '<p class="lead">Pro PC genügt ein Paket: Es richtet den Praxisherz-Agent ein (Starter für T2med, Zertifikat von Praxisherz, virtuelle Drucker, „Akte öffnen“). Unter Windows hält der Agent danach alles selbst aktuell, auch neue Drucker und Module; ein zweites Mal ist das Paket nur zur Reparatur nötig. '
            . 'Der PC muss außerdem den Namen von Praxisherz kennen (Schritt 2). Klappt etwas nicht, steht unten jeder Schritt auch zum Einrichten von Hand.</p>';
        $zertifikat = ''
            . '<details class="fold" id="zertifikat"' . ($offen ? ' open' : '') . '><summary><h2>Zertifikat herunterladen und installieren (PC von Hand)</h2></summary>'
            . '<p>Ohne diesen Schritt zeigt der Browser „Nicht sicher“. Die Datei ist kein Programm, sondern der Ausweis von Praxisherz. Jedes Gerät braucht sie einmal. Für iPhone, iPad und Android steht alles unter <a href="#handy">Handy oder Tablet verbinden</a>.</p>'
            . '<p class="row-buttons"><a class="button primary mit-icon" href="/ca.crt" download="praxisherz-ca.crt">' . V::icon('st:herunter') . 'Zertifikat herunterladen (praxisherz-ca.crt)</a></p>'
            . ($fp !== '' ? '<p class="muted">Zum Vergleich – so muss der Fingerabdruck (SHA-256) lauten:<br><code>' . V::h($fp) . '</code></p>' : '')
            . '<details class="how" open><summary>Windows</summary><ol class="steps"><li>Die heruntergeladene Datei <strong>praxisherz-ca.crt</strong> doppelklicken.</li>'
            . '<li>„Zertifikat installieren …“ → <strong>Lokaler Computer</strong> → Weiter (Admin-Bestätigung).</li>'
            . '<li>„Alle Zertifikate in folgendem Speicher speichern“ → Durchsuchen → <strong>Vertrauenswürdige Stammzertifizierungsstellen</strong> → OK → Weiter → Fertig stellen.</li>'
            . '<li>Browser ganz schließen und neu öffnen.</li></ol>'
            . '<p class="muted">Schneller für IT: PowerShell als Administrator: <code>Import-Certificate -FilePath "$HOME\Downloads\praxisherz-ca.crt" -CertStoreLocation Cert:\LocalMachine\Root</code></p></details>'
            . '<details class="how"><summary>Mac</summary><p>Das Mac-Paket unter „Arbeitsplätze“ trägt das Zertifikat selbst ein. Von Hand (ein Doppelklick auf die Datei scheitert oft mit Fehler -25294):</p><ol class="steps">'
            . '<li>Programm „Terminal“ öffnen (Finder → Programme → Dienstprogramme).</li>'
            . '<li>Eingeben (mit Leerzeichen am Ende, noch ohne Eingabetaste): <code>sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain </code></li>'
            . '<li>Die geladene Datei <code>praxisherz-ca.crt</code> ins Terminal-Fenster ziehen, Eingabetaste drücken und das Mac-Passwort eingeben.</li>'
            . '<li>Browser ganz schließen und neu öffnen (Firefox hat einen eigenen Zertifikatsspeicher).</li></ol></details>'
            . '<details class="how"><summary>Firefox (eigener Zertifikatsspeicher)</summary><ol class="steps"><li>Einstellungen → Datenschutz &amp; Sicherheit → Zertifikate → Zertifikate anzeigen → '
            . 'Zertifizierungsstellen → Importieren → „Dieser CA vertrauen, um Websites zu identifizieren“.</li></ol></details></details>';
        $handy = $this->handy()->karte($this->hilfe(), $this->handyGeraet(), $this->qr, (string)$this->req?->header('user-agent'));
        $namen = ''
            . '<h2 id="name">2. Den Namen von Praxisherz bekannt machen</h2>'
            . '<p>Praxisherz heißt <strong>' . V::h($name) . '</strong> und hat die Adresse <strong>' . V::h($ip) . '</strong>. Jeder PC muss diesen Namen kennen, sonst findet er den Server nicht.</p>'
            . '<p class="notice">Das Paket für Windows, Mac und Linux erledigt das selbst: Kennt der PC den Namen nicht, trägt es ihn bei der Einrichtung in die Datei hosts ein. '
            . 'Öffnen Sie Praxisherz dafür an dem neuen PC zuerst über die Adresse <strong>https://' . V::h($ip) . '</strong> und laden Sie das Paket dort. '
            . 'Der Eintrag im Router bleibt der bessere Weg – er gilt auch für Handys, Tablets und Geräte ohne Paket.</p>'
            . '<details class="how" open><summary>Einmal im Router (empfohlen, gilt für alle PCs)</summary>' . $routerText . '</details>'
            . '<details class="how"><summary>Oder auf jedem PC in der Datei hosts</summary><ol class="steps">'
            . '<li>Windows: Startmenü → „Editor“ mit der rechten Maustaste → <strong>Als Administrator ausführen</strong>.</li>'
            . '<li>Datei → Öffnen → <code>C:\Windows\System32\drivers\etc\hosts</code> (unten „Alle Dateien“ wählen).</li>'
            . '<li>Am Ende diese Zeile einfügen und speichern:<br><code>' . V::h($ip . '   ' . $name) . '</code></li>'
            . '<li>Mac: im Terminal <code>sudo nano /etc/hosts</code>, dieselbe Zeile ergänzen, speichern.</li></ol></details>'
            . '<p>Danach Praxisherz unter <a href="https://' . V::h($name) . '/">https://' . V::h($name) . '/</a> öffnen.</p>';
        // Paket je PC (Praxisherz-Agent), immer: Zertifikat, Servername und Drucker braucht jeder PC, auch ohne ein Modul mit Aufruf aus T2med. Admins sehen die Pakete direkt hier.
        $admin = ($this->session['stage'] ?? '') === 'full' && (int)($this->session['user_admin'] ?? 0) === 1 && $this->starter !== null;
        $paket = '<h2 id="paket">1. Paket für einen Arbeitsplatz (Starter, Zertifikat, Drucker)</h2>'
            . ($admin ? $this->starterAbschnitt($error, $notice)
                : '<p>Ein Paket pro PC richtet Starter (für T2med), Zertifikat und die virtuellen Drucker auf einmal ein. Es enthält den Starter-Schlüssel der Praxis und ist deshalb nur für angemeldete Admins abrufbar: '
                . '<a href="/anmelden?weiter=/hilfe/arbeitsplatz">Als Admin anmelden</a>.</p>');
        $drucker = $this->virtualPrinterHelp($this->printers ? $this->printers->status()['queues'] : [], false);
        $druckerBlock = $drucker !== '' ? '<div id="drucker">' . $drucker . '</div>' : '';
        $von = $zertifikat . ($druckerBlock !== '' ? '<h2 id="hand">Drucker von Hand einrichten (falls das Paket nicht klappt)</h2>' . $druckerBlock : '');
        $istAdmin = ($this->session['stage'] ?? '') === 'full' && (int)($this->session['user_admin'] ?? 0) === 1;
        if ($istAdmin) {
            // Entwurf B (28.11.2026): Liste der Arbeitsplätze zuerst, Einrichtung eingeklappt darunter; „PC einrichten“ oben rechts.
            $auf = ($this->req?->query['einrichten'] ?? '') === '1' || $error !== null || $notice !== null;
            $fold = fn(string $id, string $titel, string $inhalt, bool $offen = false) => '<details class="fold" id="' . $id . '"' . ($offen ? ' open' : '') . '><summary><h2>' . V::h($titel) . '</h2></summary>' . $inhalt . '</details>';
            $this->bereiche()->einsammeln();
            if (($this->req?->query['ansicht'] ?? '') === 'notruf') {
                $seite = new NotrufSeite($this->nr(), $this->ap()->liste(), fn(string $a): string => $this->hidden($a));
                return Response::html(V::page('Arbeitsplätze', $seite->html(), $this->nav(), $this->config->practice, 'Einrichtung', ['werkzeuge' => $this->arbeitsplatzReiter('notruf')]));
            }
            if (($this->req?->query['ansicht'] ?? '') === 'bereiche') {
                return Response::html(V::page('Arbeitsplätze', $this->bereicheSeite(), $this->nav(), $this->config->practice, 'Einrichtung', ['werkzeuge' => $this->arbeitsplatzReiter('bereiche')]));
            }
            $body = $this->wartendKarte(true) . ($this->starter !== null ? $this->arbeitsplatzListe() . $this->pcZuordnungKarte() : '')
                . $handy
                . $fold('paket', '1. Paket für jeden Arbeitsplatz (Starter, Zertifikat, Drucker)', (string)preg_replace('#^<h2 id="paket">[^<]*</h2>#', '', $paket), $auf)
                . $fold('name', '2. Namen von Praxisherz bekannt machen (das Paket trägt ihn am PC selbst ein)', (string)preg_replace('#^<h2 id="name">[^<]*</h2>#', '', $namen))
                . $zertifikat
                . $fold('hand', 'Drucker von Hand einrichten (falls das Paket nicht klappt)', $druckerBlock)
                . '<p class="muted hilfe-zeile">Pro PC genügt ein Paket; unter Windows hält der Agent danach alles selbst aktuell.' . V::hilfe(html_entity_decode(strip_tags($lead), ENT_QUOTES, 'UTF-8')) . '</p>';
            return Response::html(V::page('Arbeitsplätze', $body, $this->nav(), $this->config->practice, 'Einrichtung', ['werkzeuge' => $this->arbeitsplatzReiter('')]));
        }
        $body = $this->handyGeraet() !== 'pc' ? $handy . $lead . $paket . $namen . $von : $lead . $paket . $namen . $von . $handy;
        return Response::html(V::page('Arbeitsplätze einrichten', $body, $this->nav(), $this->config->practice, 'Einrichtung'));
    }

    /** Endungen für den Servernamen, die die Zertifizierungsstelle erlaubt (verständlich beschriftet). */
    private const SUFFIXES = ['' => 'ohne Endung (empfohlen)', '.praxis.internal' => '.praxis.internal', '.fritz.box' => '.fritz.box (FRITZ!Box)', '.local' => '.local', '.lan' => '.lan'];

    /**
     * Wählbare Endungen: die festen und, falls der Server heute unter einer anderen Endung läuft (z. B. „.home.arpa“ oder eine
     * eigene Domain), auch diese, damit Seite und Name zusammenpassen.
     * @return array<string,string>
     */
    private function serverEndungen(): array {
        $out = self::SUFFIXES;
        foreach ($this->config->hostnames as $n) {
            if (filter_var($n, FILTER_VALIDATE_IP) || !str_contains($n, '.')) continue;
            foreach (self::SUFFIXES as $suf => $_) if ($suf !== '' && str_ends_with($n, $suf)) continue 2;
            $eigene = substr($n, strpos($n, '.'));
            $out[$eigene] = $eigene . ' (bisher)';
            break;
        }
        return $out;
    }

    /** Server (Entwurf B, 28.11.2026): Reiter Name | Zustand | Neustart (`?bereich=`). */
    private function serverPage(?string $error = null): Response {
        $bereich = $error === null ? (string)($this->req?->query['bereich'] ?? '') : '';
        $werkzeuge = V::reiter('/verwaltung/server', 'Name', 'st:server', !in_array($bereich, ['zustand', 'neustart'], true))
            . V::reiter('/verwaltung/server?bereich=zustand', 'Zustand', 'st:cpu', $bereich === 'zustand')
            . V::reiter('/verwaltung/server?bereich=neustart', 'Neustart', 'st:neustart', $bereich === 'neustart');
        if ($bereich === 'zustand') {
            $kacheln = '';
            $warten = false;
            $wartung = new Wartung($this->db);
            try { [$kacheln, $warten] = $this->statusTiles(); } catch (\Throwable) { /* ohne Werte nur der Hinweis */ }
            $r = Response::html(V::page('Server', '<section class="card kacheln-flach" id="server-zustand" aria-label="Server-Zustand">' . ($kacheln !== '' ? $kacheln : '<p class="muted leerstand">Keine Werte verfügbar.</p>') . '</section>'
                . $wartung->karte(V::csrf($this->session['csrf']))
                . '<section class="card" id="server-uhr"><h2>Uhrzeit</h2>' . $this->uhrHilfe('/verwaltung/server?bereich=zustand', true) . '</section>',
                $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge]));
            return $warten || $wartung->wartet() ? $r->with('Refresh', '3; url=/verwaltung/server?bereich=zustand') : $r;
        }
        if ($bereich === 'neustart') {
            $csrf = V::csrf($this->session['csrf']);
            $karte = fn(string $art, string $titel, string $text) => '<section class="card" id="' . $art . '"><h2>' . $titel . '</h2><p>' . V::h($text) . '</p>'
                . '<form method="post" action="/verwaltung/neustart">' . $csrf . '<input type="hidden" name="art" value="' . $art . '"><button class="danger" data-loeschen="' . $titel . '?">' . $titel . '</button></form></section>';
            $neu = ServerNeustart::stand();
            $wartet = is_file($this->db->directory . '/anfragen/neustart.json') || $neu['prueft'];
            $body = ServerNeustart::karte($csrf, $this->mailHinweis()) . '<p class="muted">Läuft gerade ein Update, eine Sicherung oder eine Zahlung an der Kasse, bitte erst warten.</p>'
                . $karte('dienste', 'Dienste neu starten', 'Webinterface und alle Module werden neu gestartet. Das dauert wenige Sekunden; laufende Anmeldungen bleiben bestehen.')
                // Steht oben schon „Jetzt“, gibt es denselben Neustart nicht ein zweites Mal.
                . ($neu['noetig'] || $neu['phase'] !== '' ? '' : $karte('server', 'Server neu starten', 'Der ganze Server startet neu. Praxisherz, Telefonanlage und Notfallruf sind etwa 3 Minuten weg; danach melden Sie sich neu an.'))
                . '<section class="card" id="installer"><h2>Installer ausführen</h2><p>Meldet eine Seite „Der Dienst … ist nicht eingerichtet“, fehlt dem Server ein Schritt der Installation. Diesen Befehl am Server (Konsole oder SSH) eingeben; '
                . 'er fragt nach dem Passwort. Einstellungen und Daten bleiben erhalten.</p><p><code class="secret">sudo bash /opt/praxisherz/core/current/installer/install.sh</code></p>'
                . '<p class="muted">Danach diese Seite neu laden.</p></section>';
            $seite = Response::html(V::page('Server', $body, $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge]));
            return $wartet ? $seite->with('Refresh', '3; url=/verwaltung/server?bereich=neustart') : $seite;
        }
        $st = $this->srv()->status();
        $endungen = $this->serverEndungen();
        $ips = array_values(array_filter($st['names'], fn($n) => filter_var($n, FILTER_VALIDATE_IP)));
        $dns = array_values(array_filter($st['names'], fn($n) => !filter_var($n, FILTER_VALIDATE_IP)));
        // Erster Name mit bekannter Endung → Feld „Name“ und Auswahl der Endung; alles andere steht unter „Weitere Namen“.
        [$short, $suffix, $extra] = ['praxisherz', '', []];
        foreach ($dns as $i => $n) {
            foreach ($endungen as $suf => $_) {
                if ($suf === '' ? !str_contains($n, '.') : (str_ends_with($n, $suf) && strlen($n) > strlen($suf) && !str_contains(substr($n, 0, -strlen($suf)), '.'))) {
                    [$short, $suffix] = [$suf === '' ? $n : substr($n, 0, -strlen($suf)), $suf];   // substr($n, 0, -0) wäre leer
                    unset($dns[$i]);
                    break 2;
                }
            }
        }
        $extra = array_values($dns);
        if (!$this->srv()->named() && $extra) $short = explode('.', $extra[0])[0];
        $options = '';
        foreach ($endungen as $suf => $label) $options .= '<option value="' . V::h($suf) . '"' . ($suf === $suffix ? ' selected' : '') . '>' . V::h($label) . '</option>';
        $address = 'https://' . $short . $suffix . '/';
        $body = V::error($error) . ($st['last'] ? '<p class="' . (($st['last']['ok'] ?? false) ? 'notice' : 'error') . '">' . V::h((string)($st['last']['meldung'] ?? '')) . '</p>' : '')
            . ($st['pending'] ? '<p class="notice">Wird übernommen …</p>' : '')
            . '<h2>Servername</h2>' . (($handys = $this->unterwegsBuch()?->gekoppelt() ?? 0) > 0 ? '<p class="notice warn">' . ($handys === 1 ? '1 Handy ist' : $handys . ' Handys sind') . ' für Hausbesuche gekoppelt und hängen am jetzigen Namen. Vor dem Ändern bitte erst alle abgleichen, danach neu koppeln.</p>' : '')
            . '<p>Praxisherz ist zurzeit erreichbar unter ' . implode(', ', array_map(fn($n) => '<strong>' . V::h('https://' . $n . '/') . '</strong>', $st['names'])) . '.</p>'
            . '<form method="post" action="/verwaltung/server">' . $this->hidden('speichern')
            . '<label>Name des Servers<span class="name-row">'
            . '<input type="text" name="kurzname" value="' . V::h($short) . '" required maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9-]*" aria-label="Name">'
            . '<select name="endung" aria-label="Endung">' . $options . '</select></span></label>'
            . '<p class="muted hilfe-zeile">Unter diesem Namen öffnen die Arbeitsplätze Praxisherz, z. B. <strong>' . V::h($address) . '</strong>.'
            . V::hilfe('Nur Buchstaben, Ziffern und Bindestrich. Wer nicht sicher ist: „praxisherz“ ohne Endung lassen. Ein Name ohne Endung muss im Router bzw. DNS der Praxis bekannt sein (bei der FRITZ!Box meist von selbst, wenn der Server so heißt).') . '</p>'
            . ($ips ? '<p class="muted">Zusätzlich bleibt Praxisherz über ' . V::h(implode(', ', $ips)) . ' erreichbar.</p>' : '')
            . '<details class="how"><summary>Weitere Namen und Fachleute-Einstellungen</summary>'
            . '<label>Weitere Namen oder Adressen (einer je Zeile)<textarea name="weitere" rows="3">' . V::h(implode("\n", $extra)) . '</textarea></label>'
            . '<p class="muted">Erlaubt sind interne Namen (.internal, .local, .lan, .home.arpa, .fritz.box …) und private IP-Adressen. '
            . 'Für andere Namen braucht es eine neue Zertifizierungsstelle – dann müssen alle Arbeitsplätze sie neu einspielen (das Paket unter Einrichtung → Arbeitsplätze noch einmal ausführen oder von Hand).</p>'
            . V::checkbox('neue_ca', '1', 'Falls nötig: neue Zertifizierungsstelle erstellen', false)
            . V::checkbox('ohne_ip', '1', 'Nicht mehr über die IP-Adresse erreichbar', false) . '</details>'
            . '<button' . ($st['pending'] ? ' disabled' : '') . '>Speichern</button></form>'
            . '<h2>Danach</h2><ol class="steps"><li>Den Namen im Router eintragen – oder auf jedem PC in der Datei hosts: '
            . '<a href="/hilfe/arbeitsplatz#name">Anleitung</a>.</li><li>Praxisherz unter <strong>' . V::h($address) . '</strong> öffnen und dort neu anmelden.</li>'
            . '<li>Falls schon Passkeys eingerichtet sind: unter „Mein Konto“ neu anlegen (sie gelten für den alten Namen).</li></ol>'
            . '<p class="muted">Danach unter <a href="/verwaltung/einrichtung">Einrichtung</a> als erledigt bestätigen.</p>';
        $response = Response::html(V::page('Server', $body, $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge]), $error ? 422 : 200);
        return $st['pending'] ? $response->with('Refresh', '3') : $response;
    }

    /** Anschrift der Praxis (Straße, PLZ/Ort, Kontakt); der Name steht in der Serverkonfiguration. */
    private function address(): array {
        $d = json_decode((string)$this->db->setting('praxis.anschrift'), true);
        $out = [];
        foreach (['street', 'city', 'contact'] as $k) $out[$k] = is_array($d) && is_string($d[$k] ?? null) ? ($k === 'contact' ? $d[$k] : Zeiten::anschrift($d[$k])) : '';
        return $out;
    }

    private const MASTER = ['holder' => 70, 'iban' => 42, 'bic' => 11, 'bank_name' => 100, 'tax_id' => 40];

    /** Kontodaten und Steuerangaben der Praxis (Kontoinhaber, IBAN, BIC, Bank, Steuernummer/USt-IdNr., Kleinunternehmer). */
    private function master(): array {
        $d = json_decode((string)$this->db->setting('praxis.stammdaten'), true);
        $out = [];
        foreach (self::MASTER as $k => $_) $out[$k] = is_array($d) && is_string($d[$k] ?? null) ? $d[$k] : '';
        $out['small_business'] = is_array($d) && ($d['small_business'] ?? false) === true;
        return $out;
    }

    /** Praxis (Entwurf A, 28.11.2026): Reiter Name und Anschrift | Konto | Steuer oben rechts (`?bereich=`). */
    private function practicePage(?string $error = null, ?string $notice = null, ?string $bereich = null): Response {
        $a = $this->address(); $m = $this->master();
        $bereiche = ['anschrift' => ['Name und Anschrift', '/verwaltung/praxis'], 'konto' => ['Konto', 'kopf:bank'], 'steuer' => ['Steuer', 'beleg'], 'internet' => ['Internet', 'modul:homepage']];
        $bereich ??= (string)($this->req?->query['bereich'] ?? '');
        if (!isset($bereiche[$bereich])) $bereich = 'anschrift';
        $werkzeuge = '';
        foreach ($bereiche as $id => [$text, $icon]) $werkzeuge .= V::reiter('/verwaltung/praxis' . ($id === 'anschrift' ? '' : '?bereich=' . $id), $text, $icon, $id === $bereich);
        $form = fn(string $kind, string $fields, string $button) => '<form method="post" action="/verwaltung/praxis">' . V::csrf($this->session['csrf'])
            . '<input type="hidden" name="aktion" value="' . $kind . '">' . $fields . '<button>' . $button . '</button></form>';
        $body = V::error($error) . V::notice($notice);
        if ($bereich === 'anschrift') {
            // Ein Formular in zwei Spalten mit einem „Speichern“ (Wahl des Nutzers 19.12.2026: Entwurf 5A); das Logo liest der Browser, deshalb eigenes Formular rechts.
            $body .= '<div class="praxis-zwei"><section class="card"><div class="kartenkopf"><h2>Name und Anschrift</h2>' . V::hilfe('Der Name erscheint auf Belegen, Bons und im Kopf von Praxisherz. Die Anschrift steht auf Rechnungen und Belegen.') . '</div>' . $form('stamm',
                    V::input('praxis', 'Name der Praxis', 'text', $this->config->practice, 'maxlength="60" placeholder="Praxis Dr. Beispiel"')
                    . V::input('street', 'Straße und Hausnummer', 'text', $a['street'], 'maxlength="80" autocomplete="street-address"')
                    . V::input('city', 'PLZ und Ort', 'text', $a['city'], 'maxlength="80"')
                    . V::input('contact', 'Kontakt auf dem Beleg (z. B. Telefon)', 'text', $a['contact'], 'maxlength="120"'), 'Speichern') . '</section>'
                . $this->logoKarte() . '</div>';
        } elseif ($bereich === 'internet') {
            $ein = $error !== null && $this->req ? array_map(fn($k) => mb_substr($this->req->field($k, 400), 0, 400), array_combine(array_keys(PraxisInternet::FELDER), array_keys(PraxisInternet::FELDER))) : null;
            $body .= (new PraxisInternet($this->db))->karte(V::csrf($this->session['csrf']), $this->auskunft(), $ein);
        } elseif ($bereich === 'konto') {
            $body .= '<section class="card"><div class="kartenkopf"><h2>Kontodaten für Überweisungen</h2>' . V::hilfe('Stehen auf Rechnungen und im Überweisungs-QR. Die Angaben gelten für alle Module.') . '</div>' . $form('konto',
                '<div class="form-zwei">' . V::input('holder', 'Kontoinhaber', 'text', $m['holder'], 'maxlength="70"')
                . V::input('iban', 'IBAN', 'text', $m['iban'], 'maxlength="42" autocapitalize="characters"')
                . V::input('bic', 'BIC (freiwillig)', 'text', $m['bic'], 'maxlength="11"')
                . V::input('bank_name', 'Bank (freiwillig)', 'text', $m['bank_name'], 'maxlength="100"') . '</div>', 'Kontodaten speichern') . '</section>';
        } else {
            $body .= '<section class="card"><div class="kartenkopf"><h2>Steuer</h2>' . V::hilfe('Die Steuernummer oder USt-IdNr. steht auf jeder Rechnung. Die Angaben gelten für alle Module.') . '</div>' . $form('steuer',
                '<div class="form-zwei">' . V::input('tax_id', 'Steuernummer oder USt-IdNr.', 'text', $m['tax_id'], 'maxlength="40"')
                . V::checkbox('small_business', '1', 'Kleinunternehmerregelung (§ 19 UStG): keine Umsatzsteuer ausweisen', $m['small_business']) . '</div>', 'Steuerangaben speichern') . '</section>';
        }
        $filled = fn(bool $ok) => [$ok, 'ausgefüllt', 'nicht ausgefüllt'];
        V::$status = ['Name und Anschrift' => [$this->config->practice !== '' && $a['street'] !== '' && $a['city'] !== '', 'eingetragen', $this->config->practice === '' ? 'Name fehlt' : 'Anschrift fehlt'], 'Kontodaten für Überweisungen' => $filled($m['iban'] !== ''), 'Steuer' => $filled($m['tax_id'] !== '' || $m['small_business'])];
        return Response::html(V::page('Praxisdaten', $body, $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge]), $error ? 422 : 200);
    }

    /** Auskunft der Module (leer ohne Überblick); übernimmt dabei einmal die Internetadressen, die Module bisher selbst geführt haben. */
    private function auskunft(): array {
        $a = $this->ov()->auskunft();
        // Ein Modul hat noch keine Auskunft abgegeben (z. B. gerade aktualisiert): neu fragen, die Übernahme folgt beim nächsten Öffnen.
        if (array_filter($a, static fn($m) => $m['auskunft'] === null) && !$this->ov()->pruefung()) {
            try { $this->ov()->refresh(); } catch (Problem) { /* beim nächsten Mal */ }
        }
        (new PraxisInternet($this->db))->uebernehmen($a);
        return $a;
    }

    /** Praxislogo für den Briefkopf als [typ, Base64] aus den Einstellungen; null = keines. */
    private function praxisLogo(): ?array {
        $l = json_decode((string)$this->db->setting('praxis.logo'), true);
        return is_array($l) && in_array($l['typ'] ?? '', ['png', 'jpeg'], true) && is_string($l['daten'] ?? null) && $l['daten'] !== '' ? [$l['typ'], $l['daten']] : null;
    }

    /** Karte „Praxislogo für Briefkopf“: Die Datei liest der Browser und schickt sie als Text im Formular (die Basis nimmt keine Datei-Uploads an). */
    private function logoKarte(): string {
        $logo = $this->praxisLogo();
        $o = '<section class="card" id="logo"><div class="kartenkopf"><h2>Praxislogo für Briefkopf</h2>' . V::hilfe('Erscheint im Kopf von Dokumenten der Module, zum Beispiel auf dem Sonographiebefund. PNG oder JPEG, höchstens 300 KB; am besten quer und mit hellem oder durchsichtigem Grund.') . '</div>';
        if ($logo) $o .= '<p><img class="praxis-logo" alt="Praxislogo" src="data:image/' . $logo[0] . ';base64,' . V::h($logo[1]) . '"></p>';
        $o .= '<form method="post" action="/verwaltung/praxis" data-logo-form>' . V::csrf($this->session['csrf']) . '<input type="hidden" name="aktion" value="logo"><input type="hidden" name="typ"><input type="hidden" name="daten">'
            . '<label>Bilddatei wählen<input type="file" accept="image/png,image/jpeg" data-logo-datei></label><p class="muted" data-logo-meldung role="status">Zuerst eine Bilddatei wählen.</p><button class="secondary" disabled>' . ($logo ? 'Logo ersetzen' : 'Logo speichern') . '</button></form>';
        if ($logo) $o .= '<form method="post" action="/verwaltung/praxis" class="inline">' . V::csrf($this->session['csrf']) . '<input type="hidden" name="aktion" value="logo-entfernen"><button class="danger" data-loeschen="Logo entfernen?">Logo entfernen</button></form>';
        return $o . '</section>';
    }

    private function practiceSave(Request $r, string $admin): Response {
        $kind = $r->field('aktion', 20);
        try {
            if ($kind === 'logo' || $kind === 'logo-entfernen') {
                $typ = $kind === 'logo' ? $r->field('typ', 5) : '';
                $daten = $kind === 'logo' ? $r->field('daten', 400100) : '';
                if ($kind === 'logo') {
                    $roh = in_array($typ, ['png', 'jpeg'], true) && strlen($daten) <= 400010 ? base64_decode($daten, true) : false;
                    $g = is_string($roh) && $roh !== '' && strlen($roh) <= 300000 ? @getimagesizefromstring($roh) : false;
                    if (!$g || $g[2] !== ($typ === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG) || $g[0] > 6000 || $g[1] > 6000) throw new Problem('Praxislogo: bitte eine PNG- oder JPEG-Datei bis 300 KB wählen.', 422);
                    $daten = base64_encode($roh);
                }
                $this->connections->saveBriefkopf($typ, $daten);
                $this->db->store('praxis.logo', $daten === '' ? '' : json_encode(['typ' => $typ, 'daten' => $daten], JSON_THROW_ON_ERROR));
                $this->audit->write($admin, 'praxislogo', $daten === '' ? 'entfernt' : 'gespeichert');
                return $this->practicePage(null, $daten === '' ? 'Praxislogo entfernt.' : 'Praxislogo gespeichert. Die Module bekommen es gleich.', 'anschrift');
            }
            if ($kind === 'internet') {
                (new PraxisInternet($this->db))->speichern(array_map(fn($k) => $r->field($k, 400), array_combine(array_keys(PraxisInternet::FELDER), array_keys(PraxisInternet::FELDER))));
                $this->audit->write($admin, 'praxis-internetadressen', 'gespeichert');
                return $this->practicePage(null, 'Internetadressen gespeichert. Die Module übernehmen sie beim nächsten Öffnen.', 'internet');
            }
            if ($kind === 'anschrift' || $kind === 'stamm') {
                $in = [];
                foreach (['street' => 80, 'city' => 80, 'contact' => 120] as $k => $max) {
                    $v = trim($r->field($k, $max + 1));
                    if (mb_strlen($v) > $max || preg_match('/[\x00-\x1f\x7f<>]/', $v)) throw new Problem('Anschrift: Angaben zu lang oder mit unerlaubten Zeichen.', 422);
                    $in[$k] = $k === 'contact' ? $v : Zeiten::anschrift($v);
                }
                // „stamm“ = Name und Anschrift zusammen: der Name geht nur bei Änderung an den Root-Dienst (und wird dort geprüft), erst danach wird die Anschrift gespeichert.
                $name = $kind === 'stamm' ? trim($r->field('praxis', 200)) : $this->config->practice;
                $neuerName = $name !== '' && $name !== $this->config->practice;
                if ($neuerName) { $this->srv()->save(implode("\n", $this->config->hostnames), $name, false); $this->audit->write($admin, 'praxisname', $name); }
                $this->db->store('praxis.anschrift', json_encode($in, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $this->audit->write($admin, 'praxisanschrift', '');
                return $this->practicePage(null, $kind === 'stamm' ? 'Gespeichert.' . ($neuerName ? ' Der neue Name erscheint gleich überall.' : '') : 'Anschrift gespeichert.', 'anschrift');
            }
            if ($kind === 'name') {
                // Der Name steckt in der Serverkonfiguration (Root-Dienst): Servernamen bleiben unverändert, nur der Praxisname wechselt.
                $name = trim($r->field('praxis', 200));
                $this->srv()->save(implode("\n", $this->config->hostnames), $name, false);
                $this->audit->write($admin, 'praxisname', $name);
                return $this->practicePage(null, 'Name der Praxis wird übernommen und erscheint gleich überall.', 'anschrift');
            }
            if (!in_array($kind, ['konto', 'steuer'], true)) throw new Problem('Unbekannte Aktion.', 400);
            $m = $this->master();
            foreach ($kind === 'konto' ? ['holder', 'iban', 'bic', 'bank_name'] : ['tax_id'] as $k) {
                $v = trim($r->field($k, self::MASTER[$k] + 1));
                if (mb_strlen($v) > self::MASTER[$k] || preg_match('/[\x00-\x1f\x7f<>]/', $v)) throw new Problem('Angaben zu lang oder mit unerlaubten Zeichen: ' . $k . '.', 422);
                $m[$k] = $v;
            }
            if ($kind === 'steuer') $m['small_business'] = $r->field('small_business') === '1';
            if ($m['iban'] !== '' && !self::validIban($m['iban'])) throw new Problem('Die IBAN ist ungültig (Prüfziffer stimmt nicht).', 422);
            $this->db->store('praxis.stammdaten', json_encode($m, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->audit->write($admin, 'praxisdaten-gespeichert', $kind);
        } catch (Problem $e) {
            return $this->practicePage($e->getMessage(), null, in_array($kind, ['name', 'stamm'], true) ? 'anschrift' : $kind);
        }
        return $this->practicePage(null, $kind === 'konto' ? 'Kontodaten gespeichert.' : 'Steuerangaben gespeichert.', $kind);
    }

    private static function validIban(string $iban): bool {
        $iban = strtoupper((string)preg_replace('/\s+/', '', $iban));
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $iban)) return false;
        $n = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $c) $n .= ctype_alpha($c) ? (string)(ord($c) - 55) : $c;
        $rest = 0;
        foreach (str_split($n, 7) as $part) $rest = (int)($rest . $part) % 97;
        return $rest === 1;
    }

    private function serverSave(Request $r, string $admin): Response {
        $short = strtolower(trim($r->field('kurzname', 60)));
        $suffix = $r->field('endung', 30);
        $names = '';
        try {
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?$/D', $short)) throw new Problem('Name des Servers: nur Buchstaben, Ziffern und Bindestrich, z. B. praxisherz.', 422);
            if (!isset($this->serverEndungen()[$suffix])) throw new Problem('Bitte eine Endung wählen.', 422);
            $ips = $r->field('ohne_ip') === '1' ? [] : array_filter($this->config->hostnames, fn($n) => filter_var($n, FILTER_VALIDATE_IP));
            $names = implode("\n", array_merge([$short . $suffix], preg_split('/\R/', trim($r->field('weitere', 3000))) ?: [], $ips));
            $this->srv()->save($names, $this->config->practice, $r->field('neue_ca') === '1');   // Praxisname unverändert; er steht unter Praxis
        } catch (Problem $e) {
            if (in_array($e->http, [409, 422, 503], true)) return $this->serverPage($e->getMessage());
            throw $e;
        }
        $this->audit->write($admin, 'servername', strtolower(implode(' ', array_slice(preg_split('/[\s,;]+/', trim($names)) ?: [], 0, 10))));
        $new = array_values(array_unique(array_filter(array_map(fn($n) => strtolower(trim($n)), preg_split('/[\s,;]+/', $names) ?: []))));
        $old = array_map('strtolower', $this->config->hostnames);
        sort($new);
        sort($old);
        if ($new !== $old || $r->field('neue_ca') === '1') {   // Name oder Adresse geändert: alles, was daran hängt, muss erneut erledigt werden (rot)
            $this->ov()->nameChanged($r->field('neue_ca') === '1');
            try { $this->ov()->refresh(); } catch (Problem) { /* Module werden beim nächsten Öffnen neu geprüft */ }
        }
        $this->flash('Gespeichert.');
        return Response::redirect('/verwaltung/server');
    }

    // ---- OpenID Connect ------------------------------------------------------------------------------------------
    private function oidcApi(Request $r): Response {
        $json = fn(int $status, array $data) => Response::json($data, $status)->with('Cache-Control', 'no-store')->with('Pragma', 'no-cache');
        if ($r->path === '/.well-known/openid-configuration') return Response::json($this->oidc->discovery())->with('Cache-Control', 'max-age=300');
        if ($r->path === '/oidc/jwks') return Response::json($this->oidc->jwks())->with('Cache-Control', 'max-age=300');
        if ($r->path === '/oidc/token') {
            if ($r->method !== 'POST') return $json(405, ['error' => 'invalid_request']);
            [$status, $data] = $this->oidc->token($r->post, $r->header('authorization'));
            if ($status === 200) $this->audit->write('oidc', 'oidc-anmeldung', (string)($r->post['client_id'] ?? 'basic'));
            return $json($status, $data);
        }
        [$status, $data] = $this->oidc->userinfo($r->header('authorization'));
        $resp = $json($status, $data);
        return $status === 401 ? $resp->with('WWW-Authenticate', 'Bearer error="invalid_token"') : $resp;
    }

    private function oidcLogoutPage(Request $r): Response {
        $target = $this->oidc->logoutTarget($r->get('client_id', 100) ?: $this->oidc->clientFromIdToken($r->get('id_token_hint', 4000)), $r->get('post_logout_redirect_uri', 300));
        $body = '<p>Bei Praxisherz abmelden? Damit endet die Anmeldung für alle Module und Dienste auf diesem Gerät.</p>'
            . '<form method="post" action="/oidc/abmelden" class="box">' . V::csrf($this->session['csrf'])
            . '<input type="hidden" name="ziel" value="' . V::h($target ?? '') . '"><input type="hidden" name="state" value="' . V::h($r->get('state', 500)) . '">'
            . '<button>Abmelden</button></form>';
        return Response::html(V::page('Abmelden', $body, $this->nav(), $this->config->practice));
    }

    private function oidcLogout(Request $r): Response {
        $target = $r->field('ziel', 300);
        $ok = false;
        foreach ($this->oidc->clients() as $c) if (in_array($target, $c['logout_uris'], true)) $ok = true;
        $this->audit->write((string)$this->session['login'], 'abgemeldet', 'oidc');
        $this->auth->logout($this->token);
        $state = $r->field('state', 500);
        return Response::redirect($ok ? $target . ($state !== '' ? (str_contains($target, '?') ? '&' : '?') . 'state=' . rawurlencode($state) : '') : '/anmelden')
            ->with('Set-Cookie', Auth::clearCookie());
    }

    private function sso(): Oidc {
        if (!$this->oidc) throw new Problem('Anmeldung für Dienste ist auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->oidc;
    }

    private function ssoPage(?string $error = null, ?array $created = null): Response {
        $o = $this->sso();
        $body = V::error($error);
        if ($created) {
            $body .= '<div class="box wide notice"><p><strong>Dienst „' . V::h($created['name']) . '“ angelegt.</strong> Diese Angaben im Dienst eintragen:</p><table>'
                . '<tr><td>Anbieter (Issuer)</td><td><code>' . V::h($o->issuer()) . '</code></td></tr>'
                . '<tr><td>Discovery</td><td><code>' . V::h($o->issuer()) . '/.well-known/openid-configuration</code></td></tr>'
                . '<tr><td>Client-ID</td><td><code>' . V::h($created['id']) . '</code></td></tr>'
                . ($created['secret'] !== '' ? '<tr><td>Client-Geheimnis</td><td><code>' . V::h($created['secret']) . '</code><br><small>Wird nur jetzt angezeigt.</small></td></tr>' : '')
                . '</table></div>';
        }
        // Entwurf A (28.11.2026): Liste wie bei den Modulen, „Dienst hinzufügen“ oben rechts öffnet das Formular (?neu=1).
        $neu = ($this->req?->query['neu'] ?? '') === '1' || $error !== null;
        $zeilen = '';
        foreach ($o->clients() as $c) {
            $wer = $c['admin_only'] ? 'nur Admins' : ($c['module'] !== '' ? 'Zugang zu ' . V::h($this->modules->name($c['module'])) : 'alle Benutzer');
            $zeilen .= '<div class="mod-zeile dienst-zeile"><span class="t-ico">' . V::icon('/verwaltung/sso') . '</span><div><p class="mod-name">' . V::h($c['name']) . '</p>'
                . '<p class="muted mod-desc">' . implode(' · ', array_map(fn($u) => V::h($u), $c['redirect_uris'])) . '</p></div>'
                . '<p class="muted mod-ver"><code>' . V::h($c['id']) . '</code></p><span class="mod-zustand muted">' . $wer . ($c['public'] ? ' · öffentlich (PKCE)' : '') . '</span><span></span>'
                . '<details class="mod-more"><summary class="icon-btn" title="Mehr" aria-label="Mehr zu ' . V::h($c['name']) . '">' . V::icon('st:mehr') . '</summary><div class="mod-menu">'
                . (!$c['public'] ? '<form method="post" action="/verwaltung/sso">' . $this->hidden('geheimnis', ['id' => $c['id']]) . '<button class="mod-item">' . V::icon('st:neustart') . ' Neues Geheimnis</button></form>' : '')
                . '<form method="post" action="/verwaltung/sso">' . $this->hidden('loeschen', ['id' => $c['id']]) . '<button class="mod-item danger-text" data-loeschen="Zugang „' . V::h($c['name']) . '“ entfernen?">' . V::icon('st:papierkorb') . ' Entfernen</button></form>'
                . '</div></details></div>';
        }
        $mods = '<option value="">alle aktiven Benutzer</option>';
        foreach ($this->modules->all() as $id => $m) $mods .= '<option value="' . V::h($id) . '">nur mit Zugang zu ' . V::h($this->modules->name($id)) . '</option>';
        if ($neu) {
            $body .= '<section class="card" id="neu"><h2>Dienst hinzufügen</h2><form method="post" action="/verwaltung/sso">' . $this->hidden('anlegen')
                . V::input('name', 'Name', 'text', '', 'required maxlength="60"')
                . '<label>Weiterleitungsadressen (eine je Zeile, https)<textarea name="redirect_uris" rows="3" required placeholder="https://telefon.example.org/oauth/callback"></textarea></label>'
                . '<label>Adressen nach dem Abmelden (freiwillig)<textarea name="logout_uris" rows="2"></textarea></label>'
                . '<label>Wer darf sich anmelden<select name="modul">' . $mods . '</select></label>'
                . V::checkbox('admin_only', '1', 'nur Basis-Admins', false)
                . V::checkbox('public', '1', 'öffentlicher Dienst ohne Geheimnis (App im Browser; nur mit PKCE)', false)
                . '<button>Anlegen</button> <a class="button secondary" href="/verwaltung/sso">Abbrechen</a></form></section>';
        }
        $body .= '<p class="muted hilfe-zeile">Andere Programme melden ihre Benutzer über Praxisherz an. Anbieter: <code>' . V::h($o->issuer()) . '</code>'
            . V::hilfe('Dienste mit eigener Anmeldung (z. B. Oberfläche der Telefonanlage, NAS) können Benutzer über Praxisherz anmelden (OpenID Connect). Es gelten dieselben Konten, Authenticator-Apps und Passkeys. '
                . 'Die Arbeitsplätze müssen der Zertifizierungsstelle von Praxisherz vertrauen, der Dienst ebenfalls (Zertifikat: Adresse des Servers mit /ca.crt).') . '</p>'
            . ($zeilen !== '' ? '<section class="card mod-liste">' . $zeilen . '</section>' : '<section class="card"><p class="muted leerstand">Noch keine Dienste eingetragen.</p></section>');
        $werkzeuge = '<a class="button mit-icon" href="/verwaltung/sso?neu=1#neu">' . V::icon('st:plus') . 'Dienst hinzufügen</a>';
        return Response::html(V::page('Dienste', $body, $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge]), $error ? 422 : 200);
    }

    private function ssoAction(Request $r, string $admin): Response {
        $o = $this->sso();
        $a = $r->field('aktion', 20);
        try {
            if ($a === 'anlegen') {
                [$id, $secret] = $o->createClient($r->field('name', 100), $r->field('redirect_uris', 4000), $r->field('logout_uris', 4000), $r->field('public') === '1',
                    $r->field('admin_only') === '1', $r->field('modul', 40));
                $this->audit->write($admin, 'sso-dienst-angelegt', $id);
                return $this->ssoPage(null, ['id' => $id, 'secret' => $secret, 'name' => $r->field('name', 100)])->with('Cache-Control', 'no-store');
            }
            if ($a === 'geheimnis') {
                $c = $o->client($r->field('id', 40)) ?? throw new Problem('Dienst nicht gefunden.', 404);
                $secret = $o->newSecret($c['id']);
                $this->audit->write($admin, 'sso-geheimnis-neu', $c['id']);
                return $this->ssoPage(null, ['id' => $c['id'], 'secret' => $secret, 'name' => $c['name']])->with('Cache-Control', 'no-store');
            }
            if ($a === 'loeschen') {
                $o->deleteClient($r->field('id', 40));
                $this->audit->write($admin, 'sso-dienst-entfernt', $r->field('id', 40));
                $this->flash('Dienst entfernt.');
                return Response::redirect('/verwaltung/sso');
            }
            throw new Problem('Unbekannte Aktion.', 422);
        } catch (Problem $e) {
            if (in_array($e->http, [404, 409, 422], true)) return $this->ssoPage($e->getMessage());
            throw $e;
        }
    }

    // ---- Prüfung für nginx --------------------------------------------------------------------------------------
    /** auth_request: 204 mit Benutzer und Rechten für das Modul, 401 ohne Anmeldung, 403 ohne Zugang. */
    private function forward(Request $r, string $module): Response {
        if (!$this->modules->has($module)) return new Response(404);
        // Zähler der Seitenleiste (core.js, Kopfzeile X-Praxisherz-Hintergrund) halten die Sitzung nicht am Leben.
        $this->kartenSperren();
        $this->kartenAbgleich($r, $r->cookie(Auth::COOKIE));
        $session = $this->auth->session($r->cookie(Auth::COOKIE), 'full', $r->header('x-praxisherz-hintergrund') !== '1');
        if (!$session) return new Response(401);
        $this->claimFirstAdmin((int)$session['user_id']);
        $access = $this->users->access((int)$session['user_id'])[$module] ?? null;
        if (!$access) return new Response(403);
        $zt = new Zeiten($this->db);
        if ((new Vertretungsanfrage($zt, $this->db))->einsammeln() && $this->connections) $zt->verteilen($this->connections, $this->config->practice);
        if ((new FesteEintraege($this->db))->nachziehen($zt) && $this->connections) $zt->verteilen($this->connections, $this->config->practice);
        $zt->taeglich($this->connections, fn() => $this->zeitenNutzer() !== [], $this->config->practice);
        $this->verzeichnisUmstellen();
        $this->texteAbgleich();
        $this->bereiche()->einsammeln();
        $this->zst()->einsammeln();
        $this->pcHier = [$this->pcDesBrowsers($r)];
        $res = new Response(204);
        if ($this->modules->wantsPersons($module)) $res = $res->with('X-Praxisherz-Personen', $this->modulePersons($module));
        return $res
            ->with('X-Praxisherz-Benutzer', $session['login'])
            ->with('X-Praxisherz-Name', rawurlencode($session['display'] !== '' ? $session['display'] : $session['login']))
            ->with('X-Praxisherz-Rolle', $access['admin'] ? 'admin' : 'mitarbeiter')
            ->with('X-Praxisherz-Rechte', implode(',', $access['rights']))
            ->with('X-Praxisherz-Csrf', self::moduleCsrf($session['csrf'], $module))
            ->with('X-Praxisherz-Bestaetigt', (string)(int)$session['confirmed_at'])
            ->with('X-Praxisherz-Drucker', $this->druckerKopf($r, $module))
            ->with('X-Praxisherz-Menue', $this->moduleMenu((int)$session['user_id'], (int)$session['user_admin'] === 1, (string)$session['login'], (int)$session['remember'] === 1 ? 0 : $this->auth->idleSeconds(), !empty($session['karte']) || $this->kartenBrowser($r), $this->notrufRahmen($r, (string)$session['csrf'])))
            ->with('X-Praxisherz-Praxis', rawurlencode(json_encode(['name' => $this->config->practice] + $this->address() + $this->master() + ['internet' => (new PraxisInternet($this->db))->laden()], JSON_UNESCAPED_UNICODE)))
            ->with('X-Praxisherz-Arbeitsplatz', $this->arbeitsplatzKopf($r, $module, (string)$session['token_hash'], (int)$session['user_id']))
            ->with('X-Praxisherz-Karte', $this->karteKopf($r, $module));
    }

    /**
     * Personenliste für Module mit `[web] personen = true` (z. B. QM: Dokumente an Gruppen vorlegen): aktive Konten mit Zugang zu diesem Modul
     * (mit `personen = "alle"` auch die ohne Zugang, dann ohne Rechte),
     * je Anmeldename, Anzeigename, Gruppen (Rollen) und Rechte im Modul. E-Mail-Adresse und Handynummer nur mit `personen = "kontakt"`, nie Basis-Rechte. 30 Sekunden zwischengespeichert.
     */
    private function modulePersons(string $module): string {
        $key = 'personen.' . $module;
        $c = json_decode((string)$this->db->fluechtig->lesen($key), true);
        if (is_array($c) && is_int($c['t'] ?? null) && abs(time() - $c['t']) < 30 && is_string($c['v'] ?? null)) return $c['v'];
        $out = [];
        $alle = $this->modules->wantsAllPersons($module);
        $fehlt = StartSeite::ganztagsWeg();   // nur, dass jemand heute fehlt – nie warum
        $kontakt = $this->modules->wantsContacts($module);   // nur dann E-Mail und Handynummer
        $vertreten = isset(ArztVertretung::BEREICHE[$module]) ? (new ArztVertretung($this->db, $this->users, $this->modules))->logins() : [];   // nur Dokumente und Telefon
        foreach ($this->db->query('SELECT id,login,display FROM users WHERE active=1 ORDER BY login')->fetchAll() as $u) {
            $a = $this->users->access((int)$u['id'])[$module] ?? null;
            if (!$a && $alle) $a = ['admin' => false, 'rights' => []];
            if (!$a) continue;
            $p = ['l' => $u['login'], 'n' => $u['display'] !== '' ? $u['display'] : $u['login'], 'g' => $this->users->roles((int)$u['id']),
                'a' => $a['admin'], 'r' => $a['rights']];
            $p['f'] = $this->users->farbe((int)$u['id']);
            if (in_array($u['login'], $fehlt, true)) $p['x'] = true;
            if (isset($vertreten[$u['login']])) $p['v'] = $vertreten[$u['login']];
            if ($kontakt) $p += ['e' => $this->users->email((int)$u['id']), 'm' => $this->users->handy((int)$u['id'])];
            $out[] = $p;
            if (count($out) >= 200) break;
        }
        $v = rawurlencode(json_encode($out, JSON_UNESCAPED_UNICODE));
        $this->db->fluechtig->schreiben($key, (string)json_encode(['t' => time(), 'v' => $v]));
        return $v;
    }

    /**
     * Geprüfte Mitarbeiterkarte auf dem Leser am PC dieses Browsers (für Modulseiten, z. B. das Stempeln im Modul Personal):
     * Anmeldename, seit wann sie liegt und der Arbeitsplatz. Leer ohne Kartenanmeldung, ohne verbundenen Browser oder ohne Karte.
     */
    private function karteKopf(Request $r, string $module = ''): string {
        if (!$this->karten()->an()) return '';
        $cookie = (string)$r->cookie(Karten::COOKIE);
        $platz = $cookie !== '' ? $this->karten()->browserPlatz($cookie) : null;
        $l = $platz !== null ? $this->karten()->lage($platz) : null;
        $d = $l ? ['login' => (string)$l['login'], 'seit' => (int)$l['seit'], 'platz' => $platz] : [];
        // Am Sichtschutz vorgemerkte Stempel (Ausstempeln, Pause) gehen nur an das Modul Personal; es merkt sich, was es verarbeitet hat.
        if ($module === Karten::$stempelModul && ($w = $this->karten()->stempelWuensche())) $d['wuensche'] = $w;
        return $d ? rawurlencode((string)json_encode($d, JSON_UNESCAPED_UNICODE)) : '';
    }

    /** Drucker je Rolle für den PC dieses Browsers (Druckplatz.php); legt dem Modul zugleich den Stand für Drucke ohne Anfrage hin. */
    private function druckerKopf(Request $r, string $module): string {
        $d = $this->dp();
        try { $d->melden($module, fn(): array => $this->ap()->liste()); } catch (\Throwable) { /* beim nächsten Mal */ }
        // Ein Modul in älterer Fassung merkt sich den Drucker der letzten Anfrage für alles Spätere: Es bekommt weiter den für alle, bis es aktualisiert ist.
        $kennt = (int)($this->modules->all()[$module]['module']['core_api'] ?? 0) >= Druckplatz::API;
        return rawurlencode((string)json_encode($d->kopf($kennt ? $this->pcId($r) : null), JSON_UNESCAPED_UNICODE));
    }

    /** Geänderte Drucker gleich an die Module geben. */
    private function druckerMelden(): void {
        try { $this->dp()->meldenAllen($this->modules, $this->ap()->liste()); } catch (\Throwable) { /* sonst bei der nächsten Anfrage an das Modul */ }
    }

    /** PC, an dem dieser Browser sitzt (Cookie, sonst die Adresse), oder null. */
    private function pcId(?Request $r): ?string {
        return $r === null ? null : ($this->pcDesBrowsers($r)['id'] ?? null);
    }

    /** Während der Anmeldeprüfung eines Moduls (forward) nur einmal gesucht: [PC oder null]. Auf Seiten, die den PC gerade ändern, wird immer frisch gelesen. */
    private ?array $pcHier = null;
    private function pcDesBrowsers(Request $r): ?array { return $this->pcHier !== null ? $this->pcHier[0] : $this->ap()->fuerBrowser($r->remote, Arbeitsplaetze::cookieWert($r)); }

    /** Arbeitsplatz des Browsers für Modulseiten (Name und ob der Agent verbunden ist; leer, wenn unbekannt). */
    /** PC des Browsers ({id, name, online}, dazu Bereich und Telefon) und die Bereiche der Praxis (Bereiche::kopf); leer, wenn es nichts gibt. */
    private function arbeitsplatzKopf(Request $r, string $modul, string $sitzung = '', int $uid = 0): string {
        $p = $this->pcDesBrowsers($r);
        // Fenster „Offene Ziffern“: merken, wer an diesem PC angemeldet ist, und dem Kalender sagen, dass „Ist da“ das Fenster bringt (beides nur eingeschaltet)
        $offen = false;
        if ($p && $sitzung !== '' && Arbeitsplaetze::erkannt($p, $r->remote) && $this->offenAn()) {
            $this->oz()->da((string)$p['id'], $sitzung);
            $offen = $modul === self::KALENDER && $this->oz()->wahl()['kalender'];
        }
        $d = ($p ? ['id' => $p['id'], 'name' => $p['name'], 'online' => time() - (int)$p['zuletzt'] <= Arbeitsplaetze::ONLINE, 'erkannt' => Arbeitsplaetze::erkannt($p, $r->remote)] : []) + $this->bereiche()->kopf($p['id'] ?? null)
            + ($uid > 0 ? $this->zst()->kopf($modul, $uid) : [])
            + ($offen ? ['offene_ziffern' => true] : [])
            + ($modul === SicherungsWeg::MODUL ? ['t2med_zahlen' => $this->sicherungsStand()] : []);     // Stand des Lesens aus der T2med-Sicherung (SicherungsWeg)
        return $d ? rawurlencode(json_encode($d, JSON_UNESCAPED_UNICODE)) : '';
    }

    /**
     * Menü für die Seitenleiste in Modulseiten: Anwendungen des Benutzers, für Admins zusätzlich die Zähler (Updates, Module, Sicherung, Einrichtung) und
     * die offenen Einstellungen wie in der Basis. Die Zähler werden 30 Sekunden zwischengespeichert, damit die Prüfung jeder Modul-Anfrage schnell bleibt.
     */
    /** Ton bei Neuem (Fax, Anliegen, Rechnung): je Konto abschaltbar unter Mein Konto → Hinweise; Vorgabe an. */
    private function tonAn(int $uid): bool { return ($this->db->setting('ton.' . $uid) ?? '1') === '1'; }

    private function saveTon(Request $r): Response {
        $an = $r->field('ton', 5) === '1';
        $this->db->store('ton.' . (int)$this->session['user_id'], $an ? '1' : '0');
        $this->flash($an ? 'Gespeichert: Bei Neuem ertönt ein kurzer Ton.' : 'Gespeichert: kein Ton mehr bei Neuem.');
        return Response::redirect('/konto#hinweise');
    }

    private function moduleMenu(int $uid, bool $admin, string $login, int $sitzung = 0, bool $karte = false, ?array $notruf = null): string {
        $apps = $meta = $rechte = [];
        foreach ($this->users->access($uid) as $id => $a) {
            if (($p = $this->modules->webPath($id)) === null) continue;
            $apps[$p . '/'] = $this->modules->name($id);
            $meta[$p . '/'] = $id;
            if (!$a['admin']) $rechte[$p . '/'] = $a['rights'];       // für die Suche der Seitenleiste (View::SUCHE_RECHTE); Admins des Moduls dürfen alles
        }
        // sitzung: Sekunden bis zur Abmeldung ohne Aktion (0 = gemerktes Gerät), für die Warnung in core.js.
        $ich = $this->users->find($uid);
        $out = ['apps' => $apps, 'ids' => $meta, 'admin' => $admin, 'login' => $login, 'name' => (string)($ich['display'] ?? ''), 'farbe' => $this->users->farbe($uid), 'sitzung' => $sitzung, 'karte' => $karte, 'ton' => $this->tonAn($uid), 'basis' => $this->users->basisRechte($uid)] + ($rechte ? ['rechte' => $rechte] : []);
        // Module, die melden, was ansteht (`[web] hinweise`): core.js setzt ihre Zähler in die Seitenleiste.
        $out['hinweise'] = array_keys(array_filter($meta, fn($id) => $this->modules->wantsHints($id)));
        if ($notruf !== null) $out['notruf'] = $notruf;
        if ($this->dp()->gibtWahl()) $out['druckwahl'] = true;
        if (KimSuche::an()) $out['kimsuche'] = true;
        if (in_array('recall', $out['basis'], true)) $out['recall'] = (int)$this->db->setting('recall.zahl');
        if (in_array('hausbesuche', $out['basis'], true)) $out['hausbesuche'] = Hausbesuche::stand($this->db)['heute'];
        if ($admin) {
            $h = $this->menuHints();
            $out['zaehler'] = $h['zaehler'];
            $out['offen'] = $h['offen'];
            $out['todo'] = [];
            foreach ($this->users->access($uid) as $id => $a) {
                if (($p = $this->modules->webPath($id)) !== null && $a['admin'] && ($u = $this->modules->settingsUrl($id)) !== null) foreach (array_keys($h['offen'], $u, true) as $_) $out['todo'][] = $p . '/';
            }
        }
        return rawurlencode(json_encode($out, JSON_UNESCAPED_UNICODE));
    }

    /** Zähler und offene Einstellungen für die Seitenleiste der Module (kurz zwischengespeichert). */
    private function menuHints(): array {
        $c = json_decode((string)$this->db->fluechtig->lesen('menue.hinweise'), true);
        if (is_array($c) && is_int($c['t'] ?? null) && abs(time() - $c['t']) < 30 && is_array($c['zaehler'] ?? null) && is_array($c['offen'] ?? null)) return $c;
        $c = ['t' => time(), 'zaehler' => [
            'updates' => $this->updates ? $this->updates->count() : 0, 'module' => $this->store ? $this->store->count() : 0,
            'sicherung' => $this->backup ? $this->backup->count() : 0, 'einrichtung' => $this->openSteps()], 'offen' => $this->openPaths()];
        $this->db->fluechtig->schreiben('menue.hinweise', (string)json_encode($c));
        return $c;
    }

    /** CSRF-Marke, die ein Modul in seine Formulare schreibt und mit X-Praxisherz-Csrf vergleicht. */
    public static function moduleCsrf(string $sessionCsrf, string $module): string { return hash_hmac('sha256', 'modul:' . $module, $sessionCsrf); }

    private function health(): Response {
        $this->db->one('SELECT 1 AS ok');
        return Response::json(['status' => 'ok', 'version' => $this->config->version()]);
    }

    // ---- Anmeldung ----------------------------------------------------------------------------------------------
    private function loginPage(?string $error = null, string $login = ''): Response {
        if (($this->session['stage'] ?? '') === 'full') return Response::redirect($this->next($this->req?->get('weiter') ?? ''));
        // Frisch installiert, noch kein Admin: gleich zur Einrichtung (ohne Link aus der Konsole).
        if ($error === null && $this->ersteEinrichtung()) return Response::redirect('/einrichten');
        $weiter = $this->next($this->req?->get('weiter') ?? '');
        $q = '?weiter=' . rawurlencode($weiter);
        if (($this->req?->get('vergessen') ?? '') === '1') return Response::redirect('/anmelden' . $q)->with('Set-Cookie', self::PERSONEN_COOKIE . '=; Path=/anmelden; Secure; HttpOnly; SameSite=Strict; Max-Age=0');
        // Entwurf A (28.11.2026): Kacheln der Personen, die zuletzt an diesem PC angemeldet waren – ein Klick, dann nur noch das Passwort.
        $personen = $this->req ? $this->loginPersons($this->req) : [];
        $als = $login !== '' ? $login : ($this->req?->get('als', 64) ?? '');
        $wahl = null;
        foreach ($personen as $p) if ($p['login'] === $als) $wahl = $p;
        // Mitarbeiterkarte: Liegt eine Karte auf dem Leser dieses PCs und fehlt nur noch das Passwort, ist die Person schon gewählt.
        $karte = $this->req ? $this->kartenStand($this->req) : null;
        if ($karte && $karte['passwort'] && $als === '') $wahl = ['login' => $karte['login'], 'name' => $karte['name']];
        $kacheln = '';
        if ($personen) {
            $kacheln = '<div class="pk-reihe" role="list">';
            foreach ($personen as $p) {
                $kacheln .= '<a role="listitem" class="card pk' . ($wahl && $wahl['login'] === $p['login'] ? ' gew" aria-current="true' : '') . '" href="/anmelden' . V::h($q . '&als=' . rawurlencode($p['login'])) . '">'
                    . V::avatar($p['name'], [], false, false, (int)($p['farbe'] ?? 0)) . '<strong>' . V::h($p['name']) . '</strong></a>';
            }
            $kacheln .= '</div>';
        }
        $body = V::error($error) . (($this->req?->get('wechsel') ?? '') === '1' && !$error ? V::notice('Abgemeldet. Jetzt kann sich die nächste Person anmelden.') : '')
            . ($karte ? $this->kartenKasten($karte, $weiter) : '')
            . ($personen ? '<p class="muted">Zuletzt an diesem PC angemeldet. Ein Klick, dann das Passwort.</p>' . $kacheln : '')
            . '<form method="post" action="/anmelden' . V::h($q . ($wahl ? '&als=' . rawurlencode($wahl['login']) : '')) . '" class="box">'
            . ($wahl ? '<input type="hidden" name="login" value="' . V::h($wahl['login']) . '">'
                : V::input('login', 'Anmeldename', 'text', $login, 'autocomplete="username" autocapitalize="none" required autofocus'))
            . V::input('password', $wahl ? 'Passwort für ' . $wahl['name'] : 'Passwort', 'password', '', 'autocomplete="current-password" required' . ($wahl ? ' autofocus' : ''))
            . V::checkbox('remember', '1', 'Dieses Gerät merken (bis zu 6 Monate, nur aus diesem Netz)', false)
            . '<button>Anmelden</button>' . ($wahl ? ' <a class="button secondary" href="/anmelden' . V::h($q . '&als=-') . '">Andere Person</a>' : '') . '</form>'
            . ($this->passkeys ? '<div class="box" data-passkey-login data-next="' . V::h($weiter) . '"><p>Oder ohne Passwort:</p>'
                . '<button type="button" class="secondary">Mit Passkey anmelden</button><p class="error" hidden></p></div>' : '')
            . ($this->mailReady() ? '<p class="muted"><a href="/passwort-vergessen">Passwort vergessen?</a> Ein Link zum Neusetzen kommt per E-Mail, wenn im Konto eine Adresse bestätigt ist.</p>' : '')
            . '<p class="muted">Warnt der Browser („Nicht sicher“) oder lässt sich die Adresse nicht öffnen? Dieser PC muss einmal eingerichtet werden (Zertifikat und Name): '
            . '<a href="/hilfe/arbeitsplatz">PC einrichten</a>.</p>';
        if ($personen) $body .= '<p class="muted"><a href="/anmelden' . V::h($q . '&vergessen=1') . '">Diese Namen an diesem PC nicht mehr zeigen</a></p>';
        return Response::html(V::page($personen ? 'Wer arbeitet jetzt?' : 'Anmelden', $body, null, $this->config->practice), $error ? 401 : 200);
    }

    // ---- Anmeldung mit Mitarbeiterkarte (Karten.php) ------------------------------------------------------------------
    private ?Karten $karten = null;

    private function karten(): Karten { return $this->karten ??= new Karten($this->db, $this->users->secrets()); }

    /** Nach dem Ausstempeln, zwei Stunden nach Dienstende bzw. ohne Aktivität: Karte nur noch mit Passwort, Sitzungen beendet (Kartensperre, höchstens einmal je Minute). */
    private function kartenSperren(): void {
        if (!$this->karten()->an()) return;
        foreach ($this->karten()->sperre()->durchgang() as $login) $this->audit->write($login, 'karte-gesperrt', 'nach dem Arbeitstag oder ohne Aktivität');
    }

    /** Browser mit einem Leser verbunden (Cookie) und Kartenanmeldung an: Die Seite fragt dann regelmäßig nach (core.js, data-karte). */
    private function kartenBrowser(Request $r): bool {
        $c = $r->cookie(Karten::COOKIE);
        return $c !== null && $c !== '' && $this->karten()->an() && $this->karten()->browserPlatz($c) !== null;
    }

    /** Vor dem Laden der Sitzung: Sitzung ohne Karte an einem Browser mit Leser an die dort liegende Karte angleichen (Karten::sitzungAbgleichen). */
    private function kartenAbgleich(Request $r, ?string $token): void {
        if ($token === null || $token === '' || !$this->kartenBrowser($r)) return;
        $this->karten()->sitzungAbgleichen($token, (string)$this->karten()->browserPlatz((string)$r->cookie(Karten::COOKIE)));
    }

    private function t2medKarte(): T2medKarte { return new T2medKarte($this->db, $this->users->secrets()); }

    /**
     * Stand der Karte am Leser dieses Browsers; null, wenn die Kartenanmeldung aus ist oder der Browser mit keinem Leser verbunden wurde.
     * @return ?array{platz:string, karte:bool, abgemeldet:bool, passwort:bool, login:string, name:string, lage:?array}
     */
    private function kartenStand(Request $r): ?array {
        $k = $this->karten();
        $platz = $k->an() ? $k->browserPlatz((string)$r->cookie(Karten::COOKIE)) : null;
        if ($platz === null) return null;
        $l = $k->lage($platz);
        $user = $l ? $this->users->find((int)$l['user_id']) : null;
        if (!$l || !$user) return ['platz' => $platz, 'karte' => false, 'abgemeldet' => false, 'passwort' => false, 'login' => '', 'name' => '', 'lage' => null];
        $ab = (int)$l['abgemeldet'] === 1;
        return ['platz' => $platz, 'karte' => true, 'abgemeldet' => $ab, 'passwort' => !$ab && !$k->ohnePasswort((int)$user['id'], $this->users->needsOtp($user)),
            'login' => (string)$user['login'], 'name' => (string)($user['display'] !== '' ? $user['display'] : $user['login']), 'lage' => $l];
    }

    /** Kurzform des Stands: Ändert er sich, lädt die Anmeldeseite neu (core.js). */
    private static function kartenMarke(array $k): string { return ($k['karte'] ? '1' : '0') . '|' . ($k['passwort'] ? $k['login'] : '') . '|' . ($k['abgemeldet'] ? '1' : '0'); }

    private function kartenKasten(array $k, string $weiter): string {
        if (!$k['karte']) $text = '<p><strong>Mit Karte anmelden:</strong> Karte auf den Leser legen.</p>';
        elseif ($k['abgemeldet']) $text = '<p>Die Karte von <strong>' . V::h($k['name']) . '</strong> liegt noch auf dem Leser.</p><p><button type="button" class="secondary" data-karte-erneut>Mit dieser Karte anmelden</button></p>';
        elseif ($k['passwort']) $text = '<p><strong>Karte erkannt: ' . V::h($k['name']) . '.</strong> Bitte zusätzlich das Passwort eingeben'
            . ($this->karten()->passwort() === 'immer' ? '.' : ' (einmal am Tag und nach Feierabend).') . '</p>';
        else $text = '<p><strong>Karte erkannt: ' . V::h($k['name']) . '.</strong> Sie werden angemeldet …</p>';
        return '<div class="box karte-box" data-karte-anmeldung data-stand="' . V::h(self::kartenMarke($k)) . '" data-weiter="' . V::h($weiter) . '" role="status">' . V::icon('karte') . '<div>' . $text . '</div></div>';
    }

    /** Abfrage der Anmeldeseite (alle zwei Sekunden): Liegt eine geprüfte Karte auf dem Leser dieses PCs, wird hier angemeldet. */
    private function kartenAnmeldung(Request $r): Response {
        $stand = $this->kartenStand($r);
        if (!$stand) return Response::json(['an' => false]);
        if ($stand['abgemeldet'] && $r->field('erneut', 1) === '1') {
            $this->karten()->wiederAnmelden($stand['platz']);
            $stand = $this->kartenStand($r) ?? $stand;
        }
        if (!$stand['karte'] || $stand['abgemeldet'] || $stand['passwort']) return Response::json(['an' => true, 'stand' => self::kartenMarke($stand)]);
        $platz = $this->ap()->holen($stand['platz']);
        $result = $this->auth->loginWithCard((int)$stand['lage']['user_id'], $r->header('user-agent'), (string)($platz['name'] ?? ''));
        $this->karten()->sitzungBinden($result['token'], $stand['lage']);
        $res = Response::json(['an' => true, 'ok' => true, 'weiter' => $this->next($r->field('weiter', 300))])->with('Set-Cookie', Auth::cookie($result['token'], null));
        $merken = $this->personenMerken($r, $stand['login']);
        return $merken !== '' ? $res->with('Set-Cookie', $merken) : $res;
    }

    /** Nach einer vollen Anmeldung (Passwort, bei Admins mit Code, oder Passkey): für „einmal am Tag“ merken und die Sitzung an die aufliegende Karte binden. */
    private function kartenNachAnmeldung(string $token, int $uid): void {
        $k = $this->karten();
        if (!$k->an()) return;
        $k->passwortGemerkt($uid);
        $stand = $this->req ? $this->kartenStand($this->req) : null;
        if (!$stand || !$stand['karte'] || (int)$stand['lage']['user_id'] !== $uid) return;
        $k->wiederAnmelden($stand['platz']);
        $k->sitzungBinden($token, $stand['lage']);
    }

    /** Einrichtung → Sicherheit → Karten: die Seite baut KartenSeite. */
    private function kartenBody(): string {
        return (new KartenSeite($this->karten(), $this->ap(), $this->users, (string)$this->session['csrf'], $this->req))->body();
    }

    private function kartenAction(Request $r, string $admin): Response {
        $k = $this->karten();
        $ziel = '/verwaltung/sicherheit?bereich=karte';
        $res = Response::redirect($ziel);
        try {
            switch ($r->field('aktion')) {
                case 'speichern':
                    $v = $r->field('verzoegerung', 6);
                    if ($v !== '' && !ctype_digit($v)) throw new Problem('Verzögerung: bitte eine Zahl in Sekunden.', 422);
                    $k->speichern($r->field('an') === '1', $r->field('sperren') === '1', $r->field('passwort', 10), (int)$v, $r->field('schutz') === '1', $r->field('aussehen', 3) ?: 'a', $r->field('stempel') === '1', $r->field('feierabend') === '1');
                    $this->audit->write($admin, 'karten-einstellungen', ($k->an() ? 'an' : 'aus') . ', sperren ' . ($k->sperren() ? 'ja' : 'nein') . ', passwort ' . $k->passwort());
                    $this->flash('Gespeichert.');
                    break;
                case 't2med':
                    $t2 = $this->t2medKarte();
                    $t2->einstellen($r->field('t2med') === '1', $r->field('titel', 200), $r->field('programm', 100), $r->field('wechseln') === '1');
                    $this->audit->write($admin, 'karten-t2med', $t2->an() ? 'an' : 'aus');
                    $this->flash('Gespeichert.');
                    break;
                case 'anlernen':
                    if (!$k->an()) throw new Problem('Bitte zuerst die Anmeldung mit Karte einschalten (Einrichtung → Sicherheit → Karten).', 409);
                    $k->anlernenStarten((int)$r->field('person', 9), $r->field('platz', 20), $r->field('name', 60));
                    break;
                case 'anlernen-abbrechen':
                    $k->anlernenBeenden();
                    $this->flash('Anlernen abgebrochen.');
                    break;
                case 'karte-loeschen':
                    $c = $k->loeschen($r->field('id', 20)) ?? throw new Problem('Karte nicht gefunden.', 404);
                    $this->audit->write($admin, 'karte-entfernt', (string)$c['login']);
                    $this->flash('Karte entfernt. Sie meldet niemanden mehr an.');
                    break;
                case 'platz-regel':
                    $p = $this->ap()->holen($r->field('platz', 20)) ?? throw new Problem('Arbeitsplatz nicht gefunden.', 404);
                    $k->platzSpeichern($p['id'], $r->field('sperren', 5), $r->field('verzoegerung', 6), $r->field('schutz', 5), $r->field('aussehen', 3), $r->field('knoepfe') === '1', $r->field('t2med') === '1', $r->field('t2med_vorn') === '1');
                    $this->audit->write($admin, 'karten-pc-einstellung', (string)$p['name']);
                    $this->flash('Gespeichert für „' . $p['name'] . '“. Gilt ab dem nächsten Auflegen einer Karte.');
                    break;
                case 'platz-regeln':
                    // Alle PCs der Tabelle auf einmal; nur Zeilen, die im Formular standen (Kennzeichen pc_<id>)
                    $neu = 0;
                    foreach ($this->ap()->liste() as $p) {
                        $id = (string)$p['id'];
                        if ($r->field('pc_' . $id) !== '1') continue;
                        $k->platzSpeichern($id, $r->field('sperren_' . $id, 5), $r->field('verzoegerung_' . $id, 6), $r->field('schutz_' . $id, 5), $r->field('aussehen_' . $id, 3),
                            $r->field('knoepfe_' . $id) === '1', $r->field('t2med_' . $id) === '1', $r->field('t2med_vorn_' . $id) === '1');
                        $neu++;
                    }
                    $this->audit->write($admin, 'karten-pc-einstellung', $neu . ' PCs');
                    $this->flash('Gespeichert für ' . $neu . ($neu === 1 ? ' PC' : ' PCs') . '. Gilt ab dem nächsten Auflegen einer Karte.');
                    break;
                case 'browser-verbinden':
                    $p = $this->ap()->holen($r->field('platz', 20)) ?? throw new Problem('Arbeitsplatz nicht gefunden.', 404);
                    $res = $res->with('Set-Cookie', Karten::cookie($k->browserVerbinden($p['id'])));
                    $this->audit->write($admin, 'karten-browser-verbunden', (string)$p['name']);
                    $this->flash('Dieser Browser ist jetzt mit dem Leser von „' . $p['name'] . '“ verbunden.');
                    break;
                case 'browser-trennen':
                    $p = $this->ap()->holen($r->field('platz', 20)) ?? throw new Problem('Arbeitsplatz nicht gefunden.', 404);
                    $k->browserTrennen($p['id']);
                    $this->audit->write($admin, 'karten-browser-getrennt', (string)$p['name']);
                    $this->flash('Getrennt. An „' . $p['name'] . '“ meldet die Karte erst wieder an, wenn dort ein Browser neu verbunden wird.');
                    break;
                default: throw new Problem('Unbekannte Aktion.', 400);
            }
        } catch (Problem $e) {
            return $this->securityPage($e->getMessage(), null, 'karte');
        }
        return $res;
    }

    // ---- Benutzer wechseln und Personen dieses PCs ----------------------------------------------------------------
    private const PERSONEN_COOKIE = 'ph_personen';
    private const PERSONEN_MAX = 6;

    /** Schlüssel, mit dem die Liste der Personen dieses PCs unterschrieben wird (sonst ließen sich über das Cookie Namen erfragen). */
    private function personenKey(): string {
        $k = (string)($this->db->setting('personen.key') ?? '');
        if (!preg_match('/^[0-9a-f]{64}$/D', $k)) { $k = bin2hex(random_bytes(32)); $this->db->store('personen.key', $k); }
        return $k;
    }

    /** Anmeldenamen aus dem Cookie dieses Browsers, nur mit gültiger Unterschrift. @return list<string> */
    private function personenLesen(Request $r): array {
        $teile = explode('.', (string)$r->cookie(self::PERSONEN_COOKIE), 2);
        if (count($teile) !== 2 || !hash_equals(hash_hmac('sha256', $teile[0], $this->personenKey()), $teile[1])) return [];
        $liste = json_decode((string)base64_decode(strtr($teile[0], '-_', '+/'), true), true);
        return array_values(array_filter(is_array($liste) ? $liste : [], fn($l) => is_string($l) && preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $l)));
    }

    /** Cookie, das sich die Person an diesem PC merkt (neueste zuerst, höchstens sechs; nur für die Anmeldeseite, 6 Monate). Leer = Funktion aus. */
    private function personenMerken(Request $r, string $login): string {
        if (($this->db->setting('login_personen') ?? '1') !== '1') return '';
        $liste = array_slice(array_values(array_unique([...[$login], ...$this->personenLesen($r)])), 0, self::PERSONEN_MAX);
        $wert = rtrim(strtr(base64_encode((string)json_encode($liste)), '+/', '-_'), '=');
        return self::PERSONEN_COOKIE . '=' . $wert . '.' . hash_hmac('sha256', $wert, $this->personenKey()) . '; Path=/anmelden; Secure; HttpOnly; SameSite=Strict; Max-Age=15552000';
    }

    /** Aktive Personen, die zuletzt an diesem PC angemeldet waren (für die Kacheln der Anmeldeseite). @return list<array{login:string,name:string}> */
    private function loginPersons(Request $r): array {
        if (($this->db->setting('login_personen') ?? '1') !== '1') return [];
        $out = [];
        foreach ($this->personenLesen($r) as $l) {
            $u = $this->users->byLogin($l);
            if ($u && (int)$u['active'] === 1) $out[] = ['login' => (string)$u['login'], 'name' => (string)($u['display'] !== '' ? $u['display'] : $u['login']), 'farbe' => $this->users->farbe((int)$u['id'])];
        }
        return $out;
    }

    /**
     * „Benutzer wechseln“ in der Seitenleiste: abmelden und zur Anmeldeseite; danach kommt die Startseite der nächsten Person, nie die Seite
     * der vorigen (die gibt es für sie oft nicht oder sie darf sie nicht sehen). Das Sitzungs-Cookie ist SameSite=Strict, fremde Seiten können das nicht auslösen.
     */
    private function switchUser(Request $r): Response {
        if ($this->session) {
            if ($this->session['stage'] === 'full') $this->audit->write((string)$this->session['login'], 'abgemeldet', 'benutzer wechseln');
            $this->karten()->abgemeldet($this->token);
            $this->auth->logout($this->token);
        }
        return Response::redirect('/anmelden?wechsel=1')->with('Set-Cookie', Auth::clearCookie());
    }

    /** Restzeit der Sitzung für die Warnung vor der Abmeldung (core.js). Fragt, ohne zu verlängern; „bleiben=1“ verlängert. */
    private function sessionState(Request $r): Response {
        if ($r->get('bleiben', 1) === '1') $this->auth->session($this->token, 'full');
        $rest = $this->auth->rest($this->token);
        return $rest === null ? Response::json(['rest' => 0], 401) : Response::json(['rest' => $rest, 'ankuendigung' => ServerNeustart::ankuendigung()]);
    }

    private function login(Request $r): Response {
        try {
            $result = $this->auth->login($r->field('login', 64), $r->field('password'), $r->field('remember') === '1', $r->header('user-agent'));
        } catch (Problem $e) {
            return $this->loginPage($e->getMessage(), $r->field('login', 64));
        }
        // Anmeldung in T2med mit der Karte: nur das Passwort öffnet die hinterlegten Zugangsdaten, und das nur bis Mitternacht.
        $t2 = $this->t2medKarte();
        if ($t2->an() && $t2->hinterlegt((int)$result['user']['id'])) $t2->entsperren((int)$result['user']['id'], $r->field('password'));
        return $this->started($result, $this->next($r->get('weiter')));
    }

    /** Nach Passwort oder Passkey: Cookie setzen und je nach Stufe weiter. */
    private function started(array $result, string $next): Response {
        $target = match ($result['stage']) { 'otp' => '/anmelden/code', 'enroll' => '/konto/otp', default => $next };
        // Admin ohne Authenticator-App: bei jeder Anmeldung zuerst die dringende Empfehlung (überspringbar, außer die App ist Pflicht).
        if ($result['stage'] === 'full' && $this->users->otpFehlt($result['user'])) $target = '/konto/otp?empfohlen=1&weiter=' . rawurlencode($this->next($next));
        if ($result['stage'] !== 'full') {
            $this->db->query("DELETE FROM settings WHERE key LIKE 'next:%' AND updated_at<?", [time() - Auth::STEP_SECONDS]);
            $this->db->store('next:' . hash('sha256', $result['token']), $next);
        }
        if ($result['stage'] === 'full') $this->kartenNachAnmeldung($result['token'], (int)$result['user']['id']);
        $remember = $this->auth->session($result['token'], null);
        $res = Response::redirect($target)->with('Set-Cookie', Auth::cookie($result['token'], $remember ? $this->auth->cookieTtl($remember) : null));
        $merken = $remember && $result['stage'] === 'full' && $this->req ? $this->personenMerken($this->req, (string)$remember['login']) : '';
        return $merken !== '' ? $res->with('Set-Cookie', $merken) : $res;
    }

    /** Angebot, die Uhr des Servers zu stellen (nur nach einem Code, der zu einer anderen Uhrzeit passt). */
    private function clockOffer(?\Throwable $e): string {
        if (!$e instanceof ClockProblem || !$this->session) return '';
        // Die Uhr stellt nur ein Basis-Admin: Wer seine App selbst einrichtet, könnte sonst mit einem passend gewählten Code die Server-Uhr
        // (und damit Stempelzeiten, Fristen, Protokolle) um Stunden verschieben.
        if ((int)$this->session['user_admin'] !== 1) return V::notice('Der Code passt zu einer anderen Uhrzeit: Die Uhr des Servers oder Ihres Telefons geht falsch. Bitte die Uhr des Telefons prüfen oder einen Admin bitten, die Uhr des Servers zu stellen (Einrichtung → Server → Uhrzeit).');
        return '<form method="post" action="/uhrzeit/korrigieren" class="box notice">' . V::csrf($this->session['csrf'])
            . '<p>Server-Zeit jetzt: <strong>' . date('d.m.Y H:i:s') . '</strong>, laut Ihrem Telefon etwa <strong>' . date('d.m.Y H:i:s', time() + $e->skew) . '</strong>.</p>'
            . '<button>Uhrzeit des Servers korrigieren</button></form>';
    }

    /**
     * Uhr prüfen und stellen, wenn der Code der App nicht passt (Wunsch des Nutzers 17.12.2026: sonst sperrt man sich aus). Angeboten auf der Code-Seite
     * nach einem falschen Code (Passwort war richtig) und für Basis-Admins unter Einrichtung → Server. Abgleich mit dem Zeitserver bewegt die Uhr nur
     * zur richtigen Zeit; von Hand höchstens alle 5 Minuten, protokolliert. Alte Codes werden dadurch nicht wieder gültig (totp_last_step).
     */
    private function uhrHilfe(string $zurueck, bool $aufgeklappt = false): string {
        $csrf = V::csrf((string)$this->session['csrf']);
        $uhr = $this->srv()->uhr();
        $weiter = '<input type="hidden" name="weiter" value="' . V::h($zurueck) . '">';
        [$auf, $zu] = $aufgeklappt ? ['<div id="uhr-hilfe">', '</div>'] : ['<details class="box" id="uhr-hilfe"><summary><strong>Code wird nicht angenommen? Uhrzeit des Servers prüfen</strong></summary>', '</details>'];
        return $auf
            . '<p>Die Codes der App hängen an der Uhrzeit. Server-Zeit jetzt: <strong>' . date('d.m.Y H:i', $uhr['zeit']) . ' Uhr</strong>'
            . ($uhr['sync'] === false ? ' <span class="tag err">nicht mit dem Zeitserver abgeglichen</span>' : ($uhr['sync'] === true ? ' <span class="tag ok">mit Zeitserver abgeglichen</span>' : '')) . '. '
            . 'Weicht sie von Ihrem Telefon ab, stellen Sie die Uhr hier.</p>'
            . '<form method="post" action="/uhrzeit/abgleichen">' . $csrf . $weiter . '<button class="secondary">Mit dem Zeitserver abgleichen</button></form>'
            . '<form method="post" action="/uhrzeit/stellen" class="box">' . $csrf . $weiter
            . '<label>Uhrzeit von Hand (ohne Internet) <input type="datetime-local" name="zeit" required data-browserzeit value="' . date('Y-m-d\TH:i', $uhr['zeit']) . '"></label>'
            . '<p class="muted klein">Vorbelegt mit der Uhrzeit dieses PCs. Bitte mit Ihrem Telefon vergleichen.</p><button class="secondary">Uhrzeit stellen</button></form>'
            . '<p class="muted klein">Kommen Sie gar nicht mehr hinein: an der Server-Konsole <code>sudo praxisherz-admin uhrzeit</code> (Zeitserver) oder '
            . '<code>sudo praxisherz-admin uhrzeit "' . date('Y-m-d H:i', $uhr['zeit']) . '"</code> (von Hand).</p>' . $zu;
    }

    private function uhrAktion(Request $r): Response {
        $this->checkCsrf($r);
        $stage = (string)$this->session['stage'];
        // Vor dem Code (Passwort war richtig, nur Admin-Rollen kommen in diese Stufe) oder angemeldeter Basis-Admin.
        if (!($stage === 'otp' || ($stage === 'full' && (int)$this->session['user_admin'] === 1))) throw new Problem('Die Uhrzeit des Servers stellt nur ein Admin.', 403);
        $zurueck = $this->next($r->field('weiter', 200) ?: ($stage === 'otp' ? '/anmelden/code' : '/verwaltung/server?bereich=zustand'));
        if ($stage === 'otp') $zurueck = '/anmelden/code';
        $wer = (string)$this->session['login'];
        try {
            if ($r->path === '/uhrzeit/abgleichen') {
                $this->srv()->uhrAbgleichen();
                $this->audit->write($wer, 'uhrzeit-abgleich', $stage === 'otp' ? 'vor dem code' : '');
                $text = 'Die Uhr wird mit dem Zeitserver abgeglichen (bis 20 Sekunden). Danach den aktuellen Code aus der App eingeben.';
            } else {
                $letzte = (int)($this->db->setting('uhr.von_hand') ?? 0);
                if (time() - $letzte >= 0 && time() - $letzte < 300) throw new Problem('Die Uhr wurde eben erst von Hand gestellt. Bitte 5 Minuten warten.', 429);
                $zeit = $r->field('zeit', 20);
                $ziel = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $zeit) ? strtotime($zeit) : false;
                if ($ziel === false) throw new Problem('Bitte Datum und Uhrzeit angeben.', 422);
                if ($stage === 'otp') {
                    // Vor dem Code darf die Uhr keine Sperre gegen das Raten von Codes aushebeln (Uhr eine Stunde vor = Sperre vorbei).
                    if ($this->auth->gesperrt($this->session)) throw new Problem('Zurzeit gilt eine Sperre wegen falscher Codes. Solange lässt sich die Uhr hier nicht von Hand stellen; der Abgleich mit dem Zeitserver geht weiter.', 429);
                    if (!$this->auth->uhrVorCode($this->session)) throw new Problem('Die Uhr wurde für dieses Konto schon ' . Auth::UHR_VOR_CODE . '-mal von Hand gestellt, ohne dass danach ein Code gepasst hat. Bitte den Zeitserver nehmen oder an der Server-Konsole „sudo praxisherz-admin uhrzeit“ eingeben.', 429);
                }
                $this->srv()->uhrSetzen($ziel);
                $this->db->store('uhr.von_hand', (string)time());
                $this->audit->write($wer, 'uhrzeit-von-hand', date('Y-m-d H:i', $ziel) . ' (vorher ' . date('Y-m-d H:i') . ')' . ($stage === 'otp' ? ' vor dem code' : ''));
                $text = 'Die Uhrzeit wird auf ' . date('d.m.Y H:i', $ziel) . ' Uhr gestellt. Danach den aktuellen Code aus der App eingeben.';
            }
        } catch (Problem $e) {
            if (!in_array($e->http, [422, 429, 503], true)) throw $e;
            $body = V::error($e->getMessage()) . '<p><a class="button" href="' . V::h($zurueck) . '">Zurück</a></p>';
            return Response::html(V::page('Uhrzeit', $body, $stage === 'full' ? $this->nav() : null, $this->config->practice), $e->http);
        }
        $body = V::notice($text) . '<p><a class="button" href="' . V::h($zurueck) . '">Weiter</a></p>';
        return Response::html(V::page('Uhrzeit', $body, $stage === 'full' ? $this->nav() : null, $this->config->practice))->with('Refresh', '20; url=' . $zurueck);
    }

    private function clockFix(Request $r): Response {
        $this->checkCsrf($r);
        $skew = $this->auth->takeClockSkew($this->session);
        $back = $this->session['stage'] === 'otp' ? '/anmelden/code' : '/konto/otp';
        if ($skew === null) return Response::redirect($back);
        if ((int)$this->session['user_admin'] !== 1) throw new Problem('Die Uhrzeit des Servers stellt nur ein Admin.', 403);
        if ($this->session['stage'] === 'otp' && $this->auth->gesperrt($this->session)) throw new Problem('Zurzeit gilt eine Sperre wegen falscher Codes. Bitte warten oder an der Server-Konsole „sudo praxisherz-admin uhrzeit“ eingeben.', 429);
        $this->srv()->setClock($skew);
        $this->audit->write((string)$this->session['login'], 'uhrzeit-korrigiert', ($skew > 0 ? '+' : '') . $skew . ' s');
        $body = V::notice('Die Uhrzeit des Servers wird korrigiert. Danach bitte den aktuellen Code aus der App eingeben.')
            . '<p><a class="button" href="' . $back . '">Weiter</a></p>';
        return Response::html(V::page('Uhrzeit', $body, null, $this->config->practice))->with('Refresh', '4; url=' . $back);
    }

    /** Handynummer für den SMS-Ersatzcode (nur Admins; leer = keine). */
    /** Nummer für den SMS-Code: die Handynummer des Kontos in der Form für den Versand ('' = keine oder nicht als Handynummer lesbar). */
    private function phoneOf(int $uid): string {
        $nr = $this->users->handy($uid);
        try { return $nr === '' ? '' : Connections::phone($nr); } catch (Problem) { return ''; }
    }

    private function smsDa(): bool { try { return $this->con()->status()['sms_bereit']; } catch (Problem) { return false; } }

    private function smsReady(int $uid): bool {
        try { return $this->phoneOf($uid) !== '' && $this->con()->status()['sms_bereit']; } catch (Problem) { return false; }
    }

    private function smsCodeSend(): Response {
        $uid = (int)$this->session['user_id'];
        try {
            if (!$this->smsReady($uid)) throw new Problem($this->smsDa() ? 'Ein Code per SMS geht noch nicht: Es fehlt Ihre Handynummer. Sie tragen sie nach der Anmeldung ein (Mein Konto → Handynummer).'
                : 'Ein Code per SMS geht noch nicht: Der SMS-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → SMS).', 409);
            $code = $this->auth->smsCodeIssue($this->session);
            $this->con()->sendSms($this->phoneOf($uid), 'Praxisherz: Ihr Code lautet ' . $code . ' (10 Minuten gültig). Niemandem weitergeben.');
        } catch (Problem $e) {
            return $this->codePage($e->getMessage());
        }
        $this->audit->write((string)$this->session['login'], 'sms-code-gesendet');
        return $this->codePage(null, null, 'Der Code wurde per SMS geschickt. Es kann einen Moment dauern.');
    }

    private function codePage(?string $error = null, ?\Throwable $e = null, ?string $notice = null): Response {
        $uid = (int)($this->session['user_id'] ?? 0);
        $body = V::error($error) . V::notice($notice) . $this->clockOffer($e) . ($error !== null && !$e instanceof ClockProblem ? $this->uhrHilfe('/anmelden/code', true) : '')
            . '<form method="post" action="/anmelden/code" class="box">'
            . V::input('code', 'Code aus der Authenticator-App (oder Wiederherstellungscode oder SMS-Code)', 'text', '', 'autocomplete="one-time-code" inputmode="text" required autofocus')
            . '<button>Weiter</button></form>'
            . ($this->smsReady($uid) ? '<form method="post" action="/anmelden/code/sms"><button class="link">Code per SMS senden</button></form>'
                : ($this->smsDa() ? '<p><button class="link" disabled title="In Ihrem Konto ist keine gültige Handynummer hinterlegt (Mein Konto → Handynummer).">Code per SMS senden</button></p>' : ''))
            . '<form method="post" action="/abmelden"><button class="link">Abbrechen</button></form>';
        return Response::html(V::page('Code eingeben', $body, null, $this->config->practice), $error ? 401 : 200);
    }

    private function code(Request $r): Response {
        try {
            $token = $this->auth->otp($this->session, $r->field('code', 40));
        } catch (Problem $e) {
            if (!$this->auth->session($this->token, 'otp')) return Response::redirect('/anmelden')->with('Set-Cookie', Auth::clearCookie());
            return $this->codePage($e->getMessage(), $e);
        }
        $next = $this->takeNext($this->token);
        $this->kartenNachAnmeldung($token, (int)$this->session['user_id']);
        $res = Response::redirect($next)->with('Set-Cookie', Auth::cookie($token, $this->auth->cookieTtl($this->session)));
        $merken = $this->personenMerken($r, (string)$this->session['login']);
        return $merken !== '' ? $res->with('Set-Cookie', $merken) : $res;
    }

    private function logout(Request $r): Response {
        if ($this->session && ($this->session['stage'] === 'full')) $this->checkCsrf($r);
        if ($this->session) $this->audit->write((string)$this->session['login'], 'abgemeldet');
        $this->karten()->abgemeldet($this->token);
        $this->auth->logout($this->token);
        return Response::redirect('/anmelden')->with('Set-Cookie', Auth::clearCookie());
    }

    // ---- Einrichtungslink ---------------------------------------------------------------------------------------
    /** Erste Einrichtung direkt im Browser: kein Admin, Installation höchstens 3 Tage her; aus jedem Netz (Wunsch des Nutzers 17.12.2026). */
    private function ersteEinrichtung(): bool {
        return $this->req !== null && $this->users->ersteEinrichtungOffen();
    }

    private function setupPage(string $token, ?string $error = null): Response {
        $info = $token === '' && $this->ersteEinrichtung() ? ['user_id' => null] : $this->users->setupInfo($token);
        if (!$info) return Response::html(V::page('Einrichtungslink ungültig', '<p>Der Link ist abgelaufen oder wurde schon verwendet. '
            . 'Einen neuen Link erzeugt ein Admin unter Einrichtung → Benutzer und Gruppen.</p><p>Gibt es noch kein Konto oder kommt kein Admin mehr hinein, geht es an der Server-Konsole: <code>sudo praxisherz-admin einrichtungslink</code> für das erste Konto, <code>sudo praxisherz-admin zuruecksetzen ANMELDENAME</code> für ein vorhandenes.</p>', null, $this->config->practice), 404);
        $user = $info['user_id'] ? $this->users->find($info['user_id']) : null;
        $body = V::error($error) . '<form method="post" action="/einrichten" class="box"><input type="hidden" name="t" value="' . V::h($token) . '">'
            . ($user ? '<p>Konto: <strong>' . V::h($user['login']) . '</strong></p>'
                : '<p>Ersten Admin anlegen. Er verwaltet Benutzer, Firewall, Updates und Sicherung. Danach wird dringend empfohlen, eine Authenticator-App einzurichten (Anmeldung mit Passwort und Code).</p>'
                . V::input('login', 'Anmeldename', 'text', $this->req?->field('login', 64) ?? '', 'autocomplete="username" autocapitalize="none" required')
                . V::input('display', 'Name (freiwillig)', 'text', $this->req?->field('display', 80) ?? ''))
            . V::input('password', 'Neues Passwort (mindestens ' . PasswordPolicy::load($this->db)['min'] . ' Zeichen)', 'password', '', 'autocomplete="new-password" required ' . $this->passwordAttrs($user ? $user['login'] : '', $user ? '' : 'login'))
            . V::input('password2', 'Passwort wiederholen', 'password', '', 'autocomplete="new-password" required')
            . '<button>Speichern</button></form>';
        return Response::html(V::page($user ? 'Passwort festlegen' : 'Einrichtung', $body, null, $this->config->practice), $error ? 422 : 200);
    }

    private function setup(Request $r): Response {
        $token = $r->field('t', 60);
        $ohneLink = $token === '' && $this->ersteEinrichtung();
        $info = $ohneLink ? ['user_id' => null] : $this->users->setupInfo($token);
        if (!$info) return $this->setupPage($token);
        try {
            if ($r->field('password') !== $r->field('password2')) throw new Problem('Die Passwörter stimmen nicht überein.', 422);
            $id = $this->db->transaction(function () use ($info, $r, $token, $ohneLink): int {
                // Zwei Browser gleichzeitig: nur der erste legt den Admin an.
                if ($info['user_id'] === null && $this->users->activeAdmins() > 0) throw new Problem('Es gibt schon einen Admin. Bitte anmelden.', 409);
                $id = $info['user_id'] ?? $this->users->create($r->field('login', 64), $r->field('display', 80), true);
                // Link aus „Passwort vergessen“ (Konto hat noch Passwort, App, Passkeys): wie beim Admin-Link alles zurücksetzen und alle Geräte abmelden
                if ($info['user_id'] && $this->users->find($id)['password_hash'] !== '') $this->users->resetCredentials($id);
                $this->users->setPassword($id, $r->field('password'));
                if ($ohneLink || $info['user_id'] === null) $this->users->ersteEinrichtungSchliessen(); else $this->users->redeemSetup($token);
                return $id;
            });
        } catch (Problem $e) {
            return $this->setupPage($token, $e->getMessage());
        }
        $user = $this->users->find($id);
        $this->audit->write($user['login'], $info['user_id'] ? 'passwort-ueber-link' : ($ohneLink ? 'erster-admin-angelegt-ohne-link ' . $r->remote : 'erster-admin-angelegt'));
        $stage = $this->users->stufe($user);
        if ($stage === 'otp') return Response::redirect('/anmelden');    // OTP vorhanden: normal anmelden
        $result = $this->auth->login($user['login'], $r->field('password'), false, $r->header('user-agent'));
        return $this->started($result, '/');
    }

    // ---- OTP einrichten -----------------------------------------------------------------------------------------
    private function enrollPage(?string $error = null, ?\Throwable $e = null): Response {
        $session = $this->session;
        $user = $this->users->find((int)$session['user_id']);
        if ($session['stage'] === 'full' && $this->users->hasOtp($user) && !$this->auth->confirmedRecently($session)) return $this->needConfirm('/konto/otp');
        $start = $this->auth->enrollStart($session, $this->issuer());
        $svg = ($this->qr)($start['uri']);
        $weiter = $this->next((string)($this->req?->query['weiter'] ?? '/konto'));
        $empfehlung = $session['stage'] === 'full' && $this->users->otpFehlt($user);
        $body = ($session['stage'] === 'enroll' ? '<p>Dieses Konto hat Admin-Rechte. Admins melden sich mit Passwort <strong>und</strong> einem Code aus einer Authenticator-App an '
                . '(z. B. Aegis, 2FAS, Google oder Microsoft Authenticator).</p>'
            : ($empfehlung ? '<div class="error" id="otp-empfehlung"><p><strong>Dringend empfohlen: Zwei-Faktor-Anmeldung für dieses Admin-Konto.</strong> Wer nur das Passwort kennt, kann sonst die ganze Praxis-Software verwalten. '
                . 'Richten Sie dazu eine Authenticator-App ein (z. B. Aegis, 2FAS, Google oder Microsoft Authenticator); danach melden Sie sich mit Passwort <strong>und</strong> Code an.</p>'
                . '<p><a class="button secondary" href="' . V::h($weiter) . '">Später einrichten</a></p></div>'
            : '<p>Neues Telefon oder neue App: Nach der Bestätigung gilt nur noch der neue Code; die Wiederherstellungscodes werden erneuert.</p>'))
            . V::error($error) . $this->clockOffer($e)
            . '<ol><li>App öffnen und den QR-Code scannen' . ($svg ? '' : ' (QR-Code nicht verfügbar)') . ' oder den Schlüssel eintippen.</li><li>Den angezeigten 6-stelligen Code eingeben.</li></ol>'
            . ($svg ? '<p><img class="qr" alt="QR-Code für die Authenticator-App" src="data:image/svg+xml;base64,' . base64_encode($svg) . '"></p>' : '')
            . '<p>Schlüssel: <code class="secret">' . V::h(Totp::grouped($start['secret'])) . '</code></p>'
            . '<form method="post" action="/konto/otp" class="box">' . V::csrf($session['csrf']) . '<input type="hidden" name="weiter" value="' . V::h($weiter) . '">'
            . V::input('code', 'Code aus der App', 'text', '', 'autocomplete="one-time-code" inputmode="numeric" pattern="[0-9 ]{6,7}" required autofocus')
            . '<button>Bestätigen</button></form>';
        return Response::html(V::page('Authenticator-App einrichten', $body, $session['stage'] === 'full' ? $this->nav() : null, $this->config->practice), $error ? 422 : 200);
    }

    private function enroll(Request $r): Response {
        $this->checkCsrf($r);
        $session = $this->session;
        $user = $this->users->find((int)$session['user_id']);
        if ($session['stage'] === 'full' && $this->users->hasOtp($user) && !$this->auth->confirmedRecently($session)) return $this->needConfirm('/konto/otp');
        try {
            $result = $this->auth->enrollConfirm($session, $r->field('code', 20));
        } catch (Problem $e) {
            return $this->enrollPage($e->getMessage(), $e);
        }
        $next = $session['stage'] === 'enroll' ? $this->takeNext($this->token) : $this->next($r->field('weiter') ?: '/konto');
        $this->token = $result['token'];
        $this->session = $this->auth->session($result['token']);
        $body = V::notice('Die Authenticator-App ist eingerichtet.') . V::codes($result['codes']) . '<p><a class="button" href="' . V::h($next) . '">Weiter</a></p>';
        return Response::html(V::page('Wiederherstellungscodes', $body, $this->nav(), $this->config->practice))
            ->with('Set-Cookie', Auth::cookie($result['token'], $this->auth->cookieTtl($this->session)));
    }

    // ---- Start und Konto ----------------------------------------------------------------------------------------
    /** Dienste, die die Startseite für Serverwerte benutzt (für Tests austauschbar). */
    public ?SystemStatus $system = null;

    /**
     * Nach einem Update mit neuer Fassung des Verzeichnisses stellt die Basis die Datei einmal um (neue Spalten und Tabellen). Module
     * öffnen sie nur lesend und sähen bis dahin kein Verzeichnis. Je Fassung einmal (gemerkt in den Einstellungen), wirft nie.
     */
    private function verzeichnisUmstellen(): void {
        try {
            if ($this->db->setting('verzeichnis.fassung') === Verzeichnis::UMGESTELLT) return;
            Verzeichnis::stand();
            $this->db->store('verzeichnis.fassung', Verzeichnis::UMGESTELLT);
        } catch (\Throwable) {
            // z. B. Datei gerade gesperrt: beim nächsten Aufruf erneut
        }
    }

    private function start(): Response {
        $this->verzeichnisUmstellen();
        $this->texteAbgleich();
        $uid = (int)$this->session['user_id'];
        (new Zeiten($this->db))->taeglich($this->connections, fn() => $this->zeitenNutzer() !== [], $this->config->practice);
        (new Fristen($this->db))->nachholen($this->connections);
        $admin = (int)$this->session['user_admin'] === 1;
        $module = $meldet = false;
        foreach ($this->users->access($uid) as $id => $_) {
            if ($this->modules->webPath($id) === null) continue;
            $module = true;
            $meldet = $meldet || $this->modules->wantsHints($id);
        }
        // Internetadressen, die Module bisher selbst führten, einmal übernehmen – auch wenn niemand die Praxisdaten öffnet
        try { $netz = new PraxisInternet($this->db); if ($netz->offen()) $netz->uebernehmen($this->ov()->auskunft()); } catch (\Throwable) { /* beim nächsten Mal */ }
        // Morgenübersicht (Wahl des Nutzers 21.12.2026, StartSeite.php): Die Basis zeigt Störungen und wer fehlt, core.js ergänzt die Hinweise der Module
        // aus denselben Abfragen wie für die Zähler der Seitenleiste. Sie ersetzt „Mein Überblick“ und die Liste „Ihre Module“ (steht im Menü).
        $rollen = [];
        $pc = $this->pcId($this->req);
        try { $rollen = array_filter($this->dp()->fuerPc($pc)); } catch (\Throwable) { /* ohne Zuordnung */ }
        $seite = new StartSeite($this->db, (string)$this->session['login'], $admin, $rollen, $this->printers, $this->connections, $this->backup, $this->system);
        $seite->druckplatz = $this->dp();
        $seite->pc = $pc;
        $seite->pcNamen = array_column($this->ap()->liste(), 'name', 'id');
        if ($admin || in_array('zeiten', $this->users->basisRechte($uid), true)) $seite->schliessung = $this->schliessungsstand(new Zeiten($this->db), $uid);
        if ($this->darfHausbesuche()) $seite->hausbesuche = ($this->darfAkte() ? [] : ['druck' => 0]) + Hausbesuche::stand($this->db);
        if ($this->darfPatienten()) $seite->kontaktliste = Kontaktliste::stand($this->db);
        $body = '';
        if (is_file($this->config->dataDir . '/wiederhergestellt') && ($admin || $this->darfRecall())) try { $body = RecallSeite::startHinweis($this->recallBuch(), $admin, (string)$this->session['csrf']); } catch (\Throwable) { /* steht auch auf der Seite Recall */ }
        // Wer für etwas zuständig ist, sieht dessen Listen als Karte – auch ohne das Modul Aufgaben (Zustaendigkeiten)
        try { $this->zst()->einsammeln(); $body .= $this->zst()->karte($uid); } catch (\Throwable) { /* ohne Karte */ }
        $body .= $seite->html($meldet);
        if ($admin) try {
            $platte = ($this->system ?? new SystemStatus())->read()['disk'];
            if ($platte) $this->plattenVerlauf($platte['gesamt'] - $platte['frei']);
        } catch (\Throwable) { /* ohne Messwert kein Verlauf */ }
        if (!$module) $body .= '<section class="card"><p>Für dieses Konto sind noch keine Module freigegeben.'
            . ($admin ? ' Zugang zu Modulen vergeben Sie unter <a href="/verwaltung/benutzer">Benutzer</a>, auch für sich selbst.' : ' Bitte den Admin fragen.') . '</p></section>';
        // Darunter ruhig der Rest: Einrichtung, Praxiskalender, „Team heute“ (für die Praxisleitung) und Neuigkeiten.
        $start = $this->ersteSchritte();
        if ($admin) $body = $this->wartendKarte() . $body;
        $body = (new Sicherheitsupdate($this->updates, $this->store))->karte($admin) . $body;
        $body .= $this->notrufHinweis() . $start . ($admin && $start === '' ? $this->einrichtungKarte() : '') . $this->kalenderKarte($uid)
            // „Team heute“: füllt core.js aus dem Feld „team“ derselben Antworten; Module liefern es nur der Praxisleitung. Ohne Kacheln verborgen.
            . ($meldet ? '<section class="card" id="team-heute" hidden><h2>Team heute <span class="tag">für die Praxisleitung</span></h2><div class="tiles th-kacheln"></div><div class="th-einzel"></div></section>' : '')
            . $this->neuKarte() . $this->tourDaten();
        return Response::html(V::page(StartSeite::gruss((string)($this->session['display'] ?: $this->session['login'])), $body, $this->nav(), $this->config->practice, null, ['breit' => true, 'unter' => $seite->tag()]));
    }

    /** Karte „Einrichtung“ für Admins, solange nötige Schritte offen sind (fertig = keine Karte; die Liste „Ihr Start“ ersetzt sie). */
    private function einrichtungKarte(): string {
        try {
            $sum = $this->ov()->summary();
            if ($sum['done'] >= $sum['total']) return '';
            $pct = (int)round(100 * $sum['done'] / $sum['total']);
            return '<a class="card setup-card" href="/verwaltung/einrichtung"><h2>' . V::heading('Einrichtung') . ' <span class="tag warn">' . ($sum['total'] - $sum['done']) . ' offen</span></h2>'
                . '<progress class="progress" value="' . $pct . '" max="100" aria-label="Fortschritt der Einrichtung">' . $pct . ' %</progress>'
                . '<p class="muted">' . $sum['done'] . ' von ' . $sum['total'] . ' nötigen Schritten erledigt.' . ($sum['next'] !== '' ? ' Als Nächstes: <strong>' . V::h($sum['next']) . '</strong>.' : '') . '</p></a>';
        } catch (\Throwable) {
            return '';   // ohne Überblick keine Karte
        }
    }

    /**
     * Karte „Neu in Praxisherz“ nach einem Update: Hinweise aus core/neuigkeiten.json, die dieses Konto noch nicht als gelesen bestätigt hat
     * (nur zu Modulen, auf die es Zugriff hat). Verschwindet mit „Gelesen“.
     */
    /**
     * Startseite: was der Praxiskalender in nächster Zeit bringt (Wunsch des Nutzers 17.12.2026): „Vertretung für 2 Praxen: noch 9 Tage –
     * Dr. Beispiel (4), Praxis Muster (5)“ und die nächste eigene Schließung. Nur für die kommenden 60 Tage; ohne Einträge keine Karte.
     */
    private function kalenderKarte(int $uid): string {
        try {
            $z = new Zeiten($this->db);
            $heute = Zeiten::heute();
            $bald = Zeiten::plus($heute, 60);
            $recht = in_array('zeiten', $this->users->basisRechte($uid), true);
            $zeilen = '';
            $t = ZeitenSeite::vertretenText($z->vertretenLage());
            if ($t !== null && $t['von'] <= $bald) {
                $zeilen .= '<li><a href="' . ($recht ? '/verwaltung/zeiten?tag=' . $t['von'] : '/verwaltung/zeiten?ansicht=urlaube') . '">' . V::icon('arzt') . '<span>' . V::h($t['text']) . '</span></a><span class="muted">' . V::h($t['wann']) . '</span></li>';
            }
            foreach ($z->ereignisse() as $e) {
                if (!in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) || $e['bis'] < $heute || $e['von'] > $bald) continue;
                $tage = (int)(new \DateTimeImmutable($heute))->diff(new \DateTimeImmutable($e['von']))->days;
                $wann = $e['von'] <= $heute ? 'läuft bis ' . Zeiten::kurz($e['bis']) : ($tage === 1 ? 'morgen' : 'in ' . $tage . ' Tagen');
                $titel = $e['art'] === 'urlaub' && $e['titel'] === '' ? 'Praxisurlaub' : Zeiten::titel($e);
                $zeilen .= '<li><a href="' . ($recht ? '/verwaltung/zeiten?e=' . rawurlencode($e['id']) : '/verwaltung/zeiten?ansicht=urlaube') . '">' . V::icon('st:kalender') . '<span>' . V::h($titel . ' ' . Zeiten::spanne($e['von'], $e['bis'])) . '</span></a><span class="muted">' . V::h($wann) . '</span></li>';
                break;
            }
            $neu = (new Vertretungsanfrage($z, $this->db))->neueAntworten();
            if ($neu > 0 && $recht) $zeilen = '<li><a href="/verwaltung/zeiten?ansicht=vertretung">' . V::icon('mail') . '<span>' . ($neu === 1 ? 'Neue Antwort' : $neu . ' neue Antworten') . ' auf Ihre Vertretungsanfrage</span></a><span class="tag zt-vt">neu</span></li>' . $zeilen;
            return $zeilen === '' ? '' : '<section class="card" id="praxiskalender"><h2>Praxiskalender</h2><ul class="pk-zeilen">' . $zeilen . '</ul></section>';
        } catch (\Throwable) {
            return '';
        }
    }

    private function neuKarte(): string {
        $uid = (int)$this->session['user_id'];
        $neu = new Neuigkeiten($this->config->root . '/neuigkeiten.json');
        if ($neu->stand() === '') return '';
        $punkte = $neu->seit($this->db->setting('neu.gelesen.' . $uid), [...array_map('strval', array_keys($this->users->access($uid))), ...array_map(static fn(string $r): string => 'core:' . $r, $this->users->basisRechte($uid))], (int)$this->session['user_admin'] === 1);
        if (!$punkte) return '';
        $o = '<section class="card" id="was-neu"><div class="neu-kopf"><h2>Neu in Praxisherz</h2><form method="post" action="/neu/gelesen">' . V::csrf($this->session['csrf'])
            . '<button class="secondary small">Gelesen</button></form></div><ul class="neu-liste">';
        foreach ($punkte as $p) {
            $o .= '<li><strong>' . V::h($p['titel']) . '</strong>' . ($p['text'] !== '' ? ' <span>' . V::h($p['text']) . '</span>' : '')
                . ($p['link'] !== '' ? ' <a href="' . V::h($p['link']) . '">Ansehen</a>' : '') . '</li>';
        }
        return $o . '</ul></section>';
    }

    /**
     * Einarbeitungs-Checkliste für neue Konten (Wunsch des Nutzers, 28.11.2026): wenige Schritte, die die Basis selbst prüfen kann, dazu zwei
     * Tipps. Die Karte verschwindet, wenn alles erledigt ist oder die Person sie ausblendet.
     * @return list<array{titel:string,text:string,link:string,fertig:bool}>
     */
    private function ersteSchrittePunkte(): array {
        $uid = (int)$this->session['user_id'];
        $user = $this->users->find($uid);
        $p = [['titel' => 'Ihren Namen prüfen', 'text' => 'So stehen Sie in Listen und an abgehakten Aufgaben.', 'link' => '/konto', 'fertig' => trim((string)($user['display'] ?? '')) !== ''],
            ['titel' => 'E-Mail-Adresse hinterlegen', 'text' => 'Damit können Sie ein vergessenes Passwort selbst neu setzen.', 'link' => '/konto', 'fertig' => $this->users->email($uid) !== '']];
        try {
            if ($this->ap()->liste()) $p[] = ['titel' => 'Diesen PC als Arbeitsplatz erkennen lassen', 'text' => 'Einmal Praxisherz über den Agent öffnen (Aufruf aus T2med oder „Praxisherz öffnen“ am Symbol in der Taskleiste); dann öffnet „Akte“ die Patientenakte am richtigen Bildschirm.', 'link' => '/konto#arbeitsplatz',
                'fertig' => (bool)$this->ap()->fuerBrowser($this->req?->remote ?? '', Arbeitsplaetze::cookieWert($this->req))];
        } catch (\Throwable) { /* ohne Arbeitsplätze kein Punkt */ }
        return $p;
    }

    /**
     * Punkte der Einrichtung für Admins in der Liste „Ihr Start“ (Wahl des Nutzers 19.12.2026: Entwurf C): je Punkt, wozu er nötig ist,
     * was man dafür braucht und wie es geht. Erledigt nach dem tatsächlichen Zustand (wie der Assistent), nie nach Klicks.
     * @return list<array<string,mixed>>
     */
    private function startPunkteAdmin(): array {
        $st = $this->assistentStand();
        $t2med = false;
        try { $t2med = $this->db->setting(self::GDT_GESEHEN) === '1' || ($this->apiFrei() && ($this->con()->status()['t2med'] ?? null) !== null); } catch (\Throwable) { /* ohne Verbindungen offen */ }
        $braucht = false;
        try { $braucht = (bool)$this->modules->starters(); } catch (\Throwable) { /* ohne Module kein Punkt */ }
        $p = [
            ['titel' => 'Praxisname eintragen', 'text' => 'Steht oben links, auf Belegen und Terminzetteln.', 'link' => '/verwaltung/assistent?schritt=1', 'fertig' => $st[1], 'stufe' => 'noetig',
                'wozu' => 'Am Namen erkennen alle, dass sie auf dem richtigen Server sind; Belege und Ausdrucke tragen ihn.', 'brauchen' => 'Nichts weiter · 1 Minute', 'so' => 'Namen eintragen, speichern.'],
            ['titel' => 'Module wählen', 'text' => 'Kasse, Telefon, Dokumente und weitere – nur was Sie nutzen.', 'link' => '/verwaltung/assistent?schritt=3', 'fertig' => $st[3], 'stufe' => 'noetig',
                'wozu' => 'Die Basis allein kann wenig: Jede Aufgabe (kassieren, telefonieren, Post bearbeiten) ist ein Modul. Sie können später jederzeit weitere hinzufügen.', 'brauchen' => 'Internet am Server · je Modul etwa 1 Minute', 'so' => 'Module anhaken, „Gewählte installieren“.'],
            ['titel' => 'Den ersten Praxis-PC verbinden', 'text' => 'Ein kleines Programm richtet den PC in einem Durchgang ein.', 'link' => '/hilfe/arbeitsplatz?einrichten=1', 'fertig' => $st[4], 'stufe' => 'noetig',
                'wozu' => 'Der Praxisherz-Agent macht den Servernamen am PC bekannt, hinterlegt das Zertifikat (sonst warnt der Browser), richtet die Drucker ein und sorgt dafür, dass ein Klick in T2med die richtige Seite öffnet.',
                'brauchen' => 'Adminrechte am PC · etwa 3 Minuten je PC', 'so' => 'Am neuen PC Praxisherz über die IP-Adresse des Servers öffnen, das Paket laden, doppelt anklicken und die Rückfrage von Windows bestätigen. Den Servernamen trägt das Paket selbst ein.'],
        ];
        if ($braucht) $p[] = ['titel' => 'T2med verbinden', 'text' => 'Damit Patient und Akte aus T2med ankommen.', 'link' => '/verwaltung/t2med?reiter=gdt', 'fertig' => $t2med, 'stufe' => 'noetig',
            'wozu' => 'Ohne Verbindung kennt Praxisherz keinen Patienten aus T2med und kann nichts in die Akte schreiben (Zahlung, unterschriebenes Dokument, Befund).',
            'brauchen' => 'Einen verbundenen Praxis-PC und Administratorrechte in T2med · etwa 10 Minuten', 'so' => 'Gerätedateien herunterladen, in T2med importieren und ein Modul einmal aus der Akte eines Testpatienten öffnen. Danach ist dieser Punkt erledigt.'];
        if ($this->firewall) $p[] = ['titel' => 'Firewall einschalten', 'text' => 'Nur Ihr Praxisnetz erreicht den Server.', 'link' => '/verwaltung/sicherheit?bereich=firewall', 'fertig' => $this->firewall->status()['state'] === 'active', 'stufe' => 'noetig',
            'wozu' => 'Neue Server schalten die Firewall bei der Installation ein. Hier ist sie aus: Der Server nimmt Verbindungen aus jedem Netz an, das ihn erreicht. Hier liegen Patientendaten.',
            'brauchen' => 'Nichts weiter · 1 Minute', 'so' => '„Firewall einschalten“ wählen und innerhalb von 2 Minuten bestätigen. Klappt etwas nicht, nimmt der Server die Regeln von selbst zurück.'];
        $p[] = ['titel' => 'Datensicherung einrichten', 'text' => 'Sichert jede Nacht von selbst.', 'link' => '/verwaltung/sicherung', 'fertig' => $st[5], 'stufe' => 'noetig',
            'wozu' => 'Ohne Sicherung sind bei einem Defekt des Servers alle Daten verloren – Rechnungen, Dokumente, Einstellungen.', 'brauchen' => 'Ein Ziel außerhalb des Servers (Netzlaufwerk oder Onlinespeicher) und einen Drucker für das Passwortblatt · etwa 10 Minuten',
            'so' => 'Ziel wählen, Passwortblatt ausdrucken und sicher verwahren, erste Sicherung starten.'];
        $p[] = ['titel' => 'Konten für das Team anlegen', 'text' => 'Jede Person meldet sich mit eigenem Namen an.', 'link' => '/verwaltung/assistent?schritt=2', 'fertig' => $st[2], 'stufe' => 'empfohlen',
            'wozu' => 'Mit eigenen Konten sehen Sie, wer was erledigt hat, und jede Person bekommt nur die Rechte, die sie braucht. Ein gemeinsames Konto für alle ist nicht vorgesehen.',
            'brauchen' => 'Namen der Mitarbeitenden · 1 Minute je Konto', 'so' => 'Anmeldename und Namen eintragen, Gruppe wählen; das Passwort wählt die Person selbst über einen einmaligen Link.'];
        return $p;
    }

    /** Schritte der Einführungstour (Entwurf A: Sprechblasen auf der echten Oberfläche); `ziel` = CSS-Auswahl, '' = mittig. Fehlt das Ziel, entfällt der Schritt. */
    private function tourSchritte(bool $admin): array {
        $t = [
            ['ziel' => '', 'titel' => 'Willkommen bei Praxisherz', 'text' => 'Diese kurze Tour zeigt in einer Minute, wo was liegt. Sie können sie jederzeit beenden und später über die Suche („Tour“) wieder starten.'],
            ['ziel' => '#heute', 'titel' => 'Ihr Tag auf einen Blick', 'text' => 'Was jetzt wichtig ist, wer heute fehlt und was für Sie zu tun ist. Ein Klick auf eine Zeile führt direkt dorthin; ist nichts offen, steht „Alles erledigt“ da.'],
            ['ziel' => '[data-menu="anwendungen"]', 'titel' => 'Anwendungen: die tägliche Arbeit', 'text' => 'Hier stehen die Module, zum Beispiel Kasse, Telefon oder Dokumente. Eine Zahl daneben heißt: Dort wartet etwas auf Sie. Die Reihenfolge ändern Sie durch Ziehen.'],
            ['ziel' => 'details[data-menu="praxis"]', 'titel' => 'Praxis: was sich öfter ändert', 'text' => 'Zum Beispiel Öffnungszeiten und Urlaube, das Verzeichnis der Patienten und die Texte für Nachrichten.'],
        ];
        if ($admin) $t[] = ['ziel' => 'a[data-menu-zeigen="einrichtung"]', 'titel' => 'Einrichtung: einmal einstellen', 'text' => 'Ein Klick zeigt hier die Seiten der Einrichtung: Praxisdaten, Benutzer, Arbeitsplätze (die PCs), Drucker, T2med, Datensicherung, Updates und Module. „← Alle Anwendungen“ führt zurück. Nötig zum Start: ein eigenes Konto für jede Person.'];
        $t[] = ['ziel' => '#menu-suche', 'titel' => 'Suche: der schnellste Weg', 'text' => 'Tippen Sie, was Sie suchen – ' . ($this->darfPatienten() ? 'einen Patienten, ' : '') . 'eine Seite oder eine Einstellung, zum Beispiel „Urlaub“ oder „Drucker“. Mit Strg + K springen Sie von überall hierher.'];
        $t[] = ['ziel' => 'a.side-person', 'titel' => 'Mein Konto', 'text' => 'Ihr Name, Passwort, E-Mail-Adresse und Ihre Farbe. Hier melden Sie sich auch ab.'];
        $t[] = ['ziel' => 'a.wechsel', 'titel' => 'Benutzer wechseln', 'text' => 'Übergibt den PC an die nächste Person, ohne etwas zu schließen. So arbeitet jede Person unter ihrem eigenen Namen.'];
        $t[] = ['ziel' => '#erste-schritte', 'titel' => 'Ihr Start: was noch zu tun ist', 'text' => $admin ? 'Diese Liste zeigt die nötigen Einrichtungen. Jede Zeile erklärt unter „Wozu?“, warum sie nötig ist und was Sie dafür brauchen; „Einrichten“ führt direkt hin. Erledigtes hakt Praxisherz selbst ab.'
            : 'Diese Liste zeigt, was Sie für sich noch einstellen sollten. Erledigtes hakt Praxisherz selbst ab.'];
        return $t;
    }

    /** Daten der Tour für core.js (Startseite). Von selbst angeboten wird sie, solange die Person sie nicht gesehen hat, oder mit ?tour=1. */
    private function tourDaten(): string {
        $uid = (int)$this->session['user_id'];
        $auto = $this->db->setting('tour.gesehen.' . $uid) !== '1' || ($this->req?->query['tour'] ?? '') === '1';
        $json = json_encode($this->tourSchritte((int)$this->session['user_admin'] === 1), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        return '<script type="application/json" id="ph-tour"' . ($auto ? ' data-auto="1"' : '') . '>' . $json . '</script>'
            . '<form method="post" action="/tour/gesehen" id="ph-tour-form" hidden>' . V::csrf($this->session['csrf']) . '</form>';
    }

    private function tourGesehen(): Response {
        $this->db->store('tour.gesehen.' . (int)$this->session['user_id'], '1');
        return new Response(204, '');
    }

    /** Liste „Ihr Start mit Praxisherz“ (Entwurf C): Einrichtung für Admins, darunter die eigenen ersten Schritte; jede offene Zeile erklärt sich. */
    private function ersteSchritte(): string {
        $uid = (int)$this->session['user_id'];
        if ($this->db->setting('einarbeitung.aus.' . $uid) === '1') return '';
        $admin = (int)$this->session['user_admin'] === 1;
        $punkte = [];
        if ($admin) { try { $punkte = $this->startPunkteAdmin(); } catch (\Throwable) { $punkte = []; } }
        $punkte = array_merge($punkte, $this->ersteSchrittePunkte());
        $offen = count(array_filter($punkte, fn($x) => !$x['fertig']));
        if ($offen === 0) return '';
        $fertig = count($punkte) - $offen;
        $o = '<section class="card" id="erste-schritte"><div class="neu-kopf"><h2>Ihr Start mit Praxisherz <span class="tag">noch ' . $offen . '</span></h2><div class="es-knoepfe">'
            . '<button type="button" class="secondary small" data-tour-start hidden>Kurze Tour</button>'
            . '<form method="post" action="/erste-schritte/ausblenden">' . V::csrf($this->session['csrf']) . '<button class="secondary small">Ausblenden</button></form></div></div>'
            . '<progress class="progress" value="' . (int)round(100 * $fertig / count($punkte)) . '" max="100" aria-label="Fortschritt">' . $fertig . ' von ' . count($punkte) . '</progress><ul class="es-liste">';
        $mehr = '';
        if ($admin) { try { $sum = $this->ov()->summary(); $n = $sum['total'] - $sum['done']; $mehr = $n ? ': dort ' . ($n === 1 ? 'ist noch 1 nötiger Schritt' : 'sind noch ' . $n . ' nötige Schritte') . ' offen' : ''; } catch (\Throwable) { /* ohne Zahl */ } }
        $gruen = false;
        $auf = true;   // die erste offene Zeile mit Erklärung ist aufgeklappt
        foreach ($punkte as $x) {
            $stufe = (string)($x['stufe'] ?? '');
            $marke = $x['fertig'] ? '' : ($stufe === 'noetig' ? ' <span class="tag err">nötig</span>' : ($stufe === 'empfohlen' ? ' <span class="tag warn">empfohlen</span>' : ''));
            $wozu = '';
            if (!$x['fertig'] && isset($x['wozu'])) {
                $wozu = '<details class="es-wozu"' . ($auf ? ' open' : '') . '><summary>Wozu?</summary><dl><dt>Wozu</dt><dd>' . V::h($x['wozu']) . '</dd><dt>Sie brauchen</dt><dd>' . V::h($x['brauchen']) . '</dd><dt>So geht es</dt><dd>' . V::h($x['so']) . '</dd></dl></details>';
                $auf = false;
            }
            $erste = !$x['fertig'] && !$gruen;   // grün ist nur der nächste Schritt
            $gruen = $gruen || $erste;
            $o .= '<li class="' . ($x['fertig'] ? 'fertig' : 'offen') . '"><span class="es-box" aria-hidden="true">' . ($x['fertig'] ? '✓' : '') . '</span><span><strong>' . V::h($x['titel']) . '</strong>' . $marke . ' <small class="muted">' . V::h($x['text']) . '</small>' . $wozu . '</span>'
                . ($x['fertig'] ? '' : '<a class="button small ' . ($erste ? 'primary' : 'secondary') . '" href="' . V::h($x['link']) . '">' . ($stufe !== '' ? 'Einrichten' : 'Öffnen') . '</a>') . '</li>';
        }
        return $o . '</ul>' . ($admin ? '<p class="muted es-tipps">Jeder Schritt mit Bildern: <a href="/hilfe/installation">Praxisherz installieren – Schritt für Schritt</a>. Alles Weitere (Kartenleser, Firewall, zweiter Admin …) steht unter <a href="/verwaltung/einrichtung">Einrichtung</a>' . V::h($mehr) . '.</p>' : '') . '</section>';
    }

    private function ersteSchritteAus(): Response {
        $this->db->store('einarbeitung.aus.' . (int)$this->session['user_id'], '1');
        $this->flash('Ausgeblendet. Alles davon finden Sie weiter unter „Mein Konto“.');
        return Response::redirect('/');
    }

    private function neuGelesen(): Response {
        $stand = (new Neuigkeiten($this->config->root . '/neuigkeiten.json'))->stand();
        if ($stand !== '') $this->db->store('neu.gelesen.' . (int)$this->session['user_id'], $stand);
        $this->flash('Als gelesen gemerkt. Die Hinweise erscheinen erst nach dem nächsten Update wieder.');
        return Response::redirect('/');
    }

    private function tile(string $icon, string $label, string $value, string $sub = '', string $level = 'ok', ?int $percent = null, string $extra = '', string $href = ''): string {
        $val = '<strong class="t-val">' . V::h($value) . '</strong>';
        return '<div class="tile ' . $level . '"><span class="t-ico">' . V::icon($icon) . '</span><div class="t-body"><span class="t-label">' . V::h($label) . '</span>'
            . ($href !== '' ? '<a href="' . V::h($href) . '">' . $val . '</a>' : $val)
            . ($sub !== '' ? '<small class="muted">' . V::h($sub) . '</small>' : '')
            . ($percent !== null ? '<progress class="progress" value="' . $percent . '" max="100" aria-label="' . V::h($label) . '">' . $percent . ' %</progress>' : '') . '</div>' . $extra . '</div>';
    }

    /** Belegung einmal je Tag merken (Grundlage der Hochrechnung); auch beim Öffnen der Startseite, damit der Verlauf ohne Besuch der Serverseite wächst. */
    private function plattenVerlauf(float $belegt): array {
        $alt = json_decode((string)$this->db->setting('system.verlauf'), true);
        $punkte = SystemStatus::verlaufErgaenzen(is_array($alt) ? $alt : [], $belegt, time());
        // Derselbe Tag und kaum anders (unter 100 MB): nicht bei jedem Seitenaufruf neu schreiben
        $a = is_array($alt) ? end($alt) : false; $n = end($punkte);
        if (is_array($a) && count($alt) === count($punkte) && ($a[0] ?? 0) === $n[0] && abs((float)($a[1] ?? 0) - $n[1]) < 1e8) return $punkte;
        if ($punkte !== $alt) $this->db->store('system.verlauf', json_encode($punkte, JSON_THROW_ON_ERROR));
        return $punkte;
    }

    /** Festplatte als breite Kachel: Balken für heute und – schraffiert – für die Hochrechnung in einem Jahr (Verlauf wird einmal je Tag gemerkt). */
    private function diskTile(float $frei, float $gesamt): string {
        $belegt = $gesamt - $frei;
        $used = (int)round(100 * $belegt / $gesamt);
        $prog = null;
        try { $prog = SystemStatus::prognose($this->plattenVerlauf($belegt), $frei, time()); } catch (\Throwable) { /* ohne Hochrechnung */ }
        $zukunft = $prog !== null && $prog['pro_jahr'] > 0 ? min(100 - $used, (int)round(100 * $prog['pro_jahr'] / $gesamt)) : 0;
        $level = $used >= 95 || SystemStatus::knapp($frei, $gesamt) ? 'bad' : ($used >= 85 ? 'warn' : 'ok');
        if ($prog === null) $text = 'Hochrechnung folgt: Der Zuwachs wird täglich gemessen und nach einigen Tagen berechnet.';
        elseif ($prog['pro_jahr'] <= 0) $text = 'Kein Zuwachs messbar (Verlauf über ' . $prog['tage'] . ' Tage).';
        else {
            $rest = $prog['monate_rest'];
            $text = 'Zuwachs etwa ' . SystemStatus::bytes($prog['pro_monat']) . ' pro Monat, gemessen über ' . $prog['tage'] . ' Tage. In 12 Monaten etwa ' . SystemStatus::bytes($belegt + $prog['pro_jahr']) . ' belegt'
                . ($rest !== null && $rest < 120 ? ($rest >= 24 ? ', der Platz reicht noch rund ' . (int)round($rest / 12) . ' Jahre' : ', der Platz reicht noch rund ' . max(1, (int)round($rest)) . ' Monate') : '') . '.';
        }
        return '<div class="tile wide ' . $level . '"><span class="t-ico">' . V::icon('st:disk') . '</span><div class="t-body"><span class="t-label">Festplatte</span><strong class="t-val">' . $used . ' % belegt, ' . V::h(SystemStatus::bytes($frei)) . ' frei</strong>'
            . '<div class="dbar" role="img" aria-label="Festplatte ' . $used . ' % belegt' . ($zukunft ? ', in 12 Monaten etwa ' . ($used + $zukunft) . ' %' : '') . '"><span class="dnow" data-breite="' . $used . '"></span>' . ($zukunft ? '<span class="dnext" data-links="' . $used . '" data-breite="' . $zukunft . '"></span>' : '') . '</div>'
            . '<div class="dkey"><span>heute ' . V::h(SystemStatus::bytes($belegt)) . '</span>' . ($zukunft ? '<span>in 12 Monaten etwa ' . V::h(SystemStatus::bytes($belegt + $prog['pro_jahr'])) . ' (' . ($used + $zukunft) . ' %)</span>' : '') . '<span>' . V::h(SystemStatus::bytes($gesamt)) . '</span></div>'
            . '<small class="muted">' . V::h($text) . '</small></div></div>';
    }

    /** Kacheln für den Server-Zustand und ob gerade eine Abfrage läuft. @return array{0:string,1:bool} */
    private function statusTiles(): array {
        $sys = ($this->system ?? new SystemStatus())->read();
        $grp = ['Server' => '', 'Betrieb' => '', 'Dienste' => ''];
        $lvl = fn(int $u): string => $u >= 95 ? 'bad' : ($u >= 85 ? 'warn' : 'ok');
        if ($sys['cpu']) {
            $p = $sys['cpu']['prozent'];
            $grp['Server'] .= $this->tile('st:cpu', 'Prozessor', $p . ' % ausgelastet', 'Last ' . number_format($sys['cpu']['last'], 2, ',', '') . ' bei ' . $sys['cpu']['kerne'] . ($sys['cpu']['kerne'] === 1 ? ' Kern' : ' Kernen') . ' (Minutenmittel)', $lvl($p), $p);
        }
        if ($sys['ram']) {
            $used = (int)round(100 * (1 - $sys['ram']['frei'] / $sys['ram']['gesamt']));
            $grp['Server'] .= $this->tile('st:ram', 'Arbeitsspeicher', $used . ' % belegt', SystemStatus::bytes($sys['ram']['gesamt'] - $sys['ram']['frei']) . ' von ' . SystemStatus::bytes($sys['ram']['gesamt']) . ', ' . SystemStatus::bytes($sys['ram']['frei']) . ' verfügbar', $lvl($used), $used);
        }
        if ($sys['disk']) $grp['Server'] .= $this->diskTile($sys['disk']['frei'], $sys['disk']['gesamt']);
        if ($sys['temp'] !== null) $grp['Server'] .= $this->tile('st:temp', 'Temperatur', number_format($sys['temp'], 0, ',', '') . ' °C', 'höchster Messwert', $sys['temp'] >= 85 ? 'bad' : ($sys['temp'] >= 75 ? 'warn' : 'ok'));
        if ($sys['laufzeit'] !== null) $grp['Betrieb'] .= $this->tile('st:zeit', 'Läuft seit', SystemStatus::dauer($sys['laufzeit']), 'seit dem letzten Neustart');
        if ($this->backup) try {
            $b = $this->backup->status();
            $l = $b['letzte_sicherung'];
            if (!$b['eingerichtet']) $grp['Betrieb'] .= $this->tile('st:backup', 'Letzte Sicherung', 'nicht eingerichtet', 'Ohne Sicherung gehen Daten bei einem Ausfall verloren.', 'warn', null, '', '/verwaltung/sicherung');
            elseif (!$l) $grp['Betrieb'] .= $this->tile('st:backup', 'Letzte Sicherung', 'noch keine', 'Die erste Sicherung steht noch aus.', 'warn', null, '', '/verwaltung/sicherung');
            else {
                $alt = time() - (int)($l['zeit'] ?? 0);
                $ok = ($l['ok'] ?? false) === true;
                $grp['Betrieb'] .= $this->tile('st:backup', 'Letzte Sicherung', V::date((int)($l['zeit'] ?? 0)), $ok ? ($alt > 3 * 86400 ? 'Älter als drei Tage' : 'in Ordnung') : 'Fehlgeschlagen', !$ok ? 'bad' : ($alt > 3 * 86400 ? 'warn' : 'ok'), null, '', '/verwaltung/sicherung');
            }
        } catch (\Throwable) {
        }
        $pending = false;
        if ($this->connections) try {
            $st = $this->connections->status();
            $pending = (bool)$st['pending'];
            $niedrig = $this->connections->guthabenNiedrig($st);
            foreach (['letterxpress' => ['st:post', 'Guthaben Letterxpress', 'Brief-Versand'], 'sms' => ['st:sms', 'Guthaben seven.io', 'SMS-Versand']] as $key => [$icon, $label, $sub]) {
                if (empty($st[$key])) continue;
                $g = $st['guthaben'][$key] ?? null;
                $wert = is_array($g) && isset($g['wert']) && is_numeric($g['wert']) ? (float)$g['wert'] : null;
                $knopf = '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('pruefen', ['art' => 'guthaben', 'id' => $key === 'sms' ? 'sms' : '', 'zurueck' => 'server'])
                    . '<button class="icon-btn" title="Guthaben jetzt abfragen" aria-label="' . V::h($label) . ' aktualisieren"' . ($pending ? ' disabled' : '') . '>' . V::icon('st:aktualisieren') . '</button></form>';
                $grp['Dienste'] .= $this->tile($icon, $label, $wert !== null ? number_format($wert, 2, ',', '.') . ' €' : ($g ? 'unbekannt' : 'noch nicht abgefragt'),
                    $pending ? 'wird abgefragt …' : (isset($niedrig[$key]) ? 'unter ' . $niedrig[$key]['schwelle'] . ' € – bitte aufladen' : ($g ? $sub . ', abgefragt ' . V::date((int)($g['zeit'] ?? 0)) : $sub . ': mit dem Pfeil abfragen')),
                    isset($niedrig[$key]) ? 'bad' : ($wert !== null && $wert < 5 ? 'warn' : 'ok'), null, $knopf);
            }
        } catch (\Throwable) {
        }
        $t = '';
        foreach ($grp as $title => $tiles) if ($tiles !== '') $t .= '<h3 class="tiles-title">' . V::h($title) . '</h3><div class="tiles">' . $tiles . '</div>';
        return [$t, $pending];
    }

    /** Ist der E-Mail-Versand von Praxisherz eingerichtet? Ohne ihn gibt es weder Bestätigung noch „Passwort vergessen“. */
    private function mailReady(): bool {
        try { return $this->connections !== null && $this->connections->status()['mail'] !== null; } catch (Problem) { return false; }
    }

    private function forgotPage(?string $notice = null, ?string $error = null): Response {
        $body = V::error($error) . V::notice($notice)
            . ($notice ? '' : '<form method="post" action="/passwort-vergessen" class="box">'
                . '<p>Geben Sie die E-Mail-Adresse ein, die Sie unter „Mein Konto“ bestätigt haben. Dorthin schicken wir einen Link, mit dem Sie ein neues Passwort festlegen. Der Link gilt 3 Tage und nur einmal.</p>'
                . V::input('email', 'E-Mail-Adresse', 'email', '', 'autocomplete="email" maxlength="254" required autofocus') . '<button>Link schicken</button></form>')
            . '<p><a href="/anmelden">Zurück zur Anmeldung</a></p>';
        return Response::html(V::page('Passwort vergessen', $body, null, $this->config->practice), $error ? 429 : 200);
    }

    private function forgot(Request $r): Response {
        try {
            if (!$this->mailReady()) throw new Problem('Der E-Mail-Versand ist auf diesem Server nicht eingerichtet. Bitte einen Admin um einen Einrichtungslink bitten.', 503);
            $this->auth->throttle->check('reset');
            $this->auth->throttle->fail('reset', 5);   // jede Anfrage zählt: so lässt sich niemand mit Mails überfluten
            $user = $this->users->byEmail($r->field('email', 254));
            // Immer dieselbe Antwort, damit sich nicht erraten lässt, welche Adressen es gibt. Admin-Konten (App-Pflicht) nur über die Konsole.
            if ($user && (int)$user['active'] === 1 && !$this->users->needsOtp($user)) {
                $url = 'https://' . $this->config->hostnames[0] . '/einrichten?t=' . $this->users->setupToken((int)$user['id']);
                $this->con()->sendMail($this->users->email((int)$user['id']), 'Praxisherz: Passwort neu festlegen',
                    "Guten Tag " . ($user['display'] ?: $user['login']) . ",\n\nüber diesen Link legen Sie ein neues Passwort fest (3 Tage gültig, nur einmal verwendbar):\n\n" . $url
                    . "\n\nWar das nicht Ihre Anfrage, können Sie diese Nachricht ignorieren. Ihr Passwort bleibt, solange Sie den Link nicht verwenden.\n");
                $this->audit->write($user['login'], 'passwort-link-per-mail');
            }
        } catch (Problem $e) {
            if ($e->http === 429 || $e->http === 503) return $this->forgotPage(null, $e->getMessage());
            throw $e;
        }
        return $this->forgotPage('Wenn zu dieser Adresse ein Konto gehört, ist ein Link unterwegs. Bitte auch im Spam-Ordner nachsehen.');
    }

    private function saveEmail(Request $r): Response {
        $uid = (int)$this->session['user_id'];
        $user = $this->users->find($uid);
        try {
            if (!$this->auth->confirmedRecently($this->session)) return $this->needConfirm('/konto');
            $address = trim($r->field('email', 254));
            if ($address === '') {
                $this->users->emailRemove($uid);
                $notice = 'E-Mail-Adresse entfernt.';
            } else {
                if (!$this->mailReady()) throw new Problem('Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail). Ohne ihn lässt sich die Adresse nicht bestätigen.', 409);
                $code = $this->users->emailStart($uid, $address);
                $this->con()->sendMail($address, 'Praxisherz: E-Mail-Adresse bestätigen', "Guten Tag " . ($user['display'] ?: $user['login']) . ",\n\nIhr Bestätigungscode für diese Adresse (1 Stunde gültig):\n\n" . $code
                    . "\n\nGib ihn in Praxisherz unter „Mein Konto → E-Mail-Adresse“ ein. Sie müssen dazu angemeldet sein.\n\nWar das nicht Ihre Anfrage, können Sie diese Nachricht ignorieren.\n");
                $notice = 'Bestätigungscode an ' . $address . ' geschickt. Gib ihn unten ein, dann gilt die Adresse.';
            }
        } catch (Problem $e) {
            return $this->account($e->getMessage());
        }
        $this->audit->write($user['login'], 'email-geaendert');
        $this->personenNeu();
        return $this->account(null, $notice);
    }

    /** Handynummer des eigenen Kontos (Mein Konto); Module mit `personen = "kontakt"` (Personal) übernehmen sie. */
    private function saveHandy(Request $r): Response {
        $uid = (int)$this->session['user_id'];
        try {
            if (!$this->auth->confirmedRecently($this->session)) return $this->needConfirm('/konto');
            $nr = $this->users->handySetzen($uid, $r->field('handy', 40));
        } catch (Problem $e) {
            return $this->account($e->getMessage());
        }
        $this->audit->write((string)$this->session['login'], 'handy-geaendert');
        $this->personenNeu();
        return $this->account(null, $nr === '' ? 'Handynummer entfernt.' : 'Handynummer gespeichert.');
    }

    /** Zwischengespeicherte Personenlisten der Module verwerfen (nach einer Änderung an E-Mail-Adresse oder Handynummer). */
    private function personenNeu(): void {
        $this->db->fluechtig->verwerfen('personen.');
        $this->db->query("DELETE FROM settings WHERE key LIKE 'personen.%' AND key != 'personen.key'");   // bis Update 493 standen sie dort
    }

    private function confirmEmail(Request $r): Response {
        $uid = (int)$this->session['user_id'];
        $address = $this->users->emailConfirm($uid, $r->field('code', 40));
        if ($address === null) return $this->account('Der Code stimmt nicht oder ist abgelaufen (fünf Versuche, eine Stunde). Bitte die Adresse oben noch einmal eintragen, dann kommt ein neuer Code.');
        $this->audit->write((string)$this->session['login'], 'email-bestaetigt');
        $this->personenNeu();
        return $this->account(null, 'E-Mail-Adresse ' . $address . ' bestätigt.');
    }

    private function account(?string $error = null, ?string $notice = null): Response {
        $uid = (int)$this->session['user_id'];
        $user = $this->users->find($uid);
        $csrf = V::csrf($this->session['csrf']);
        $devices = '';
        foreach ($this->auth->devices($uid, $this->token) as $d) {
            $devices .= '<tr><td>' . V::h($d['label']) . ($d['current'] ? ' (dieses Gerät)' : '') . '</td><td>' . V::date($d['last_used']) . '</td><td>'
                . '<form method="post" action="/konto/geraete">' . $csrf . '<input type="hidden" name="id" value="' . V::h($d['id']) . '"><button class="link">Abmelden</button></form></td></tr>';
        }
        $keys = '';
        if ($this->passkeys) foreach ($this->passkeys->list($uid) as $k) {
            $keys .= '<tr><td>' . V::h($k['label']) . ($k['synced'] ? ' <span class="tag">synchronisiert</span>' : '') . '</td><td>' . V::date($k['last_used']) . '</td><td>'
                . '<form method="post" action="/konto/passkey/entfernen">' . $csrf . '<input type="hidden" name="id" value="' . V::h($k['id']) . '"><button class="link" data-loeschen="Diesen Passkey entfernen?">Entfernen</button></form></td></tr>';
        }
        $otp = $this->users->hasOtp($user);
        $mail = $this->users->email($uid);
        $pending = $this->users->emailPending($uid);
        $roles = $this->users->roles($uid);
        $chips = ((int)$user['admin'] === 1 ? '<span class="tag rollentag">' . V::role('Admin') . 'Basis-Admin</span>' : '')
            . implode('', array_map(fn($n) => '<span class="tag rollentag">' . V::role($n) . V::h($n) . '</span>', $roles));
        $name = (string)($user['display'] ?: $user['login']);
        $needsOtp = $this->users->needsOtp($user);
        $phone = $this->phoneOf($uid);
        $meine = $this->users->farbe($uid);
        $wahl = '';
        foreach (Users::FARBEN as $nr => $fname) $wahl .= '<button class="farbwahl pf-' . $nr . ($nr === $meine ? ' gew' : '') . '" name="farbe" value="' . $nr . '" title="' . V::h($fname) . '" aria-label="' . V::h($fname . ($nr === $meine ? ' (gewählt)' : '')) . '"' . ($nr === $meine ? ' aria-pressed="true"' : '') . '></button>';
        // Klick auf den Avatar klappt die Farbwahl auf (kein eigener Bereich mehr; Wunsch des Nutzers)
        $avatarWahl = '<details class="avatar-farbe" id="k-farbe"><summary title="Meine Farbe ändern" aria-label="Meine Farbe ändern (jetzt ' . V::h(Users::FARBEN[$meine]) . ')">' . V::avatar($name, $roles, (int)$user['admin'] === 1, false, $meine) . '</summary>'
            . '<div class="avatar-farbe-wahl"><strong>Meine Farbe</strong><p class="muted small">In dieser Farbe erscheinen Ihr Avatar und der Kopf der Seitenleiste – so sieht man sofort, wer angemeldet ist.</p>'
            . '<form method="post" action="/konto/farbe" class="farbwahl-reihe">' . $csrf . $wahl . '</form></div></details>';
        // Profil mit änderbarem Anzeigenamen (der Benutzername zum Anmelden bleibt)
        $profil = '<section class="card konto"><div class="profil">' . $avatarWahl . '<div class="profil-text">'
            . '<details class="name-edit"><summary><strong class="name-anzeige">' . V::h($name) . '</strong><span class="stift" title="Namen ändern" role="img" aria-label="Namen ändern"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4l10.5 -10.5a2.828 2.828 0 1 0 -4 -4l-10.5 10.5v4"/><path d="M13.5 6.5l4 4"/></svg></span></summary>'
            . '<form method="post" action="/konto/name" class="name-form">' . $csrf . '<label class="sr-only" for="k-name">Anzeigename</label>'
            . '<input id="k-name" name="display" value="' . V::h((string)$user['display']) . '" maxlength="80" placeholder="' . V::h((string)$user['login']) . '" autocomplete="name"><button class="secondary">Speichern</button></form></details>'
            . '<div class="muted small">Benutzername ' . V::h($user['login']) . ($mail !== '' ? ' · ' . V::h($mail) : '') . '</div>'
            . ($chips !== '' ? '<div class="rollen-zeile">' . $chips . '</div>' : '<div class="muted small">Keine Gruppe zugewiesen</div>') . '</div></div></section>';
        $anker = ['E-Mail-Adresse' => 'k-email', 'Handynummer' => 'k-handy', 'Passwort ändern' => 'k-passwort', 'Authenticator-App' => 'k-otp', 'Passkeys' => 'k-passkeys', 'Gemerkte Geräte' => 'k-geraete'];
        $fold = static fn(string $title, string $tag, string $inner, bool $open = false): string => '<details class="fold"' . (isset($anker[$title]) ? ' id="' . $anker[$title] . '"' : '') . ($open ? ' open' : '') . '><summary><h2>' . $title . '</h2>' . $tag . '</summary><div class="fold-body">' . $inner . '</div></details>';
        $ok = static fn(bool $good, string $yes, string $no): string => '<span class="tag ' . ($good ? 'ok' : ($no === 'wartet auf Bestätigung' ? 'warn' : 'opt')) . ' fold-status">' . V::h($good ? $yes : $no) . '</span>';
        $folds = $fold('E-Mail-Adresse', $ok($mail !== '', 'bestätigt', $pending !== '' ? 'wartet auf Bestätigung' : 'nicht hinterlegt'),
            '<p class="muted">Mit einer bestätigten Adresse können Sie sich auf der Anmeldeseite selbst einen Link zum Neusetzen des Passworts schicken lassen'
            . ($needsOtp ? ' (für Admin-Konten mit Authenticator-App gilt das nicht: sie werden an der Server-Konsole zurückgesetzt)' : '') . '.'
            . ($this->mailReady() ? '' : ' <strong>Der E-Mail-Versand ist noch nicht eingerichtet</strong> (Einrichtung → Verbindungen → E-Mail).') . '</p>'
            . ($pending !== '' ? '<p class="notice">Wartet auf Bestätigung: ' . V::h($pending) . '. Den Code aus der E-Mail hier eingeben.</p><form method="post" action="/konto/email-code" class="box">' . $csrf
                . V::input('code', 'Bestätigungscode (z. B. 1234-5678-9012-3456)', 'text', '', 'inputmode="numeric" autocomplete="one-time-code" maxlength="24" required placeholder="0000-0000-0000-0000"') . '<button>Code bestätigen</button></form>' : '')
            . '<form method="post" action="/konto/email" class="box">' . $csrf . V::input('email', 'E-Mail-Adresse (leer lassen zum Entfernen)', 'email', $mail !== '' ? $mail : $pending, 'maxlength="254" autocomplete="email" placeholder="name@praxis.de"')
            . '<button>Bestätigungscode schicken</button></form>', $pending !== '');
        $handy = $this->users->handy($uid);
        $folds .= $fold('Handynummer', $ok($handy !== '', 'hinterlegt', 'nicht hinterlegt'),
            '<p class="muted">Unter dieser Nummer erreicht Sie die Praxis. E-Mail-Adresse und Handynummer pflegen Sie nur hier; Ihre Personalakte (Modul Personal) übernimmt beide von selbst.</p>'
            . ($needsOtp ? '<p class="muted">An diese Nummer geht auch der SMS-Code, wenn Sie die Authenticator-App nicht dabeihaben (nur wenn SMS eingerichtet ist: Einrichtung → Verbindungen → SMS).'
                . ($handy !== '' && $phone === '' ? ' <strong>Für den SMS-Code bitte eine Handynummer in der Form 01701234567 oder +491701234567 eintragen.</strong>' : '') . '</p>' : '')
            . '<form method="post" action="/konto/handy" class="box">' . $csrf . V::input('handy', 'Handynummer (leer lassen zum Entfernen)', 'tel', $handy, 'maxlength="40" autocomplete="tel" placeholder="0151 23456789"')
            . '<button>Speichern</button></form>');
        $folds .= $fold('Passwort ändern', '', '<form method="post" action="/konto/passwort" class="box">' . $csrf
            . V::input('current', 'Bisheriges Passwort', 'password', '', 'autocomplete="current-password" required')
            . V::input('password', 'Neues Passwort', 'password', '', 'autocomplete="new-password" required ' . $this->passwordAttrs((string)($this->session['login'] ?? '')))
            . V::input('password2', 'Neues Passwort wiederholen', 'password', '', 'autocomplete="new-password" required')
            . '<button>Ändern</button></form>');
        $folds .= $fold('Authenticator-App', $otp ? $ok(true, 'eingerichtet', '') : ($needsOtp ? '<span class="tag err fold-status">dringend empfohlen</span>' : $ok(false, '', 'nicht eingerichtet')),
            '<p>' . ($otp ? 'Eingerichtet. Übrige Wiederherstellungscodes: ' . $this->users->recoveryLeft($uid) . '.'
                : 'Nicht eingerichtet' . ($needsOtp ? ($this->users->otpPflichtAn() ? ' (für Admins Pflicht).' : '. <strong>Für Admin-Konten dringend empfohlen:</strong> Ohne App genügt das Passwort, um die Praxis-Software zu verwalten.') : '.')) . '</p>'
            . '<p><a class="button" href="/konto/otp">' . ($otp ? 'Neu einrichten' : 'Einrichten') . '</a></p>'
            . ($otp ? '<form method="post" action="/konto/codes">' . $csrf . '<button class="secondary">Neue Wiederherstellungscodes erzeugen</button></form>' : ''), $needsOtp && !$otp);
        if ($this->passkeys) $folds .= $fold('Passkeys', $ok($keys !== '', 'eingerichtet', 'nicht eingerichtet'),
            '<p class="muted">Anmelden ohne Passwort mit Fingerabdruck, Gesicht oder PIN des Geräts. Funktioniert nur unter der Adresse <code>' . V::h($this->passkeys->origin()) . '</code>.'
            . ($needsOtp ? ' Die Authenticator-App bleibt als Rückfall nötig.' : '') . '</p>'
            . ($keys !== '' ? '<table><tr><th>Passkey</th><th>Zuletzt</th><th></th></tr>' . $keys . '</table>' : '<p>Noch kein Passkey.</p>')
            . '<div class="box" data-passkey-register data-csrf="' . V::h($this->session['csrf']) . '">' . V::input('label', 'Bezeichnung', 'text', '', 'maxlength="60" placeholder="z. B. Laptop Empfang"')
            . '<button type="button">Passkey hinzufügen</button><p class="error" hidden></p></div>');
        $folds .= $fold('Gemerkte Geräte', '<span class="tag fold-status">' . ($devices !== '' ? count($this->auth->devices($uid, $this->token)) : 0) . '</span>',
            $devices !== '' ? '<table><tr><th>Gerät</th><th>Zuletzt</th><th></th></tr>' . $devices . '</table><form method="post" action="/konto/geraete">' . $csrf . '<input type="hidden" name="id" value="all"><button class="link">Alle abmelden</button></form>' : '<p>Keine.</p>');
        $t2 = $this->t2medKarte();
        if ($t2->an() || $t2->hinterlegt($uid)) {
            $hat = $t2->hinterlegt($uid);
            $folds .= '<div id="k-t2med">' . $fold('T2med-Anmeldung mit Karte', $ok($hat, $t2->entsperrt($uid) ? 'hinterlegt, heute bereit' : 'hinterlegt', 'nicht hinterlegt'),
                '<p class="muted">Liegt Ihre Mitarbeiterkarte auf dem Leser, meldet der Praxisherz-Agent Sie im Anmeldefenster von T2med an. Das klappt, nachdem Sie sich am selben Tag einmal mit Ihrem Praxisherz-Passwort angemeldet haben '
                . '(nicht mit Passkey). Bitte klicken und tippen Sie nach dem Auflegen zwei bis drei Sekunden lang nicht. ' . V::hilfe('Wenn Sie doch klicken oder tippen: Solange wartet der Agent. Während er tippt, nimmt der PC keine Eingaben an. '
                    . 'Ihr Passwort gibt er nur ein, wenn der Cursor sicher im Passwortfeld steht. Sonst hört er auf, und am Symbol in der Taskleiste steht „Bitte selbst anmelden“. '
                    . 'Ihr T2med-Passwort wird mit Ihrem Praxisherz-Passwort verschlüsselt. Niemand sonst kann es lesen, auch kein Admin. Bis Mitternacht hält der Server eine Kopie bereit; '
                    . 'der Agent am PC bekommt sie nur mit Ihrer geprüften Karte, hält sie nur im Arbeitsspeicher und tippt sie nur in das T2med-Anmeldefenster. Ändern Sie Ihr T2med-Passwort, tragen Sie es hier neu ein. '
                    . 'Wird Ihr Praxisherz-Passwort von einem Admin zurückgesetzt, sind die Daten weg.') . '</p>'
                . ($hat ? '<p>Hinterlegt am ' . date('d.m.Y', $t2->seit($uid)) . '.</p>' : '')
                . '<form method="post" action="/konto/t2med" class="box">' . $csrf . '<input type="hidden" name="aktion" value="speichern">'
                . V::input('benutzer', 'T2med-Benutzername', 'text', '', 'maxlength="' . T2medKarte::BENUTZER_MAX . '" autocomplete="off" required')
                . V::input('t2passwort', 'T2med-Passwort', 'password', '', 'maxlength="' . T2medKarte::PASSWORT_MAX . '" autocomplete="new-password" required')
                . V::input('eigenes', 'Ihr Praxisherz-Passwort (zur Bestätigung)', 'password', '', 'autocomplete="current-password" required')
                . '<button>' . ($hat ? 'Ersetzen' : 'Hinterlegen') . '</button></form>'
                . ($hat ? '<form method="post" action="/konto/t2med">' . $csrf . '<input type="hidden" name="aktion" value="loeschen"><button class="secondary" data-loeschen="T2med-Anmeldung entfernen?">Entfernen</button></form>' : '')) . '</div>';
        }
        // Entwurf B (28.11.2026): links Profil und Arbeitsplatz, rechts die Anmeldewege; Abmelden oben rechts.
        $platz = $this->arbeitsplatzFold($fold, $csrf) . $this->druckenFold($fold, $csrf);
        $ton = $this->tonAn($uid);
        $platz .= '<div id="hinweise">' . $fold('Hinweise', '<span class="tag fold-status' . ($ton ? ' ok' : '') . '">' . ($ton ? 'Ton an' : 'Ton aus') . '</span>',
            '<p class="muted">Kommt ein Fax, ein Anliegen am Telefon oder eine Rechnung neu an, ertönt in geöffneten Praxisherz-Seiten ein kurzer Ton. Der Browser spielt ihn erst, nachdem Sie auf der Seite einmal geklickt oder getippt haben.</p>'
            . '<form method="post" action="/konto/hinweise">' . $csrf . V::checkbox('ton', '1', 'Ton bei Neuem', $ton) . '<p class="actions"><button>Speichern</button> <button type="button" class="secondary" data-ton-probe>Probe hören</button></p></form>') . '</div>';
        $geraet = $this->handyGeraet();
        $platz .= '<div id="k-am-handy">' . $fold('Praxisherz am Handy', '', $geraet === 'pc' ? $this->handy()->qr($this->qr) . '<p class="muted"><a href="' . HandySeite::PFAD . '">Ganze Anleitung lesen</a></p>'
            : '<p>Einmal verbinden, dann kommt keine Warnung mehr, und Praxisherz liegt als Symbol auf dem Handy.</p><p><a class="button" href="' . HandySeite::PFAD . '">Anleitung für dieses Gerät</a></p>') . '</div>';
        $body = V::error($error) . V::notice($notice) . '<div class="konto-raster"><div>' . $profil . ($platz !== '' ? '<section class="card konto">' . $platz . '</section>' : '') . '</div>'
            . '<section class="card konto">' . $folds . '</section></div>';
        V::$status = [];
        $werkzeuge = '<form method="post" action="/abmelden" class="inline profil-abmelden">' . $csrf . '<button class="secondary mit-icon button">' . V::icon('st:abmelden') . 'Abmelden</button></form>';
        return Response::html(V::page('Mein Konto', $body, $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge]), $error ? 422 : 200);
    }

    private function saveName(Request $r): Response {
        $uid = (int)$this->session['user_id'];
        $user = $this->users->find($uid);
        try {
            $this->users->rename($uid, $r->field('display', 120));
        } catch (Problem $e) {
            return $this->account($e->getMessage());
        }
        $this->audit->write($user['login'], 'name-geaendert');
        return $this->account(null, 'Name gespeichert.');
    }

    /** Eigene Farbe für Avatar und Kopf der Seitenleiste. */
    private function saveFarbe(Request $r): Response {
        try {
            $this->users->farbeSetzen((int)$this->session['user_id'], (int)$r->field('farbe', 2));
        } catch (Problem $e) {
            return $this->account($e->getMessage());
        }
        $this->personenNeu();
        return $this->account(null, 'Farbe gespeichert.');
    }

    /** Mein Konto → T2med-Anmeldung mit Karte: hinterlegen (mit dem eigenen Praxisherz-Passwort) oder entfernen. Nie etwas davon ins Protokoll. */
    private function saveT2med(Request $r): Response {
        $uid = (int)$this->session['user_id'];
        $user = $this->users->find($uid);
        $t2 = $this->t2medKarte();
        try {
            if ($r->field('aktion', 10) === 'loeschen') {
                $t2->loeschen($uid);
                $this->audit->write((string)$user['login'], 't2med-anmeldung-entfernt');
                return $this->account(null, 'T2med-Anmeldung entfernt.');
            }
            if (!$t2->an()) throw new Problem('Die Anmeldung in T2med mit der Karte ist noch ausgeschaltet (Einrichtung → Sicherheit → Karten → Anmeldung in T2med).', 409);
            $this->auth->throttle->check('login');
            if (!$this->users->verifyPassword($user, $r->field('eigenes'))) {
                $this->auth->throttle->fail('login');
                $this->audit->write((string)$user['login'], 't2med-anmeldung-fehlgeschlagen');
                throw new Problem('Ihr Praxisherz-Passwort ist falsch.', 403);
            }
            $t2->speichern($uid, $r->field('benutzer', 200), $r->field('t2passwort', 400), $r->field('eigenes'));
        } catch (Problem $e) {
            return $this->account($e->getMessage());
        }
        $this->audit->write((string)$user['login'], 't2med-anmeldung-hinterlegt');
        return $this->account(null, 'T2med-Anmeldung hinterlegt. Sie gilt heute schon.');
    }

    private function changePassword(Request $r): Response {
        $uid = (int)$this->session['user_id'];
        $user = $this->users->find($uid);
        try {
            $this->auth->throttle->check('login');   // gesperrt nach zu vielen Fehlversuchen – sonst ließe sich das Passwort hier durchprobieren
            if (!$this->users->verifyPassword($user, $r->field('current'))) {
                $this->auth->throttle->fail('login');
                $this->audit->write((string)$user['login'], 'passwort-aendern-fehlgeschlagen');
                throw new Problem('Bisheriges Passwort falsch.', 403);
            }
            if ($r->field('password') !== $r->field('password2')) throw new Problem('Die neuen Passwörter stimmen nicht überein.', 422);
            $this->users->setPassword($uid, $r->field('password'));
            $this->t2medKarte()->umschluesseln($uid, $r->field('current'), $r->field('password'));
        } catch (Problem $e) {
            return $this->account($e->getMessage());
        }
        $this->db->query('DELETE FROM sessions WHERE user_id=? AND token_hash<>?', [$uid, $this->session['token_hash']]);   // andere Geräte abmelden
        $this->audit->write($user['login'], 'passwort-geaendert');
        return $this->account(null, 'Passwort geändert. Andere Geräte wurden abgemeldet.');
    }

    private function newCodes(): Response {
        if (!$this->auth->confirmedRecently($this->session)) return $this->needConfirm('/konto');
        $uid = (int)$this->session['user_id'];
        if (!$this->users->hasOtp($this->users->find($uid))) throw new Problem('Bitte zuerst die Authenticator-App einrichten (Mein Konto → Authenticator-App).', 409);
        $codes = $this->users->newRecoveryCodes($uid);
        $this->audit->write((string)$this->session['login'], 'wiederherstellungscodes-erneuert');
        return Response::html(V::page('Wiederherstellungscodes', V::notice('Die bisherigen Codes gelten nicht mehr.') . V::codes($codes) . '<p><a class="button" href="/konto">Weiter</a></p>', $this->nav(), $this->config->practice));
    }

    private function revoke(Request $r): Response {
        $n = $this->auth->revoke((int)$this->session['user_id'], $r->field('id', 20));
        $this->audit->write((string)$this->session['login'], 'geraet-abgemeldet', $r->field('id', 20) === 'all' ? 'alle' : '');
        return $this->account(null, $n === 1 ? 'Gerät abgemeldet.' : $n . ' Geräte abgemeldet.');
    }

    // ---- Passkeys -----------------------------------------------------------------------------------------------
    private function passkeysOn(): Passkeys {
        if (!$this->passkeys) throw new Problem('Passkeys gehen erst, wenn der Server einen Namen hat (Einrichtung → Server).', 409);
        if (!hash_equals($this->passkeys->rpId, strtolower((string)preg_replace('/:443$/', '', $this->req->header('host'))))) {
            throw new Problem('Passkeys gehen nur, wenn Sie Praxisherz unter seinem Namen öffnen: ' . $this->passkeys->origin(), 409);
        }
        return $this->passkeys;
    }

    private function passkeyLoginOptions(): Response { return Response::json($this->passkeysOn()->assertionOptions(null)); }

    private function passkeyLogin(Request $r): Response {
        $pk = $this->passkeysOn();
        $client = self::jsonBody($r);
        try {
            $uid = $pk->finishAssertion($client, null);
        } catch (Problem $e) {
            $this->auth->throttle->fail('login');
            throw $e;
        }
        $next = $this->next(is_string($client['weiter'] ?? null) ? $client['weiter'] : '');
        $response = $this->started($this->auth->loginWithPasskey($uid, ($client['remember'] ?? false) === true, $r->header('user-agent')), $next);
        return Response::json(['weiter' => $response->header('Location')])->with('Set-Cookie', (string)$response->header('Set-Cookie'));
    }

    private function passkeyRegisterOptions(): Response {
        if (!$this->auth->confirmedRecently($this->session)) throw new Problem('Bitte zuerst unter „Bestätigen“ Passwort und Code eingeben.', 403);
        $user = $this->users->find((int)$this->session['user_id']);
        $pk = $this->passkeysOn();
        return Response::json($pk->registrationOptions($user, $pk->handle($user)));
    }

    private function passkeyRegister(Request $r): Response {
        if (!$this->auth->confirmedRecently($this->session)) throw new Problem('Bitte zuerst bestätigen.', 403);
        $client = self::jsonBody($r);
        $user = $this->users->find((int)$this->session['user_id']);
        $this->passkeysOn()->finishRegistration($user, $client, is_string($client['label'] ?? null) ? mb_substr($client['label'], 0, 60) : '');
        $this->audit->write($user['login'], 'passkey-hinzugefuegt');
        return Response::json(['weiter' => '/konto']);
    }

    private function passkeyRemove(Request $r): Response {
        if (!$this->auth->confirmedRecently($this->session)) return $this->needConfirm('/konto');
        if (!$this->passkeys || !$this->passkeys->remove((int)$this->session['user_id'], $r->field('id', 1400))) throw new Problem('Passkey nicht gefunden.', 404);
        $this->audit->write((string)$this->session['login'], 'passkey-entfernt');
        return $this->account(null, 'Passkey entfernt.');
    }

    private function passkeyConfirmOptions(): Response { return Response::json($this->passkeysOn()->assertionOptions((int)$this->session['user_id'])); }

    private function passkeyConfirm(Request $r): Response {
        $client = self::jsonBody($r);
        $this->passkeysOn()->finishAssertion($client, (int)$this->session['user_id']);
        $this->auth->confirmWithPasskey($this->session);
        return Response::json(['weiter' => $this->next(is_string($client['weiter'] ?? null) ? $client['weiter'] : '')]);
    }

    // ---- Bestätigen heikler Aktionen ----------------------------------------------------------------------------
    /** Seite, von der ein Formular kam (Referer, nur eigener Server und erlaubte Adressen), mit Abfrage; '' = unbekannt. */
    private function herkunft(Request $r): string {
        $u = parse_url($r->header('referer'));
        if (!is_array($u) || ($u['scheme'] ?? '') !== 'https' || !$this->config->ownHost((string)($u['host'] ?? '') . (isset($u['port']) ? ':' . $u['port'] : ''))) return '';
        $ziel = (string)($u['path'] ?? '') . (isset($u['query']) ? '?' . $u['query'] : '');
        return $ziel !== '/' && !str_starts_with($ziel, '/bestaetigen') && $this->next($ziel) === $ziel ? $ziel : '';
    }

    /** Seite samt Abfrage (Reiter, Eintrag) als Ziel nach Anmeldung oder Bestätigung; geht die Abfrage nicht durch die Prüfung, nur die Seite. */
    private function mitAbfrage(Request $r): string {
        $q = http_build_query(array_filter($r->query, 'is_string'));
        $ziel = $r->path . ($q !== '' ? '?' . $q : '');
        return $this->next($ziel) === $ziel ? $ziel : $r->path;
    }

    private function needConfirm(string $back): Response { return Response::redirect('/bestaetigen?weiter=' . rawurlencode($back)); }

    private function confirmPage(string $weiter, ?string $error = null): Response {
        $weiter = $this->next($weiter);
        $user = $this->users->find((int)$this->session['user_id']);
        $pk = $this->passkeys && $this->passkeys->count((int)$user['id']) > 0;
        $body = '<p>Diese Aktion ist geschützt. Bitte einmal bestätigen; das gilt dann 24 Stunden auf diesem Gerät.</p>' . V::error($error)
            . '<form method="post" action="/bestaetigen" class="box">' . V::csrf($this->session['csrf']) . '<input type="hidden" name="weiter" value="' . V::h($weiter) . '">'
            . V::input('password', 'Passwort', 'password', '', 'autocomplete="current-password" required autofocus')
            . ($this->users->codeNoetig($user) ? V::input('code', 'Code aus der Authenticator-App', 'text', '', 'autocomplete="one-time-code" inputmode="numeric" required') : '')
            . '<button>Bestätigen</button></form>'
            . ($pk ? '<div class="box" data-passkey-confirm data-csrf="' . V::h($this->session['csrf']) . '" data-next="' . V::h($weiter) . '"><button type="button" class="secondary">Mit Passkey bestätigen</button><p class="error" hidden></p></div>' : '');
        return Response::html(V::page('Bestätigen', $body, $this->nav(), $this->config->practice), $error ? 403 : 200);
    }

    private function confirm(Request $r): Response {
        try {
            $this->auth->confirm($this->session, $r->field('password'), $r->field('code', 20));
        } catch (Problem $e) {
            return $this->confirmPage($r->field('weiter'), $e->getMessage());
        }
        return Response::redirect($this->next($r->field('weiter')));
    }

    // ---- Verwaltung (nur Basis-Admin) ---------------------------------------------------------------------------
    private bool $otpWache = false;

    /** Kontonummern, die den zweiten Faktor brauchen (irgendeine Admin-Rolle). @return list<int> */
    private function otpPflichtige(): array {
        $out = [];
        foreach ($this->users->all() as $u) if ($this->users->otpPflicht(['id' => $u['id'], 'admin' => $u['admin'] ? 1 : 0])) $out[] = (int)$u['id'];
        return $out;
    }

    private function admin(Request $r, bool $get): Response {
        if ((int)$this->session['user_admin'] !== 1) throw new Problem('Diese Einstellung kann nur ein Admin ändern.', 403);
        // Verwaltung nur mit frischer Bestätigung (24 Stunden) – schon beim Öffnen, damit keine Eingaben verloren gehen.
        if (!$this->auth->confirmedRecently($this->session)) {
            // Nach der Bestätigung zurück genau dorthin, wo der Knopf stand (mit Reiter und Auswahl), nicht auf den Anfang des Bereichs.
            $hier = $get ? $this->mitAbfrage($r) : $this->herkunft($r);
            return $this->needConfirm($hier !== '' && $this->next($hier) === $hier ? $hier : (string)preg_replace('#/(link|loeschen)$#', '', $r->path));
        }
        $admin = (string)$this->session['login'];
        // Änderungen an Konten und Gruppen können jemandem eine Admin-Rolle geben. Wer dadurch neu den zweiten Faktor braucht, wird
        // abgemeldet: Seine offene Sitzung wurde ohne Code eröffnet und gälte sonst sofort mit Admin-Rechten weiter.
        if (!$get && !$this->otpWache && preg_match('#^/verwaltung/(benutzer|gruppen)(/|$)#', $r->path)) {
            $vorher = $this->otpPflichtige();
            $this->otpWache = true;
            try { return $this->admin($r, $get); }
            finally {
                $this->otpWache = false;
                foreach (array_diff($this->otpPflichtige(), $vorher) as $uid) {
                    if ($uid === (int)$this->session['user_id']) continue;
                    $this->db->query('DELETE FROM sessions WHERE user_id=?', [$uid]);
                    $this->audit->write($admin, 'sitzungen-beendet', 'neue admin-rolle: ' . (string)($this->users->find($uid)['login'] ?? $uid));
                }
            }
        }
        if ($r->path === '/verwaltung/benutzer') return $get ? $this->userList() : $this->userCreate($r, $admin);
        if ($r->path === '/verwaltung/benutzer/neu' && $get) return $this->userNew();
        if ($r->path === '/verwaltung/gruppen') return $get ? $this->groupsPage() : $this->groupsAction($r, $admin);
        if ($r->path === '/verwaltung/vertretung') return $this->vertretungPage($r, $get, $admin);
        if ($r->path === '/verwaltung/zustaendigkeiten') return $this->zustaendigPage($r, $get, $admin);
        if (preg_match('#^/verwaltung/benutzer/(\d{1,9})(/link|/loeschen)?$#D', $r->path, $m)) {
            $id = (int)$m[1];
            $action = $m[2] ?? '';
            if ($get && $action === '') return $this->userEdit($id);
            if (!$get && $action === '') return $this->userSave($r, $id, $admin);
            if (!$get && $action === '/link') return $this->userLink($id, $admin);
            if (!$get && $action === '/loeschen') return $this->userDelete($id, $admin);
        }
        if ($r->path === '/verwaltung/uebersichten') return $this->uebersichten($r, $get);
        if ($r->path === '/verwaltung/assistent') return $get ? $this->assistentPage() : $this->assistentAction($r, $admin);
        if ($r->path === '/verwaltung/sicherheit') return $this->securityPage();
        if ($r->path === '/verwaltung/sicherheit/diagnose.txt' && $get) {
            $this->audit->write($admin, 'diagnose-paket-geladen');
            return (new Response(200, $this->diagnoseText(), [['Content-Type', 'text/plain; charset=utf-8']]))
                ->with('Content-Disposition', 'attachment; filename="praxisherz-diagnose-' . date('Y-m-d') . '.txt"')->with('Cache-Control', 'no-store');
        }
        if ($r->path === '/verwaltung/passwortregeln' && !$get) return $this->passwordRulesSave($r, $admin);
        if ($r->path === '/verwaltung/karten' && !$get) return $this->kartenAction($r, $admin);
        if ($r->path === '/verwaltung/zugang') return $get ? $this->accessPage() : $this->accessSave($r, $admin);
        if ($r->path === '/verwaltung/protokoll' && $get) return $this->protocol();
        if ($r->path === '/verwaltung/firewall') return $get ? $this->firewallPage() : $this->firewallApply($r, $admin);
        if ($r->path === '/verwaltung/firewall/bestaetigen' && !$get) return $this->firewallConfirm($admin);
        if ($r->path === '/verwaltung/firewall/einschalten' && !$get) return $this->firewallEinschalten($r, $admin);
        if ($r->path === '/verwaltung/firewall/aus' && !$get) return $this->firewallOff($admin);
        if ($r->path === '/verwaltung/lizenz') return $get ? $this->lizenzPage() : $this->lizenzAction($r, $admin);
        if ($r->path === '/verwaltung/updates') return $get ? $this->updatesPage(null, null, $r) : $this->updatesAction($r, $admin);
        if ($r->path === '/verwaltung/module') return $get ? $this->modulesPage(null, $r) : $this->modulesAction($r, $admin);
        if ($r->path === '/verwaltung/verbindungen') return $get ? $this->connectionsPage() : $this->connectionsAction($r, $admin);
        if ($r->path === '/verwaltung/verbindungen/avv' && $get) return $this->avvDatei((string)($r->query['v'] ?? ''), $admin);
        if ($r->path === '/verwaltung/t2med' && $get) return $this->t2medPage(null, (string)($r->query['reiter'] ?? 'fhir'));
        if ($r->path === '/verwaltung/t2med/stand' && $get) return $this->lieferstandJson();
        if ($r->path === '/verwaltung/t2med/lesen' && !$get) return $this->t2medLesen($r, $admin);
        if ($r->path === '/verwaltung/t2med/auswertung' && !$get) return $this->sicherungsSchalter($r, $admin);
        if ($r->path === '/verwaltung/verbindungen/freischaltung' && !$get) return $this->freischaltung($r, $admin);
        if ($r->path === '/verwaltung/t2med/zuordnung' && !$get) return $this->zuordnungLaden($r, $admin);
        if ($r->path === '/verwaltung/t2med/datensicherung' && !$get) return $this->datensicherungAngaben($r, $admin);
        if ($r->path === '/verwaltung/t2med/hinweise' && !$get) return $this->hinweiseSchalter($r, $admin);
        if ($r->path === '/verwaltung/t2med/rechnungen' && !$get) return $this->rechnungenSchalter($r, $admin);
        if ($r->path === '/verwaltung/t2med/verzeichnis' && !$get) return $this->verzeichnisSchalter($r, $admin);
        if ($r->path === '/verwaltung/t2med/probelesen') return $get ? $this->akteProbePage() : $this->akteProbeStart($r, $admin);
        if ($get && $r->path === '/verwaltung/t2med/gdt/alle.zip') return $this->t2medGdtAlle($admin);
        if ($get && preg_match('#^/verwaltung/t2med/gdt/([a-z0-9-]{1,31})\.json$#D', $r->path, $m)) return $this->t2medGdtDatei($m[1], $admin);
        if ($r->path === '/verwaltung/schutz' && !$get) return $this->schutzDo($r, $admin);
        if ($r->path === '/verwaltung/wartung' && !$get) return $this->wartungDo($r, $admin);
        if ($r->path === '/verwaltung/neustart') return $get ? $this->restartPage() : $this->restartDo($r, $admin);
        if ($r->path === '/verwaltung/praxis') return $get ? $this->practicePage() : $this->practiceSave($r, $admin);
        if ($r->path === '/verwaltung/server') return $get ? $this->serverPage() : $this->serverSave($r, $admin);
        if ($r->path === '/verwaltung/sso') return $get ? $this->ssoPage() : $this->ssoAction($r, $admin);
        if ($r->path === '/verwaltung/arbeitsplaetze') return $get ? Response::redirect('/hilfe/arbeitsplatz') : $this->starterAction($r, $admin);
        if ($get && preg_match('#^/verwaltung/arbeitsplaetze/(windows|macos|linux)\.zip$#D', $r->path, $m)) return $this->starterPaket($m[1], $admin);
        if ($get && $r->path === '/verwaltung/arbeitsplaetze/' . self::SETUP_DATEI) return $this->starterSetup($admin);
        if ($r->path === '/verwaltung/drucker') return $get ? $this->printersPage() : $this->printersAction($r, $admin);
        if ($r->path === '/verwaltung/einrichtung') return $get ? $this->overviewPage() : $this->overviewAction($r, $admin);
        if ($r->path === '/verwaltung/sicherung') return $get ? $this->backupPage(null, $r) : $this->backupAction($r, $admin);
        if ($r->path === '/verwaltung/sicherung/export' && $get) {
            [$file, $name] = $this->bk()->exportFile();
            $data = @file_get_contents($file);
            if (!is_string($data)) throw new Problem('Export nicht lesbar.', 500);
            $this->audit->write($admin, 'einstellungen-export-heruntergeladen');
            return (new Response(200, $data, [['Content-Type', 'application/octet-stream']]))->with('Content-Disposition', 'attachment; filename="' . $name . '"')
                ->with('Cache-Control', 'no-store')->with('X-Content-Type-Options', 'nosniff');
        }
        if ($r->path === '/verwaltung/sicherung/blatt' && $get) {
            $this->audit->write($admin, 'sicherung-blatt-angezeigt');
            return Response::html($this->bk()->sheet())->with('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'")
                ->with('Cache-Control', 'no-store');
        }
        throw new Problem('Seite nicht gefunden.', 404);
    }

    /** Knöpfe oben rechts auf „Benutzer und Gruppen“ und den Gruppenseiten. */
    private static function benutzerWerkzeuge(string $an = ''): string {
        return V::reiter('/verwaltung/benutzer', 'Benutzer', 'person', $an === '') . V::reiter('/verwaltung/gruppen', 'Gruppen', 'team', $an === 'gruppen')
            . V::reiter(Zustaendigkeiten::PFAD, 'Zuständigkeiten', 'checkliste', $an === 'zustaendig') . V::reiter('/verwaltung/vertretung', 'Vertretung', 'arzt', $an === 'vertretung');
    }

    /** Ärztliche Vertretung für Briefe (Dokumente) und Rückfragen (Telefon) an einer Stelle. */
    private function vertretungPage(Request $r, bool $get, string $admin): Response {
        $v = new ArztVertretung($this->db, $this->users, $this->modules);
        $fehler = null;
        $eingabe = null;
        if (!$get) {
            $eingabe = is_array($r->post['v'] ?? null) ? array_slice($r->post['v'], 0, 200, true) : [];
            try {
                $v->speichern($eingabe);
                $this->audit->write($admin, 'vertretung-geaendert');
                $this->personenNeu();
                $this->flash('Vertretung gespeichert.');
                return Response::redirect('/verwaltung/vertretung');
            } catch (Problem $e) {
                $fehler = $e->getMessage();
            }
        }
        return Response::html(V::page('Ärztliche Vertretung', $v->seite((string)$this->session['csrf'], isset($this->modules->all()['personal']), $fehler, $eingabe), $this->nav(), $this->config->practice, 'Benutzer und Gruppen',
            ['werkzeuge' => self::benutzerWerkzeuge('vertretung')]), $fehler ? 422 : 200);
    }

    /** Zuständigkeiten (früher „Funktionen“ des Moduls Aufgaben): Personen, Gruppe, Vertretung und Listen. */
    private function zustaendigPage(Request $r, bool $get, string $admin): Response {
        $z = $this->zst();
        $z->einsammeln();
        $fehler = $eingabe = null;
        if (!$get) {
            $id = ctype_digit($r->field('id', 9)) ? (int)$r->field('id', 9) : 0;
            $texte = static fn(string $n): array => array_values(array_filter(array_slice(is_array($r->post[$n] ?? null) ? $r->post[$n] : [], 0, 300), 'is_string'));
            try {
                if ($r->field('aktion', 20) === 'loeschen') {
                    $name = $z->loeschen($id);
                    $this->audit->write($admin, 'zustaendigkeit-geloescht', (string)$id);
                    $this->flash('„' . $name . '“ gelöscht.');
                    return Response::redirect(Zustaendigkeiten::PFAD);
                }
                if ($r->field('aktion', 20) !== 'speichern') throw new Problem('Unbekannte Aktion.', 422);
                $eingabe = ['id' => $id, 'name' => $r->field('name', 200), 'gruppe' => $r->field('gruppe', 60), 'vertretung' => $r->field('vertretung', 9), 'personen' => $texte('personen'), 'listen' => $texte('listen')];
                $neu = $z->speichern($id, $eingabe);
                $this->audit->write($admin, 'zustaendigkeit-gespeichert', (string)$neu);
                $this->flash('Zuständigkeit gespeichert.');
                return Response::redirect(Zustaendigkeiten::PFAD . '#z-' . $neu);
            } catch (Problem $e) {
                $fehler = $e->getMessage();
            }
        }
        return Response::html(V::page('Zuständigkeiten', $z->seite((string)$this->session['csrf'], $r->query, $fehler, $eingabe), $this->nav(), $this->config->practice, 'Benutzer und Gruppen',
            ['werkzeuge' => self::benutzerWerkzeuge('zustaendig')]), $fehler ? 422 : 200);
    }

    /** Rundes grünes „+“ im Kopf einer Karte oder Liste (docs/MODUL-GESTALTUNG.md: „Neu“). */
    private static function plus(string $href, string $titel): string {
        return '<a class="ib haupt" href="' . V::h($href) . '" title="' . V::h($titel) . '" aria-label="' . V::h($titel) . '">' . V::icon('st:plus') . '</a>';
    }

    /** Module einer Person oder Gruppe in Listen: bis zwei Namen, sonst „alle Module“ bzw. die Anzahl; alle Namen stehen im Hinweis beim Zeigen. */
    private function modulKurz(array $namen, string $keine = '–'): string {
        if (!$namen) return $keine;
        if (count($namen) <= 2) return V::h(implode(', ', $namen));
        return '<span title="' . V::h(implode(', ', $namen)) . '">' . (count($namen) >= count($this->modules->all()) ? 'alle Module' : count($namen) . ' Module') . '</span>';
    }

    /** Benutzer und Gruppen (Entwurf C, 28.11.2026): Benutzerliste, darunter die Gruppen als Kacheln; Anlegen oben rechts. */
    private function userList(?string $notice = null): Response {
        $rows = '';
        foreach ($this->users->all() as $u) {
            $roles = [];
            foreach ($u['access'] as $m => $a) $roles[] = $this->modules->name($m) . ($a['admin'] ? ' (Admin)' : '');
            $icons = ($u['admin'] ? V::role('Admin') : '') . implode('', array_map([V::class, 'role'], $u['roles']));
            $gruppen = ($u['admin'] ? '<span class="tag">Basis-Admin</span> ' : '') . implode(' ', array_map(fn($g) => '<span class="tag">' . V::h($g) . '</span>', $u['roles']));
            $rows .= '<a class="benutzer-zeile" href="/verwaltung/benutzer/' . $u['id'] . '">' . V::avatar($u['display'] ?: $u['login'], $u['roles'], (bool)$u['admin'], true, $this->users->farbe((int)$u['id']))
                . '<span><strong>' . V::h($u['login']) . '</strong><small class="muted">' . V::h($u['display']) . '</small></span>'
                . '<span class="muted bz-zugang">' . $icons . ' ' . $this->modulKurz($roles) . '</span><span>' . ($gruppen ?: '<span class="muted">–</span>') . '</span>'
                . '<span class="muted">' . ($u['active'] ? ($u['password'] ? ($u['otp'] ? 'Passwort + App' : ($u['admin'] || array_filter($u['access'], fn($a) => $a['admin']) ? 'Passwort <span class="tag err" title="Authenticator-App: für Admins dringend empfohlen">App fehlt</span>' : 'Passwort')) : '<span class="tag warn">Einrichtung offen</span>') : '<span class="tag err">gesperrt</span>') . '</span>'
                . '<span class="muted" aria-hidden="true">›</span></a>';
        }
        $kacheln = '';
        $groups = new Groups($this->db, $this->modules);
        foreach ($groups->all() as $name => $g) {
            $mitglieder = $this->users->members($name);
            $module = [];
            foreach ($g['admin'] as $mid) $module[$mid] = $this->modules->name($mid) . ' (Admin)';
            foreach ($g['rechte'] as $r) { $mid = strtok($r, ':'); if ($mid !== 'core' && !isset($module[$mid])) $module[$mid] = $this->modules->name($mid); }
            $kacheln .= '<a class="card gruppen-kachel" href="/verwaltung/gruppen?name=' . rawurlencode($name) . '"><span class="gk-kopf">' . V::role($name) . '<strong>' . V::h($name) . '</strong></span>'
                . '<span class="muted">' . count($mitglieder) . ' Mitglied' . (count($mitglieder) === 1 ? '' : 'er') . ' · ' . $this->modulKurz(array_values($module), 'keine Modulrechte') . '</span></a>';
        }
        return Response::html(V::page('Benutzer und Gruppen', V::notice($notice) . $this->rechteVorschlaege($groups)
            . '<section class="card benutzer-liste"><div class="kartenkopf"><h2>Benutzer</h2>' . self::plus('/verwaltung/benutzer/neu', 'Benutzer anlegen') . '</div>' . $rows . '</section>'
            . '<div class="kartenkopf"><h2 id="gruppen">Gruppen</h2>' . self::plus('/verwaltung/gruppen?neu=1', 'Gruppe hinzufügen') . '</div><div class="gruppen-raster">' . $kacheln . '</div>'
            . '<p class="muted">Gruppen sind dauerhafte Rollen: Jede Änderung an einer Gruppe gilt sofort für alle Mitglieder. Beim Benutzer lassen sich einzelne Rechte abweichend erlauben oder entziehen.</p>',
            $this->nav(), $this->config->practice, null, ['werkzeuge' => self::benutzerWerkzeuge()]));
    }

    /** Kasten „Neues Modul: Rechte für die Gruppe vorschlagen“ (Rechte-Vorlagen, Wunsch des Nutzers 28.11.2026). */
    private function rechteVorschlaege(Groups $groups): string {
        $o = $b = '';
        foreach ($groups->vorschlaege() as $v) {
            $form = fn(string $aktion, string $knopf) => '<form method="post" action="/verwaltung/gruppen" class="inline">' . V::csrf($this->session['csrf']) . '<input type="hidden" name="aktion" value="' . $aktion . '">'
                . '<input type="hidden" name="name" value="' . V::h($v['gruppe']) . '"><input type="hidden" name="modul" value="' . V::h($v['modul']) . '">' . $knopf . '</form>';
            $zeile = '<li><div><strong>' . V::h($v['name']) . ' → Gruppe ' . V::h($v['gruppe']) . '</strong><small class="muted">' . ($v['admin'] ? 'Admin des Moduls' . ($v['texte'] ? '; ' : '') : '')
                . V::h(implode('; ', array_map(fn($t) => (string)preg_replace('/^[^:]{1,20}: /u', '', $t), $v['texte']))) . '</small></div><span class="rv-knoepfe">'
                . $form('vorschlag-ja', '<button class="small">' . ($v['behalten'] ? 'Behalten' : 'Rechte geben') . '</button>') . ' '
                . $form('vorschlag-nein', '<button class="secondary small">' . ($v['behalten'] ? 'Entziehen' : 'Nicht nötig') . '</button>') . '</span></li>';
            if ($v['behalten']) $b .= $zeile; else $o .= $zeile;
        }
        if ($b !== '') $b = '<section class="card" id="rechte-neu"><h2>Neue Rechte: Soll das so bleiben?</h2><p class="muted">Diese Rechte gehörten bisher zu einem anderen Recht und lassen sich jetzt einzeln vergeben. '
            . 'Die Gruppen haben sie behalten, damit sich für niemanden etwas ändert.</p><ul class="rv-liste">' . $b . '</ul></section>';
        return $b . ($o === '' ? '' : '<section class="card" id="rechte-vorschlag"><h2>Neues Modul: Wer darf was?</h2><p class="muted">Diese Gruppen haben Sie angepasst; deshalb bekommen sie Rechte in neuen Modulen nicht von selbst. '
            . 'Vorgeschlagen ist, was die Gruppe im Alltag üblicherweise braucht. Einzelheiten lassen sich danach in der Gruppe ändern.</p><ul class="rv-liste">' . $o . '</ul></section>');
    }

    private function userNew(?string $error = null): Response {
        $body = V::error($error) . '<form method="post" action="/verwaltung/benutzer" class="box wide">' . V::csrf($this->session['csrf']) . '<div class="form-zwei">'
            . V::input('login', 'Anmeldename', 'text', $this->req->field('login', 64), 'autocapitalize="none" required')
            . V::input('display', 'Name', 'text', $this->req->field('display', 80)) . '</div>'
            . '<div class="hilfe-zeile">' . V::checkbox('admin', '1', 'Basis-Admin', $this->req->field('admin') === '1') . V::hilfe('Basis-Admins verwalten Benutzer, Firewall, Updates und Sicherung. Für sie ist die Authenticator-App dringend empfohlen.') . '</div>'
            . '<p class="muted">Das Passwort legt die Person selbst fest: Nach dem Anlegen erscheint ein einmaliger Einrichtungslink. Den Zugang zu Modulen stellen Sie danach beim Benutzer ein.</p>'
            . '<button>Anlegen</button></form>';
        return Response::html(V::page('Benutzer anlegen', $body, $this->nav(), $this->config->practice, 'Benutzer und Gruppen', ['werkzeuge' => self::benutzerWerkzeuge()]), $error ? 422 : 200);
    }

    private function userCreate(Request $r, string $admin): Response {
        try {
            $id = $this->users->create($r->field('login', 64), $r->field('display', 80), $r->field('admin') === '1');
        } catch (Problem $e) {
            return $this->userNew($e->getMessage());
        }
        $user = $this->users->find($id);
        $this->audit->write($admin, 'benutzer-angelegt', $user['login'] . ((int)$user['admin'] ? ' basis-admin' : ''));
        return $this->userEdit($id, null, $this->users->setupToken($id));
    }

    private function userEdit(int $id, ?string $error = null, ?string $link = null): Response {
        $user = $this->users->find($id);
        if (!$user) throw new Problem('Benutzer nicht gefunden.', 404);
        $access = $this->users->access($id);
        $self = $id === (int)$this->session['user_id'];
        $groups = (new Groups($this->db, $this->modules))->all();
        $roles = $this->users->roles($id);
        $fopt = '';
        foreach (Users::FARBEN as $nr => $fname) $fopt .= '<option value="' . $nr . '"' . ($nr === $this->users->farbe($id) ? ' selected' : '') . '>' . V::h($fname) . '</option>';
        $farbwahl = '<label>Farbe für Avatar und Seitenleiste (die Person kann sie unter „Mein Konto“ selbst ändern)<select name="farbe">' . $fopt . '</select></label>';
        $chips = '';
        foreach (array_keys($groups) as $name) $chips .= '<label class="rolle-chip">' . '<input type="checkbox" name="rolle[]" value="' . V::h($name) . '" data-rolle' . (in_array($name, $roles, true) ? ' checked' : '') . '> ' . V::role($name) . ' ' . V::h($name) . '</label>';
        $modules = '';
        $basis = $this->users->basisRechte($id);
        foreach (['core' => null] + $this->modules->all() as $mid => $m) {
            $a = $mid === 'core' ? ['admin' => false, 'rights' => $basis] : ($access[$mid] ?? ['admin' => false, 'rights' => []]);
            $head = '<th>Recht</th>';
            foreach ($groups as $name => $_) $head .= '<th class="gcol" data-gcol="' . V::h($name) . '">' . V::role($name) . '<span class="gname">' . V::h($name) . '</span></th>';
            $head .= '<th>Für ' . V::h($this->users->find($id)['login']) . '</th>';
            $rows = $mid === 'core' ? [] : [['@admin', 'Admin dieses Moduls (Authenticator-App dringend empfohlen)', 'modul_admin[]', $mid, $a['admin']]];
            foreach ($mid === 'core' ? array_map(fn($k, $v) => ['id' => $k, 'label' => $v], array_keys(Groups::BASIS_RECHTE), Groups::BASIS_RECHTE) : $this->modules->rights($mid) as $right) $rows[] = [$right['id'], $right['label'], 'recht[]', $mid . ':' . $right['id'], in_array($right['id'], $a['rights'], true)];
            $body = '';
            $mname = $mid === 'core' ? 'Praxisherz (Basis)' : $this->modules->name($mid);
            [$an, $abweichend] = [0, 0];
            foreach ($rows as [$rid, $label, $field, $value, $on]) {
                $label = self::ohneModul($label, $mname);
                $grants = [];
                $cells = '';
                foreach ($groups as $name => $g) {
                    $has = $rid === '@admin' ? in_array($mid, $g['admin'], true) : in_array($mid . ':' . $rid, $g['rechte'], true);
                    if ($has) $grants[] = $name;
                    $cells .= '<td class="gcol' . ($has ? ' ja' : '') . '" data-gcol="' . V::h($name) . '">' . ($has ? '✓' : '') . '</td>';
                }
                $base = array_intersect($grants, $roles) !== [];
                $abw = $on !== $base;
                $an += $on ? 1 : 0;
                $abweichend += $abw ? 1 : 0;
                $body .= '<tr class="recht' . ($abw ? ' abw' : '') . '" data-grants="' . V::h(implode('|', $grants)) . '"><td>' . V::h($label) . '</td>' . $cells
                    . '<td class="erg"><label class="check"><input type="checkbox" name="' . $field . '" value="' . V::h($value) . '"' . ($on ? ' checked' : '') . ' data-erg> <span class="stift" title="Einzeln geändert, weicht von der Rolle ab">' . V::icon('stift') . '</span></label></td></tr>';
            }
            // Je Modul ein Aufklappbereich mit Zähler (Durchsicht 19.12.2026: die Liste war sehr lang); offen, wenn hier etwas von der Rolle abweicht.
            $modules .= '<details class="fold rechte-modul" id="rechte-' . V::h($mid) . '"' . ($abweichend > 0 ? ' open' : '') . '><summary><h3>' . V::h($mname) . ' <span class="tag ' . ($an > 0 ? 'ok' : 'opt') . '">' . $an . ' von ' . count($rows) . '</span>'
                . ($abweichend > 0 ? ' <span class="tag warn">' . $abweichend . ' einzeln geändert</span>' : '') . '</h3></summary><table class="matrix"><tr>' . $head . '</tr>' . $body . '</table></details>';
        }
        $url = 'https://' . $this->config->hostnames[0] . '/einrichten?t=';
        $body = V::error($error)
            . ($link ? '<div class="notice"><p><strong>Einmaliger Einrichtungslink</strong> (3 Tage gültig, wird nur jetzt angezeigt). An ' . V::h($user['login'])
                . ' weitergeben, nicht per unverschlüsselter E-Mail:</p><p><code class="secret">' . V::h($url . $link) . '</code></p></div>' : '')
            . '<form method="post" action="/verwaltung/benutzer/' . $id . '" class="box wide">' . V::csrf($this->session['csrf'])
            . '<p>Anmeldename: <strong>' . V::h($user['login']) . '</strong></p>'
            . '<div class="form-zwei">' . V::input('display', 'Name', 'text', $user['display'])
            . $farbwahl . '</div><h2>Rollen</h2><input type="hidden" name="rollen_gesendet" value="1"><div class="rollen">' . $chips . '</div>'
            . '<p class="muted small">Die Rolle gilt dauerhaft: Ändert sich die <a href="/verwaltung/benutzer#gruppen">Gruppe</a>, ändern sich die Rechte aller Mitglieder mit. '
            . '<span class="legende"><span class="punkt blau"></span> von der Rolle &nbsp; <span class="punkt gelb"></span> einzeln geändert</span></p>'
            . V::checkbox('admin', '1', 'Basis-Admin', (int)$user['admin'] === 1) . V::checkbox('active', '1', 'Konto aktiv', (int)$user['active'] === 1) . BesuchsdatenSeite::benutzer($this->db, $id, (string)$user['login'], $this->darfAkten())
            . '<p class="nach-liste"><button>Speichern</button></p>'
            . ($modules !== '' ? '<h2>Rechte</h2><p><button type="button" class="secondary" data-reset>Alle Einzeländerungen zurücknehmen (zurück auf Rolle)</button></p>' . $modules : '<p>Es sind noch keine Module installiert.</p>')
            . '<p class="nach-liste"><button class="secondary">Speichern</button></p></form>'
            . (!$self && !$this->users->needsOtp($user) ? '<form method="post" action="/verwaltung/benutzer/' . $id . '/link" class="box">' . V::csrf($this->session['csrf'])
                . '<p>Passwort vergessen? Ein neuer Einrichtungslink löscht das bisherige Passwort und meldet alle Geräte ab.</p><button class="secondary">Neuen Einrichtungslink erzeugen</button></form>'
                : (!$self ? '<p>Admin-Konten (Passwort oder Authenticator-App verloren) setzt man nur an der Server-Konsole zurück: <code>sudo praxisherz-admin zuruecksetzen ' . V::h($user['login']) . '</code></p>' : ''))
            . (!$self ? '<form method="post" action="/verwaltung/benutzer/' . $id . '/loeschen" class="box">' . V::csrf($this->session['csrf']) . '<button class="danger" data-loeschen="Benutzer löschen?">Benutzer löschen</button></form>' : '');
        return Response::html(V::page('Benutzer ' . $user['login'], $body, $this->nav(), $this->config->practice, 'Benutzer und Gruppen', ['werkzeuge' => self::benutzerWerkzeuge()]), $error ? 422 : 200);
    }

    /** Darf die angemeldete Person Personalakten öffnen (Modul Personal, Recht „akte“)? */
    private function darfAkten(): bool {
        $z = $this->users->access((int)$this->session['user_id'])['personal'] ?? null;
        return $this->modules->has('personal') && $z !== null && ($z['admin'] || in_array('akte', $z['rights'], true));
    }

    /** Der Modulname steht in der Überschrift, nicht noch einmal vor jedem Recht („Telefon: …“). */
    private static function ohneModul(string $label, string $modul): string {
        if (!str_starts_with($label, $modul . ': ')) return $label;
        $rest = mb_substr($label, mb_strlen($modul) + 2);
        return mb_strtoupper(mb_substr($rest, 0, 1)) . mb_substr($rest, 1);
    }

    private function groupBoxes(string $prefix, array $g): string {
        $anker = static fn(string $mid): string => $prefix === '' ? '' : ' id="rechte-' . V::h($mid) . '"';
        $out = '<fieldset' . $anker('core') . '><legend>Praxisherz (Basis)</legend>';
        foreach (Groups::BASIS_RECHTE as $rid => $label) $out .= V::checkbox('recht[]', 'core:' . $rid, $label, in_array('core:' . $rid, $g['rechte'], true));
        $out .= '</fieldset>';
        foreach ($this->modules->all() as $mid => $_) {
            $rights = '';
            foreach ($this->modules->rights($mid) as $right) $rights .= V::checkbox('recht[]', $mid . ':' . $right['id'], self::ohneModul($right['label'], $this->modules->name($mid)), in_array($mid . ':' . $right['id'], $g['rechte'], true));
            $out .= '<fieldset' . $anker((string)$mid) . '><legend>' . V::h($this->modules->name($mid)) . '</legend>' . V::checkbox('modul_admin[]', $mid, 'Admin dieses Moduls', in_array($mid, $g['admin'], true)) . $rights . '</fieldset>';
        }
        return $out;
    }

    /** Gruppen bearbeiten: `?name=` eine Gruppe, `?neu=1` neue Gruppe, sonst alle. */
    private function groupsPage(?string $error = null, ?string $notice = null, ?string $nur = null): Response {
        $groups = new Groups($this->db, $this->modules);
        $nur ??= isset($this->req?->query['name']) ? (string)$this->req->query['name'] : null;
        $neu = ($this->req?->query['neu'] ?? '') === '1' || $nur === '';
        $body = V::error($error) . V::notice($notice);
        if (!$neu) {
            foreach ($groups->all() as $name => $g) {
                if ($nur !== null && $name !== $nur) continue;
                // Alle Gruppen: je Gruppe eine zugeklappte Zeile (die Seite war mit allen Rechten über 11 000 px lang); eine einzelne Gruppe ist offen.
                $loeschbar = !isset($groups->defaults()[$name]);
                $body .= '<details class="fold"' . ($nur !== null ? ' open' : '') . '><summary><h2>' . V::role($name) . ' ' . V::h($name) . '</h2><span class="muted small">Mitglieder: ' . V::h(implode(', ', $this->users->members($name)) ?: 'keine') . '</span></summary>'
                    . '<form method="post" action="/verwaltung/gruppen">' . V::csrf($this->session['csrf']) . '<input type="hidden" name="aktion" value="speichern"><input type="hidden" name="name" value="' . V::h($name) . '">'
                    . $this->groupBoxes($nur !== null ? $name : '', $g) . '<button>Speichern</button></form>'
                    . '<form method="post" action="/verwaltung/gruppen" class="inline">' . V::csrf($this->session['csrf']) . '<input type="hidden" name="aktion" value="zuruecksetzen"><input type="hidden" name="name" value="' . V::h($name) . '">'
                    . '<button class="danger" ' . ($loeschbar ? 'data-loeschen="Gruppe löschen?"' : 'data-frage="Auf Vorgabe zurücksetzen?"') . '>' . ($loeschbar ? 'Gruppe löschen' : 'Auf Vorgabe zurücksetzen') . '</button></form></details>';
            }
        }
        if ($neu) {
            $body .= '<section class="card" id="neu"><h2>Neue Gruppe</h2><form method="post" action="/verwaltung/gruppen">' . V::csrf($this->session['csrf']) . '<input type="hidden" name="aktion" value="speichern">'
                . V::input('name', 'Name der Gruppe', 'text', '', 'maxlength="30" required') . $this->groupBoxes('', ['admin' => [], 'rechte' => []]) . '<button>Anlegen</button></form></section>';
        }
        $titel = $neu ? 'Neue Gruppe' : ($nur !== null ? 'Gruppe ' . $nur : 'Gruppen');
        return Response::html(V::page($titel, $body, $this->nav(), $this->config->practice, 'Benutzer und Gruppen', ['werkzeuge' => self::benutzerWerkzeuge('gruppen') . ($neu ? '' : self::plus('/verwaltung/gruppen?neu=1', 'Gruppe hinzufügen'))]), $error ? 422 : 200);
    }

    private function groupsAction(Request $r, string $admin): Response {
        $g = new Groups($this->db, $this->modules);
        $name = trim($r->field('name', 30));
        try {
            if ($r->field('aktion', 20) === 'speichern') {
                $g->set($name, $r->list('modul_admin'), $r->list('recht'));
                $this->audit->write($admin, 'gruppe-gespeichert', $name);
            } elseif ($r->field('aktion', 20) === 'zuruecksetzen') {
                $g->reset($name);
                $this->audit->write($admin, 'gruppe-zurueckgesetzt', $name);
            } elseif (in_array($r->field('aktion', 20), ['vorschlag-ja', 'vorschlag-nein'], true)) {
                $ja = $r->field('aktion', 20) === 'vorschlag-ja';
                $behalten = (bool)array_filter($g->vorschlaege(), fn($v) => $v['gruppe'] === $name && $v['modul'] === $r->field('modul', 30) && $v['behalten']);
                $g->vorschlagErledigen($name, $r->field('modul', 30), $ja);
                $this->audit->write($admin, $ja ? 'rechte-vorschlag-angenommen' : 'rechte-vorschlag-abgelehnt', $name . ' ' . $r->field('modul', 30));
                $this->flash($behalten ? ($ja ? 'Die Gruppe ' . $name . ' behält die Rechte.' : 'Rechte entzogen. Das gilt sofort für alle Mitglieder der Gruppe ' . $name . '.') : ($ja ? 'Rechte vergeben. Sie gelten sofort für alle Mitglieder der Gruppe ' . $name . '.' : 'In Ordnung, der Vorschlag erscheint nicht mehr.'));
                return Response::redirect('/verwaltung/benutzer');
            } else {
                throw new Problem('Unbekannte Aktion.', 422);
            }
        } catch (Problem $e) {
            return $this->groupsPage($e->getMessage(), null, $r->field('aktion', 20) === 'speichern' && (new Groups($this->db, $this->modules))->get($name) === null ? '' : $name);
        }
        $this->flash('Gespeichert.');
        return Response::redirect('/verwaltung/benutzer#gruppen');
    }

    private function userSave(Request $r, int $id, string $admin): Response {
        $user = $this->users->find($id);
        if (!$user) throw new Problem('Benutzer nicht gefunden.', 404);
        $moduleAdmin = $r->list('modul_admin');
        $entries = $r->list('recht');
        $roles = $r->field('rollen_gesendet') === '1' ? array_map('strval', $r->list('rolle')) : null;
        $rights = [];
        foreach ($entries as $entry) {
            [$m, $right] = array_pad(explode(':', (string)$entry, 2), 2, '');
            $rights[$m][] = $right;
        }
        try {
            $besuch = is_array($r->post['hb'] ?? null) ? Besuchsdaten::kontoPruefen($this->db, $id, $r->post['hb']) : null;
            $this->db->transaction(function () use ($id, $r, $moduleAdmin, $rights, $roles, $besuch): void {
                if ($besuch !== null) Besuchsdaten::personSpeichern($this->db, $id, $besuch);
                $self = $id === (int)$this->session['user_id'];
                $this->users->update($id, $r->field('display', 80), $self || $r->field('admin') === '1', $self || $r->field('active') === '1');
                if ($roles !== null) $this->users->setRoles($id, $roles);
                if ($r->field('farbe', 2) !== '' && (int)$r->field('farbe', 2) !== $this->users->farbe($id)) $this->users->farbeSetzen($id, (int)$r->field('farbe', 2));
                foreach (array_keys($this->modules->all()) as $m) $this->users->setAccess($id, $m, in_array($m, $moduleAdmin, true), $rights[$m] ?? []);
                $this->users->setBasisRechte($id, $rights['core'] ?? []);
                foreach (array_diff(array_keys($rights), array_keys($this->modules->all()), ['core']) as $unknown) throw new Problem('Unbekanntes Modul.', 422);
            });
        } catch (Problem | \InvalidArgumentException $e) {
            return $this->userEdit($id, $e->getMessage());
        }
        $after = $this->users->find($id);
        $summary = [];
        if ((int)$after['admin'] === 1) $summary[] = 'basis-admin';
        elseif ($this->users->basisRechte($id)) $summary[] = 'basis:' . implode('/', $this->users->basisRechte($id));
        foreach ($this->users->access($id) as $m => $a) $summary[] = $m . ($a['admin'] ? ':admin' : '') . ($a['rights'] ? ':' . implode('/', $a['rights']) : '');
        $this->audit->write($admin, 'benutzer-geaendert', $after['login'] . ' ' . ((int)$after['active'] ? '' : 'gesperrt ') . implode(',', $summary));
        // Neue Admin-Rolle ohne OTP: offene Sitzungen beenden, damit die nächste Anmeldung die App-Einrichtung verlangt.
        if ($this->users->otpPflicht($after) && !$this->users->hasOtp($after) && $id !== (int)$this->session['user_id']) $this->db->query('DELETE FROM sessions WHERE user_id=?', [$id]);
        return $this->userList('Gespeichert: ' . $after['login'] . '.');
    }

    private function userLink(int $id, string $admin): Response {
        $user = $this->users->find($id);
        if (!$user) throw new Problem('Benutzer nicht gefunden.', 404);
        if ($id === (int)$this->session['user_id']) throw new Problem('Ihr eigenes Passwort ändern Sie in Ihrem Konto (Mein Konto → Passwort).', 409);
        if ($this->users->needsOtp($user)) throw new Problem('Admin-Konten werden nur an der Server-Konsole zurückgesetzt.', 403);
        $this->users->resetCredentials($id);
        $this->audit->write($admin, 'einrichtungslink-erzeugt', $user['login']);
        return $this->userEdit($id, null, $this->users->setupToken($id));
    }

    private function userDelete(int $id, string $admin): Response {
        $user = $this->users->find($id);
        if (!$user) throw new Problem('Benutzer nicht gefunden.', 404);
        if ($id === (int)$this->session['user_id']) throw new Problem('Das eigene Konto kann nicht gelöscht werden.', 409);
        $this->users->delete($id);
        $this->audit->write($admin, 'benutzer-geloescht', $user['login']);
        return $this->userList('Gelöscht: ' . $user['login'] . '.');
    }

    /** Zeitfeld mit Einheit: Wert + Minuten/Stunden/Tage (nur Einheiten ab $smallest). */
    private function durationField(string $name, string $label, int $seconds, array $units): string {
        $factor = ['min' => 60, 'h' => 3600, 'd' => 86400]; $names = ['min' => 'Minuten', 'h' => 'Stunden', 'd' => 'Tage'];
        $unit = $units[0];
        foreach (array_reverse($units) as $u) if ($seconds % $factor[$u] === 0) { $unit = $u; break; }
        $options = '';
        foreach ($units as $u) $options .= '<option value="' . $u . '"' . ($u === $unit ? ' selected' : '') . '>' . $names[$u] . '</option>';
        return '<label>' . V::h($label) . '<span class="row"><input type="number" name="' . $name . '" min="1" value="' . intdiv($seconds, $factor[$unit]) . '" required>'
            . '<select name="' . $name . '_einheit" aria-label="Einheit">' . $options . '</select></span></label>';
    }

    private function accessPage(?string $error = null, ?string $notice = null): Response {
        return Response::html(V::page('Zugang', $this->accessBody($error, $notice), $this->nav(), $this->config->practice), $error ? 422 : 200);
    }

    /** Schlüsseltausch der Verbindung (von praxisherz-web nach `nginx -t` gemerkt): true = X25519MLKEM768, false = klassisch, null = unbekannt. */
    private function tlsPq(): ?bool {
        $d = json_decode((string)@file_get_contents($this->config->dataDir . '/tls.json'), true);
        return is_array($d) && is_bool($d['pq'] ?? null) ? $d['pq'] : null;
    }

    private function tlsZeile(): string {
        $pq = $this->tlsPq();
        return '<p class="muted klein" id="tls-pq">Verschlüsselung der Verbindung (Browser ↔ Server): '
            . ($pq === true ? '<span class="tag ok">nachquantensicher</span> Schlüsseltausch X25519 + ML-KEM-768 für Browser, die ihn kennen (sonst X25519).'
                : ($pq === false ? '<span class="tag warn">klassisch</span> Das OpenSSL dieses Servers kennt ML-KEM noch nicht (X25519/P-256). Nach einem Systemupdate schaltet das nächste Praxisherz-Update es von selbst ein.'
                    : 'noch nicht ermittelt (nach dem nächsten Update oder Modulwechsel).')) . '</p>';
    }

    private function accessBody(?string $error = null, ?string $notice = null): string {
        return V::error($error) . V::notice($notice) . $this->tlsZeile() . '<form method="post" action="/verwaltung/zugang">' . V::csrf($this->session['csrf'])
            . $this->durationField('idle', 'Abmelden nach … ohne Aktion (5 Minuten bis 1 Jahr)', $this->auth->idleSeconds(), ['min', 'h', 'd'])
            . $this->durationField('max', 'Höchstdauer einer Sitzung (1 Stunde bis 1 Jahr)', $this->auth->maxSeconds(), ['h', 'd'])
            . '<div class="hilfe-zeile">' . V::checkbox('otp_pflicht', '1', 'Authenticator-App für Admin-Konten verlangen', $this->users->otpPflichtAn())
            . V::hilfe('Mit Haken: ohne App kein Zugang, bis sie eingerichtet ist. Ohne diesen Haken ist die App für Admins dringend empfohlen und rot markiert, aber nicht Pflicht – etwa für die Ersteinrichtung.') . '</div>'
            . '<div class="hilfe-zeile">' . V::checkbox('personen', '1', 'Auf der Anmeldeseite die zuletzt an diesem PC angemeldeten Personen zeigen', ($this->db->setting('login_personen') ?? '1') === '1')
            . V::hilfe('Nur Namen, je PC im Browser gemerkt. Zwei Minuten vor der Abmeldung erscheint oben eine Leiste mit „Angemeldet bleiben“. Neben dem Namen in der Seitenleiste steht der Knopf „Benutzer wechseln“. '
                . 'Gemerkte Geräte bleiben bis zu 30 Tage ohne Nutzung und höchstens 6 Monate angemeldet, nur aus dem Netz der Anmeldung.') . '</div><button>Speichern</button></form>';
    }

    private static function seconds(Request $r, string $name, int $default): int {
        $factor = ['min' => 60, 'h' => 3600, 'd' => 86400];
        $unit = $r->field($name . '_einheit', 5);
        return max(0, (int)$r->field($name, 10)) * ($factor[$unit] ?? $default);
    }

    private function accessSave(Request $r, string $admin): Response {
        try {
            $idle = self::seconds($r, 'idle', 60); $max = self::seconds($r, 'max', 3600);
            if ($idle % 60 !== 0 || $max % 3600 !== 0) throw new Problem('Die Höchstdauer einer Sitzung gibt es nur in ganzen Stunden oder Tagen.', 422);
            $this->auth->saveTimes(intdiv($idle, 60), intdiv($max, 3600));
            $this->db->store('login_personen', $r->field('personen') === '1' ? '1' : '0');
            $pflicht = $r->field('otp_pflicht') === '1';
            if ($pflicht && !$this->users->otpPflichtAn()) {
                // Ab jetzt Pflicht: offene Sitzungen von Admins ohne App enden (außer der eigenen), die nächste Anmeldung verlangt die Einrichtung.
                $ich = (int)$this->session['user_id'];
                foreach ($this->users->all() as $u) if ((int)$u['id'] !== $ich && !$u['otp'] && $this->users->needsOtp(['id' => $u['id'], 'admin' => $u['admin'] ? 1 : 0])) $this->db->query('DELETE FROM sessions WHERE user_id=?', [(int)$u['id']]);
            }
            $this->db->store('sicherheit.otp_pflicht', $pflicht ? '1' : '0');
        } catch (Problem $e) {
            return $this->securityPage($e->getMessage(), null, 'zugang');
        }
        $this->audit->write($admin, 'zugang-gespeichert', 'abmeldezeiten, app ' . ($this->users->otpPflichtAn() ? 'pflicht' : 'empfohlen'));
        return $this->securityPage(null, 'Gespeichert.', 'zugang');
    }

    /** Inhalt einer fertigen Seite ohne Rahmen und Überschrift (für zusammengelegte Seiten). */
    private static function inner(Response $page): string {
        return preg_match('#</h1>(?:</div></header>)?(.*)</main>#s', $page->body, $m) ? $m[1] : '';
    }

    /** Attribute für passwort.js (Stärkebalken): Regeln, Anmeldename (fest oder aus einem Feld des Formulars). */
    private function passwordAttrs(string $login = '', string $loginField = ''): string {
        $p = PasswordPolicy::load($this->db);
        return 'data-staerke="1" data-min="' . $p['min'] . '" data-klassen="' . $p['klassen'] . '" data-min-staerke="' . $p['staerke'] . '" data-schwach="' . ($p['schwach'] ? '1' : '0') . '"'
            . ($login !== '' && $p['login'] ? ' data-login="' . V::h($login) . '"' : '') . ($loginField !== '' && $p['login'] ? ' data-login-feld="' . V::h($loginField) . '"' : '');
    }

    /** Abschnitt „Passwörter“ der Sicherheitsseite: Regeln einstellen, bei zu lockeren Werten warnen. */
    private function passwordRulesBody(): string {
        $p = PasswordPolicy::load($this->db);
        $warn = PasswordPolicy::warnings($p);
        $o = $warn ? '<ul class="warnliste" role="alert">' . implode('', array_map(fn($w) => '<li class="' . $w['stufe'] . '"><strong>Warnung:</strong> ' . V::h($w['text']) . '</li>', $warn)) . '</ul>'
            : '<p class="notice" role="status">Die Regeln sind streng genug.</p>';
        $opt = '';
        foreach (PasswordPolicy::STAERKE as $i => $t) $opt .= '<option value="' . $i . '"' . ($p['staerke'] === $i ? ' selected' : '') . '>' . V::h($t) . '</option>';
        $kl = '';
        foreach ([1 => '1 (keine Vorgabe)', 2 => '2 Zeichenarten', 3 => '3 Zeichenarten', 4 => 'alle 4 Zeichenarten'] as $i => $t) $kl .= '<option value="' . $i . '"' . ($p['klassen'] === $i ? ' selected' : '') . '>' . V::h($t) . '</option>';
        return $o . '<form method="post" action="/verwaltung/passwortregeln">' . V::csrf($this->session['csrf']) . '<div class="form-zwei">'
            . V::input('min', 'Mindestlänge in Zeichen (6 bis 64, empfohlen 12 oder mehr)', 'number', (string)$p['min'], 'min="6" max="64" required')
            . '<label>Zeichenarten (Kleinbuchstaben, Großbuchstaben, Ziffern, Sonderzeichen)<select name="klassen">' . $kl . '</select></label>'
            . '<label>Mindeststärke (der Balken beim Festlegen eines Passworts)<select name="staerke">' . $opt . '</select></label></div>'
            . '<label class="check"><input type="checkbox" name="schwach" value="1"' . ($p['schwach'] ? ' checked' : '') . '> Häufige Passwörter und Muster („passwort“, „123456“, „qwertz“) ablehnen</label>'
            . '<label class="check"><input type="checkbox" name="login" value="1"' . ($p['login'] ? ' checked' : '') . '> Passwörter mit dem Anmeldenamen ablehnen</label>'
            . '<p class="row-buttons hilfe-zeile"><button>Speichern</button>' . V::hilfe('Die Regeln gelten für neue und geänderte Passwörter. Bestehende Passwörter bleiben gültig, bis sie geändert werden.') . '</p></form>';
    }

    private function passwordRulesSave(Request $r, string $admin): Response {
        try {
            PasswordPolicy::save($this->db, ['min' => $r->field('min', 3), 'klassen' => $r->field('klassen', 2), 'staerke' => $r->field('staerke', 2),
                'schwach' => $r->field('schwach', 2) === '1', 'login' => $r->field('login', 2) === '1']);
        } catch (Problem $e) {
            return $this->securityPage($e->getMessage(), null, 'passwoerter');
        }
        $this->audit->write($admin, 'passwortregeln-gespeichert', 'passwortregeln');
        return $this->securityPage(null, 'Gespeichert.', 'passwoerter');
    }

    /**
     * Virenschutz (ClamAV) als freiwillige Ergänzung aus der Weboberfläche (Wunsch des Nutzers 20.12.2026): ein Knopf richtet ihn ein, ein
     * zweiter entfernt ihn. Genutzt wird er vom Modul Dokumente für Anhänge von E-Mails und vom Fragebogen für hochgeladene Dokumente.
     */
    private function virenStand(): array {
        try {
            return $this->con()->status()['virenschutz'];
        } catch (Problem) {
            return ['zustand' => 'aus', 'meldung' => '', 'zeit' => 0, 'signaturen' => 0];   // Dienst der Verbindungen hat noch keinen Stand geschrieben
        }
    }

    private function virenBody(): string {
        $v = $this->virenStand();
        $z = (string)$v['zustand'];
        $knopf = fn(string $aktion, string $text, string $klasse, string $extra = '') => '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden($aktion, ['zurueck' => 'viren'])
            . '<button class="' . $klasse . '"' . $extra . '>' . V::h($text) . '</button></form>';
        $o = '<p class="hilfe-zeile">Prüft Anhänge eingehender E-Mails und Dokumente, die Patienten mit dem Fragebogen hochladen, auf bekannte Schadprogramme, bevor sie jemand öffnen kann. '
            . V::hilfe('ClamAV ist frei und kostet nichts. Es läuft als Dienst auf diesem Server und lädt mehrmals täglich neue Virensignaturen aus dem Internet. Es braucht etwa 1,5 GB Arbeitsspeicher. Erkannt werden nur bekannte Schadprogramme – Vorsicht bei unerwarteten Anhängen bleibt nötig. Genutzt wird es von den Modulen Dokumente (E-Mail-Postfächer) und Fragebogen (Dokumente hochladen); befallene Dateien werden gelöscht und genannt.') . '</p>';
        if ($z === 'laeuft_einrichtung') return $o . '<p><span class="tag warn">wird eingerichtet …</span> Programm und Virensignaturen werden geladen. Das dauert einige Minuten; die Seite lädt von selbst neu.</p>';
        if ($z === 'wird_entfernt') return $o . '<p><span class="tag warn">wird entfernt …</span> Die Seite lädt von selbst neu.</p>';
        if ($z === 'bereit' || $z === 'gestoert') {
            $sig = (int)$v['signaturen'];
            $alt = $sig > 0 && $sig < time() - 3 * 86400;
            $o .= '<p>' . ($z === 'bereit' ? '<span class="tag ok">✓ eingerichtet</span>' : '<span class="tag err">antwortet nicht</span> Der Prüfdienst läuft nicht oder ist unvollständig eingerichtet. „Neu einrichten“ behebt das.')
                . ($sig > 0 ? ' <span class="' . ($alt ? 'tag warn' : 'muted') . '">Virensignaturen vom ' . V::h(V::date($sig)) . ($alt ? ' – älter als drei Tage (Internetzugang des Servers prüfen)' : '') . '</span>' : '') . '</p>'
                . '<p class="actions">' . ($z === 'gestoert' ? $knopf('virenschutz', 'Neu einrichten', 'primary') . ' ' : '') . $knopf('virenschutz-weg', 'Virenschutz entfernen', 'danger', ' data-loeschen="Virenschutz entfernen?"') . '</p>';
            return $o;
        }
        if ($z === 'fehler') $o .= '<p class="error">Die Einrichtung ist gescheitert: ' . V::h((string)$v['meldung']) . '</p>';
        return $o . '<p><span class="tag opt">nicht eingerichtet</span> Ohne Virenschutz nimmt Praxisherz weiter nur PDF und Bilder an und sperrt gefährliche Dateiarten.</p>'
            . '<p class="actions">' . $knopf('virenschutz', 'Virenschutz einrichten', 'primary') . '</p>';
    }

    /** Sicherheit (Entwurf A, 28.11.2026): Reiter Firewall | Zugang | Passwörter | Protokoll oben rechts (`?bereich=`). */
    private function securityPage(?string $error = null, ?string $notice = null, ?string $bereich = null): Response {
        $bereiche = ['schutz' => ['Schutz prüfen', 'st:haken'], 'firewall' => ['Firewall', 'st:mauer'], 'zugang' => ['Zugang', 'st:zeit'], 'karte' => ['Karten', 'karte'], 'passwoerter' => ['Passwörter', 'st:schloss'], 'viren' => ['Virenschutz', 'virus'], 'protokoll' => ['Protokoll', 'verlauf'], 'diagnose' => ['Diagnose', 'puls']];
        $bereich ??= (string)($this->req?->query['bereich'] ?? '');
        if (!isset($bereiche[$bereich])) $bereich = 'schutz';
        try {
            $fwState = (string)$this->fw()->status()['state'];
        } catch (Problem $e) {
            $fwState = 'off';
        }
        $pwWarn = PasswordPolicy::warnings(PasswordPolicy::load($this->db)) !== [];
        $schutz = [];
        try { $schutz = $this->schutz()->punkte(); } catch (\Throwable) { /* ohne Punkte bleibt der Reiter leer */ }
        // Acht Bereiche: wie in den Einstellungen der Module als Liste links (jeder Bereich bleibt ein Klick), nicht als acht Knöpfe im Kopf.
        $leiste = '';
        foreach ($bereiche as $id => [$text, $icon]) {
            $offen = ($id === 'passwoerter' && $pwWarn) || ($id === 'firewall' && $fwState === 'pending') || ($id === 'schutz' && Schutz::rot($schutz) > 0);
            $leiste .= '<a href="/verwaltung/sicherheit' . ($id === 'schutz' ? '' : '?bereich=' . $id) . '"' . ($id === $bereich ? ' aria-current="page" class="an"' : '') . '>' . V::icon($icon) . '<span>' . V::h($text) . '</span>'
                . ($offen ? '<span class="einst-pkt gelb" title="Hier ist etwas zu tun"></span>' : '') . '</a>';
        }
        $refresh = null;
        if ($bereich === 'schutz') {
            $prueft = $this->ov()->pruefung();
            [$titel, $inhalt] = ['Schutz prüfen', $schutz ? Schutz::karte($schutz, V::csrf($this->session['csrf']), $prueft) : '<p class="error">Die Liste lässt sich gerade nicht zusammenstellen. Bitte die Seite neu laden.</p>'];
            $inhalt .= '<h2 id="luecke">Sicherheitslücke melden</h2><p>Haben Sie in Praxisherz selbst eine Schwachstelle gefunden? Melden Sie sie bitte nicht öffentlich. <strong>Schicken Sie keine Patientendaten mit.</strong></p>'
                . '<p class="actions"><a class="button secondary mit-icon" href="https://praxisherz.de/hilfe/support/" target="_blank" rel="noopener noreferrer">' . V::icon('oeffnen') . 'Kontaktformular öffnen</a> '
                . '<a class="button secondary mit-icon" href="https://github.com/hau-si/praxisherz/security" target="_blank" rel="noopener noreferrer">' . V::icon('oeffnen') . 'Sicherheitsseite bei GitHub</a></p>';
            if ($prueft) $refresh = '4; url=/verwaltung/sicherheit?bereich=schutz';
        } elseif ($bereich === 'firewall') {
            try {
                $fw = $this->firewallPage();
                $inhalt = self::stripCards(self::inner($fw));
                $refresh = $fw->header('Refresh');
            } catch (Problem $e) {
                $inhalt = '<p class="muted">' . V::h($e->getMessage()) . '</p>';
            }
            $titel = 'Firewall';
        } elseif ($bereich === 'zugang') {
            [$titel, $inhalt] = ['Zugang (Abmeldezeiten)', $this->accessBody()];
        } elseif ($bereich === 'karte') {
            [$titel, $inhalt] = ['Anmeldung mit Mitarbeiterkarte', $this->kartenBody()];
            if (($a = $this->karten()->anlernen()) && !isset($a['ergebnis'])) $refresh = '3; url=/verwaltung/sicherheit?bereich=karte';
        } elseif ($bereich === 'passwoerter') {
            [$titel, $inhalt] = ['Passwörter', $this->passwordRulesBody()];
        } elseif ($bereich === 'viren') {
            [$titel, $inhalt] = ['Virenschutz', $this->virenBody()];
            if (in_array($this->virenStand()['zustand'], ['laeuft_einrichtung', 'wird_entfernt'], true)) $refresh = '5; url=/verwaltung/sicherheit?bereich=viren';
        } elseif ($bereich === 'diagnose') {
            $wartung = new Wartung($this->db);
            // Diagnose-Paket (Wunsch des Nutzers, 28.11.2026): Der Admin sieht vorab genau, was in der Datei steht.
            $claude = '<h2 id="claude">Hilfe mit Claude</h2><p>Öffnet Claude (claude.ai) in Ihrem eigenen Konto mit einer vorbereiteten Frage. Claude liest dann Anleitung und Quelltext von Praxisherz nach und führt Sie durch die Schritte. '
                . 'Dafür muss im Claude-Konto die Websuche eingeschaltet sein. <strong>Bitte keine Patientendaten, Namen oder Passwörter eingeben.</strong> Antworten können falsch sein.</p>'
                . '<p class="actions"><a class="button secondary mit-icon" href="' . V::h(Diagnose::hilfeLink()) . '" target="_blank" rel="noopener noreferrer">' . V::icon('oeffnen') . 'Mit Claude fragen</a></p>';
            [$titel, $inhalt] = ['Diagnose-Paket', '<p>Bei einer Störung können Sie diese Datei an die Person weitergeben, die Ihnen hilft. Sie enthält Versionen, Auslastung, offene Einrichtungspunkte und das Update-Protokoll – '
                . '<strong>keine Patientendaten, keine Benutzernamen, keine Zugangsdaten und keine Netzadressen</strong>. Den vollständigen Inhalt können Sie unten ansehen.</p>'
                . '<p class="actions"><a class="button primary mit-icon" href="/verwaltung/sicherheit/diagnose.txt" download>' . V::icon('st:herunter') . 'Diagnose-Paket herunterladen</a></p>'
                . '<details class="how"><summary>Inhalt ansehen</summary><pre class="diagnose" tabindex="0">' . V::h($this->diagnoseText()) . '</pre></details>' . $wartung->protokollTeil(V::csrf($this->session['csrf'])) . $claude];
            if (is_file($this->db->directory . '/anfragen/wartung.json')) $refresh = '3; url=/verwaltung/sicherheit?bereich=diagnose';
        } else {
            [$titel, $inhalt] = ['Protokoll', self::stripCards(self::inner($this->protocol()))];
        }
        $body = V::error($error) . V::notice($notice) . '<div class="einst-an"><nav class="einst-nav" aria-label="Sicherheit">' . $leiste . '</nav><div class="einst-inhalt"><section class="card" id="' . $bereich . '"><h2>' . V::h($titel) . '</h2>' . $inhalt . '</section></div></div>';
        V::$status = ['Firewall' => [$fwState === 'active', 'aktiv', $fwState === 'pending' ? 'wartet auf Bestätigung' : 'aus']];
        $response = Response::html(V::page('Sicherheit', $body, $this->nav(), $this->config->practice), $error ? 422 : 200);
        if ($refresh !== null) $response->with('Refresh', $refresh);
        return $response;
    }

    // ---- Einrichtungsassistent (Entwurf A „Schritt für Schritt“, Wahl des Nutzers 29.11.2026) -----------------------------

    private const ASSISTENT = [1 => 'Praxis', 2 => 'Erstes Konto', 3 => 'Module', 4 => 'Arbeitsplatz', 5 => 'Sicherung'];

    /** @return array<int,bool> Schritt → erledigt (aus dem tatsächlichen Zustand, nicht aus Klicks) */
    private function assistentStand(): array {
        $plaetze = false;
        try { $plaetze = (bool)$this->ap()->liste(); } catch (\Throwable) { /* ohne Agent-Verwaltung offen */ }
        return [1 => $this->config->practice !== '', 2 => count($this->users->all()) > 1, 3 => (bool)$this->modules->all(), 4 => $plaetze,
            5 => $this->backup !== null && $this->backup->status()['eingerichtet']];
    }

    /** Noch zu installierende Module aus Schritt 3 (die Modulverwaltung nimmt immer nur einen Auftrag an). @return list<string> */
    private function assistentWarteschlange(): array {
        $q = json_decode((string)$this->db->setting('assistent.module'), true);
        return is_array($q) ? array_values(array_filter($q, fn($x) => is_string($x) && preg_match('/^[a-z][a-z0-9-]{1,28}$/D', $x))) : [];
    }

    /** Nächstes Modul der Warteschlange beauftragen, sobald die Modulverwaltung frei ist. @return list<string> was noch aussteht */
    private function assistentWeiterInstallieren(): array {
        $q = $this->assistentWarteschlange();
        if (!$q || !$this->store) return [];
        $st = $this->store->status();
        $da = array_column($st['installed'], 'id');
        $verfuegbar = array_column($st['available'], 'id');
        $q = array_values(array_filter($q, fn($id) => !in_array($id, $da, true) && in_array($id, $verfuegbar, true)));
        if ($q && !$st['pending'] && !$st['running']) {
            try { $this->store->install($q[0]); } catch (Problem) { /* beim nächsten Aufruf erneut */ }
        }
        $this->db->store('assistent.module', json_encode($q));
        return $q;
    }

    private function assistentPage(?string $error = null, ?string $link = null, ?int $schritt = null): Response {
        $stand = $this->assistentStand();
        $schritt ??= (int)($this->req?->query['schritt'] ?? 0);
        if ($schritt < 1 || $schritt > 6) { $schritt = 6; foreach ($stand as $n => $ok) if (!$ok) { $schritt = $n; break; } }
        $csrf = V::csrf($this->session['csrf']);
        $leiste = '<ol class="as-schritte">';
        foreach (self::ASSISTENT as $n => $name) {
            $leiste .= '<li class="' . ($n === $schritt ? 'jetzt' : ($stand[$n] ? 'fertig' : '')) . '"><a href="/verwaltung/assistent?schritt=' . $n . '"' . ($n === $schritt ? ' aria-current="step"' : '') . '><b>' . ($stand[$n] ? '✓' : $n) . '</b>' . $name . '</a></li>';
        }
        $leiste .= '</ol>';
        $form = fn(string $aktion, string $inhalt) => '<form method="post" action="/verwaltung/assistent" class="as-form">' . $csrf . '<input type="hidden" name="aktion" value="' . $aktion . '">' . $inhalt . '</form>';
        $fuss = fn(string $haupt) => '<p class="as-fuss">' . ($schritt > 1 ? '<a class="button secondary" href="/verwaltung/assistent?schritt=' . ($schritt - 1) . '">Zurück</a>' : '') . '<span class="as-fuell"></span>'
            . '<a class="button secondary" href="/verwaltung/assistent?schritt=' . ($schritt + 1) . '">' . ($stand[$schritt] ?? false ? 'Weiter' : 'Später') . '</a> ' . $haupt . '</p>';
        $erledigt = fn(string $text) => '<p class="notice">✓ ' . $text . '</p>';
        $refresh = null;
        if ($schritt === 1) {
            $inhalt = '<h2>Schritt 1 von 5: Wie heißt Ihre Praxis?</h2><p class="muted">Der Name steht oben links, auf Belegen und Terminzetteln. Anschrift und Bankverbindung tragen Sie später unter Einrichtung → Praxisdaten ein.</p>'
                . $form('praxis', V::input('praxis', 'Name der Praxis', 'text', $this->config->practice, 'maxlength="60" required placeholder="z. B. Praxis Dr. med. Erika Beispiel"') . $fuss('<button class="primary">Speichern und weiter</button>'));
        } elseif ($schritt === 2) {
            $gruppen = '';
            foreach (['MFA' => 'Medizinische Fachangestellte', 'Arzt' => 'Ärztin oder Arzt'] as $g => $t) $gruppen .= '<option value="' . $g . '">' . $t . ' (Gruppe ' . $g . ')</option>';
            $inhalt = '<h2>Schritt 2 von 5: Wer arbeitet außer Ihnen mit Praxisherz?</h2><p class="muted">Legen Sie das erste Konto an; weitere folgen unter Einrichtung → Benutzer und Gruppen. Das Passwort wählt die Person selbst über einen einmaligen Link.</p>'
                . ($stand[2] ? $erledigt(count($this->users->all()) - 1 . ' weitere Konten sind angelegt.') : '')
                . ($link ? '<div class="notice"><p><strong>Einmaliger Einrichtungslink</strong> (3 Tage gültig, wird nur jetzt angezeigt). Bitte der Person weitergeben, nicht per unverschlüsselter E-Mail:</p><p><code class="secret">' . V::h($link) . '</code></p></div>' : '')
                . $form('konto', '<div class="as-felder">' . V::input('login', 'Anmeldename (klein, ohne Leerzeichen)', 'text', '', 'autocapitalize="none" maxlength="64" required') . V::input('display', 'Vor- und Nachname', 'text', '', 'maxlength="80" required')
                    . '<label>Aufgabe in der Praxis<select name="gruppe">' . $gruppen . '</select></label></div>' . $fuss('<button class="primary">Konto anlegen</button>'));
        } elseif ($schritt === 3) {
            $wartet = $this->assistentWeiterInstallieren();
            $st = $this->store ? $this->store->status() : ['installed' => [], 'available' => [], 'running' => null, 'pending' => false, 'service' => false];
            $karten = '';
            foreach ($st['installed'] as $m) $karten .= '<div class="as-wahl an"><span class="as-box an">✓</span><span><strong>' . V::h($m['name']) . '</strong><small>installiert</small></span></div>';
            foreach ($st['available'] as $m) {
                $laeuft = in_array($m['id'], $wartet, true);
                $karten .= '<label class="as-wahl' . ($laeuft ? ' an' : '') . '"><input type="checkbox" name="modul[]" value="' . V::h($m['id']) . '"' . ($laeuft ? ' checked disabled' : '') . '><span><strong>' . V::h($m['name']) . '</strong><small>'
                    . V::h($laeuft ? 'wird installiert …' : mb_substr((string)$m['description'], 0, 90)) . '</small></span></label>';
            }
            if ($wartet) $refresh = '5; url=/verwaltung/assistent?schritt=3';
            $inhalt = '<h2>Schritt 3 von 5: Welche Module möchten Sie nutzen?</h2><p class="muted">Sie können später jederzeit weitere hinzufügen oder entfernen (Einrichtung → Module).</p>'
                . ($wartet ? '<p class="notice" role="status">Es wird installiert: noch ' . count($wartet) . (count($wartet) === 1 ? ' Modul' : ' Module') . '. Die Seite lädt von selbst neu; Sie können schon weitergehen.</p>' : '')
                . (!$st['service'] ? '<p class="error">Die Modulverwaltung ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>' : '')
                . ($karten === '' ? '<p class="muted leerstand">Keine Module gefunden. Unter Einrichtung → Module lässt sich nach Modulen suchen.</p>' : $form('module', '<div class="as-raster">' . $karten . '</div>' . $fuss($st['available'] && !$wartet ? '<button class="primary">Gewählte installieren</button>' : '')));
        } elseif ($schritt === 4) {
            $inhalt = '<h2>Schritt 4 von 5: Den ersten Praxis-PC einrichten</h2><p class="muted">Der Praxisherz-Agent richtet auf einem PC alles in einem Schritt ein: Zertifikat, Drucker und den Aufruf aus T2med. Laden Sie das Paket an dem PC herunter, an dem Sie gerade sitzen, und führen Sie es einmal aus. Kennt der PC den Namen des Servers noch nicht, öffnen Sie Praxisherz dort über die IP-Adresse des Servers – den Namen trägt das Paket dann selbst ein.</p>'
                . ($stand[4] ? $erledigt('Mindestens ein Arbeitsplatz ist verbunden.') : '')
                . '<p class="actions"><a class="button primary mit-icon" href="/hilfe/arbeitsplatz?einrichten=1">' . V::icon('st:herunter') . 'Paket und Anleitung öffnen</a></p>' . $fuss('');
        } elseif ($schritt === 5) {
            $inhalt = '<h2>Schritt 5 von 5: Datensicherung</h2><p class="muted">Ohne Sicherung sind bei einem Defekt alle Daten verloren. Sie wählen ein Ziel (z. B. ein Netzlaufwerk) und drucken das Passwortblatt aus; danach sichert Praxisherz jede Nacht von selbst.</p>'
                . ($stand[5] ? $erledigt('Die Datensicherung ist eingerichtet.') : '')
                . '<p class="actions"><a class="button primary mit-icon" href="/verwaltung/sicherung">' . V::icon('st:backup') . 'Sicherung einrichten</a></p>' . $fuss('');
        } else {
            $offen = array_keys(array_filter($stand, fn($ok) => !$ok));
            $this->db->store('assistent.fertig', '1');
            $inhalt = '<h2>' . ($offen ? 'Fast geschafft' : 'Geschafft ✓') . '</h2><p>' . ($offen ? 'Noch offen: ' . V::h(implode(', ', array_map(fn($n) => self::ASSISTENT[$n], $offen))) . '. Sie können jederzeit hierher zurückkehren.'
                : 'Die fünf Grundschritte sind erledigt.') . ' Alles Weitere – T2med, Kartenleser, Drucker – zeigt die Liste unter Startseite → Einrichtung, das Wichtigste zuerst.</p>'
                . '<p class="as-fuss"><a class="button secondary" href="/verwaltung/assistent?schritt=5">Zurück</a><span class="as-fuell"></span><a class="button primary" href="/verwaltung/einrichtung">Zur Einrichtungsliste</a> <a class="button secondary" href="/">Zur Startseite</a></p>';
        }
        $response = Response::html(V::page('Einrichtungsassistent', V::error($error) . $leiste . '<section class="card as-karte">' . $inhalt . '</section><p class="muted hilfe-verweis">' . V::icon('hilfe') . '<span>Jeder Schritt mit Bildern: <a href="/hilfe/installation#assistent">Praxisherz installieren – Schritt für Schritt</a></span></p>', $this->nav(), $this->config->practice, 'Einrichtung'), $error ? 422 : 200);
        return $refresh !== null ? $response->with('Refresh', $refresh) : $response;
    }

    private function assistentAction(Request $r, string $admin): Response {
        $aktion = $r->field('aktion', 20);
        try {
            if ($aktion === 'praxis') {
                $name = trim($r->field('praxis', 200));
                if ($name === '') throw new Problem('Bitte den Namen der Praxis eintragen.', 422);
                $this->srv()->save(implode("\n", $this->config->hostnames), $name, false);
                $this->audit->write($admin, 'praxisname', $name);
                $this->flash('Der Name wird übernommen und erscheint gleich überall.');
                return Response::redirect('/verwaltung/assistent?schritt=2');
            }
            if ($aktion === 'konto') {
                $gruppe = in_array($r->field('gruppe', 30), ['MFA', 'Arzt'], true) ? $r->field('gruppe', 30) : 'MFA';
                $id = $this->users->create($r->field('login', 64), $r->field('display', 80), false);
                $this->users->setRoles($id, [$gruppe]);
                $this->audit->write($admin, 'benutzer-angelegt', $this->users->find($id)['login'] . ' assistent ' . $gruppe);
                return $this->assistentPage(null, 'https://' . $this->config->hostnames[0] . '/einrichten?t=' . $this->users->setupToken($id), 2);
            }
            if ($aktion === 'module') {
                if (!$this->store) throw new Problem('Die Modulverwaltung ist nicht eingerichtet.', 503);
                $verfuegbar = array_column($this->store->status()['available'], null, 'id');
                $wahl = array_values(array_intersect(array_keys($verfuegbar), array_map('strval', $r->list('modul'))));
                if (!$wahl) throw new Problem('Bitte mindestens ein Modul anhaken oder mit „Später“ weitergehen.', 422);
                // Voraussetzungen zuerst (z. B. braucht Fax das Modul Telefon); fehlende werden ergänzt.
                $reihe = [];
                $dazu = function (string $id) use (&$dazu, &$reihe, $verfuegbar): void {
                    if (in_array($id, $reihe, true) || !isset($verfuegbar[$id])) return;
                    foreach ($verfuegbar[$id]['requires'] as $vor) $dazu($vor);
                    $reihe[] = $id;
                };
                foreach ($wahl as $id) $dazu($id);
                $this->db->store('assistent.module', json_encode($reihe));
                $this->audit->write($admin, 'assistent-module', implode(' ', $reihe));
                $this->assistentWeiterInstallieren();
                $this->flash(count($reihe) === 1 ? 'Das Modul wird installiert.' : count($reihe) . ' Module werden nacheinander installiert.');
                return Response::redirect('/verwaltung/assistent?schritt=3');
            }
            throw new Problem('Unbekannte Aktion.', 400);
        } catch (Problem $e) {
            return $this->assistentPage($e->getMessage(), null, ['praxis' => 1, 'konto' => 2, 'module' => 3][$aktion] ?? null);
        }
    }

    private function schutz(): Schutz {
        $adressen = array_filter([(string)($_SERVER['SERVER_ADDR'] ?? ''), ...$this->config->hostnames], static fn($h) => filter_var($h, FILTER_VALIDATE_IP) !== false);
        return new Schutz($this->db, $this->users, $this->ov(), $this->updates, $this->backup, $this->virenStand(), array_values($adressen), $this->store, $this->mailFehlt());
    }

    /** Was fehlt, damit E-Mails der Basis ankommen (gleiche Adressen wie meldung.empfaenger): [Satz, Link], ['', ''] = nichts, null = nicht festzustellen. */
    private function mailFehlt(): ?array {
        try {
            if (!$this->connections) return null;
            $c = $this->connections->status();
            $an = ($this->backup?->status()['mail_an'] ?? []) ?: array_filter([(string)($c['grenzen']['mail'] ?? '')]);
        } catch (\Throwable) { return null; }
        if (!$an) return ['Es ist keine Adresse hinterlegt. Praxisherz meldet sich dann nur auf der Startseite.', $this->backup ? '/verwaltung/sicherung#benachrichtigung' : '/verwaltung/verbindungen?v=grenzen'];
        return empty($c['mail']) ? ['Praxisherz kann noch keine E-Mails verschicken und meldet sich nur auf der Startseite.', '/verwaltung/verbindungen?v=mail'] : ['', ''];
    }

    private function mailHinweis(): string {
        [$text, $link] = $this->mailFehlt() ?? ['', ''];
        return $text === '' ? '' : '<p class="muted small">Keine E-Mail möglich: ' . V::h($text) . ' <a href="' . $link . '">Einrichten</a></p>';
    }

    /** Punkte zum Abhaken und „Neu prüfen“ der Liste „Schutz prüfen“. */
    private function schutzDo(Request $r, string $admin): Response {
        try {
            $aktion = $r->field('aktion', 20);
            $punkt = $r->field('punkt', 20);
            if ($aktion === 'neu') $this->ov()->refresh();
            elseif (in_array($aktion, ['bestaetigen', 'zuruecknehmen'], true)) {
                $this->schutz()->bestaetigen($punkt, $aktion === 'bestaetigen', (string)($this->session['display'] ?: $admin));
                $this->audit->write($admin, 'schutz-' . $aktion, $punkt);
            } else throw new Problem('Unbekannte Aktion.', 422);
            $this->flash(['neu' => 'Es wird neu geprüft.', 'bestaetigen' => 'Vermerkt. In einem Jahr fragt Praxisherz wieder.', 'zuruecknehmen' => 'Zurückgenommen.'][$aktion]);
        } catch (Problem $e) {
            return $this->securityPage($e->getMessage(), null, 'schutz');
        }
        return Response::redirect('/verwaltung/sicherheit?bereich=schutz' . ($aktion !== 'neu' ? '#sp-' . $punkt : ''));
    }

    private function diagnoseText(): string {
        $ampeln = [];
        try { $ampeln = Schutz::ampeln($this->schutz()->punkte()); } catch (\Throwable) { /* dann ohne Ampeln */ }
        $punkte = [];
        try {
            $punkte = $this->ov()->core();
            foreach ($this->ov()->modules() as $m) foreach ($m['items'] as $i) $punkte[] = $i;
        } catch (\Throwable) { /* ohne Überblick eben ohne Punkte */ }
        try { $fw = (string)$this->fw()->status()['state']; } catch (\Throwable) { $fw = 'unbekannt'; }
        $sys = [];
        try { $sys = ($this->system ?? new SystemStatus())->read(); } catch (\Throwable) { /* ohne Werte */ }
        return Diagnose::text($this->config->version(), $this->modules->all(), $sys, $punkte, $this->updates?->status(), $this->backup?->status(), $fw, null, $ampeln);
    }

    private static function stripCards(string $html): string { return preg_replace('#</?section[^>]*>#', '', $html) ?? $html; }

    private function protocol(): Response {
        $lines = array_map(fn($l) => '<li><code>' . V::h($l) . '</code></li>', $this->audit->recent(200));
        $karten = array_map(fn($l) => '<li><code>' . V::h($l) . '</code></li>', $this->audit->karten());
        $kartenTeil = $karten || $this->karten()->an() ? '<h2 id="karten">Mitarbeiterkarten' . (($t = $this->audit->kartenFrist()) !== '' ? ', letzte ' . $t : '') . '</h2>'
            . ($karten ? '<ol class="log">' . implode('', $karten) . '</ol>' : '<p class="muted leerstand">Noch keine Einträge.</p>') : '';
        return Response::html(V::page('Protokoll', '<p>Anmeldungen und Änderungen, neueste zuerst. Ohne Passwörter, Codes und Patientendaten.</p><ol class="log">' . implode('', $lines) . '</ol>' . $kartenTeil,
            $this->nav(), $this->config->practice));
    }

    // ---- Firewall -----------------------------------------------------------------------------------------------
    private function fw(): Firewall {
        if (!$this->firewall) throw new Problem('Die Firewall ist auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->firewall;
    }

    private function firewallPage(?string $error = null, ?array $input = null): Response {
        $o = $this->fw()->overview($this->req->remote);
        $c = $input ?? $o['config'];
        $st = $o['status'];
        $csrf = V::csrf($this->session['csrf']);
        $labels = ['off' => 'aus', 'requested' => 'wird geladen …', 'pending' => 'geladen, wartet auf Bestätigung', 'active' => 'aktiv',
            'reverted' => 'zurückgesetzt (nicht bestätigt)', 'failed' => 'Fehler'];
        // „Zustand: aus“ stand doppelt unter der Marke der Überschrift; die Zeile erscheint nur noch, wenn sie mehr sagt (lädt, wartet, Fehler, Meldung).
        $body = V::error($error) . (in_array($st['state'], ['off', 'active'], true) && $st['message'] === '' ? ''
            : '<p>Zustand: <strong>' . V::h($labels[$st['state']] ?? $st['state']) . '</strong>' . ($st['message'] !== '' ? ' – ' . V::h($st['message']) : '') . '</p>');
        if ($st['state'] === 'pending') {
            $body .= '<form method="post" action="/verwaltung/firewall/bestaetigen" class="box notice">' . $csrf
                . '<p><strong>Diese Seite ist mit den neuen Regeln erreichbar?</strong> Dann jetzt bestätigen – sonst werden die vorherigen Regeln um '
                . V::h(date('H:i:s', (int)$st['deadline'])) . ' Uhr wiederhergestellt.</p><button>Firewall bestätigen</button></form>';
        }
        if (!$o['service']) $body .= '<p class="error">Der Firewall-Dienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>';
        if ($o['service'] && $input === null && in_array($st['state'], ['off', 'reverted', 'failed'], true)) {
            $body .= '<form method="post" action="/verwaltung/firewall/einschalten" class="box">' . $csrf . '<p><strong>Die Firewall ist aus.</strong> Einschalten lässt Praxisherz, Fernwartung (SSH), Drucken und die Ports Ihrer Module nur noch aus privaten Netzen zu, also aus der Praxis und über VPN. '
                . 'Danach bestätigen Sie innerhalb von 2 Minuten, sonst gilt wieder die alte Einstellung.</p><button>Firewall einschalten</button></form>'
                . '<p class="muted">Laufen auf diesem Server noch andere eigene Programme? Dann unten unter „Eigene Ports“ eintragen und „Firewall laden“ wählen.</p>';
        }
        if ($st['werk']) $body .= '<p class="hilfe-zeile">Unten können Sie den Zugang auf Ihr Praxisnetz eingrenzen.' . V::hilfe('Erlaubt sind alle privaten Netze, weil Server und PCs oft in verschiedenen liegen. Ports neuer Module öffnen sich für diese Netze von selbst, bis Sie hier selbst etwas wählen und laden.') . '</p>'
            . ($st['zu'] ? '<p class="error">Noch zu: Ports von ' . V::h(implode(', ', $st['zu'])) . ', die auch aus dem Internet erreichbar sein sollen (z. B. für den Telefonanbieter). Die Haken sind unten schon gesetzt: „Firewall laden“ und bestätigen.</p>' : '');
        $nets = [];
        foreach ($o['network']['interfaces'] as $i) foreach ($i['addresses'] as $a) if ($a['private']) $nets[$a['network']] = $i['name'];
        foreach ($c['cidrs'] as $n) $nets[$n] ??= 'gespeichert';
        $netBoxes = '';
        foreach ($nets as $n => $where) $netBoxes .= V::checkbox('networks[]', $n, $n . ' (' . $where . ')' . ($o['client']['network'] === $n ? ' – hier ist dieses Gerät' : ''), in_array($n, $c['cidrs'], true));
        $ports = '';
        foreach ($o['catalog'] as $id => $p) {
            $pname = str_starts_with((string)$p['name'], $p['module'] . ': ') ? substr((string)$p['name'], strlen($p['module'] . ': ')) : (string)$p['name'];   // Modulname nicht doppelt
            $ports .= V::checkbox('modules[]', $id, $p['module'] . ': ' . $pname . ' (' . $p['proto'] . ' ' . $p['ports'] . ($p['scope'] === 'any' ? ', von überall' : '') . ')', in_array($id, $c['modules'], true));
        }
        // Feste Ports der Basis einzeln zeigen, mit Zustand aus den geladenen Regeln (status.json des root-Dienstes).
        $geladen = array_map('intval', (array)($st['ports'] ?? []));
        $fest = '';
        $fehlt = [];
        foreach (self::FESTE_PORTS as $port => $text) {
            $marke = '';
            if ($st['state'] === 'active') {
                $offen = in_array($port, $geladen, true);
                if (!$offen) $fehlt[] = $port;
                $marke = ' <span class="tag ' . ($offen ? 'ok">offen' : 'err">fehlt in den geladenen Regeln') . '</span>';
            }
            $fest .= '<li data-fw-port="' . $port . '"><strong>tcp ' . $port . '</strong> – ' . V::h($text) . $marke . '</li>';
        }
        $fest = '<ul class="fw-fest">' . $fest . '</ul>';
        $body .= '<form method="post" action="/verwaltung/firewall" class="box wide">' . $csrf
            . '<h3 class="abschnitt">Freigegebene Netze</h3><p>Nur aus diesen Netzen ist Praxisherz erreichbar. Dieses Gerät: <code>' . V::h($o['client']['ip']) . '</code></p>' . $netBoxes
            . V::input('extra', 'Weitere Netze (z. B. VPN), mit Komma getrennt', 'text', (string)($input['extra'] ?? ''), 'placeholder="10.8.0.0/24"')
            . '<h3 class="abschnitt">Dienste der Basis</h3><p>Diese Ports sind immer aus den freigegebenen Netzen offen:</p>' . $fest
            . ($fehlt ? '<p class="error">Port ' . implode(', ', $fehlt) . ' ist in den geladenen Regeln noch nicht offen. Bitte unten „Firewall laden“ und bestätigen.</p>' : '')
            . V::checkbox('ssh', '1', 'SSH (Fernwartung)', (bool)$c['ssh']) . V::checkbox('ipp', '1', 'Drucken über IPP (631)', (bool)$c['ipp'])
            . V::checkbox('samba', '1', 'Drucken über Windows-Freigabe (Samba, 445)', (bool)$c['samba'])
            . ($ports !== '' ? '<h3 class="abschnitt">Ports der Module</h3><p>Module melden ihre Ports an; sie sind zu, bis sie hier freigeschaltet werden.</p>' . '<div class="haken-zwei">' . $ports . '</div>' : '')
            . '<h3 class="abschnitt">Eigene Ports</h3><label>Ein Eintrag je Zeile, z. B. <code>tcp 8080</code> oder <code>udp 5000-5100</code><textarea name="custom" rows="3">'
            . V::h(implode("\n", $c['custom'])) . '</textarea></label>'
            . '<h3 class="abschnitt">Art</h3>' . '<label class="check"><input type="radio" name="strict" value="1"' . ($c['strict'] ? ' checked' : '') . '> Alles andere gesperrt (empfohlen)</label>'
            . '<label class="check"><input type="radio" name="strict" value="0"' . (!$c['strict'] ? ' checked' : '') . '> Nur die oben genannten Ports auf die Netze beschränken, alles andere unverändert</label>'
            . '<p>Nach dem Laden muss die Änderung binnen 2 Minuten auf dieser Seite bestätigt werden, sonst gilt wieder die vorherige Einstellung.</p>'
            . '<button' . ($o['service'] && !in_array($st['state'], ['pending', 'requested'], true) ? '' : ' disabled') . '>Firewall laden</button></form>';
        if (in_array($st['state'], ['active', 'pending', 'failed', 'reverted'], true)) {
            $body .= '<form method="post" action="/verwaltung/firewall/aus" class="box">' . $csrf . '<button class="danger" data-frage="Firewall ausschalten?">Firewall ausschalten</button></form>';
        }
        $response = Response::html(V::page('Firewall', $body, $this->nav(), $this->config->practice), $error ? 422 : 200);
        return $st['state'] === 'requested' ? $response->with('Refresh', '2') : $response;
    }

    private function firewallApply(Request $r, string $admin): Response {
        $input = ['networks' => $r->list('networks'), 'extra' => $r->field('extra', 1000), 'ssh' => $r->field('ssh') === '1', 'ipp' => $r->field('ipp') === '1',
            'samba' => $r->field('samba') === '1', 'strict' => $r->field('strict') !== '0', 'modules' => $r->list('modules'), 'custom' => $r->field('custom', 2000)];
        try {
            $config = $this->fw()->apply($input, $r->remote);
        } catch (Problem $e) {
            $again = ['cidrs' => $input['networks'], 'custom' => preg_split('/\R/', $input['custom'], -1, PREG_SPLIT_NO_EMPTY)] + $input;
            return $this->firewallPage($e->getMessage(), $again);
        }
        $this->audit->write($admin, 'firewall-geladen', implode(',', $config['cidrs']) . ($config['strict'] ? ' alles-zu' : ' nur-ports') . ($config['modules'] ? ' ' . implode(',', $config['modules']) : ''));
        $this->flash('Regeln geladen. Bitte erreichbar prüfen und bestätigen.');
        return Response::redirect('/verwaltung/sicherheit?bereich=firewall');
    }

    /** Mit einem Klick einschalten (Überblick, Firewall-Seite); danach wie immer bestätigen. */
    private function firewallEinschalten(Request $r, string $admin): Response {
        try { $config = $this->fw()->einschalten($r->remote); }
        catch (Problem $e) { return $this->firewallPage($e->getMessage()); }
        $this->audit->write($admin, 'firewall-geladen', implode(',', $config['cidrs']) . ' alles-zu' . ($config['modules'] ? ' ' . implode(',', $config['modules']) : ''));
        $this->flash('Die Firewall wird geladen. Bitte gleich hier bestätigen.');
        return Response::redirect('/verwaltung/sicherheit?bereich=firewall');
    }

    private function firewallConfirm(string $admin): Response {
        $this->fw()->confirm();
        $this->audit->write($admin, 'firewall-bestaetigt');
        $this->flash('Firewall bestätigt.');
        return Response::redirect('/verwaltung/sicherheit?bereich=firewall');
    }

    private function firewallOff(string $admin): Response {
        $this->fw()->disable();
        $this->audit->write($admin, 'firewall-ausgeschaltet');
        $this->flash('Firewall ausgeschaltet.');
        return Response::redirect('/verwaltung/sicherheit?bereich=firewall');
    }

    // ---- Module -------------------------------------------------------------------------------------------------
    private function store(): ModuleAdmin {
        if (!$this->store) throw new Problem('Die Modulverwaltung ist auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->store;
    }

    /** Einrichtung → Module (Entwurf B, 28.11.2026): Liste der Module, oben Reiter „Module“/„Protokoll“ und Drehpfeil. */
    private function modulesPage(?string $error = null, ?Request $req = null): Response {
        $st = $this->store()->status();
        $csrf = V::csrf($this->session['csrf']);
        $busy = $st['pending'] || $st['running'] !== null;
        $off = $busy ? ' disabled' : '';
        $protokoll = ($req?->query['ansicht'] ?? '') === 'protokoll';
        $updates = array_values(array_filter($st['installed'], fn($m) => !empty($m['update'])));
        $werkzeuge = V::reiter('/verwaltung/module', 'Module', '/verwaltung/module', !$protokoll, count($updates))
            . V::reiter('/verwaltung/module?ansicht=protokoll', 'Protokoll', 'st:liste', $protokoll)
            . V::drehpfeil('/verwaltung/module', 'pruefen', 'Nach Updates sehen und Zustand der Dienste aktualisieren', $csrf, $busy);
        $actions = ['installieren' => 'Installation', 'aktualisieren' => 'Aktualisierung', 'entfernen' => 'Entfernen'];
        $body = V::error($error);
        if ($busy) {
            $what = $st['running'] ? V::h(($actions[$st['running']['action']] ?? 'Vorgang') . ' von „' . $st['running']['id'] . '“ läuft …') : 'Auftrag wird übernommen …';
            $body .= V::laeuft(4, $what, 'Das kann einige Minuten dauern (Pakete werden geladen). Danach werden die Dienste des Moduls automatisch neu gestartet. Bitte nichts anderes anklicken; der Stand erscheint hier von selbst.');
        } elseif ($st['last']) {
            $body .= $st['last']['ok'] ? V::notice($st['last']['message']) : V::error('Nicht erfolgreich: ' . $st['last']['message']);
        }
        if (!$st['service']) $body .= '<p class="error">Die Modulverwaltung ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>';
        $opts = ['werkzeuge' => $werkzeuge];
        if ($protokoll) {
            $body .= '<section class="card"><h2>Protokoll</h2>' . ($st['log'] ? '<pre class="notes" data-leise-teil="protokoll">' . V::h(implode("\n", $st['log'])) . '</pre>' : '<p class="muted leerstand">Noch keine Einträge.</p>') . '</section>';
            $response = Response::html(V::page('Module', $body, $this->nav(), $this->config->practice, 'Einrichtung', $opts), $error ? 409 : 200);
            return $response;
        }
        // Abhängigkeiten (module.toml: requires): Namen der Module, installierte IDs, wer welches Modul braucht.
        $namen = [];
        foreach ([...$st['installed'], ...$st['available']] as $x) $namen[(string)$x['id']] = (string)$x['name'];
        $da = array_map(fn($x) => (string)$x['id'], $st['installed']);
        $nameVon = fn(array $ids) => implode(', ', array_map(fn($i) => $namen[$i] ?? $i, $ids));
        $modulLinks = fn(array $ids) => implode(', ', array_map(fn($i) => '<a class="ziel" href="#m-' . V::h((string)$i) . '">' . V::h((string)($namen[$i] ?? $i)) . '</a>', $ids));
        $zeilen = '';
        foreach ($st['installed'] as $m) {
            $hidden = '<input type="hidden" name="id" value="' . V::h($m['id']) . '">';
            $nutzer = array_values(array_map(fn($x) => (string)$x['id'], array_filter($st['installed'], fn($x) => in_array($m['id'], (array)($x['requires'] ?? []), true))));
            $zustand = '';   // Module ohne Dienste: nichts statt eines einzelnen Strichs
            $stopped = false;
            if ($m['dienste']) {
                $active = count(array_filter($m['dienste'], fn($d) => $d['aktiv'] === true));
                $unknown = count(array_filter($m['dienste'], fn($d) => $d['aktiv'] === null)) > 0;
                $all = $active === count($m['dienste']);
                $stopped = !$all && !$unknown;
                $zustand = $unknown ? '<span class="pkt"></span><span class="muted">unbekannt</span>'
                    : ($all ? '<span class="pkt an"></span><span class="muted">läuft</span>' : '<span class="pkt aus"></span><span class="muted">' . ($active === 0 ? 'gestoppt' : 'teilweise gestoppt') . '</span>');
            }
            $menuItem = fn(string $aktion, string $label, string $icon) => '<form method="post" action="/verwaltung/module">' . $csrf . $hidden . '<input type="hidden" name="aktion" value="' . $aktion . '">'
                . '<button class="mod-item"' . $off . '>' . V::icon($icon) . ' ' . $label . '</button></form>';
            $more = '<details class="mod-more"><summary class="icon-btn" title="Mehr" aria-label="Mehr zu ' . V::h($m['name']) . '">' . V::icon('st:mehr') . '</summary><div class="mod-menu">'
                . ($m['update'] ? '<small class="muted">Neue Version <strong>' . V::h($m['update']['version']) . '</strong>' . ($m['update']['source'] === 'github' ? ' (GitHub' . ($m['update']['signed'] === false ? ', nicht signiert' : '') . ')' : ' (mit der Basis geliefert)')
                    . '. Vorher wird ein Schnappschuss der Moduldaten angelegt; schlägt etwas fehl, springt das Modul zurück.</small>' : '')
                . ($m['dienste'] ? '<small class="muted">Dienste: ' . V::h(implode(', ', array_map(fn($d) => preg_replace('/^praxisherz-|\.service$/', '', $d['name']) . ($d['aktiv'] === true ? ' ✓' : ($d['aktiv'] === false ? ' ✗' : ' ?')), $m['dienste']))) . '</small>' : '')
                . ($stopped ? $menuItem('dienst-start', 'Starten', 'st:start') : '')
                . ($m['dienste'] ? $menuItem('dienst-neustart', 'Neu starten', 'st:neustart') : '')
                . '<details class="mod-del"><summary class="mod-item danger-text">' . V::icon('st:papierkorb') . ' Entfernen …</summary>'
                . '<form method="post" action="/verwaltung/module" class="mod-remove">' . $csrf . $hidden . '<input type="hidden" name="aktion" value="entfernen">'
                . '<small><strong>' . V::h($m['name']) . ' entfernen.</strong> Ohne Häkchen bleiben die Daten erhalten; eine spätere Installation übernimmt sie.</small>'
                . '<label class="check"><input type="checkbox" name="daten" value="1"> Auch alle Daten löschen (nicht rückgängig zu machen)</label>'
                . '<label class="muted">Zur Bestätigung den Namen „' . V::h($m['name']) . '“ eintippen<input name="bestaetigung" autocomplete="off" required maxlength="80" placeholder="' . V::h($m['name']) . '"></label>'
                . ($nutzer ? '<small class="error">Wird noch gebraucht von: ' . $modulLinks($nutzer) . '. Erst dieses Modul entfernen.</small>' : '')
                . '<button class="danger"' . ($nutzer ? ' disabled' : $off) . '>' . V::icon('st:papierkorb') . ' Modul entfernen</button></form></details></div></details>';
            // Eine Pille für beides: „↑ Auf x.y“ spielt das Update ein, „✓ aktuell ⟳“ sieht nach einem Update.
            $pille = $m['update']
                ? '<form method="post" action="/verwaltung/module">' . $csrf . $hidden . '<input type="hidden" name="aktion" value="aktualisieren"><button class="pille neu" title="Update auf ' . V::h($m['update']['version']) . ' installieren"' . $off . '>'
                    . V::icon('st:hoch') . ' Auf ' . V::h($m['update']['version']) . ' aktualisieren</button></form>'
                : '<form method="post" action="/verwaltung/module"><input type="hidden" name="aktion" value="pruefen">' . $csrf . '<button class="pille ok" title="Aktuell – klicken, um nach einem Update zu sehen"' . $off . '>✓ aktuell ' . V::icon('st:aktualisieren') . '</button></form>';
            $logo = $m['path'] ? '<a class="t-ico mod-open" href="' . V::h($m['path']) . '/" title="' . V::h($m['name']) . ' öffnen" aria-label="' . V::h($m['name']) . ' öffnen">' . V::icon('modul:' . $m['id']) . '</a>'
                : '<span class="t-ico">' . V::icon('modul:' . $m['id']) . '</span>';
            $zeilen .= '<div class="mod-zeile" data-leise-teil="m-' . V::h($m['id']) . '" id="m-' . V::h($m['id']) . '">' . $logo . '<div><p class="mod-name">' . V::h($m['name']) . '</p>' . ($m['description'] !== '' ? '<p class="muted mod-desc">' . V::h($m['description']) . '</p>' : '') . '</div>'
                . '<p class="muted mod-ver">' . V::h($m['version']) . '</p><span class="mod-zustand">' . $zustand . '</span><div class="mod-rechts">' . $pille . '</div>' . $more . '</div>';
        }
        // Nach einem Rücksprung der Basis: Module, deren Schnittstelle diese Basis noch nicht kennt
        foreach ($st['zu_neu'] ?? [] as $m) $zeilen .= '<div class="mod-zeile" id="m-' . V::h($m['id']) . '"><span class="t-ico">' . V::icon('modul:' . $m['id']) . '</span><div><p class="mod-name">' . V::h($m['name']) . '</p>'
            . '<p class="muted mod-desc">Diese Fassung braucht eine neuere Basis. Bitte zuerst unter <a href="/verwaltung/updates">Einrichtung → Updates</a> die Basis aktualisieren.</p></div>'
            . '<p class="muted mod-ver">' . V::h($m['version']) . '</p><span class="mod-zustand"><span class="tag err">braucht neuere Basis</span></span><div class="mod-rechts"></div><span></span></div>';
        $weitere = '';
        foreach ($st['available'] as $m) {
            $fehlt = array_values(array_filter((array)($m['requires'] ?? []), fn($r) => !in_array($r, $da, true)));
            $weitere .= '<div class="mod-zeile available" id="m-' . V::h($m['id']) . '"><span class="t-ico">' . V::icon('modul:' . $m['id']) . '</span><div><p class="mod-name">' . V::h($m['name']) . '</p>'
                . '<p class="muted mod-desc">' . ($m['description'] !== '' ? V::h($m['description']) . ' · ' : '') . ($m['source'] === 'github' ? 'von GitHub' : 'mit der Basis geliefert') . ($m['path'] ? ' · Adresse ' . V::h($m['path']) : '') . '</p>'
                . ($fehlt ? '<p class="muted mod-desc">Braucht zuerst: <strong>' . $modulLinks($fehlt) . '</strong></p>' : '') . '</div>'
                . '<p class="muted mod-ver">' . V::h($m['version']) . ($m['signed'] === false ? ' <span class="tag warn">nicht signiert</span>' : '') . '</p><span class="mod-zustand"><span class="tag">verfügbar</span></span>'
                . '<div class="mod-rechts"><form method="post" action="/verwaltung/module">' . $csrf . '<input type="hidden" name="aktion" value="installieren"><input type="hidden" name="id" value="' . V::h($m['id']) . '">'
                . '<button' . ($fehlt ? ' disabled title="Erst ' . V::h($nameVon($fehlt)) . ' installieren"' : $off) . '>' . V::icon('st:herunter') . ' Installieren</button></form></div><span></span></div>';
        }
        // Erklärung zum blauen Punkt: offene Einrichtungspunkte, die hier (oder bei einem Modul) zu erledigen sind.
        $hinweise = '';
        if ($this->overview) {
            $here = array_filter($this->overview->core(), fn($i) => Overview::needed($i) && strtok($i['link'], '?#') === '/verwaltung/module');
            if ($here) $hinweise .= '<p class="notice">Hier noch offen: ' . V::h(implode('; ', array_map(fn($i) => $i['title'], $here))) . ' – <a href="/verwaltung/einrichtung">Einrichtung</a>.</p>';
            foreach ($this->overview->modules() as $om) {
                $need = array_filter($om['items'], fn($i) => Overview::needed($i));
                if (!$need) continue;
                $u = $this->modules->settingsUrl($om['id']);
                $hinweise .= '<p class="notice"><span class="todo-dot" aria-hidden="true"></span> ' . V::h($om['name']) . ': noch ' . count($need) . ' Einrichtungspunkt' . (count($need) === 1 ? '' : 'e') . ' offen'
                    . ($u !== null ? ' – <a href="' . V::h($u) . '">Einstellungen öffnen</a>' : '') . '.</p>';
            }
        }
        $body .= $hinweise . '<div class="autozeile"><form method="post" action="/verwaltung/module">' . $csrf . '<input type="hidden" name="aktion" value="automatisch"><input type="hidden" name="an" value="' . ($st['auto'] ? '0' : '1') . '">'
            . '<button class="schalter' . ($st['auto'] ? ' an' : '') . '" role="switch" aria-checked="' . ($st['auto'] ? 'true' : 'false') . '" title="' . ($st['auto'] ? 'Automatische Updates ausschalten' : 'Automatische Updates einschalten') . '"' . $off . '></button></form>'
            . '<div><strong>Automatische Updates</strong> <span class="muted">· ' . ($st['auto'] ? 'nachts, nicht während einer Zahlung' : 'aus, nur von Hand') . ' · zuletzt geprüft: ' . V::date($st['checked_at'])
            . ($st['error'] ? ' – GitHub nicht erreichbar: ' . V::h($st['error']) : '') . '</span></div>'
            . V::hilfe('Module erweitern Praxisherz um Programme wie die Kasse. Jedes läuft unter einem eigenen Systembenutzer und sieht nur seine eigenen Daten. Wer ein Modul nutzen darf, steht unter Einrichtung → Benutzer und Gruppen.') . '</div>';
        if ($updates) $body .= '<div class="upd-banner"><strong>' . count($updates) . ' Update' . (count($updates) === 1 ? '' : 's') . ' verfügbar</strong><span class="muted">– ' . V::h(implode(', ', array_map(fn($m) => (string)$m['name'], $updates))) . '</span></div>';
        $body .= $zeilen !== '' ? '<section class="card mod-liste">' . $zeilen . '</section>' : '<section class="card"><p>Noch keine Module installiert. Module erweitern Praxisherz um Programme wie die Kasse; jedes läuft unter einem eigenen Systembenutzer und sieht nur seine eigenen Daten.</p></section>';
        if ($weitere !== '') $body .= '<details class="fold"' . ($zeilen === '' ? ' open' : '') . '><summary><h2>' . V::heading('Weitere Module') . ' <span class="tag">' . count($st['available']) . ' verfügbar</span></h2></summary><div class="card mod-liste">' . $weitere . '</div></details>';
        $response = Response::html(V::page('Module', $body, $this->nav(), $this->config->practice, 'Einrichtung', $opts), $error ? 409 : 200);
        return $response;
    }

    private function modulesAction(Request $r, string $admin): Response {
        $store = $this->store();
        $id = $r->field('id', 40);
        try {
            switch ($r->field('aktion', 20)) {
                case 'pruefen': $this->pruefSperre(); $store->check(); break;
                case 'status': $store->refreshStates(); break;
                case 'dienst-start': case 'dienst-neustart': $restart = $r->field('aktion', 20) === 'dienst-neustart'; $store->startService($id, $restart); $this->audit->write($admin, $restart ? 'modul-dienst-neustart' : 'modul-dienst-start', $id); break;
                case 'automatisch': $on = $r->field('an', 1) === '1'; $store->auto($on); $this->audit->write($admin, 'modul-automatisch', $on ? 'an' : 'aus'); break;
                case 'installieren': $store->install($id); $this->db->store('erstadmin:' . $id, (string)(int)$this->session['user_id']); $this->audit->write($admin, 'modul-installieren', $id); break;
                case 'aktualisieren': $store->update($id); $this->audit->write($admin, 'modul-aktualisieren', $id); break;
                case 'entfernen':
                    $name = '';
                    foreach ($store->status()['installed'] as $m) if ($m['id'] === $id) $name = (string)$m['name'];
                    if ($name === '' || mb_strtolower(trim($r->field('bestaetigung', 80))) !== mb_strtolower($name)) throw new Problem('Zum Entfernen bitte den Namen des Moduls („' . ($name !== '' ? $name : $id) . '“) zur Bestätigung eintippen.', 422);
                    $data = $r->field('daten', 1) === '1';
                    $store->remove($id, $data);
                    $this->audit->write($admin, 'modul-entfernen', $id . ($data ? ' samt-daten' : ''));
                    break;
                default: throw new Problem('Unbekannte Aktion.', 422);
            }
        } catch (Problem $e) {
            return $this->modulesPage($e->getMessage());
        }
        $this->flash('Erledigt.');
        return Response::redirect('/verwaltung/module');
    }

    // ---- Updates ------------------------------------------------------------------------------------------------
    private function up(): Updates {
        if (!$this->updates) throw new Problem('Updates sind auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->updates;
    }

    private function updatesPage(?string $error = null, ?string $notice = null, ?Request $req = null): Response {
        $st = $this->up()->status();
        $csrf = V::csrf($this->session['csrf']);
        $busy = in_array($st['state'], ['running', 'requested'], true);
        $protokoll = ($req?->query['ansicht'] ?? '') === 'protokoll';
        $werkzeuge = V::reiter('/verwaltung/updates', 'Updates', 'st:hoch', !$protokoll, count($st['available']))
            . V::reiter('/verwaltung/updates?ansicht=protokoll', 'Protokoll', 'st:liste', $protokoll)
            . ($this->liz()->aktiv() ? V::reiter('/verwaltung/lizenz', 'Lizenz', '/verwaltung/sicherheit', false) : '')
            . V::drehpfeil('/verwaltung/updates', 'pruefen', 'Jetzt nach Updates sehen', $csrf, $busy);
        $labels = ['idle' => 'bereit', 'requested' => 'Auftrag wird übernommen …', 'running' => 'Aktualisierung läuft (' . $st['step'] . ') …', 'done' => 'fertig', 'failed' => 'nicht erfolgreich'];
        $working = $busy ? V::laeuft(5, 'Update läuft – bitte nicht erneut starten und nichts anderes anklicken.',
            ($st['state'] === 'requested' ? 'Der Auftrag wird übernommen …' : 'Aktueller Schritt: ' . V::h($st['step']) . '.') . ' Der Stand erscheint hier von selbst; Praxisherz startet zwischendurch kurz neu. '
            . 'Erst wenn der Zustand „fertig“ heißt, ist das Update ganz durchgelaufen.') : '';
        $opts = ['werkzeuge' => $werkzeuge];
        if ($protokoll) {
            $body = $working . V::error($error) . V::notice($notice) . '<section class="card"><h2>Protokoll</h2>'
                . ($st['log'] ? '<pre class="notes" data-leise-teil="protokoll">' . V::h(implode("\n", $st['log'])) . '</pre>' : '<p class="muted leerstand">Noch keine Einträge.</p>') . '</section>';
            $response = Response::html(V::page('Updates', $body, $this->nav(), $this->config->practice, null, $opts), $error ? 409 : 200);
            return $response;
        }
        $rows = '';
        $sicher = $st['sicherheit']['versionen'] ?? [];
        foreach ($st['available'] as $a) {
            $rows .= '<div class="box wide"><h3>Basis ' . V::h($a['version']) . (in_array($a['version'], $sicher, true) ? ' <span class="tag err">Sicherheitsupdate</span>' : '') . ($a['prerelease'] ? ' <span class="tag">beta</span>' : '')
                . (!$a['signed'] ? ' <span class="tag warn">nicht signiert</span>' : '') . '</h3>'
                . ($a['published'] !== '' ? '<p>Veröffentlicht: ' . V::h((string)preg_replace('/^(\d{4})-(\d{2})-(\d{2}).*$/sD', '$3.$2.$1', $a['published'])) . '</p>' : '') . '<pre class="notes">' . V::h($a['notes']) . '</pre>'
                . '<form method="post" action="/verwaltung/updates">' . $csrf . '<input type="hidden" name="aktion" value="installieren"><input type="hidden" name="version" value="' . V::h($a['version']) . '">'
                . '<p>Vorher wird ein Schnappschuss der Daten angelegt. Schlägt etwas fehl, springt Praxisherz automatisch zurück. Die Seite ist einige Minuten nicht erreichbar.</p>'
                . '<button' . ($busy ? ' disabled' : '') . '>Jetzt installieren</button></form></div>';
        }
        $failed = $st['state'] === 'failed' || $st['error'];
        $kind = $failed ? 'err' : ($st['available'] ? 'new' : 'ok');
        $head = $failed ? 'Nicht erfolgreich' : ($st['available'] ? 'Neue Version verfügbar: Basis ' . $st['available'][0]['version'] : 'Aktuell – keine neuere Version');
        $body = $working . V::error($error) . V::notice($notice)
            . (!$st['service'] ? '<p class="error">Der Update-Dienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>' : '')
            . '<section class="card"><div class="update-state ' . $kind . '"><span class="big" aria-hidden="true">' . ($failed ? '!' : ($st['available'] ? '↑' : '✓')) . '</span><div><strong>' . V::h($head) . '</strong>'
            . '<span class="muted" data-leise-teil="zustand">Installiert: Basis ' . V::h($st['installed']) . ' · Zustand: ' . V::h($labels[$st['state']] ?? $st['state'])
            . ($st['message'] !== '' ? ' (' . V::h($st['message']) . ')' : '') . ' · Zuletzt geprüft: ' . V::date($st['checked_at']) . '</span></div></div>'
            . ($st['error'] ? '<p class="error">' . V::h($st['error']) . '</p>' : '')
            . $rows
            . '<form method="post" action="/verwaltung/updates" class="su-schalter" id="sicherheit">' . $csrf . '<input type="hidden" name="aktion" value="sicherheit"><input type="hidden" name="an" value="' . ($st['sicherheit_auto'] ? '0' : '1') . '">'
            . '<button class="schalter' . ($st['sicherheit_auto'] ? ' an' : '') . '" role="switch" aria-checked="' . ($st['sicherheit_auto'] ? 'true' : 'false') . '" aria-label="Sicherheitsupdates von selbst einspielen"' . ($busy ? ' disabled' : '') . '></button><span><strong>Sicherheitsupdates von selbst einspielen</strong> '
            . '<small class="muted">Basis und Module, zu jeder Uhrzeit, mit Ankündigung auf allen offenen Seiten. Nur als Sicherheitsupdate gekennzeichnete Versionen mit gültiger Signatur; andere meldet Praxisherz nur.</small></span></form>' . $this->mailHinweis()
            . '<p class="muted small nach-liste">Module werden mit aktualisiert, sofern unter <a href="/verwaltung/module">Module</a> die automatischen Updates eingeschaltet sind (täglich nach der Prüfung; ein gerade beschäftigtes Modul, z. B. bei laufender Zahlung, kommt am nächsten Tag dran).</p></section>';
        $kanalName = $st['channel'] === 'beta' ? 'Beta' : 'Stabil';
        $body .= '<details class="fold" id="signatur"><summary><h2>Kanal und Signaturprüfung <span class="tag">' . $kanalName . '</span></h2></summary><form method="post" action="/verwaltung/updates" class="box">' . $csrf . '<input type="hidden" name="aktion" value="kanal">'
            . '<label class="check"><input type="radio" name="kanal" value="stabil"' . ($st['channel'] === 'stabil' ? ' checked' : '') . '> Stabil (empfohlen)</label>'
            . '<label class="check"><input type="radio" name="kanal" value="beta"' . ($st['channel'] === 'beta' ? ' checked' : '') . '> Beta (Vorabversionen zum Testen)</label>'
            . '<h3>Signaturprüfung</h3>'
            . '<label class="check"><input type="radio" name="signatur" value="aus"' . ($st['signatur'] === 'aus' ? ' checked' : '') . '> Ohne Signaturprüfung (Vorgabe)</label>'
            . '<label class="check"><input type="radio" name="signatur" value="beta"' . ($st['signatur'] === 'beta' ? ' checked' : '') . '> Nur im Beta-Kanal ohne Signatur</label>'
            . '<label class="check"><input type="radio" name="signatur" value="pflicht"' . ($st['signatur'] === 'pflicht' ? ' checked' : '') . '> Immer prüfen – sobald der Herausgeber die Releases signiert</label>'
            . '<p>Ohne Signatur ist nicht gesichert, dass eine Version vom Herausgeber stammt: Wer das Repository auf GitHub verändern kann, '
            . 'könnte dann Programme mit root-Rechten auf diesen Server bringen. Geprüft wird weiter gegen Beschädigung (Manifest, SHA-256), und eine '
            . 'vorhandene, aber falsche Signatur wird immer abgelehnt.</p>'
            . '<button' . ($busy ? ' disabled' : '') . '>Kanal speichern</button></form></details>';
        $older = array_filter($st['local'], fn($v) => $v !== $st['installed']);
        if ($older) {
            $body .= '<details class="fold"><summary><h2>Zurück auf eine frühere Version</h2></summary><form method="post" action="/verwaltung/updates" class="box">' . $csrf . '<input type="hidden" name="aktion" value="zurueck">'
                . '<p><strong>Achtung:</strong> Die Daten werden auf den Stand beim damaligen Update zurückgesetzt; spätere Änderungen gehen verloren.</p>';
            foreach ($older as $v) $body .= '<label class="check"><input type="radio" name="version" value="' . V::h($v) . '"> Basis ' . V::h($v) . '</label>';
            $body .= '<button class="danger" data-loeschen="Daten zurücksetzen?" title="Setzt Praxisherz und die Daten auf den Stand dieser Version zurück"' . ($busy ? ' disabled' : '') . '>Zurück auf diese Version</button></form></details>';
        }
        $response = Response::html(V::page('Updates', $body, $this->nav(), $this->config->practice, null, $opts), $error ? 409 : 200);
        return $response;
    }

    /** Klicksperre: Update-Abfragen (Basis und Module) höchstens alle 10 Sekunden, damit das GitHub-Limit nicht aufgebraucht wird. */
    private function pruefSperre(): void {
        $last = (int)$this->db->setting('sperre:update-pruefen');
        $rest = $last + 10 - time();
        if ($rest > 0) throw new Problem('Bitte kurz warten: Die nächste Abfrage ist in ' . $rest . ' Sekunden möglich (Schutz vor dem GitHub-Limit).', 429);
        $this->db->store('sperre:update-pruefen', (string)time());
    }

    private function updatesAction(Request $r, string $admin): Response {
        $up = $this->up();
        try {
            switch ($r->field('aktion', 20)) {
                case 'pruefen': $this->pruefSperre(); $up->check(); $this->audit->write($admin, 'update-pruefen'); break;
                case 'kanal':
                    $mode = $r->field('signatur', 10) ?: ($r->field('unsigniert') === '1' ? 'beta' : 'aus');
                    $up->setChannel($r->field('kanal', 10), $mode);
                    $this->audit->write($admin, 'update-kanal', $r->field('kanal', 10) . ' signatur-' . $mode);
                    break;
                case 'installieren': $up->install($r->field('version', 40)); $this->audit->write($admin, 'update-installieren', $r->field('version', 40)); break;
                case 'sicherheit': $up->setSicherheit($r->field('an') === '1'); $this->audit->write($admin, 'update-sicherheit', $r->field('an') === '1' ? 'an' : 'aus'); break;
                case 'zurueck': $up->rollback($r->field('version', 40)); $this->audit->write($admin, 'update-zurueck', $r->field('version', 40)); break;
                default: throw new Problem('Unbekannte Aktion.', 422);
            }
        } catch (Problem $e) {
            return $this->updatesPage($e->getMessage());
        }
        $this->flash(match ($r->field('aktion', 20)) {
            'pruefen' => 'Prüfung abgeschlossen.', 'kanal' => 'Kanal gespeichert.', 'sicherheit' => 'Gespeichert.',
            'installieren' => 'Update gestartet. Die Seite lädt sich selbst neu und ist einige Minuten nicht erreichbar.',
            default => 'Rückkehr zur früheren Version gestartet.',
        });
        return Response::redirect('/verwaltung/updates');
    }

    // ---- Verbindungen -------------------------------------------------------------------------------------------
    private function con(): Connections {
        if (!$this->connections) throw new Problem('Verbindungen sind auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->connections;
    }

    /** Letzter abgerufener Kontostand mit Zeit. */
    private function balanceLine(?array $g): string {
        if (!$g) return '<p class="muted">Guthaben noch nicht abgefragt.</p>';
        $wert = isset($g['wert']) && is_numeric($g['wert']) ? number_format((float)$g['wert'], 2, ',', '.') . ' €' : 'unbekannt';
        return '<p>' . V::symbol('coins') . ' Guthaben: <strong>' . V::h($wert) . '</strong> <span class="muted">(abgefragt ' . V::date((int)($g['zeit'] ?? 0)) . ')</span></p>';
    }

    private function testLine(array $tests, string $key): string {
        $t = $tests[$key] ?? null;
        if (!is_array($t)) return '<p>Noch nicht geprüft.</p>';
        if (!empty($t['wieder'])) return '<p class="muted">Prüfung ' . V::date((int)($t['zeit'] ?? 0)) . ' gescheitert (' . V::h((string)($t['meldung'] ?? '')) . '). Seit ' . V::date((int)$t['wieder']) . ' klappt es wieder.</p>';
        return '<p class="' . (($t['ok'] ?? false) ? 'ok' : 'error') . '">Prüfung ' . V::date((int)($t['zeit'] ?? 0)) . ': ' . V::h((string)($t['meldung'] ?? '')) . '</p>';
    }

    private function hidden(string $action, array $extra = []): string {
        $out = V::csrf($this->session['csrf']) . '<input type="hidden" name="aktion" value="' . V::h($action) . '">';
        foreach ($extra as $k => $v) $out .= '<input type="hidden" name="' . V::h($k) . '" value="' . V::h($v) . '">';
        return $out;
    }

    /** Kleines „i“ mit Hilfetext (Tooltip bei Maus und Tastatur). */
    private function tip(string $text): string {
        return V::hilfe($text);
    }

    /** Eingabefeld mit Tooltip hinter der Beschriftung. */
    private function tipInput(string $name, string $label, string $tip, string $type = 'text', string $value = '', string $extra = ''): string {
        return '<label>' . V::h($label) . $this->tip($tip) . '<input type="' . $type . '" name="' . $name . '" value="' . V::h($value) . '" ' . $extra . '></label>';
    }

    /** Verbindungen (Entwurf A, 28.11.2026): Kacheln je Verbindung; ein Klick öffnet sie (`?v=`). Titel → [Schlüssel, Symbol, Kurztext]. */
    private const VERBINDUNGEN = [Freischaltung::TITEL => ['freischaltung', 'schluessel', 'Zugang zum Praxisherz Forum, Zuordnung für Zahlen aus T2med und Zusatzinhalte (HZV-Verträge, KV Bayern, Fragebögen)'],
        'E-Mail' => ['mail', 'mail', 'Alle E-Mail-Adressen der Praxis: senden und empfangen'],
        'KIM' => ['kim', 'brief', 'Arztbriefe und Befunde über das KIM-Clientmodul'],
        'SMS' => ['sms', 'st:sms', 'Einmalcodes und Nachrichten an Patienten: seven.io, eigenes Handy oder USB-Stick'],
        'Letterxpress (Briefversand)' => ['letterxpress', 'senden', 'Rechnungen und Briefe per Post'],
        'Übersetzung (DeepL)' => ['uebersetzung', 'sprache', 'Vorlagen in andere Sprachen übersetzen'],
        'Übersetzung auf diesem Server' => ['lokal', 'sprache', 'Antworten von Patienten übersetzen, ohne dass Texte den Server verlassen'],
        'KI-Anbieter' => ['ki', 'ki', 'Zusammenfassen und Erfassen in den Modulen: eigener Server, IONOS, STACKIT, noirdoc, OpenAI'],
        'Netzwerkspeicher' => ['ablage', 'ordner', 'Ablage und Datensicherung auf dem NAS'],
        'Google-Unternehmensprofil' => ['google', 'arztpraxis', 'Öffnungszeiten und Schließtage bei Google'],
        'Monatsgrenzen' => ['grenzen', 'st:euro', 'Höchstens so viele SMS, Briefe und KI-Anfragen im Monat, mit Warnung per E-Mail'],
        'Wer nutzt was' => ['nutzung', 'st:liste', 'Welches Modul welche Verbindung braucht']];

    /** Zu welcher Verbindung eine Aktion gehört (Rückkehr und Fehlermeldung). */
    private static function verbindungVonAktion(Request $r): string {
        $a = $r->field('aktion', 30);
        $teil = in_array($a, ['pruefen', 'entfernen'], true) ? $r->field($a === 'pruefen' ? 'art' : 'was', 20) : $a;
        return match (true) {
            in_array($teil, ['mail', 'gmail', 'gmail-start', 'testmail', 'mail-adresse', 'mail-adresse-entfernen', 'mail-pruefen', 'mail-wahl'], true) => 'mail',
            in_array($teil, ['kim', 'kim-testnachricht', 'postfach-entfernen', 'postfach-pruefen'], true) || str_starts_with($teil, 'kim-konnektor') => 'kim',
            $teil === 'postfach-zertifikat' => $r->field('v', 5) === 'mail' ? 'mail' : 'kim',
            in_array($teil, ['sms', 'testsms', 'sms-geraet', 'sms-stick'], true) => 'sms',
            $teil === 'guthaben' => $r->field('id', 40) === 'sms' ? 'sms' : 'letterxpress',
            $teil === 'letterxpress' => 'letterxpress',
            $teil === 'uebersetzung' => 'uebersetzung',
            $teil === 'grenzen' => 'grenzen',
            in_array($teil, ['ki', 'ki-entfernen', 'ki-vorrang', 'ki-rechner', 'ki-rechner-befehl'], true) => 'ki',
            in_array($teil, ['uebersetzung-lokal', 'uebersetzung-lokal-weg'], true) => 'lokal',
            str_starts_with($teil, 'google') => 'google',
            in_array($teil, ['ziel', 'ablage-aufgegeben', 'ziel-loeschen', 'hostkey-holen', 'hostkey-uebernehmen', 'ablage', 'smb', 'sftp'], true) => 'ablage',
            default => '',
        };
    }

    private function connectionsPage(?string $error = null, ?string $auswahl = null): Response {
        $auswahl ??= (string)($this->req?->query['v'] ?? '');
        $st = $this->con()->status();
        $st['tests'] = $this->con()->tests($st['tests']);
        $mail = $st['mail'] ?? [];
        $set = static fn(bool $on) => $on ? 'gespeichert – leer lassen für unverändert' : '';
        // Während der Dienst arbeitet (z. B. Anmeldung bei Google), nie die Meldung des vorigen Auftrags zeigen: die Seite lädt sich neu, bis er fertig ist.
        $body = V::error($error)
            . ($st['pending'] ? '<p class="notice" role="status">Wird übernommen … Die Seite aktualisiert sich gleich von selbst.</p>'
                : ($st['letzte'] ? '<p class="' . ($st['letzte']['ok'] ? 'notice' : 'error') . '">' . V::h((string)$st['letzte']['meldung']) . '</p>' : ''))
            . implode('', array_map(fn($n) => '<p class="error">' . V::h($n) . '</p>', $st['hinweise']))
            // Postfächer aus Dokumente, die sich nicht übernehmen ließen: bleibt stehen, bis es jemand erledigt hat
            . implode('', array_map(fn($o) => '<div class="error">' . V::h($o['text'])
                . ' <form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('postfach-offen-erledigt', ['id' => $o['id']]) . '<button class="secondary">Erledigt</button></form></div>', $st['postfach_offen']))
            . (!$st['service'] ? '<p class="error">Der Dienst für Verbindungen ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>' : '')
            . '<p class="muted hilfe-zeile verb-intro">Zugänge, die mehrere Module brauchen – einmal eintragen.'
            . V::hilfe('Ein Modul bekommt nur die Verbindungen, die es anmeldet. Passwörter und Schlüssel werden nach dem Speichern nie wieder angezeigt. Die Verbindung zu T2med (FHIR) steht unter Einrichtung → T2med.') . '</p>';
        // E-Mail und KIM (MailSeite)
        $gmail = ($mail['art'] ?? '') === 'gmail';
        $pending = $this->con()->gmailPending();
        $connected = $gmail && !empty($mail['verbunden']);
        $reconnect = $connected && !$pending;
        $versand = $this->con()->versandFehler();
        $fehlerZeile = fn(string $art) => isset($versand[$art]) ? '<p class="error">' . ($art === 'geraet' ? 'Eigenes SMS-Gerät' : ($art === 'mail' ? 'E-Mails' : 'SMS') . ' der Module werden nicht verschickt')
            . ($versand[$art]['seit'] ? ' (seit ' . V::h(V::date($versand[$art]['seit'])) . ')' : '') . ': ' . V::h($versand[$art]['meldung']) . '</p>' : '';
        $gmailTeil = '<details class="fold" id="gmail"' . (($gmail && !$connected) || $pending ? ' open' : '') . '><summary><h3>Gmail-Konto zum Senden verbinden' . ($connected ? ' <span class="tag ok">✓ eingerichtet</span>' : ' <span class="tag opt">nicht eingerichtet</span>') . '</h3></summary>'
            . ($reconnect ? '<details class="fold"><summary><h3>Erneut einrichten oder anderes Konto verbinden</h3></summary>' : '')
            . '<p class="muted">Gilt für ein normales Gmail-Konto. Jede Praxis legt dafür einmalig einen eigenen Zugang bei Google an (kostenlos, ca. 10 Minuten). Gesendet wird nur über die Gmail-Schnittstelle mit der Berechtigung „E-Mails senden“; Praxisherz kann keine Postfächer lesen.</p>'
            . '<ol class="muted"><li>Auf <strong>console.cloud.google.com</strong> mit dem Gmail-Konto anmelden und oben ein <strong>neues Projekt</strong> anlegen (Name z. B. „Praxisherz“).</li>'
            . '<li>Im Suchfeld oben „<strong>Gmail API</strong>“ suchen und <strong>Aktivieren</strong> klicken.</li>'
            . '<li>Im Suchfeld „<strong>Google Auth Platform</strong>“ öffnen und <strong>Erste Schritte</strong> wählen: App-Name (z. B. „Praxisherz“) und Ihre E-Mail-Adresse als Support-E-Mail eintragen, Zielgruppe <strong>Extern</strong>, Kontakt-E-Mail eintragen, Bedingungen bestätigen.</li>'
            . '<li>Links <strong>Datenzugriff</strong> → „Bereiche hinzufügen oder entfernen“ → in „Bereiche manuell hinzufügen“ <code>https://www.googleapis.com/auth/gmail.send</code> eintragen, hinzufügen, <strong>Speichern</strong>.</li>'
            . '<li>Für „In Produktion“ verlangt Google vorher unter <strong>Branding</strong>: gültigen App-Namen, Support-E-Mail sowie Adressen für <strong>Startseite der App</strong> und <strong>Datenschutzerklärung</strong> (zwei Webadressen, z. B. die Startseite und die Datenschutzseite der eigenen Praxis-Website). Die Domain dieser Adressen unter „Autorisierte Domains“ eintragen, dann <strong>Speichern</strong>. Die Adressen werden nur auf Googles Zustimmungsseite angezeigt, es muss keine Seite von Praxisherz sein.</li>'
            . '<li>Links <strong>Zielgruppe</strong> → <strong>App veröffentlichen</strong> („In Produktion“ statt „Test“). Im Teststatus läuft die Anmeldung nach 7 Tagen ab. Google verlangt für diesen Bereich eine Überprüfung der App, lässt eine nicht überprüfte App für wenige Nutzer aber zu: Bei der Anmeldung erscheint „Google hat diese App nicht überprüft“ – dort <strong>Erweitert</strong> → „Weiter zu … (unsicher)“ wählen.</li>'
            . '<li>Links <strong>Clients</strong> → <strong>Client erstellen</strong> → Anwendungstyp <strong>Desktop-App</strong>, Namen vergeben, <strong>Erstellen</strong>. Client-ID und Client-Secret kopieren (das Secret wird nur direkt nach dem Erstellen angezeigt) und unten eintragen.</li></ol>'
            . '<p class="muted">Die Bezeichnungen bei Google ändern sich gelegentlich; sinngemäß gesucht werden: Branding/App-Informationen, Zielgruppe, Datenzugriff, Clients. Stimmt etwas nicht mit Ihrer Ansicht überein, bitte melden.</p>'
            . '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('gmail-start') . '<h4>Schritt 1: bei Google anmelden</h4>'
            . $this->tipInput('client_id', 'Client-ID', 'Endet meist auf .apps.googleusercontent.com.', 'text', (string)($pending['client_id'] ?? $mail['client_id'] ?? ''), 'autocomplete="off" maxlength="200"')
            . $this->tipInput('absender', 'Gmail-Adresse (Absender)', 'Das Konto, mit dem Sie sich bei Google anmelden; von dort werden die E-Mails verschickt.', 'email', (string)($pending['absender'] ?? $mail['absender'] ?? ''), 'placeholder="praxis@gmail.com"')
            . '<button>Weiter</button></form>'
            . ($pending ? '<div class="box wide"><h4>Schritt 2: Code übernehmen</h4><p><a href="' . V::h($this->con()->gmailUrl($pending)) . '" target="_blank" rel="noopener">Hier bei Google anmelden und den Zugriff erlauben</a> (öffnet in neuem Tab). '
                . 'Danach zeigt der Browser eine Fehlerseite („Seite nicht erreichbar“ unter <code>localhost</code>) – das ist richtig. Die <strong>ganze Adresse aus der Adresszeile</strong> (beginnt mit <code>http://localhost/?state=</code>) kopieren und hier einfügen:</p>'
                . '<form method="post" action="/verwaltung/verbindungen">' . $this->hidden('gmail')
                . '<label>Adresse aus der Adresszeile<input type="text" name="adresse" required maxlength="2000" autocomplete="off" placeholder="http://localhost/?state=…&amp;code=…"></label>'
                . V::input('client_secret', 'Client-Secret', 'password', '', 'autocomplete="new-password" required maxlength="200"')
                . '<button>Verbinden</button></form><p class="muted">Die Anmeldung ist 30 Minuten gültig.</p></div>' : '')
            . ($reconnect ? '</details>' : '')
            . '</details>';
        $post = new MailSeite($st, fn(string $a, array $x = []) => $this->hidden($a, $x), fn(array $t, string $k) => $this->testLine($t, $k));
        $offen = (string)($this->req?->query['a'] ?? '');
        if (str_starts_with((string)$this->req?->field('aktion', 30), 'kim-konnektor')) $offen = 'konnektor';      // abgelehnte Eingabe: Der Abschnitt bleibt offen
        $frei = $this->freiKarte();
        if ($frei !== '') $body .= '<section>' . $frei . '</section>';
        $body .= $post->mail($offen, $fehlerZeile('mail'), $gmailTeil) . $post->kim($offen)
            . $this->googleAbschnitt($st);
        // SMS
        $sms = $st['sms'] ?? [];
        $niedrig = $this->con()->guthabenNiedrig($st);
        $guthabenZeile = fn(string $key) => isset($niedrig[$key]) ? '<p class="error">Guthaben bei ' . V::h($niedrig[$key]['name']) . ': ' . number_format($niedrig[$key]['wert'], 2, ',', '.') . ' € – unter der Schwelle von '
            . $niedrig[$key]['schwelle'] . ' €. Bitte beim Anbieter aufladen. <a href="/verwaltung/verbindungen?v=grenzen#guthaben">Schwelle ändern</a></p>' : '';
        $seven = $guthabenZeile('sms') . '<div class="verb-block"><form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('sms')
            . $this->tipInput('api_key', 'API-Schlüssel von seven.io', 'Bei seven.io unter Entwickler → API-Schlüssel → „API-Key anlegen“: Label z. B. „Praxisherz“, Umgebung Live (Sandbox verschickt nichts), Gültig bis Unbegrenzt, Zugriff auf Subaccounts aus. Berechtigungen nur „sms“ (Versand) und „balance“ (Schlüssel prüfen); alle anderen aus.', 'password', '', 'autocomplete="new-password" placeholder="' . V::h($set((bool)($sms['schluessel_gesetzt'] ?? false))) . '"')
            . $this->tipInput('absender', 'Absendername (freiwillig, höchstens 11 Zeichen)', 'Erscheint beim Empfänger als Absender, z. B. „Praxis“. Nur Buchstaben und Ziffern, keine Leerzeichen; leer = Standard von seven.io.', 'text', (string)($sms['absender'] ?? ''), 'maxlength="16" placeholder="Praxis"')
            . '<button>Speichern</button></form>'
            . ($sms ? $this->testLine($st['tests'], 'sms') . '<div class="actions"><form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('pruefen', ['art' => 'sms']) . '<button>Schlüssel prüfen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('entfernen', ['was' => 'sms']) . '<button class="danger" data-loeschen="SMS-Zugang entfernen?">Entfernen</button></form></div>' : '')
            . '</div>';
        $body .= SmsSeite::abschnitt($st, $fehlerZeile('sms') . $fehlerZeile('geraet'), $seven, $this->con()->smsGeraetStand(), $this->modules->has('telefon'), (new PraxisInternet($this->db))->laden()['homepage'],
            fn(string $a, array $x = []) => $this->hidden($a, $x), fn(array $t, string $k) => $this->testLine($t, $k));
        // Letterxpress
        $lxp = $st['letterxpress'] ?? [];
        $body .= '<section><h2>Letterxpress (Briefversand)</h2>' . $guthabenZeile('letterxpress') . '<p class="muted">Rechnungen und Briefe per Post. Im Testbetrieb wird nichts gedruckt oder verschickt.</p>'
            . '<div class="verb-block"><form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('letterxpress')
            . $this->tipInput('username', 'Letterxpress Benutzername', 'Benutzername des Letterxpress-Kundenkontos.', 'text', (string)($lxp['username'] ?? ''), 'autocomplete="off" maxlength="200"')
            . $this->tipInput('api_key', 'Letterxpress API-Key', 'Im Letterxpress-Kundenbereich unter Mein Konto → Zugangsdaten → LXP API erzeugen. Er wird nach dem Speichern nie wieder angezeigt.', 'password', '', 'autocomplete="new-password" placeholder="' . V::h($set((bool)($lxp['schluessel_gesetzt'] ?? false))) . '"')
            . '<p>' . (($lxp['modus'] ?? 'test') === 'live' ? '<span class="tag ok">Live</span> Echter Postversand, kostenpflichtig.' : '<span class="tag warn">Testbetrieb</span> Nichts wird gedruckt oder verschickt.') . '</p>'
            . '<label>Betrieb' . $this->tip('Im Testbetrieb landen Aufträge nur im Postausgang bei Letterxpress (nach 7 Tagen gelöscht) und können dort geprüft werden. Erst nach einem gelungenen Test auf Live stellen.') . '<select name="modus"><option value="test"' . (($lxp['modus'] ?? 'test') !== 'live' ? ' selected' : '') . '>Test (nur Postausgang bei Letterxpress, nichts wird gedruckt oder verschickt)</option>'
            . '<option value="live"' . (($lxp['modus'] ?? '') === 'live' ? ' selected' : '') . '>Live (echter Postversand, kostenpflichtig)</option></select></label>'
            . '<button>Speichern</button></form>'
            . ($lxp ? $this->testLine($st['tests'], 'letterxpress') . $this->balanceLine($st['guthaben']['letterxpress'] ?? null)
                . '<div class="actions"><form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('pruefen', ['art' => 'letterxpress']) . '<button>Zugang prüfen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('pruefen', ['art' => 'guthaben']) . '<button class="secondary">' . V::symbol('coins') . ' Guthaben abfragen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('entfernen', ['was' => 'letterxpress']) . '<button class="danger" data-loeschen="Letterxpress-Zugang entfernen?">Entfernen</button></form></div>' : '')
            . '</div></section>';
        // Übersetzung (DeepL)
        $ueb = $st['uebersetzung'] ?? [];
        $body .= '<section><h2>Übersetzung (DeepL)</h2><p class="muted hilfe-zeile">Übersetzt Vorlagen in andere Sprachen. Es gehen nur Vorlagentexte an DeepL, keine Patientendaten.'
            . V::hilfe('Zum Beispiel in der Signatur: Editor → Weitere Einstellungen → „Übersetzen in …“. Die Übersetzung wird als eigene Sprachfassung gespeichert und erst nach dem Prüfen freigegeben. '
            . 'Schlüssel: auf deepl.com ein Konto „DeepL API Free“ anlegen (bis 500.000 Zeichen im Monat kostenlos), dann unter Konto → API-Schlüssel den Schlüssel kopieren (endet auf „:fx“). '
            . 'Für einen Vertrag zur Auftragsverarbeitung bietet DeepL „DeepL API Pro“ an; deren Schlüssel funktioniert hier ebenso.') . '</p>'
            . '<div class="verb-block"><form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('uebersetzung')
            . $this->tipInput('api_key', 'DeepL-Schlüssel', 'Authentifizierungsschlüssel aus dem DeepL-Konto (Konto → API-Schlüssel). Er liegt nur für den Systemdienst lesbar auf dem Server und wird nach dem Speichern nie wieder angezeigt; leer lassen = unverändert.', 'password', '', 'autocomplete="new-password" placeholder="' . V::h($set((bool)($ueb['schluessel_gesetzt'] ?? false))) . '"')
            . ($ueb ? '<p>' . (($ueb['gratis'] ?? false) ? '<span class="tag ok">DeepL API Free</span>' : '<span class="tag ok">DeepL API Pro</span>') . '</p>' : '')
            . '<button>Speichern</button></form>'
            . ($ueb ? $this->testLine($st['tests'], 'uebersetzung')
                . '<div class="actions"><form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('pruefen', ['art' => 'uebersetzung']) . '<button>Schlüssel prüfen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('entfernen', ['was' => 'uebersetzung']) . '<button class="danger" data-loeschen="Übersetzungsdienst entfernen?">Entfernen</button></form></div>' : '')
            . '</div></section>';
        $body .= $this->uebersetzungLokalAbschnitt($st);
        $kiModule = [];
        foreach ($st['nutzung'] as $u) if (($u['verbindung'] ?? '') === 'ki') $kiModule[(string)$u['modul']] = (string)$u['name'];
        $body .= KiSeite::abschnitt($st['ki'], $st['tests'], $this->con()->kiFehler(), $kiModule, $this->con()->kiRechnerStand(), fn(string $a, array $x = []) => $this->hidden($a, $x), fn(array $t, string $k) => $this->testLine($t, $k), $this->con()->kiSchlange(), $this->con()->kiErsatz());
        // Netzwerkspeicher
        $body .= '<section><h2>Netzwerkspeicher</h2>' . $this->ablageLiegt();
        foreach ($st['ablage'] as $t) {
            $id = (string)$t['id'];
            $body .= '<div class="box wide"><h3>' . V::h((string)$t['name']) . ' <span class="tag">' . V::h(strtoupper((string)$t['art'])) . '</span></h3><p><code>'
                . V::h(($t['art'] === 'smb' ? '//' . $t['host'] . '/' . ($t['freigabe'] ?? '') : 'sftp://' . ($t['benutzer'] ?? '') . '@' . $t['host'] . ':' . ($t['port'] ?? 22)) . '/' . $t['ordner'])
                . '</code></p>' . $this->testLine($st['tests'], 'ziel:' . $id);
            if ($t['art'] === 'sftp') {
                $body .= '<p>Schlüssel des Servers: ' . (($t['fingerprint'] ?? '') !== '' ? '<code>' . V::h((string)$t['fingerprint']) . '</code>' : '<strong>noch nicht bestätigt</strong> – zuerst „Schlüssel des Servers abrufen“, dann den angezeigten Fingerabdruck mit dem NAS vergleichen und übernehmen.') . '</p>'
                    . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('hostkey-holen', ['id' => $id]) . '<button>Schlüssel des Servers abrufen</button></form> ';
                foreach ((array)($st['hostkeys'][$id] ?? []) as $k) {
                    $body .= '<form method="post" action="/verwaltung/verbindungen" class="box">' . $this->hidden('hostkey-uebernehmen', ['id' => $id, 'fingerprint' => (string)$k['fingerprint']])
                        . '<p>Abgerufen: ' . V::h((string)$k['art']) . ' <code>' . V::h((string)$k['fingerprint']) . '</code>. Nur übernehmen, wenn der Fingerabdruck mit der Anzeige des NAS übereinstimmt.</p>'
                        . '<button>Übernehmen</button></form>';
                }
            }
            $body .= '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('pruefen', ['art' => 'ziel', 'id' => $id]) . '<button>Verbindung prüfen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('ziel-loeschen', ['id' => $id]) . '<button class="danger" data-loeschen="Dieses Sicherungsziel entfernen?">Entfernen</button></form></div>';
        }
        // Feld mit Tooltip; $nur = nur bei dieser Art sichtbar (smb | sftp), leer = immer.
        $f = static fn(string $name, string $label, string $tip, string $type = 'text', string $value = '', string $extra = '', string $nur = '') => '<label' . ($nur !== '' ? ' data-nur="' . $nur . '"' : '') . '>'
            . V::h($label) . V::hilfe($tip)
            . '<input type="' . $type . '" name="' . $name . '" value="' . V::h($value) . '" ' . $extra . '></label>';
        // Zugeklappt, sobald es ein Ziel gibt (19.12.2026): das Formular stand immer offen unter den vorhandenen Zielen.
        $body .= '<details class="fold" id="ziel-neu"' . ($st['ablage'] && $error === null ? '' : ' open') . '><summary><h3>' . V::icon('plus') . ' Ziel hinzufügen oder ändern</h3></summary>'
            . '<form method="post" action="/verwaltung/verbindungen" class="box wide" id="ziel-form">' . $this->hidden('ziel')
            . '<p class="muted hilfe-zeile">Wohin Module Dateien ablegen, z. B. ein Synology-NAS.'
            . V::hilfe('Zum Beispiel Sicherungen oder der Export für das Steuerbüro. SFTP ist besser: Es meldet sich mit einem Schlüssel statt eines Passworts an, die Verbindung ist verschlüsselt und es braucht keine Windows-Freigabe. '
                . 'SMB nimmt man, wenn das Gerät nur Windows-Freigaben kann. Synology: SFTP unter Systemsteuerung → Dateidienste → FTP → „SFTP-Dienst aktivieren“ (Port 22), einen eigenen Benutzer mit Zugriff auf den Ordner anlegen und den öffentlichen Schlüssel von unten eintragen. '
                . 'Für SMB genügt die Freigabe unter Systemsteuerung → Gemeinsamer Ordner. Menünamen können je nach DSM-Version abweichen und sind nicht gegen Ihr Gerät geprüft.') . '</p>'
            . '<div class="form-zwei"><label>Art' . V::hilfe('SFTP: Anmeldung per Schlüssel, empfohlen. SMB: Windows-Freigabe mit Benutzer und Passwort.') . ''
            . '<select name="art"><option value="sftp">SFTP (empfohlen, z. B. Synology-NAS)</option><option value="smb">SMB (Windows-Freigabe)</option></select></label>'
            . $f('id', 'Kennung', 'Kurzer interner Name ohne Leerzeichen, nur kleine Buchstaben, Ziffern und Bindestrich, z. B. „steuerbuero“ oder „nas-sicherung“. Module merken sich das Ziel unter dieser Kennung. Mit gleicher Kennung ändert man ein vorhandenes Ziel (leeres Passwort = unverändert).', 'text', '', 'pattern="[a-z][a-z0-9-]{1,30}" required placeholder="nas-sicherung"')
            . $f('name', 'Bezeichnung', 'Anzeigename für Sie und die Mitarbeiter, frei wählbar, z. B. „Synology im Serverraum“. Erscheint in den Auswahllisten der Module.', 'text', '', 'required placeholder="Synology im Serverraum"')
            . $f('host', 'Server (Name oder IP)', 'Adresse des NAS im Praxisnetz, am besten die feste IP-Adresse (z. B. 192.0.2.20), weil Namen mit „.local“ auf dem Server oft nicht auflösbar sind.', 'text', '', 'required placeholder="192.0.2.20"')
            . $f('freigabe', 'Freigabe', 'Name des freigegebenen Ordners auf dem NAS (bei Synology: Name unter „Gemeinsamer Ordner“), z. B. „praxis“.', 'text', '', 'placeholder="praxis"', 'smb')
            . $f('port', 'Port', 'Port des SFTP-Dienstes. Meist 22; bei Synology 22, wenn nicht geändert.', 'number', '22', 'min="1" max="65535"', 'sftp')
            . $f('ordner', 'Basisordner', 'Ordner auf dem Ziel, unter dem die Module ihre Dateien ablegen, z. B. „Praxisherz“ (wird angelegt, wenn möglich). Ohne Platzhalter und ohne „..“.', 'text', 'Praxisherz', 'placeholder="Praxisherz"')
            . $f('benutzer', 'Benutzer', 'Anmeldename am NAS. Besser ein eigener Benutzer nur für diese Ablage, der nur diesen Ordner schreiben darf.', 'text', '', 'autocomplete="off"')
            . $f('passwort', 'Passwort', 'Passwort des NAS-Benutzers für SMB. Wird nach dem Speichern nie wieder angezeigt; leer lassen = unverändert. SFTP braucht kein Passwort, sondern den Schlüssel unten.', 'password', '', 'autocomplete="new-password"', 'smb')
            . $f('domaene', 'Domäne (freiwillig)', 'Nur bei einer Windows-Domäne nötig, sonst leer lassen.', 'text', '', '', 'smb')
            . '<label class="check" data-nur="smb"><input type="checkbox" name="gast" value="1"> Gastzugang (nicht empfohlen)' . V::hilfe('Ohne Benutzer und Passwort, jeder im Netz kann dort schreiben. Nur für ein abgeschottetes Testgerät.') . '</label>'
            . '</div><button>Ziel speichern</button></form></details>'
            . ($st['sftp_schluessel'] !== '' ? '<p>Für SFTP diesen öffentlichen Schlüssel beim NAS-Benutzer eintragen (z. B. <code>~/.ssh/authorized_keys</code>):</p><pre class="notes">' . V::h($st['sftp_schluessel']) . '</pre>' : '')
            . '</section>';
        // Nutzung
        $rows = '';
        $art = ['t2med' => 'T2med', 'mail' => 'E-Mail', 'ablage' => 'Netzwerkspeicher', 'letterxpress' => 'Letterxpress', 'nachrichten' => 'SMS und E-Mail (Versand durch die Basis)', 'ki' => 'KI-Anbieter (Aufträge über die Basis)', 'uebersetzung' => 'Übersetzung (DeepL)', 'uebersetzung_lokal' => 'Übersetzung auf diesem Server', 'zeiten' => 'Öffnungszeiten', 'briefkopf' => 'Praxislogo', 'patienten' => 'Verzeichnis (Praxis → Verzeichnis)', 'postfaecher' => 'E-Mail und KIM empfangen', 'texte' => 'Texte und Signatur (Praxis)'];
        foreach ($st['nutzung'] as $u) $rows .= '<tr><td>' . V::h((string)$u['name']) . '</td><td>' . V::h($art[(string)$u['verbindung']] ?? (string)$u['verbindung']) . '</td><td>' . V::h((string)$u['zweck']) . '</td><td>' . (($u['pflicht'] ?? false) ? 'ja' : 'nein') . '</td></tr>';
        $body .= $this->grenzenAbschnitt($st);
        $body .= '<section><h2>Wer nutzt was</h2>' . ($rows !== '' ? '<table><tr><th>Modul</th><th>Verbindung</th><th>Wofür</th><th>Nötig</th></tr>' . $rows . '</table>' : '<p>Kein installiertes Modul nutzt eine zentrale Verbindung.</p>') . '</section>';
        // Jeder Abschnitt klappt zu; eingerichtete tragen ein grünes „✓ eingerichtet“, offene und fehlerhafte bleiben aufgeklappt.
        $done = ['E-Mail' => MailSeite::adressen($st) !== [], 'KIM' => (bool)array_filter($st['postfaecher'], fn($f) => $f['art'] === 'kim'),
            'SMS' => $st['sms_bereit'], 'Letterxpress (Briefversand)' => !empty($st['letterxpress']), 'Übersetzung (DeepL)' => !empty($st['uebersetzung']),
            'Übersetzung auf diesem Server' => ($st['uebersetzung_lokal']['zustand'] ?? '') === 'bereit', 'Netzwerkspeicher' => !empty($st['ablage']),
            'KI-Anbieter' => !empty($st['ki']['anbieter'])];
        foreach ($done as $title => $ok) V::$status[$title] = [$ok, 'eingerichtet', 'nicht eingerichtet'];
        $google = V::$status['Google-Unternehmensprofil'] ?? [false, '', 'nicht eingerichtet'];      // genauer als $done: „Standort wählen“, „Fehler“ (googleAbschnitt)
        // Kacheln: jede Verbindung mit Zustand; die gewählte (`?v=`) erscheint allein als Karte.
        preg_match_all('#<section><h2>([^<]*)</h2>(.*?)</section>#s', $body, $teile, PREG_SET_ORDER);
        $kopf = (string)preg_replace('#<section><h2>[^<]*</h2>.*?</section>#s', '', $body);
        $tiles = '<a class="card verb-kachel" href="/verwaltung/t2med"><span class="gk-kopf"><span class="t-ico">' . V::icon('/verwaltung/t2med') . '</span><strong>T2med (FHIR)</strong></span>'
            . '<span class="muted">Steht unter Einrichtung → T2med</span></a>';
        $gewaehlt = '';
        $werkzeuge = '';
        $avvBedarf = Avv::bedarf($st);
        $avvStand = $this->avv()->alle();
        foreach ($teile as $m) {
            $title = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            [$key, $icon, $kurz] = self::VERBINDUNGEN[$title] ?? [substr(md5($title), 0, 8), 'st:link', ''];
            $fehler = str_contains($m[2], 'class="error"');
            $fs = V::$status[Freischaltung::TITEL] ?? null;
            $tag = $title === Freischaltung::TITEL && $fs ? '<span class="tag ' . ($fs[0] ? 'ok">✓ ' . V::h($fs[1]) : ($fs[2] === 'noch nicht angefragt' ? 'opt' : 'warn') . '">' . V::h($fs[2])) . '</span>' : (array_key_exists($title, $done) ? ($fehler ? '<span class="tag err">Fehler</span>' : ($done[$title] ? '<span class="tag ok">✓ eingerichtet</span>' : '<span class="tag opt">nicht eingerichtet</span>')) : '');
            if ($title === 'Google-Unternehmensprofil') $tag = $google[0] ? '<span class="tag ok">✓ eingerichtet</span>' : '<span class="tag ' . (['nicht eingerichtet' => 'opt', 'Fehler' => 'err'][$google[2]] ?? 'warn') . '">' . V::h($google[2]) . '</span>';
            $innen = '<span class="gk-kopf"><span class="t-ico">' . V::icon($icon) . '</span><strong>' . $m[1] . '</strong></span><span class="muted">' . V::h($kurz) . '</span>' . $tag;
            $tiles .= isset($avvBedarf[$key])
                ? '<div class="card verb-kachel mit-avv' . ($fehler ? ' fehler' : '') . '"><a class="verb-ziel" href="/verwaltung/verbindungen?v=' . $key . '">' . $innen . '</a>'
                    . $this->avvLeiste($key, $avvBedarf[$key], $avvStand[$key] ?? null) . '</div>'
                : '<a class="card verb-kachel' . ($fehler ? ' fehler' : '') . '" href="/verwaltung/verbindungen?v=' . $key . '">' . $innen . '</a>';
            if ($key === $auswahl && $fehler && isset(V::$status[$title])) V::$status[$title] = [false, '', 'Fehler', 'err'];     // dieselbe Marke wie auf der Kachel
            if ($key === $auswahl) $gewaehlt = '<section class="card"><h2>' . $m[1] . '</h2>'
                . (isset($avvBedarf[$key]) ? '<div class="verb-kachel avv-einzeln">' . $this->avvLeiste($key, $avvBedarf[$key], $avvStand[$key] ?? null, true) . '</div>' : '') . $m[2] . '</section>';
        }
        if ($gewaehlt !== '') {
            $body = (string)preg_replace('#<p class="muted hilfe-zeile verb-intro">.*?</p>#s', '', $kopf) . $gewaehlt;
            $werkzeuge = '<a class="button secondary mit-icon" href="/verwaltung/verbindungen">' . V::icon('st:liste') . 'Alle Verbindungen</a>';
        } else {
            $body = $kopf . '<div class="gruppen-raster verb-raster">' . $tiles . '</div>';
        }
        $response = Response::html(V::page('Verbindungen', $body, $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge !== '' ? $werkzeuge : ' ']), $error ? 422 : 200);
        if (!$error && $auswahl === 'freischaltung' && $this->frei()->wartet()) return $response->with('Refresh', '2; url=' . Freischaltung::HIER);
        if ($st['pending']) return $response->with('Refresh', '2');
        if (!$error && $auswahl === 'sms' && ($st['sms_stick']['zustand'] ?? '') === 'laeuft') return $response->with('Refresh', '5');
        // KI-Rechner startet oder fährt herunter: neu laden, bis der wirkliche Zustand feststeht
        return !$error && $auswahl === 'ki' && KiSeite::rechnerUnterwegs($this->con()->kiRechnerStand()) ? $response->with('Refresh', '5') : $response;
    }

    /** Einrichtung → Verbindungen → Monatsgrenzen (Wunsch des Nutzers 16.12.2026): SMS, Briefe, KI je Monat; Warnung per E-Mail. */
    private function grenzenAbschnitt(array $st): string {
        $g = $st['grenzen'];
        $v = $this->con()->verbrauch();
        $zeile = function (string $art, string $name, ?int $n) use ($g): string {
            $grenze = (int)($g[$art] ?? 0);
            if ($n === null) return '<li>' . V::h($name) . ': ' . ($grenze > 0 ? 'höchstens ' . $grenze . ' (zählt die Kasse)' : 'ohne Grenze') . '</li>';
            $tag = $grenze <= 0 ? '' : ($n >= $grenze ? ' <span class="tag err">Grenze erreicht</span>' : ($n * 100 >= $grenze * (int)$g['warnung'] ? ' <span class="tag warn">bald erreicht</span>' : ''));
            return '<li>' . V::h($name) . ': ' . $n . ($grenze > 0 ? ' von ' . $grenze : ' (ohne Grenze)') . $tag . '</li>';
        };
        $voll = [];
        foreach (['sms' => 'SMS', 'ki' => 'KI-Anfragen'] as $art => $name) if ((int)$g[$art] > 0 && $v[$art] >= (int)$g[$art]) $voll[] = $name;
        return '<section><h2>Monatsgrenzen</h2>'
            . ($voll ? '<p class="error">Monatsgrenze erreicht: ' . V::h(implode(', ', $voll)) . '. Bis zum Monatsende wird darüber nichts mehr verschickt; die Module arbeiten ohne den Dienst weiter.</p>' : '')
            . '<p class="muted hilfe-zeile">Schützt vor unerwarteten Kosten. Ist eine Grenze erreicht, wird bis zum Monatsende nichts mehr davon verschickt.' . V::hilfe('Zum Beispiel, wenn ein Modul durch einen Fehler sehr viele SMS verschickt. Gezählt wird je Kalendermonat. '
            . 'Ist eine Grenze erreicht, verschickt Praxisherz bis zum Monatsende nichts mehr davon; die Module arbeiten ohne den Dienst weiter. '
            . 'Anmeldecodes per SMS zählen nicht und werden nie gesperrt. Briefe zählen nur im Live-Betrieb von Letterxpress.') . '</p>'
            . '<p><strong>Diesen Monat</strong></p><ul>' . $zeile('sms', 'SMS der Module', $v['sms']) . $zeile('briefe', 'Briefe (Letterxpress)', null) . $zeile('ki', 'KI-Anfragen', $v['ki']) . '</ul>'
            . '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('grenzen') . '<div class="form-zwei drei">'
            . V::input('sms', 'SMS je Monat (0 = ohne Grenze)', 'number', (string)(int)$g['sms'], 'min="0" max="1000000"')
            . V::input('briefe', 'Briefe (Letterxpress) je Monat (0 = ohne Grenze)', 'number', (string)(int)$g['briefe'], 'min="0" max="1000000"')
            . V::input('ki', 'KI-Anfragen je Monat, alle Anbieter zusammen (0 = ohne Grenze)', 'number', (string)(int)$g['ki'], 'min="0" max="1000000"')
            . V::input('warnung', 'Warnung per E-Mail ab (Prozent der Grenze)', 'number', (string)(int)$g['warnung'], 'min="50" max="99" required')
            . V::input('mail', 'E-Mail-Adresse für die Warnung', 'email', (string)$g['mail'], 'maxlength="200" placeholder="praxis@example.org"') . '</div>'
            . '<p class="hint">Die Warnung kommt einmal, wenn der eingestellte Anteil erreicht ist, und noch einmal, wenn die Grenze erreicht ist. '
            . 'Ohne Adresse gibt es keine Warnung, nur die Sperre.</p>'
            . ($this->mailReady() ? '' : '<p class="error">Warnungen kommen erst an, wenn der E-Mail-Versand eingerichtet ist (Einrichtung → Verbindungen → E-Mail).</p>')
            . '<h3 id="guthaben">Guthaben beim Anbieter</h3><div class="form-zwei">'
            . V::input('guthaben_sms', 'seven.io: warnen unter … € (0 = nie)', 'number', (string)(int)($g['guthaben_sms'] ?? 0), 'min="0" max="10000"')
            . V::input('guthaben_briefe', 'Letterxpress: warnen unter … € (0 = nie)', 'number', (string)(int)($g['guthaben_briefe'] ?? 0), 'min="0" max="10000"')
            . '</div><p class="muted small hilfe-zeile">Praxisherz prüft das Guthaben einmal am Tag.' . V::hilfe('Liegt das Guthaben unter dem Betrag, steht es rot auf der Startseite und bei der Verbindung, '
                . 'und es geht eine E-Mail an die Adresse oben (einmal, bis wieder aufgeladen ist). Wählen Sie einen Betrag, der noch für einige Tage reicht, z. B. die Hälfte der üblichen Aufladung.') . '</p>'
            . '<button>Speichern</button></form></section>';
    }

    /** Einrichtung → Verbindungen: lokale Übersetzung (LibreTranslate auf diesem Server, für Antworten von Patienten). */
    private function uebersetzungLokalAbschnitt(array $st): string {
        $l = $st['uebersetzung_lokal'];
        $zustand = (string)($l['zustand'] ?? 'aus');
        $an = array_map('strval', (array)($zustand === 'laeuft_einrichtung' ? ($l['sprachen_neu'] ?? []) : ($l['sprachen'] ?? [])));
        $auswahl = (array)($l['auswahl'] ?? []);
        $o = '<section><h2>Übersetzung auf diesem Server</h2>'
            . ($zustand === 'fehler' ? '<p class="error">' . V::h((string)$l['meldung']) . '</p>' : '')
            . '<p class="muted hilfe-zeile">Übersetzt Texte direkt auf dem Praxisserver; sie verlassen ihn nicht.'
            . V::hilfe('Programm: LibreTranslate. Zum Beispiel für Antworten aus einem Fragebogen, den ein Patient auf Türkisch ausgefüllt hat. '
            . 'Die Übersetzung ist maschinell; für medizinische Entscheidungen bitte im Zweifel nachfragen. Beim Einrichten lädt der Server die Programme (etwa 400 MB) und je Sprache ein Sprachmodell (etwa 100 MB je Richtung) aus dem Internet; das dauert einige Minuten. '
            . 'Danach braucht der Dienst rund 1 bis 2 GB Arbeitsspeicher. Deutsch und Englisch sind immer dabei.') . '</p>';
        if ($zustand === 'laeuft_einrichtung') $o .= '<p class="notice">Wird eingerichtet … Die Seite zeigt den Stand, sobald es fertig ist (bitte später neu laden).</p>';
        elseif ($zustand === 'wird_entfernt') $o .= '<p class="notice">Wird deinstalliert … (bitte später neu laden).</p>';
        elseif ($zustand === 'aus' && (string)($l['meldung'] ?? '') !== '') $o .= '<p class="muted">' . V::h((string)$l['meldung']) . '</p>';
        elseif ($zustand === 'bereit') $o .= '<div class="status-ok">Bereit. Sprachen: ' . V::h(implode(', ', array_map(static fn($c) => $auswahl[$c] ?? strtoupper($c), array_diff($an, ['de', 'en'])) ?: ['nur Deutsch und Englisch'])) . '</div>';
        if (!$auswahl) return $o . '<p class="error">Der Dienst für Verbindungen meldet noch keinen Stand. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p></section>';
        $o .= '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('uebersetzung-lokal') . '<fieldset><legend>Sprachen</legend><div class="sprach-raster">';
        foreach ($auswahl as $code => $name) $o .= '<label class="check"><input type="checkbox" name="sprachen[]" value="' . V::h((string)$code) . '"' . (in_array($code, $an, true) ? ' checked' : '') . '> ' . V::h((string)$name) . '</label>';
        $o .= '</div></fieldset><button' . ($zustand === 'laeuft_einrichtung' ? ' disabled' : '') . '>' . ($zustand === 'bereit' ? 'Sprachen übernehmen' : 'Einrichten') . '</button></form>';
        // Deinstallieren in jedem Zustand außer „aus“ – auch während oder nach einer gescheiterten Einrichtung.
        if (!in_array($zustand, ['aus', 'wird_entfernt'], true)) $o .= '<div class="actions"><form method="post" action="/verwaltung/verbindungen" class="inline" id="uebersetzung-lokal-weg">'
            . $this->hidden('uebersetzung-lokal-weg')
            . '<button class="danger" data-loeschen="Lokale Übersetzung deinstallieren?" title="Dienst, Programme, Sprachmodelle und Schlüssel werden gelöscht.">Deinstallieren</button></form>'
            . '<span class="muted"> Entfernt alles, was die lokale Übersetzung auf dem Server angelegt hat. Module übersetzen danach nicht mehr lokal.</span></div>';
        return $o . '</section>';
    }

    /** Einrichtung → Verbindungen: Google-Unternehmensprofil (Öffnungszeiten und Schließtage aus Praxis → Öffnungszeiten). */
    private function googleAbschnitt(array $st): string {
        $g = $st['google'] ?? null;
        $pending = $this->con()->googlePending();
        $ort = (string)($g['ort'] ?? '');
        $letzte = is_array($g['letzte'] ?? null) ? $g['letzte'] : null;
        $fehler = ($g && $ort === '') || ($letzte && !$letzte['ok']);   // dann rot bzw. offen
        V::$status['Google-Unternehmensprofil'] = [$g && $ort !== '' && !$fehler, 'eingerichtet', !$g ? ($pending ? 'Anmeldung läuft' : 'nicht eingerichtet') : ($ort === '' ? 'Standort wählen' : 'Fehler')];
        // Offen bleibt der Abschnitt (wie die anderen) bei einer Fehlermeldung darin: Standort fehlt, letzte Übertragung gescheitert, Anmeldung läuft.
        $o = '<section><h2>Google-Unternehmensprofil</h2>' . ($g && $ort === '' ? '<p class="error">Bitte unten den Standort wählen.</p>' : '')
            . ($pending ? '<p class="error">Anmeldung läuft: bitte Schritt 2 unten ausführen.</p>' : '')
            . '<p class="muted hilfe-zeile">Überträgt Öffnungszeiten, Schließ- und Sondertage nach jeder Änderung in den Google-Eintrag der Praxis.'
            . V::hilfe('Die Angaben stammen aus Praxis → Öffnungszeiten und erscheinen in der Google-Suche und in Maps. Vertretungen kennt Google nicht; sie stehen weiter auf der Homepage und in der Telefonansage. '
            . 'Mitteilungen aus dem Modul Homepage kann es zusätzlich als Beiträge zeigen (Homepage → Einstellungen → Google-Beiträge).') . '</p>';
        if ($g && $ort !== '') {
            $o .= '<div class="status-ok">Verbunden mit: ' . V::h((string)$g['titel']) . '</div>'
                . ($letzte ? '<p class="' . ($letzte['ok'] ? 'muted' : 'error') . '">Zuletzt ' . V::h(V::date((int)$letzte['zeit'])) . ': ' . V::h((string)$letzte['meldung']) . '</p>' : '<p class="muted">Noch nicht übertragen.</p>');
        }
        if ($g && ($g['orte'] ?? [])) {
            $wahl = '';
            foreach ($g['orte'] as $x) $wahl .= '<label class="check"><input type="radio" name="ort" value="' . V::h((string)$x['name']) . '"' . ($x['name'] === $ort ? ' checked' : '') . ' required> '
                . V::h((string)$x['titel']) . ' <small class="muted">' . V::h((string)$x['adresse']) . '</small></label>';
            $o .= '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('google-ort') . '<h3>Standort und Umfang</h3>' . $wahl
                . V::checkbox('regular', '1', 'Öffnungszeiten (Sprechzeiten der Woche) übertragen', (bool)($g['regular'] ?? true))
                . V::checkbox('special', '1', 'Schließtage, Feiertage und Sonderöffnungen übertragen (nur Einträge mit Haken „Google“)', (bool)($g['special'] ?? true))
                . '<button>Speichern und übertragen</button></form>'
                . '<div class="actions"><form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('google-sync') . '<button>Jetzt übertragen</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('google-orte') . '<button>Standorte neu laden</button></form> '
                . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('entfernen', ['was' => 'google']) . '<button class="danger" data-loeschen="Wirklich trennen?">Trennen</button></form></div>';
        }
        $o .= ($g ? '<details class="fold"><summary><h3>Erneut verbinden oder anderes Google-Konto</h3></summary>' : '')
            . '<p><strong>Vorher bei Google beantragen (einmalig):</strong> Google gibt die Schnittstellen für Unternehmensprofile nur auf Antrag frei. Voraussetzung: '
            . 'das Profil ist seit mindestens 60 Tagen bestätigt, die Praxis hat eine Website. Antrag über das Kontaktformular der „Business Profile APIs“ (Suchbegriff „GBP API contact form“), '
            . 'Auswahl „Application for Basic API Access“, mit der Projektnummer aus Schritt 1. Google prüft bis zu 14 Tage.</p>'
            . '<ol class="muted"><li>Auf <strong>console.cloud.google.com</strong> mit dem Google-Konto anmelden, das das Unternehmensprofil verwaltet, und ein <strong>neues Projekt</strong> anlegen (z. B. „Praxisherz“). '
            . 'Die <strong>Projektnummer</strong> (Dashboard) für den Antrag notieren.</li>'
            . '<li>Nach der Freigabe im Suchfeld nacheinander „<strong>My Business Account Management API</strong>“ und „<strong>My Business Business Information API</strong>“ suchen und jeweils <strong>Aktivieren</strong>; für Beiträge aus dem Modul Homepage zusätzlich „<strong>Google My Business API</strong>“.</li>'
            . '<li><strong>Google Auth Platform</strong> → Erste Schritte (App-Name, Support-E-Mail, Zielgruppe <strong>Extern</strong>), unter <strong>Datenzugriff</strong> den Bereich '
            . '<code>https://www.googleapis.com/auth/business.manage</code> hinzufügen, unter <strong>Zielgruppe</strong> die App veröffentlichen (sonst läuft die Anmeldung nach 7 Tagen ab).</li>'
            . '<li><strong>Clients</strong> → <strong>Client erstellen</strong> → Anwendungstyp <strong>Desktop-App</strong>. Client-ID und Client-Secret unten eintragen. '
            . 'Hat die Praxis schon einen Client für Gmail, kann sie denselben verwenden (Bereich und Schnittstellen dazu einrichten).</li></ol>'
            . '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('google-start') . '<h4>Schritt 1: bei Google anmelden</h4>'
            . $this->tipInput('client_id', 'Client-ID', 'Endet meist auf .apps.googleusercontent.com.', 'text', (string)($pending['client_id'] ?? ''), 'autocomplete="off" maxlength="200" required')
            . '<button>Weiter</button></form>'
            . ($pending ? '<div class="box wide"><h4>Schritt 2: Code übernehmen</h4><p><a href="' . V::h($this->con()->googleUrl($pending)) . '" target="_blank" rel="noopener">Hier bei Google anmelden und den Zugriff erlauben</a> (öffnet in neuem Tab). '
                . 'Danach zeigt der Browser eine Fehlerseite unter <code>localhost</code> – das ist richtig. Die <strong>ganze Adresse aus der Adresszeile</strong> kopieren und hier einfügen:</p>'
                . '<form method="post" action="/verwaltung/verbindungen">' . $this->hidden('google')
                . '<label>Adresse aus der Adresszeile<input type="text" name="adresse" required maxlength="2000" autocomplete="off" placeholder="http://localhost/?state=…&amp;code=…"></label>'
                . V::input('client_secret', 'Client-Secret', 'password', '', 'autocomplete="new-password" required maxlength="200"')
                . '<button>Verbinden</button></form><p class="muted">Die Anmeldung ist 30 Minuten gültig.</p></div>' : '')
            . ($g ? '</details>' : '');
        return $o . '</section>';
    }

    /** Was für den Netzwerkspeicher noch auf dem Server liegt: wartende Dateien und Aufgegebenes je Modul (nur Zahl, Größe und Zeit). */
    private function ablageLiegt(): string {
        $o = '';
        $zeile = static fn(array $x): string => $x['zahl'] . ($x['zahl'] === 1 ? ' Datei' : ' Dateien') . ' (' . SystemStatus::bytes($x['bytes']) . ')' . ($x['seit'] ? ' seit ' . View::date($x['seit']) : '');
        foreach ($this->con()->ablageLiegt() as $art => $je) foreach ($je as $modul => $x) {
            $name = V::h($this->modules->name($modul));
            $knopf = fn(string $tun, string $attr, string $text) => '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('ablage-aufgegeben', ['tun' => $tun, 'modul' => $modul]) . '<button ' . $attr . '>' . $text . '</button></form> ';
            if ($art === 'wartend') {
                // Seit über einem Tag (roter Punkt in der Einrichtung): Grund und ein Weg, es zu beenden
                $o .= '<li><strong>' . $name . '</strong>: ' . V::h($zeile($x)) . ' <span class="tag warn">wartet</span> <span class="muted">– Praxisherz versucht es weiter' . ($x['meldung'] !== '' ? '. Zuletzt: ' . V::h($x['meldung']) : '') . '</span> '
                    . ($x['seit'] > 0 && $x['seit'] < time() - 86400 ? $knopf('jetzt', 'class="secondary"', 'Jetzt versuchen')
                        . $knopf('verwerfen', 'class="danger" data-loeschen="Wartende Dateien löschen?" title="Gelöscht wird, was seit über einem Tag wartet. Auf dem Netzwerkspeicher liegen diese Dateien nicht."', 'Löschen') : '') . '</li>';
                continue;
            }
            $o .= '<li><strong>' . $name . '</strong>: ' . V::h($zeile($x)) . ' <span class="tag err">aufgegeben</span> ' . $knopf('erneut', 'class="secondary"', 'Erneut versuchen')
                . $knopf('loeschen', 'class="danger" data-loeschen="Diese Dateien löschen?" title="Die Dateien werden vom Server gelöscht. Auf dem Netzwerkspeicher liegen sie nicht."', 'Löschen') . '</li>';
        }
        return $o === '' ? '' : '<div class="box wide" id="ablage-liegt"><h3>Noch nicht auf dem Netzwerkspeicher</h3><ul>' . $o . '</ul></div>';
    }

    private function connectionsAction(Request $r, string $admin): Response {
        $c = $this->con();
        $f = fn(string $k, int $n = 300) => $r->field($k, $n);
        if (str_starts_with($f('aktion', 30), 'avv-')) return $this->avvAction($r, $admin);
        try {
            switch ($f('aktion', 30)) {
                case 't2med':
                    $c->saveT2med(['base_url' => $f('base_url'), 'launch_urls' => $f('launch_urls', 3000), 'api_key' => $f('api_key'), 'ca_pem' => $f('ca_pem', 20000),
                        'ca_entfernen' => $f('ca_entfernen') === '1', 'api_key_entfernen' => $f('api_key_entfernen') === '1', 'pin' => $f('pin') === '1']);
                    $what = 't2med'; break;
                case 't2med-api': $c->t2medApiFrei($f('code', 120)); $what = 't2med-api'; break;      // der Code nie ins Protokoll
                case 't2med-api-sperren': $c->t2medApiSperren(); $what = 't2med-api gesperrt'; break;
                case 't2med-zugang':
                    $c->saveT2medZugang(T2medZugang::ausFormular($r->post, T2medZugang::module($this->modules)), $f('grau') === '1');
                    $what = 't2med-zugang'; break;
                case 't2med-akte':
                    $c->saveT2medAkte(AkteLesen::ausFormular($r->post));
                    AkteLesen::vergessen();
                    $what = 't2med-akte'; break;
                case 't2med-kontakt':
                    $c->saveT2medKontakt($an = $f('rueckfrage') === '1', $admin);
                    $what = 't2med-kontakt ' . ($an ? 'Rueckfrage an' : 'Rueckfrage aus'); break;
                case 'mail-adresse':
                    $c->saveMailAdresse(['konto' => $f('konto', 8), 'fach' => $f('fach', 8), 'adresse' => $f('adresse'), 'benutzer' => $f('benutzer'), 'passwort' => $f('passwort'),
                        'senden' => $f('senden') === '1', 'host' => $f('host'), 'port' => $f('port', 10), 'sicherheit' => $f('sicherheit', 20), 'empfangen' => $f('empfangen') === '1',
                        'e_protokoll' => $f('e_protokoll', 5), 'e_host' => $f('e_host'), 'e_port' => $f('e_port', 10), 'e_sicher' => $f('e_sicher', 10), 'e_ordner' => $f('e_ordner', 80),
                        'eigen' => $f('eigen') === '1', 'e_nutzer' => $f('e_nutzer'), 'e_passwort' => $f('e_passwort'), 'alles' => $f('alles') === '1']);
                    $what = 'mail-adresse'; break;
                case 'mail-adresse-entfernen': $c->removeMailAdresse($f('konto', 8), $f('fach', 8)); $what = 'mail-adresse entfernt'; break;
                case 'mail-pruefen': $c->testMailAdresse($f('konto', 8), $f('fach', 8)); $what = 'mail pruefen'; break;
                case 'kim':
                    $c->saveKim(array_combine($n = ['id', 'adresse', 'host', 'port', 'sicher', 'fachdienst', 'mandant', 'client', 'platz', 'smtp_port', 'smtp_fachdienst', 'passwort'], array_map(fn($x) => $f($x), $n))
                        + ['an' => $f('an') === '1', 'ohne_passwort' => $f('ohne_passwort') === '1', 'alles' => $f('alles') === '1']);
                    $what = 'kim'; break;
                case 'kim-konnektor':
                    $c->saveKimKonnektor(['host' => $f('host'), 'port' => $f('port', 10), 'sicher' => $f('sicher', 10), 'p12' => $f('p12', Connections::P12_MAX + 1), 'kennwort' => $f('kennwort', 300), 'client_entfernen' => $f('client_entfernen') === '1']);
                    $what = 'kim-konnektor'; break;
                case 'kim-konnektor-pruefen': $c->kimKonnektor('kim-konnektor-pruefen'); $what = 'kim-konnektor pruefen'; break;
                case 'kim-konnektor-zertifikat': $c->kimKonnektor('kim-konnektor-zertifikat', $f('abdruck', 64)); $what = 'kim-konnektor zertifikat'; break;
                case 'kim-konnektor-entfernen': $c->kimKonnektor('kim-konnektor-entfernen'); $what = 'kim-konnektor entfernt'; break;
                case 'postfach-entfernen': $c->postfach('postfach-entfernen', $f('id', 8)); $what = 'postfach entfernt'; break;
                case 'postfach-offen-erledigt': $c->postfach('postfach-offen-erledigt', $f('id', 8)); $what = 'hinweis zum postfach erledigt'; break;
                case 'postfach-pruefen': $c->postfach('postfach-pruefen', $f('id', 8)); $what = 'postfach pruefen'; break;
                case 'kim-testnachricht': $c->postfach('kim-testnachricht', $f('id', 8)); $what = 'kim testnachricht'; break;
                case 'postfach-zertifikat': $c->postfach('postfach-zertifikat', $f('id', 8), $f('abdruck', 64)); $what = 'postfach zertifikat'; break;
                case 'mail-wahl':
                    $c->saveMailWahl($f('system', 8), is_array($r->post['modul'] ?? null) ? array_map(fn($x) => is_string($x) ? $x : '', $r->post['modul']) : []);
                    $what = 'mail-wahl'; break;
                case 'sms': $c->saveSms(['api_key' => $f('api_key'), 'absender' => $f('absender', 20)]); $what = 'sms'; break;
                case 'sms-geraet':
                    $c->saveSmsGeraet(array_combine($n = ['art', 'adresse', 'nutzer', 'passwort', 'sim', 'stick_passwort', 'je_stunde', 'je_tag', 'empfang'], array_map(fn($x) => $f($x, 200), $n))
                        + ['antwort' => $f('antwort', 400), 'an' => $f('an') === '1', 'ersatz' => $f('ersatz') === '1']);
                    $what = 'sms-geraet'; break;
                case 'sms-stick': $c->smsStick(); $what = 'sms-stick'; break;
                case 'letterxpress': $c->saveLetterxpress(['username' => $f('username', 200), 'api_key' => $f('api_key', 200), 'modus' => $f('modus', 10)]); $what = 'letterxpress'; break;
                case 'grenzen': $c->saveGrenzen(['sms' => $f('sms', 10), 'briefe' => $f('briefe', 10), 'ki' => $f('ki', 10), 'warnung' => $f('warnung', 3), 'mail' => $f('mail', 200), 'guthaben_sms' => $f('guthaben_sms', 6), 'guthaben_briefe' => $f('guthaben_briefe', 6)]); $what = 'grenzen'; break;
                case 'uebersetzung': $c->saveUebersetzung(['api_key' => $f('api_key', 200)]); $what = 'uebersetzung'; break;
                case 'ki':
                    $c->saveKi(['id' => $f('id', 8), 'name' => $f('name', 60), 'art' => $f('art', 10), 'url' => $f('url', 220), 'modell' => $f('modell', 90), 'modell_ton' => $f('modell_ton', 90),
                        'plaetze' => $f('plaetze', 2), 'zeiten' => $f('zeiten', 10), 'vorlauf' => $f('vorlauf', 4), 'wol' => $f('wol', 20), 'schluessel' => $f('schluessel', 4200), 'schluessel_entfernen' => $f('schluessel_entfernen') === '1', 'datenschutz' => $f('datenschutz') === '1', 'denken' => $f('denken') === '1',
                        'ersatz' => $f('ersatz', 8), 'ersatz_nach' => $f('ersatz_nach', 2)],
                        ['login' => (string)$this->session['login'], 'name' => (string)($this->session['display'] ?? '')]);
                    $what = 'ki'; break;
                case 'ki-entfernen': $c->removeKi($f('id', 8)); $what = 'ki-entfernt'; break;
                case 'ki-vorrang': $c->kiVorrang($f('modul', 31)); $what = 'ki-vorrang'; break;
                case 'ki-rechner': $c->kiRechner($f('host', 253), $f('aus') === '1'); $what = 'ki-rechner'; break;
                case 'ki-rechner-befehl': $c->kiRechnerBefehl($f('host', 253), $f('tun', 3)); $what = 'ki-rechner-' . ($f('tun', 3) === 'ein' ? 'ein' : 'aus'); break;
                case 'uebersetzung-lokal':
                    $c->saveUebersetzungLokal(array_map('strval', array_slice(is_array($r->post['sprachen'] ?? null) ? $r->post['sprachen'] : [], 0, 20)));
                    $what = 'uebersetzung-lokal'; break;
                case 'uebersetzung-lokal-weg': $c->removeUebersetzungLokal(); $what = 'uebersetzung-lokal-weg'; break;
                case 'gmail-start': $c->gmailStart($f('client_id', 200), $f('absender', 254)); $what = 'gmail-start'; break;
                case 'gmail': $c->saveGmail($f('client_secret', 200), $f('adresse', 2000)); $what = 'gmail'; break;
                case 'google-start': $c->googleStart($f('client_id', 200)); $what = 'google-start'; break;
                case 'google': $c->saveGoogle($f('client_secret', 200), $f('adresse', 2000)); $what = 'google'; break;
                case 'google-ort': $c->googleOrt($f('ort', 60), $f('regular') === '1', $f('special') === '1'); $what = 'google-ort'; break;
                case 'google-sync': $c->googleSync(); $what = 'google-sync'; break;
                case 'google-orte': $c->googleSync(true); $what = 'google-orte'; break;
                case 'testsms': $c->testSms($f('an', 40)); $what = 'testsms'; break;
                case 'ziel':
                    $c->saveTarget(['id' => $f('id', 40), 'name' => $f('name', 80), 'art' => $f('art', 10), 'host' => $f('host'), 'freigabe' => $f('freigabe', 100), 'port' => $f('port', 10),
                        'ordner' => $f('ordner'), 'benutzer' => $f('benutzer', 100), 'passwort' => $f('passwort'), 'domaene' => $f('domaene', 100), 'gast' => $f('gast') === '1']);
                    $what = 'ziel ' . $f('id', 40); break;
                case 'ablage-aufgegeben': $c->ablageAufgegeben($f('tun', 10), $f('modul', 40)); $what = 'ablage-aufgegeben ' . $f('tun', 10) . ' ' . $f('modul', 40); break;
                case 'ziel-loeschen': $c->removeTarget($f('id', 40)); $what = 'ziel-entfernt ' . $f('id', 40); break;
                case 'entfernen': $c->remove($f('was', 20)); $what = 'entfernt ' . $f('was', 10); break;
                case 'pruefen': $c->test($f('art', 20), $f('id', 40)); $what = 'pruefen ' . $f('art', 10) . ' ' . $f('id', 40); break;
                case 'testmail': $c->testMail($f('an', 300), $f('id', 8)); $what = 'testmail'; break;
                case 't2med-geraet':
                    $c->saveT2medGeraet(['client_id' => $f('client_id', 200), 'client_secret' => $f('client_secret', 500), 'auth_url' => $f('auth_url'),
                        'lanr' => $f('lanr', 9), 'bsnr' => $f('bsnr', 9), 'client_secret_entfernen' => $f('client_secret_entfernen') === '1']);
                    $what = 't2med-geraet'; break;
                case 't2med-geraet-schritt': $c->t2medGeraet($f('schritt', 20)); $what = 't2med-geraet ' . $f('schritt', 20); break;
                case 't2med-geraet-zertifikat': $c->t2medGeraetZertifikat($f('fingerprint', 64)); $what = 't2med-geraet zertifikat'; break;
                case 'virenschutz': $c->virenschutz(false); $what = 'virenschutz'; break;
                case 'virenschutz-weg': $c->virenschutz(true); $what = 'virenschutz-weg'; break;
                case 'zertifikat-holen': $c->fetchCertificate(); $what = 'zertifikat-holen'; break;
                case 'zertifikat-uebernehmen': $c->acceptCertificate($f('fingerprint', 100)); $what = 'zertifikat-uebernommen'; break;
                case 'hostkey-holen': $c->fetchHostkey($f('id', 40)); $what = 'hostkey-holen ' . $f('id', 40); break;
                case 'hostkey-uebernehmen': $c->acceptHostkey($f('id', 40), $f('fingerprint', 100)); $what = 'hostkey-uebernommen ' . $f('id', 40); break;
                default: throw new Problem('Unbekannte Aktion.', 422);
            }
        } catch (Problem $e) {
            return match ($f('zurueck', 10)) {
                't2med' => $this->t2medPage($e->getMessage(), 'fhir'), 'zugang' => $this->t2medPage($e->getMessage(), 'zugang'), 'viren' => $this->securityPage($e->getMessage(), null, 'viren'),
                default => $this->connectionsPage($e->getMessage(), self::verbindungVonAktion($r)) };
        }
        $this->audit->write($admin, 'verbindung', $what);
        if ($f('zurueck', 10) !== 'server') $this->flash(match ($what) { 'virenschutz' => 'Der Virenschutz wird eingerichtet. Das dauert einige Minuten.', 'virenschutz-weg' => 'Der Virenschutz wird entfernt.', 't2med-api' => 'Der Code wird geprüft.', 't2med-api gesperrt' => 'Die T2med-API wird gesperrt.', default => 'Gespeichert.' });
        $v = self::verbindungVonAktion($r);
        return Response::redirect(match ($f('zurueck', 10)) { 'server' => '/verwaltung/server?bereich=zustand', 't2med' => '/verwaltung/t2med', 'zugang' => '/verwaltung/t2med?reiter=zugang', 'viren' => '/verwaltung/sicherheit?bereich=viren', default => '/verwaltung/verbindungen' . ($v !== '' ? '?v=' . $v : '') . (in_array($v, ['mail', 'kim'], true) && preg_match('/^(haupt|[0-9a-f]{8})$/D', $a = $f('fach', 8) ?: ($f('konto', 8) ?: $f('id', 8))) ? '&a=' . $a : '') . (str_starts_with($r->field('aktion', 30), 'kim-konnektor') ? '&a=konnektor#kim-konnektor' : '') });
    }

    // ---- Auftragsverarbeitung (AVV) je Verbindung (Entwurf B, Wahl des Nutzers 16.12.2026) ----------------------------

    private function avv(): Avv { return new Avv($this->db, $this->config->dataDir . '/avv'); }

    /** Leiste unten an der Kachel: Stand, Vermerk und runde Knöpfe (Hochladen, Erledigt, Ignorieren bzw. Ansehen, Zurücksetzen). */
    private function avvLeiste(string $key, array $bedarf, ?array $e, bool $einzeln = false): string {
        // In der geöffneten Verbindung eine Zeile mit beschrifteten Knöpfen, an der Kachel dieselben Knöpfe nur mit Symbol
        $klasse = $einzeln ? 'secondary small mit-icon' : 'ib';
        $inhalt = fn(string $symbol, string $text): string => V::icon($symbol) . ($einzeln ? $text : '');
        $knopf = fn(string $aktion, string $symbol, string $text, string $titel) => '<form method="post" action="/verwaltung/verbindungen" class="inline">'
            . $this->hidden($aktion, ['v' => $key] + ($einzeln ? ['zurueck' => 'einzeln'] : [])) . '<button class="' . $klasse . '" title="' . V::h($titel) . '" aria-label="' . V::h($titel) . '">' . $inhalt($symbol, $text) . '</button></form>';
        $zeile = fn(string $text, string $klein, string $knoepfe, bool $offen = false, string $mehr = ''): string => '<div class="avv-leiste' . ($offen ? ' offen' : '') . '">'
            . ($offen ? '<span class="todo-dot" aria-hidden="true"></span>' : '') . '<span class="avv-text"' . ($einzeln ? '' : ' title="' . $klein . '"') . '><b>' . $text . '</b> <small>' . $klein . '</small></span>'
            . ($knoepfe !== '' ? '<span class="avv-kn">' . $knoepfe . '</span>' : '') . $mehr . '</div>';
        if (!$bedarf['noetig']) return $zeile('Vertrag (AVV) nicht nötig', V::h($bedarf['grund']), '');
        $wer = fn() => ($e['von'] !== '' ? ' von ' . V::h($e['von']) : '') . ($e['zeit'] ? ' am ' . V::h(V::date($e['zeit'])) : '');
        if ($e === null) {
            return $zeile('Vertrag (AVV) fehlt', 'mit ' . V::h($bedarf['anbieter']), '<label class="' . ($einzeln ? 'button ' : '') . $klasse . '" title="AVV als PDF hochladen" aria-label="AVV als PDF hochladen">' . $inhalt('export', 'Hochladen')
                . '<input type="file" accept="application/pdf,.pdf" hidden data-avv-hochladen="' . $key . '" data-teil="' . Avv::TEIL . '" data-max="' . Avv::MAX . '" data-csrf="' . V::h((string)$this->session['csrf']) . '"></label>'
                . $knopf('avv-erledigt', 'haken', 'Erledigt', 'Als erledigt markieren (Vertrag liegt z. B. auf Papier vor)')
                . $knopf('avv-ignorieren', 'schliessen', 'Ignorieren', 'Ignorieren'), true, '<span class="muted avv-meldung" data-avv-meldung="' . $key . '" hidden></span>');
        }
        $zurueck = $knopf('avv-zuruecksetzen', 'rueckgaengig', 'Zurücksetzen', 'Zurücksetzen');
        if ($e['stand'] === 'ignoriert') return $zeile('Vertrag (AVV) ignoriert', trim($wer()), $zurueck);
        if ($e['datei']) {
            return $zeile('Vertrag (AVV) hinterlegt', V::h($e['name']) . ($e['datum'] !== '' ? ' · abgeschlossen am ' . V::h(date('d.m.Y', (int)strtotime($e['datum']))) : '') . ' · hochgeladen' . $wer(),
                '<a class="' . ($einzeln ? 'button ' : '') . $klasse . '" href="/verwaltung/verbindungen/avv?v=' . $key . '" target="_blank" rel="noopener" title="AVV ansehen" aria-label="AVV ansehen">' . $inhalt('pdf', 'Ansehen') . '</a>' . $zurueck);
        }
        return $zeile('Vertrag (AVV) erledigt', 'ohne Datei' . $wer(), $zurueck);
    }

    private function avvAction(Request $r, string $admin): Response {
        $f = fn(string $k, int $n = 300) => $r->field($k, $n);
        $a = $f('aktion', 30);
        $key = $f('v', 20);
        $avv = $this->avv();
        $wer = (string)$this->session['login'];
        if ($a === 'avv-teil') {
            try {
                $daten = base64_decode(strtr($f('daten', 800000), '-_', '+/'), true);
                if ($daten === false) throw new Problem('Ungültiger Teil der Datei.', 422);
                $fertig = $avv->teil($key, (int)$f('von', 12), (int)$f('gesamt', 12), $daten, $f('name', 200), $f('datum', 10), $wer);
            } catch (Problem $e) {
                return Response::json(['ok' => false, 'meldung' => $e->getMessage()], $e->http >= 400 ? $e->http : 422);
            }
            if ($fertig) {
                $this->audit->write($admin, 'avv', 'hochgeladen ' . $key);
                $this->flash('Vertrag gespeichert.');
            }
            return Response::json(['ok' => true, 'fertig' => $fertig]);
        }
        try {
            match ($a) {
                'avv-erledigt' => $avv->setzen($key, 'erledigt', $wer),
                'avv-ignorieren' => $avv->setzen($key, 'ignoriert', $wer),
                'avv-zuruecksetzen' => $avv->zuruecksetzen($key),
                default => throw new Problem('Unbekannte Aktion.', 422),
            };
        } catch (Problem $e) {
            return $this->connectionsPage($e->getMessage());
        }
        $this->audit->write($admin, 'avv', substr($a, 4) . ' ' . $key);
        $this->flash(['avv-erledigt' => 'Als erledigt vermerkt.', 'avv-ignorieren' => 'Wird ignoriert.', 'avv-zuruecksetzen' => 'Zurückgesetzt.'][$a]);
        return Response::redirect('/verwaltung/verbindungen' . ($f('zurueck', 10) === 'einzeln' ? '?v=' . $key : ''));
    }

    private function avvDatei(string $key, string $admin): Response {
        $d = $this->avv()->datei($key);
        if (!$d) return Response::html(V::page('Nicht gefunden', '<p>Kein Vertrag hinterlegt.</p>', $this->nav(), $this->config->practice), 404);
        $this->audit->write($admin, 'avv', 'angesehen ' . $key);
        return new Response(200, (string)file_get_contents($d['pfad']), [['Content-Type', 'application/pdf'],
            ['Content-Disposition', 'inline; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $d['name']) . '"'], ['Cache-Control', 'no-store'], ['X-Content-Type-Options', 'nosniff']]);
    }

    // ---- T2med (Einrichtung → T2med): Reiter FHIR, GDT, Funktionsleiste ----------------------------------------------
    private const T2MED_REITER = ['fhir' => 'FHIR-Verbindung', 'zugang' => 'Zugang je Modul', 'gdt' => 'GDT', 'drittanbieter' => 'Drittanbieter', 'funktionsleiste' => 'Funktionsleiste', 'auswertung' => 'Zahlen aus T2med'];

    /** Knopfleiste der Seite T2med; $aktuell = Reiter. */
    private function t2medReiter(string $aktuell): string {
        $zu = !$this->apiFrei();
        $symbole = ['fhir' => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
            'zugang' => '<path d="M4 6h16M4 12h16M4 18h16M9 4v16"/>',
            'gdt' => '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
            'drittanbieter' => '<path d="M9 7V3M15 7V3M7 7h10v4a5 5 0 01-10 0zM12 16v5"/>',
            'funktionsleiste' => '<rect x="3" y="5" width="18" height="5" rx="1"/><path d="M7 7.5h.01M11 7.5h.01M15 7.5h.01M5 14h14M5 18h9"/>',
            'auswertung' => '<path d="M18 20V10M12 20V4M6 20v-6"/>'];
        $links = '';
        foreach (self::T2MED_REITER as $id => $text) {
            $an = $id === $aktuell;
            $grau = $zu && in_array($id, ['drittanbieter', 'funktionsleiste'], true);
            $links .= '<a class="button ' . ($an ? 'primary' : 'secondary') . ' mit-icon' . ($grau ? ' api-grau" title="Gesperrt bis zur Freigabe durch T2med' : '') . '" href="/verwaltung/t2med' . ($id === 'fhir' ? '' : '?reiter=' . $id) . '"' . ($an ? ' aria-current="page"' : '') . '>'
                . '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $symbole[$id] . '</svg>' . V::h($text) . '</a>';
        }
        return $links;
    }

    // ---- Sperre der T2med-API (root: t2med_api.py): alles über FHIR ist grau, bis der Code des Herausgebers eingetragen ist ----
    private function apiFrei(): bool { return ($this->connections?->status()['t2med_api'] ?? false) === true; }

    /** Oben auf den Reitern, die FHIR brauchen: gesperrt mit Grund und Codefeld (nur FHIR-Verbindung), sonst Stand und „Wieder sperren“. */
    private function t2medApiTeil(array $st, bool $feld): string {
        $kopf = '<h2>T2med-API</h2><div id="t2med-api">';
        V::$status['T2med-API'] = [$st['t2med_api'], 'freigeschaltet', 'gesperrt'];
        if ($st['t2med_api']) return !$feld ? '' : $kopf . '<p class="muted">Freigeschaltet' . ($st['t2med_api_wann'] > 0 ? ' am ' . date('d.m.Y', $st['t2med_api_wann']) : '') . '. Welche Module sie nutzen, steht unter <a href="/verwaltung/t2med?reiter=zugang">Zugang je Modul</a>.</p>'
            . '<form method="post" action="/verwaltung/verbindungen">' . $this->hidden('t2med-api-sperren', ['zurueck' => 't2med'])
            . '<button class="secondary" data-frage="T2med-API sperren? Alle Module arbeiten dann nur noch über GDT. Zum Freischalten ist wieder der Code nötig.">Wieder sperren</button></form></div>';
        $o = $kopf . '<p>Gesperrt, bis T2med die Schnittstelle für Praxisherz freigegeben hat. Solange arbeiten alle Module über <a href="/verwaltung/t2med?reiter=zugang">GDT</a>. Eingetragene Zugangsdaten bleiben gespeichert, werden aber nicht benutzt.</p>';
        if (!$feld) return $o . '<p><a class="button secondary" href="/verwaltung/t2med#t2med-api">Zum Code</a></p></div>';
        return $o . '<form method="post" action="/verwaltung/verbindungen" data-nicht-merken>' . $this->hidden('t2med-api', ['zurueck' => 't2med'])
            . V::input('code', 'Code zum Freischalten', 'password', '', 'id="t2-api-code" maxlength="100" autocomplete="off" required')
            . '<p class="muted small">Den Code gibt der Herausgeber von Praxisherz nach der Freigabe durch T2med weiter.</p><button class="primary">Freischalten</button></form></div>';
    }

    /** Formulare ausgrauen und sperren; Entfernen und Abmelden bleiben möglich. */
    private static function apiGrau(string $html): string {
        return (string)preg_replace_callback('#(<form\b[^>]*>)(.*?)</form>#s', static fn(array $m): string => preg_match('/name="aktion" value="entfernen"|name="schritt" value="(entfernen|trennen)"/', $m[2]) ? $m[0]
            : $m[1] . '<fieldset class="api-zu" disabled>' . $m[2] . '</fieldset></form>', $html);
    }

    /** Neue Kontaktdaten in T2med: eine Einstellung für alle Module (PraxisherzFhir::kontaktSchreiben), Vorgabe Rückfrage an. */
    private function t2medKontaktTeil(array $e, array $zurueck): string {
        $an = ($e['rueckfrage'] ?? true) !== false;
        V::$status['Neue Kontaktdaten in T2med'] = [$an, 'mit Rückfrage', 'ohne Rückfrage'];
        return '<h2>Neue Kontaktdaten in T2med</h2>' . V::quellen('fhir', 'Weg nach T2med') . '<p class="muted">Gilt für alle Module, die Telefonnummer oder E-Mail-Adresse in T2med eintragen.</p>'
            . '<form method="post" action="/verwaltung/verbindungen">' . $this->hidden('t2med-kontakt', $zurueck)
            . V::checkbox('rueckfrage', '1', 'Vorher fragen, wenn T2med keine Versionsnummer nennt', $an)
            . '<p class="muted small hilfe-zeile">Gefragt wird: „In T2med steht: …. Ersetzen durch …?“' . V::hilfe('Nennt T2med eine Versionsnummer, bemerkt es selbst, wenn dort inzwischen jemand etwas geändert hat; dann braucht es keine Rückfrage. Fehlt sie, fällt eine gleichzeitige Änderung nicht auf. Deshalb entscheidet vorher jemand aus der Praxis. Regeln, die ausdrücklich „Rückfrage“ oder „Nie“ sagen (Fragebogen → Neue Kontaktdaten), gelten unabhängig davon.') . '</p>'
            . '<p class="' . ($an ? 'muted small' : 'error') . '">' . ($an ? 'Ohne Rückfrage: ' : 'Rückfrage ist aus: ') . 'Hat jemand die Patientendaten in T2med im selben Augenblick geändert, kann diese Änderung unbemerkt verloren gehen. Praxisherz liest unmittelbar vorher und prüft danach, bei einer Abweichung fragt es trotzdem.</p>'
            . '<button>Speichern</button>' . ((int)($e['wann'] ?? 0) > 0 ? ' <span class="muted small">Zuletzt geändert am ' . V::h(View::date((int)$e['wann'])) . ' von ' . V::h((string)($e['wer'] ?? '')) . '</span>' : '') . '</form>';
    }

    /** Oben auf Einrichtung → T2med: was woher kommt und ob es an ist. Alles aus dem echten Stand. */
    private function t2medWoher(array $st, bool $offen): string {
        $tag = static fn(string $k, string $t): string => '<span class="tag ' . $k . '">' . V::h($t) . '</span>';
        $t2 = $st['t2med'] ?? []; $fhir = trim((string)($t2['base_url'] ?? '')) !== '' && (bool)($t2['api_key_gesetzt'] ?? false); $geraet = (bool)($st['t2med_geraet']['verbunden'] ?? false);
        $je = ['aufruf' => 0, 'gdt' => 0, 'ohne' => 0]; $klick = array_column($this->modules->starters(), 'modul');
        foreach (T2medZugang::module($this->modules) as $mid => $_) { $z = T2medZugang::von($st['t2med_zugang'] ?? [], $mid); foreach ($je as $n => $_x) if ($z[$n] && ($n !== 'aufruf' || in_array($mid, $klick, true))) $je[$n]++; }
        $module = static fn(int $n): string => $n === 1 ? 'ein Modul' : $n . ' Module'; $zu = $st['t2med_api'] ? null : [$tag('opt', 'gesperrt'), '#t2med-api'];
        $frei = AkteLesen::frei($st['t2med_akte'] ?? []); $probe = AkteLesen::testpatienten($st['t2med_akte'] ?? []) !== [];
        $z = [['Patient beim Klick in T2med übernehmen, Dokumente und Einträge zurück in die Akte', 'fhir', !$je['aufruf'] ? $tag('opt', 'aus') : ($fhir ? $tag('ok', 'an, ' . $module($je['aufruf'])) : $tag('warn', 'Verbindung fehlt')), $fhir || !$je['aufruf'] ? '?reiter=zugang' : '#t2-adresse'],
            ['Dasselbe über Dateien am PC', 'gdt', $je['gdt'] ? $tag('ok', 'an, ' . $module($je['gdt'])) : $tag('opt', 'aus'), '?reiter=zugang'],
            ['In die Akte schreiben, ohne dass sie geöffnet ist (Device Flow)', 'fhir', !$je['ohne'] ? $tag('opt', 'aus') : ($geraet ? $tag('ok', 'an, ' . $module($je['ohne'])) : $tag('warn', 'Anmeldung fehlt')), $je['ohne'] && !$geraet ? '#t2med-geraet' : '?reiter=zugang'],
            ['Medikamente und Impfungen aus der Akte', 'fhir', $frei ? $tag('ok', 'an') : ($probe ? $tag('warn', 'nur Testpatienten') : $tag('opt', 'aus')), '#akte-lesen']];
        if ($zu) foreach ($z as &$zeile) if ($zeile[1] === 'fhir') [$zeile[2], $zeile[3]] = $zu;
        unset($zeile);
        $pcs = array_column($this->ap()->liste(), null, 'id'); $ls = $this->ls(); $anker = ['auswertung' => '#zahlen', 'verzeichnis' => '#verzeichnis', 'hinweise' => '#hinweise', 'rechnungen' => '#rechnungen'];
        foreach ($this->t2medWege() as $art => $w) {
            $c = $w->conf(); $l = $ls->lage($art, $c, $pcs[$c['pc']] ?? null, $c['pc'] === '' ? null : $this->ds()->bericht($c['pc']));
            $z[] = [T2medLieferstand::NAMEN[$art], 'sicherung', !$c['an'] ? $tag('opt', 'aus') : ($l === null ? $tag('err', 'Rechner fehlt') : $tag($l['klasse'], 'an, ' . $l['tag'])), '?reiter=auswertung' . $anker[$art]];
        }
        $z[] = ['Patientenliste von Hand einlesen', 'datei', ($zeit = (int)Verzeichnis::stand()['datei']) > 1 ? '<span class="small">zuletzt eingelesen am ' . date('d.m.Y', $zeit) . '</span>' : $tag('opt', 'noch nie'), PatientenSeite::PFAD . '?ansicht=einlesen'];
        $o = '';
        foreach ($z as [$was, $quelle, $stand, $link]) $o .= '<tr><td>' . V::h($was) . '</td><td data-t="Quelle">' . V::quelle($quelle) . '</td><td data-t="Stand"><a href="' . V::h(str_starts_with($link, '/') ? $link : '/verwaltung/t2med' . $link) . '" title="Dort einstellen">' . $stand . '</a></td></tr>';
        return '<details class="fold" id="woher"' . ($offen ? ' open' : '') . '><summary><strong>Was kommt woher?</strong></summary><div class="fold-body"><p class="quelle-zeile"><span class="quelle-wort">Fünf Quellen, überall gleich gekennzeichnet.</span>' . V::hilfe(Symbole::QUELLEN_HILFE) . '</p>'
            . '<div class="tabelle-rollen"><table class="t2-karten t2-woher"><thead><tr><th>Was</th><th>Quelle</th><th>Stand</th></tr></thead><tbody>' . $o . '</tbody></table></div></div></details>';
    }

    private function t2medPage(?string $error, string $reiter): Response {
        if (!isset(self::T2MED_REITER[$reiter])) $reiter = 'fhir';
        $st = $this->con()->status();
        $t2 = $st['t2med'] ?? [];
        $links = $this->t2medReiter($reiter);
        $geheim = Connections::t2medGeheimText($st);
        $body = V::error($error) . ($reiter === 'fhir' && $geheim !== '' ? '<p class="error">' . V::h($geheim) . '</p>' : '') . ($reiter === 'fhir' && $st['letzte'] ? '<p class="' . ($st['letzte']['ok'] ? 'notice' : 'error') . '">' . V::h((string)$st['letzte']['meldung']) . '</p>' : '') . ($reiter === 'fhir' && !$st['t2med_api'] ? $this->t2medApiTeil($st, true) : '') . $this->t2medWoher($st, $reiter === 'fhir');
        if ($reiter === 'fhir') {
            $set = static fn(bool $on) => $on ? 'gespeichert – leer lassen für unverändert' : '';
            $zurueck = ['zurueck' => 't2med'];
            $vorn = $body;
            $body = (!$st['service'] ? '<p class="error">Der Dienst für Verbindungen ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>' : '')
                . '<h2>Verbindung zu T2med (FHIR)</h2>' . V::quellen('fhir') . '<p class="muted">Einmal für alle Module: Darüber lesen sie Patientendaten aus T2med und schreiben Dokumente und Einträge zurück. '
                . 'Nur nötig, wenn T2med die FHIR-Schnittstelle für Praxisherz freigegeben hat. Ohne sie läuft alles über GDT: Reiter <a href="/verwaltung/t2med?reiter=gdt">GDT</a>.</p>'
                . '<form method="post" action="/verwaltung/verbindungen" class="t2-form">' . $this->hidden('t2med', $zurueck) . '<div class="form-zwei"><div>'
                . V::input('base_url', 'Adresse des FHIR-Servers', 'url', (string)($t2['base_url'] ?? ''), 'id="t2-adresse" placeholder="https://t2med-server:16567/aps/fhir/api/r4"')
                . V::input('api_key', 'API-Schlüssel der FHIR-Schnittstelle', 'password', '', 'id="t2-schluessel" title="API-Schlüssel der Praxis aus dem Vertrag mit T2med" autocomplete="new-password" placeholder="' . V::h($set((bool)($t2['api_key_gesetzt'] ?? false))) . '"')
                . '<p class="muted small hilfe-zeile">Woher kommt der Schlüssel?' . V::hilfe('Schlüssel der FHIR-Schnittstelle (wird als X-API-Key gesendet). Jede Praxis trägt hier ihren eigenen Schlüssel aus dem Vertrag mit T2med ein; ohne Schlüssel verbinden sich die Module nicht mit T2med. Der Schlüssel ist an eine T2med-Version gebunden: Nach einem Update von T2med kann ein neuer nötig sein. Den Demo-Schlüssel von T2med nie im Praxisbetrieb verwenden. Antwortet T2med mit „FHIR-API-Key fehlt oder ist ungültig“, passt der Wert nicht, z. B. wenn hier das Client Secret des Drittanbieters steht.') . '</p>'
                . V::checkbox('api_key_entfernen', '1', 'Gespeicherten Schlüssel entfernen', false)
                . '<label>Weitere erlaubte fhirBasisUrl aus T2med (eine je Zeile)<textarea name="launch_urls" rows="2">' . V::h(implode("\n", array_diff((array)($t2['launch_urls'] ?? []), [(string)($t2['base_url'] ?? '')]))) . '</textarea></label>'
                . '<p class="muted small hilfe-zeile">Meist leer.' . V::hilfe('Die „erlaubte fhirBasisUrl“ ist die FHIR-Adresse, die T2med beim Aufruf mitschickt (Platzhalter fhirBasisUrl). Die Adresse des FHIR-Servers oben gilt immer als erlaubt; weitere Zeilen nur, wenn T2med sich anders meldet. Bei einer Ablehnung zeigt das Modul den tatsächlich gesendeten Wert.') . '</p></div><div>'
                . '<label>Zertifikat des T2med-Servers (PEM, freiwillig)' . (($t2['zertifikat'] ?? '') !== '' ? ' – gespeichert, SHA-256 <code>' . V::h(substr((string)$t2['zertifikat'], 0, 16)) . '…</code>' : '')
                . '<textarea name="ca_pem" id="t2-zertifikat" rows="5" placeholder="-----BEGIN CERTIFICATE-----"></textarea></label>'
                . V::checkbox('ca_entfernen', '1', 'Gespeichertes Zertifikat entfernen', false)
                . V::checkbox('pin', '1', 'Nur genau dieses Zertifikat annehmen (Pinning)', (bool)($t2['pin'] ?? false))
                . '</div></div><button>Speichern</button></form>';
            if ($t2) {
                $body .= '<h2>Zertifikat und Prüfung</h2>' . V::quellen('fhir') . '<p>Zertifikat: ' . (($t2['zertifikat'] ?? '') !== '' ? '<code>' . V::h((string)$t2['zertifikat']) . '</code>' . ($t2['pin'] ? ' (fest hinterlegt)' : '') : '<strong>nicht hinterlegt</strong> (nur öffentlich beglaubigte Zertifikate werden angenommen)') . '</p>'
                    . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('zertifikat-holen', $zurueck) . '<button>Zertifikat des Servers abrufen</button></form> '
                    . (($st['zertifikate']['t2med']['fingerprint'] ?? '') !== '' ? '<form method="post" action="/verwaltung/verbindungen" class="box">' . $this->hidden('zertifikat-uebernehmen', ['fingerprint' => (string)$st['zertifikate']['t2med']['fingerprint']] + $zurueck)
                        . '<p>Abgerufen: SHA-256 <code>' . V::h((string)$st['zertifikate']['t2med']['fingerprint']) . '</code>. Nur übernehmen, wenn der Fingerabdruck mit dem Zertifikat des T2med-Servers übereinstimmt (z. B. im Browser unter „Zertifikat anzeigen“).</p><button>Übernehmen und fest hinterlegen</button></form>' : '')
                    . $this->testLine($st['tests'], 't2med') . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('pruefen', ['art' => 't2med'] + $zurueck) . '<button>Verbindung prüfen</button></form> '
                    . '<form method="post" action="/verwaltung/verbindungen" class="inline">' . $this->hidden('entfernen', ['was' => 't2med'] + $zurueck) . '<button class="danger" data-loeschen="T2med-Verbindung entfernen?">Entfernen</button></form>';
            }
            $body .= $this->t2medKontaktTeil($st['t2med_kontakt'] ?? [], $zurueck) . $this->t2medGeraetTeil($st, $zurueck)
                . AkteLesen::einstellung($st['t2med_akte'] ?? [], $this->hidden('t2med-akte', $zurueck), (bool)($st['t2med_geraet']['verbunden'] ?? false), static fn(string $n): string => ($e = Verzeichnis::nachPatientennummer($n)) ? Verzeichnis::name($e) : '')
                . AkteProbe::karte($this->hidden('akte-probelesen'), !$st['t2med_api'] || (bool)($st['t2med_geraet']['verbunden'] ?? false));
            $body = $vorn . ($st['t2med_api'] ? $body . $this->t2medApiTeil($st, true) : self::apiGrau($body));
            V::$status['Verbindung zu T2med (FHIR)'] = [trim((string)($t2['base_url'] ?? '')) !== '' && (bool)($t2['api_key_gesetzt'] ?? false), 'eingerichtet', 'nicht eingerichtet'];
        } elseif ($reiter === 'zugang') {
            $body .= $this->t2medZugangTeil($st);
        } elseif ($reiter === 'gdt') {
            $plaetze = $this->ap()->liste();
            $zeilen = '';
            foreach ($plaetze as $p) $zeilen .= '<tr><td>' . V::h((string)$p['name']) . '</td><td>' . ($p['online'] ? '<span class="tag ok">verbunden</span>' : '<span class="tag warn">nicht verbunden</span>') . '</td></tr>';
            $body .= $this->t2medGdtDownloads($st)
                . '<h2>Akte öffnen per GDT</h2>' . V::quellen('gdt', 'Weg')
                . '<p>Mit „Akte öffnen“ springen die Module (z. B. Telefon, Kasse) in T2med zum Patienten. Praxisherz schickt dafür eine kleine GDT-Datei an den Praxisherz-Agent des PCs, an dem gerade gearbeitet wird; T2med liest sie ein und öffnet die Akte. Die Datei enthält nur die Patientennummer.</p>'
                . '<h3>In T2med einrichten (einmal je PC bzw. Station)</h3><ol class="steps">'
                . '<li>In T2med ein GDT-Gerät anlegen oder bearbeiten (z. B. „Praxisherz“ oder das vorhandene Gerät „Telefonaufruf“).</li>'
                . '<li>Als <strong>Importdatei</strong> eintragen: <code class="secret">C:\Praxisherz\GDT\AUFRUFi.gdt</code></li>'
                . '<li>Die GDT-Kennungen so setzen: Praxisherz (Absender) <code>AUFRUF</code>, T2med (Empfänger) <code>T2MED_PX</code>.</li>'
                . '<li>Speichern und in einem Modul „Akte öffnen“ ausprobieren, am besten mit einem Testpatienten.</li></ol>'
                . '<table><thead><tr><th>Feld der Datei</th><th>Wert</th></tr></thead><tbody>'
                . '<tr><td>Satzart (8000)</td><td><code>6301</code> – Stammdaten übermitteln</td></tr><tr><td>Empfänger (8315)</td><td><code>T2MED_PX</code></td></tr>'
                . '<tr><td>Absender (8316)</td><td><code>AUFRUF</code></td></tr><tr><td>GDT-Version (9218)</td><td><code>02.10</code></td></tr><tr><td>Patientennummer (3000)</td><td>aus T2med</td></tr></tbody></table>'
                . '<h2>Arbeitsplätze mit Agent</h2>'
                . ($zeilen !== '' ? '<table><thead><tr><th>Arbeitsplatz</th><th>Agent</th></tr></thead><tbody>' . $zeilen . '</tbody></table>'
                    : '<p>Noch kein Arbeitsplatz angemeldet.</p>')
                . '<p class="muted">Den Agent richtet das Paket unter <a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a> ein (Windows). Welcher PC zum Browser gehört, erkennt Praxisherz, wenn der Agent die Seite öffnet (Mein Konto → Mein Arbeitsplatz).</p>';
            V::$status['Arbeitsplätze mit Agent'] = [(bool)array_filter($plaetze, fn($p) => $p['online']), 'verbunden', 'keiner verbunden'];
        } elseif ($reiter === 'drittanbieter') {
            $body .= $this->t2medApiTeil($st, false) . '<h2>Drittanbieter</h2>' . V::quellen('fhir')
                . '<p>Praxisherz ist in T2med ein Produkt mit einem Eintrag „Praxisherz“ und dem Schema <code>praxisherz://</code>. Welches Modul sich öffnet, sagt der Parameter <code>aktion</code>. Beim Aufruf schickt T2med Kontext, FHIR-Adresse und Zugriffsmarke mit (Platzhalter in der Adresse).</p>'
                . '<h3>Einträge in T2med</h3><ol class="steps">'
                . '<li>Den Eintrag „Praxisherz“ und die zusätzlichen Einstiege (Tabelle unten) legt T2med in der Drittanbieter-Verwaltung an. Die Liste der Einstiege ist Teil der Anlage 2.</li>'
                . '<li>In T2med die Suche öffnen und <strong>„Drittanbieter-Zugriffe verwalten“</strong> eingeben: Dort muss genau ein Eintrag „Praxisherz“ stehen.</li>'
                . '<li>Danach die <strong>Aktualisieren-Pfeile</strong> anklicken. Die Einstiege erscheinen in der Funktionsleiste.</li></ol>'
                . '<h2>Deep Links für T2med</h2>' . $this->t2medAufrufe()
                . '<p class="muted">Die erlaubte FHIR-Adresse (fhirBasisUrl) und der API-Schlüssel stehen im Reiter „FHIR-Verbindung“. Danach den Knopf anlegen: Reiter „Funktionsleiste“.</p>';
        } elseif ($reiter === 'auswertung') {
            // Eingerichtetes klappt zu, die freiwilligen Teile auch, solange sie aus sind. „Zahlen aus T2med“ ist der Anfang und bleibt ausgeschaltet offen.
            if (!$error) V::$zu = [...($this->sw()->conf()['an'] ? ['Zahlen aus T2med'] : []), 'Zuordnung', 'Patientenverzeichnis', 'Hinweise je Patient', 'Bezahlte Rechnungen'];
            // selbst: Der Agent dort aktualisiert sich noch von selbst (keine Zuordnung eingespielt), dann ist nichts zu tun
            $zu = $this->zu(); $pcs = array_map(static fn(array $p): array => $p + ['selbst' => $zu->vonSelbst((string)$p['id'])], $this->ap()->liste());
            $mod = $this->modules->webPath(SicherungsWeg::MODUL); $tl = $this->tl(); $stand = $tl->marken() + ['auswertung' => '', 'hinweise' => '', 'rechnungen' => ''];
            $kasten = $tl->html($this->hidden('lesen'), T2medLesen::PFAD, '/verwaltung/t2med/stand');
            $body .= ($kasten === '' ? '' : '<h2>Lesen</h2><span id="lesen"></span>' . V::quellen('sicherung') . $kasten) . (new SicherungsSeite($this->sw(), $pcs, fn(string $a): string => $this->hidden($a), $mod === null ? '' : $mod . '/sicherung', $this->agentVersion(), $stand['auswertung']))->html() . ($mod !== null && $this->sw()->conf()['an'] || !array_filter($stand) ? '' : SicherungsSeite::aktualisieren(false, '', ($ziele = array_filter($pcs, static fn(array $p): bool => $zu->darf((string)$p['id']))) && !array_filter($ziele, static fn(array $p): bool => !$p['selbst']))) . $this->zu()->html($pcs, fn(string $a): string => $this->hidden($a), $kasten === '' ? '' : T2medLesen::HIER)
                . (new VerzeichnisAbgleichSeite($this->va(), $pcs, fn(string $a, array $x = []): string => $this->hidden($a, $x), $this->agentVersion(), $stand['verzeichnis']))->html()
                . (new HinweiseSeite($this->hw(), $pcs, fn(string $a): string => $this->hidden($a), (string)$mod, $this->agentVersion(), $this->oz()->wahl() + ['da' => $this->modules->has(self::KALENDER)], $stand['hinweise']))->html()
                . (new RechnungenSeite($this->rw(), $pcs, fn(string $a): string => $this->hidden($a), $mod !== null, (string)$this->modules->webPath('kasse'), $this->agentVersion(), $stand['rechnungen']))->html();
        } else {
            $body .= $this->t2medApiTeil($st, false) . '<h2>Knopf in der Funktionsleiste</h2>' . V::quellen('fhir')
                . '<p>Ein Knopf in der Funktionsleiste von T2med öffnet ein Modul mit dem aktuellen Patienten, z. B. „Kasse“ für die Kasse oder „Unterschrift“ für Signatur. Die Einstiege legt T2med im Eintrag „Praxisherz“ an (Reiter <a href="/verwaltung/t2med?reiter=drittanbieter">Drittanbieter</a>).</p>'
                . '<h3>Knopf anlegen</h3><ol class="steps">'
                . '<li><strong>„Funktionsleisten verwalten“</strong> öffnen, eine Konfiguration anlegen oder bearbeiten (Name, Benutzer, Benutzergruppe, Station).</li>'
                . '<li><strong>„Aktion hinzufügen“</strong>, den Einstieg über seine Bezeichnung (z. B. „Kasse“, „Sono: Archiv des Patienten“) suchen, Farbe und Kürzel oder Icon wählen und bestätigen.</li></ol>'
                . '<p class="muted">Der Knopf funktioniert erst, wenn am PC der Praxisherz-Agent installiert ist (<a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a>) und die FHIR-Verbindung eingetragen ist (Reiter „FHIR-Verbindung“).</p>';
        }
        $response = Response::html(V::page('T2med', $body, $this->nav(), $this->config->practice, 'Einrichtung', ['werkzeuge' => $links]), $error ? 422 : 200);
        if ($reiter === 'auswertung' && ($this->liz()->stand()['wartet'] ?? false) && !$error) return $response->with('Refresh', '2; url=/verwaltung/t2med?reiter=auswertung');
        if ($reiter === 'auswertung' && !$error && array_filter($this->ap()->liste(), fn(array $p): bool => $p['online'] && $this->zu()->darf((string)$p['id']) && $this->ds()->bald((string)$p['id']))) return $response->with('Refresh', '4; url=/verwaltung/t2med?reiter=auswertung#datensicherung');
        return $reiter === 'fhir' && $st['pending'] ? $response->with('Refresh', '2') : $response;
    }

    /** „Alles jetzt lesen“ (ohne art) oder nur eine Lieferung; ob wirklich gelesen wird, entscheidet T2medLesen::bitte() */
    private function t2medLesen(Request $r, string $admin): Response {
        try { $x = $this->tl()->bitte($r->field('art', 12)); } catch (Problem $e) { return $this->t2medPage($e->getMessage(), 'auswertung'); }
        if ($x['neu']) $this->audit->write($admin, 't2med-lesen', implode(' ', $x['neu']));
        $this->flash($x['text']);
        return Response::redirect(T2medLesen::HIER);
    }
    /** Schalter „Zahlen aus T2med“ (SicherungsWeg): einschalten nur mit Rechner und bestätigter Warnung, ausschalten ohne Rückfrage. */
    private function sicherungsSchalter(Request $r, string $admin): Response {
        try {
            if ($r->field('aktion') === 'aus') {
                $this->sw()->ausschalten();
                $this->audit->write($admin, 't2med-zahlen', 'aus');
                $this->flash('Ausgeschaltet. Der T2med-Server liefert nichts mehr.');
                return Response::redirect('/verwaltung/t2med?reiter=auswertung');
            }
            if ($r->field('aktion') !== 'an' || !$this->modules->has(SicherungsWeg::MODUL)) throw new Problem('Unbekannte Aktion.');
            $platz = $this->ap()->holen($r->field('pc', 16));
            $this->sw()->einschalten($platz, $r->field('gelesen', 5) === '1', $admin);
            $this->audit->write($admin, 't2med-zahlen', 'an ' . $platz['name']);
            return Response::redirect($this->modules->webPath(SicherungsWeg::MODUL) . '/sicherung');      // dort steht der nächste Schritt
        } catch (Problem $e) {
            return $this->t2medPage($e->getMessage(), 'auswertung');
        }
    }

    private function freiKarte(): string {
        $a = $this->address();
        return $this->frei()->html(['praxis' => $this->config->practice, 'anschrift' => implode(', ', array_filter([$a['street'], $a['city']]))], fn(string $x): string => $this->hidden($x), $this->zu()->hochgeladen()['gilt'] ?? false);
    }

    /** Freischaltung beim Hersteller: anfragen, Code, nachsehen, bestätigen, löschen, Zusatzinhalte. Im Protokoll nur, was geschah, nie Angaben oder Code. */
    private function freischaltung(Request $r, string $admin): Response {
        try {
            $art = $r->field('aktion'); $f = $this->frei();
            if ($art === 'anfrage') $f->anfragen(array_combine(array_keys(Freischaltung::FELDER), array_map(static fn(string $k): string => $r->field($k, 400), array_keys(Freischaltung::FELDER))), $r->field('gehoert', 5) === '1', $r->field('melden', 5) === '1');
            elseif ($art === 'code') { $f->code($r->field('code', 40)); if (($text = $this->zu()->vorDemLaden($this->ap()->liste())) !== '') $this->flash($text); }
            elseif ($art === 'regeln-laden' || $art === 'regeln-stand') $f->regelpakete($art === 'regeln-laden');
            else $f->einfach($art);
            if ($art !== 'stand' && $art !== 'regeln-stand') $this->audit->write($admin, 't2med-freischaltung', $art);
            return Response::redirect(Freischaltung::HIER);
        } catch (Problem $e) { return $this->connectionsPage($e->getMessage(), 'freischaltung'); }
    }

    /** Zuordnungsdatei vom Lizenzserver: laden, nachsehen, ältere ausdrücklich laden (die Arbeit macht der root-Dienst). Oder selbst hochladen (core.js, data-zu-ablage: JSON-Antwort) und entfernen. */
    private function zuordnungLaden(Request $r, string $admin): Response {
        try {
            $art = $r->field('aktion');
            if ($art === 'hochladen') {
                try {
                    $roh = base64_decode($r->field('daten', 4 * ZuordnungDatei::MAX), true);
                    if ($roh === false) throw new Problem('Die Datei kam nicht richtig an. Bitte noch einmal versuchen.');
                    $text = $this->zu()->hochladen($roh, (string)$this->session['login'], $this->ap()->liste());
                } catch (Problem $e) { return Response::json(['ok' => false, 'meldung' => $e->getMessage()], $e->http >= 400 ? $e->http : 422); }
                $this->audit->write($admin, 't2med-zuordnung', 'hochgeladen ' . substr((string)$this->zu()->hochgeladen()['pruef'], 0, 16));
                $this->flash($text);
                return Response::json(['ok' => true]);
            }
            if ($art === 'entfernen') {
                $this->zu()->entfernen();
                $this->audit->write($admin, 't2med-zuordnung', 'hochgeladene entfernt');
                $this->flash('Entfernt. Was am T2med-Server schon eingespielt ist, läuft weiter.');
                return Response::redirect('/verwaltung/t2med?reiter=auswertung');
            }
            if (!in_array($art, ['laden', 'aelter', 'stand'], true)) throw new Problem('Unbekannte Aktion.');
            $this->zu()->auftrag($art === 'stand' ? 'stand' : 'laden', $art === 'aelter');
            if ($art !== 'stand') {
                $this->audit->write($admin, 't2med-zuordnung', $art);
                if (($text = $this->zu()->vorDemLaden($this->ap()->liste())) !== '') $this->flash($text);
            }
            return Response::redirect('/verwaltung/t2med?reiter=auswertung');
        } catch (Problem $e) { return $this->t2medPage($e->getMessage(), 'auswertung'); }
    }

    /** Ordner, Leseprogramm und Uhrzeiten der Datensicherung je T2med-Server. Ordner und Programm gelten erst nach der Zustimmung dort. */
    private function datensicherungAngaben(Request $r, string $admin): Response {
        try {
            $platz = $this->ap()->holen($r->field('pc', 16));
            if ($platz === null || !$this->zu()->darf((string)$platz['id'])) throw new Problem('Dieser Rechner ist nicht als T2med-Server gewählt.');
            if ($r->field('aktion') === 'suchen') $this->ds()->suchen((string)$platz['id']);
            elseif ($r->field('aktion') === 'speichern') {
                $this->ds()->speichern((string)$platz['id'], $r->field('ordner', 300), $r->field('werkzeug', 300), $r->field('zeiten', 200));
                $this->audit->write($admin, 't2med-datensicherung', 'geändert für ' . $platz['name']);
                $this->flash('Gespeichert.');
            } else throw new Problem('Unbekannte Aktion.');
            return Response::redirect('/verwaltung/t2med?reiter=auswertung#datensicherung');
        } catch (Problem $e) { return $this->t2medPage($e->getMessage(), 'auswertung'); }
    }

    /** Hinweise je Patient für das Modul Auswertung: eigener Schalter. Nach dem Ausschalten geht es ins Modul, dort löscht schon dieser Aufruf den letzten Stand. */
    private function hinweiseSchalter(Request $r, string $admin): Response {
        $mod = $this->modules->webPath(SicherungsWeg::MODUL);
        try {
            if ($r->field('aktion') === 'aus') { $this->hw()->ausschalten(); $this->oz()->weg(); $this->ap()->istDa('', self::KALENDER, time() + 86400); $this->audit->write($admin, 't2med-hinweise', 'aus'); return Response::redirect($mod === null ? HinweiseSeite::HIER : $mod . '/patienten'); }
            if ($mod === null) throw new Problem('Dafür braucht es das Modul „Auswertung“.');
            if ($r->field('aktion') === 'fenster') {
                if (!$this->hw()->conf()['an']) throw new Problem('Bitte zuerst „Hinweise je Patient“ einschalten.');
                $this->oz()->waehlen($r->field('t2med', 5) === '1', $r->field('kalender', 5) === '1');
                if ($r->field('kalender', 5) !== '1') $this->ap()->istDa('', self::KALENDER, time() + 86400);      // liegen gebliebene Meldungen weg
                $this->audit->write($admin, 't2med-hinweise', 'fenster'); $this->flash('Gespeichert.');
                return Response::redirect(HinweiseSeite::HIER);
            }
            if ($r->field('aktion') !== 'an') throw new Problem('Unbekannte Aktion.');
            $platz = $this->ap()->holen($r->field('pc', 16)); $neu = $this->hw()->conf()['an'];
            $this->hw()->einschalten($platz, $r->field('gelesen', 5) === '1', $admin, $r->field('wortlaut', 16));
            $this->audit->write($admin, 't2med-hinweise', 'an ' . $platz['name']);
            $this->flash(($neu ? 'Bestätigt.' : 'Eingeschaltet.') . ' Der T2med-Server liest gleich die letzte Datensicherung.');
            return Response::redirect(HinweiseSeite::HIER);
        } catch (Problem $e) { return $this->t2medPage($e->getMessage(), 'auswertung'); }
    }

    /** Zahlungsstand der Privatrechnungen: eigener Schalter; gespeichert und gelöscht wird im Modul Auswertung (mit dessen nächstem Aufruf). */
    private function rechnungenSchalter(Request $r, string $admin): Response {
        try {
            $was = $r->field('aktion');
            if ($was === 'aus') { $this->rw()->ausschalten(); $text = 'Ausgeschaltet. Der T2med-Server liefert nichts mehr.'; }
            elseif (!$this->modules->has(SicherungsWeg::MODUL)) throw new Problem('Dafür braucht es das Modul „Auswertung“.');
            elseif ($was === 'an') { $platz = $this->ap()->holen($r->field('pc', 16)); $this->rw()->einschalten($platz, $r->field('gelesen', 5) === '1', $admin); $was .= ' ' . $platz['name']; $text = 'Eingeschaltet. Der T2med-Server liest gleich die letzte Datensicherung.'; }
            else throw new Problem('Unbekannte Aktion.');
        } catch (Problem $e) { return $this->t2medPage($e->getMessage(), 'auswertung'); }
        $this->audit->write($admin, 't2med-rechnungen', $was);
        if ($was === 'aus' && ($mod = $this->modules->webPath(SicherungsWeg::MODUL)) !== null) return Response::redirect($mod . '/');          // das Modul löscht dabei seinen Stand
        $this->flash($text);
        return Response::redirect(RechnungenSeite::HIER);
    }

    /** Patientenverzeichnis aus der Datensicherung (VerzeichnisAbgleich): Schalter, übernehmen oder nicht. Ins Protokoll kommen nur Zahlen. */
    private function verzeichnisSchalter(Request $r, string $admin): Response {
        $a = $this->va(); $log = fn(string $was) => $this->audit->write($admin, 'verzeichnis-abgleich', $was);
        try {
            switch ($r->field('aktion')) {
                case 'an':
                    $platz = $this->ap()->holen($r->field('pc', 16));
                    $a->einschalten($platz, $r->field('gelesen', 5) === '1', $admin);
                    $log('an ' . $platz['name']); $text = 'Eingeschaltet. Der T2med-Server liest gleich die letzte Datensicherung.';
                    break;
                case 'aus': $a->ausschalten($admin); $log('aus'); $text = 'Ausgeschaltet. Der T2med-Server liefert nichts mehr.'; break;
                case 'nacht-an': case 'nacht-aus': $an = $r->field('aktion') === 'nacht-an'; $a->nachtsSetzen($an); $log($an ? 'nachts an' : 'nachts aus'); $text = $an ? 'Abgeglichen wird jetzt jede Nacht von selbst.' : 'Übernommen wird nur noch nach Ihrer Bestätigung.'; break;
                case 'auswahl':
                    $neu = $a->auswahlSetzen($r->field('patienten', 6) === 'ziffer', $r->field('seit', 10), $r->list('aerzte')); $w = $a->auswahl->stand();
                    if ($neu) $log('Auswahl: ' . ($w['an'] ? 'mit Ziffer' . ($w['seit'] !== '' ? ' seit ' . $w['seit'] : '') . ', ' . (count($w['aerzte']) ?: 'alle') . ' Ärzte' : 'alle Patienten'));
                    $text = !$neu ? 'Die Auswahl ist unverändert.' : ($a->schalter()->conf()['an'] ? 'Gespeichert. Der T2med-Server liest gleich noch einmal. Danach sehen Sie hier, wie viele Patienten mitkommen.' : 'Gespeichert. Die Auswahl gilt, sobald Sie einschalten.');
                    break;
                case 'auswahl-liste': $a->auswahlListe(); $log('Ärzte zählen'); $text = 'Der T2med-Server zählt gleich die Patienten je Arzt.'; break;
                case 'altpatienten':
                    $z = $a->altEntfernen(); $log('Altpatienten entfernt: ' . $z['weg'] . ', behalten: ' . $z['bleibt']);
                    $text = $z['weg'] . ' Altpatienten entfernt' . ($z['bleibt'] > 0 ? ', ' . $z['bleibt'] . ' bleiben, weil etwas an ihnen hängt.' : '.'); break;
                case 'pins-an': $a->pinsSetzen(true, $a->pins()['wahl'], $admin); $log('Pins an'); $text = 'Der T2med-Server liest gleich die Namen der Pins.'; break;
                case 'pins-aus': $a->pinsSetzen(false, [], $admin); $log('Pins aus'); $text = 'Pins werden nicht mehr gelesen.'; break;
                case 'pins-wahl': $a->pinsSetzen(true, $r->list('pins'), $admin); $log('Pins gewählt: ' . count($a->pins()['wahl'])); $text = 'Gespeichert. Der T2med-Server liest gleich noch einmal.'; break;
                case 'uebernehmen':
                    $v = $a->anwenden($r->field('lauf', 32), $r->field('wahl', 10), $r->field('fehlende', 2) === '1', $admin);
                    if ($r->field('nacht', 2) === '1') $a->nachtsSetzen(true);
                    $log('übernommen: ' . VerzeichnisAbgleich::kurz($v)); $text = 'Übernommen: ' . VerzeichnisAbgleich::kurz($v) . '.';
                    break;
                case 'verwerfen': $a->verwerfen(); $log('nicht übernommen'); $text = 'Nicht übernommen. Das Verzeichnis bleibt, wie es ist.'; break;
                default: throw new Problem('Unbekannte Aktion.');
            }
        } catch (Problem | \InvalidArgumentException $e) { return $this->t2medPage($e->getMessage(), 'auswertung'); }
        $this->flash($text);
        return Response::redirect(VerzeichnisAbgleichSeite::HIER);
    }

    /** Kasten „Lesen“ auf den Seiten des Moduls Auswertung (Marke des Moduls wie bei „Akte öffnen“, Recht „einlesen“). */
    private function sicherungLesen(Request $r): Response {
        $modul = SicherungsWeg::MODUL;
        $a = $this->users->access((int)$this->session['user_id'])[$modul] ?? null;
        if ($a === null || (!$a['admin'] && !in_array('einlesen', $a['rights'], true)) || !hash_equals(self::moduleCsrf((string)$this->session['csrf'], $modul), $r->field('praxisherz-csrf', 100))) {
            return Response::html(V::page('Nicht möglich', '<p>Sitzung abgelaufen oder keine Berechtigung. Bitte die Seite „Zahlen aus T2med“ neu laden.</p>', $this->nav(), $this->config->practice), 403);
        }
        $seite = $r->field('seite', 12) === 'patienten' ? 'patienten' : 'sicherung'; $ziel = $this->modules->webPath($modul) . '/' . $seite;
        try { $x = $this->tl(self::LESEN_SEITEN[$seite])->bitte($r->field('art', 12)); } catch (Problem $e) { return Response::redirect($ziel . '?fehler=' . rawurlencode($e->getMessage())); }
        if ($x['neu']) $this->audit->write((string)$this->session['login'], 't2med-lesen', implode(' ', $x['neu']));
        return Response::redirect($ziel);
    }

    /** Was auf welcher Seite des Moduls steht; das Patientenverzeichnis gehört der Basis und liest nur ein Admin unter Einrichtung → T2med */
    private const LESEN_SEITEN = ['sicherung' => ['auswertung', 'hinweise', 'rechnungen'], 'patienten' => ['hinweise']];

    /** GET /arbeitsplatz/auswertung-stand: der Kasten für das Modul (html=1) oder nur, was sich ändert. Ohne Patientendaten; schreibt nichts. */
    private function sicherungLesestand(Request $r): Response {
        $modul = SicherungsWeg::MODUL; if (!$this->modules->has($modul)) return Response::json(['error' => 'Das Modul Auswertung ist nicht installiert.'], 404);
        $a = $this->users->access((int)$this->session['user_id'])[$modul] ?? null;
        if ($a === null || (!$a['admin'] && !array_intersect(['ansehen', 'einlesen', 'patienten'], $a['rights']))) return Response::json(['error' => 'Dafür fehlt das Recht.'], 403);
        $seite = ($r->query['seite'] ?? '') === 'patienten' ? 'patienten' : 'sicherung'; $tl = $this->tl(self::LESEN_SEITEN[$seite]); $admin = (int)$this->session['user_admin'] === 1;
        if (($r->query['html'] ?? '') !== '1') return Response::json($tl->daten($admin));
        $felder = $a['admin'] || in_array('einlesen', $a['rights'], true) ? '<input type="hidden" name="praxisherz-csrf" value="' . self::moduleCsrf((string)$this->session['csrf'], $modul) . '"><input type="hidden" name="seite" value="' . $seite . '">' : '';
        return Response::json(['html' => $tl->html($felder, '/arbeitsplatz/auswertung-lesen', '/arbeitsplatz/auswertung-stand?seite=' . $seite, $admin, ($r->query['haupt'] ?? '') === '1')]);
    }

    // ---- Akte probelesen (nur Testpatient, nur Admin; Ergebnis nur flüchtig, siehe AkteProbe) ---------------------------
    private function akteProbe(): AkteProbe { return new AkteProbe((string)$this->session['csrf']); }

    private function akteProbeStart(Request $r, string $admin): Response {
        $in = [];
        foreach (['nachname', 'vorname', 'geburtsdatum', 'von', 'bis', 'testpatient'] as $k) $in[$k] = $r->field($k, 101);
        try {
            $this->akteProbe()->starten($in);
        } catch (Problem $e) {
            return $this->akteProbePage(['stand' => 'fehler', 'meldung' => $e->getMessage(), 'eingabe' => $in], $e->http);
        }
        $this->audit->write($admin, 't2med-akte-probelesen');          // nur dass gelesen wurde, nie von wem oder was
        return Response::redirect('/verwaltung/t2med/probelesen');
    }

    private function akteProbePage(?array $d = null, int $status = 200): Response {
        $d ??= $this->akteProbe()->abholen();
        $wartet = in_array($d['stand'], ['wartet', 'laeuft'], true);
        $bereit = !$this->apiFrei() || (bool)($this->con()->status()['t2med_geraet']['verbunden'] ?? false);
        $eingabe = is_array($d['eingabe'] ?? null) ? $d['eingabe'] : [];
        $body = match ($d['stand']) {
            'wartet', 'laeuft' => '<h2>Akte wird gelesen …</h2><p role="status">' . (($d['andere'] ?? false) === true ? 'Ein anderes Lesen läuft noch. Ihres kommt gleich danach an die Reihe.' : 'Das kann bis zu zwei Minuten dauern.')
                . ' Die Seite aktualisiert sich selbst.</p>',
            'fertig' => '<p class="notice" data-stelle-neu>Dieses Ergebnis wird nur jetzt gezeigt. Es ist schon gelöscht und nach dem Verlassen der Seite weg.</p>' . AkteProbe::ergebnis($d),
            'fehler' => V::error((string)($d['meldung'] ?? '')),
            default => '<p class="notice">Kein Ergebnis da. Es wird nur einmal gezeigt und spätestens nach 10 Minuten gelöscht.</p>',
        };
        if (!$wartet) $body .= '<h2>' . ($d['stand'] === 'fertig' ? 'Noch einmal lesen' : 'Akte probelesen') . '</h2>' . (($f = AkteProbe::formular($this->hidden('akte-probelesen'), $bereit, $eingabe)) && $this->apiFrei() ? $f : $this->t2medApiTeil($this->con()->status(), false) . self::apiGrau($f));
        $antwort = Response::html(V::page('Akte probelesen', $body, $this->nav(), $this->config->practice, 'Einrichtung', ['werkzeuge' => $this->t2medReiter('fhir')]), $status)
            ->with('Cache-Control', 'no-store');
        return $wartet ? $antwort->with('Refresh', '2') : $antwort;
    }

    // ---- Neustart -----------------------------------------------------------------------------------------------
    public static string $restartUnit = '/etc/systemd/system/praxisherz-neustart.path';

    private function restartPage(?string $error = null, ?string $notice = null): Response {
        $art = $this->req->get('art', 10) === 'server' ? 'server' : 'dienste';
        $text = $art === 'server'
            ? 'Der ganze Server startet neu. Praxisherz, Drucken, Telefonanlage und Notfallruf sind etwa 3 Minuten weg; danach melden Sie sich neu an.'
            : 'Webinterface und alle Module werden neu gestartet. Das dauert wenige Sekunden; laufende Anmeldungen bleiben bestehen, eine Seite lädt eventuell einmal neu.';
        $body = V::error($error) . V::notice($notice) . '<section class="card"><h2>' . ($art === 'server' ? 'Server neu starten' : 'Dienste neu starten') . '</h2><p>' . V::h($text)
            . '</p><p class="muted">Läuft gerade ein Update, eine Sicherung oder eine Zahlung an der Kasse, bitte erst warten.</p>'
            . '<form method="post" action="/verwaltung/neustart">' . V::csrf($this->session['csrf']) . '<input type="hidden" name="art" value="' . $art . '">'
            . '<button class="danger" data-loeschen="' . ($art === 'server' ? 'Server neu starten?' : 'Dienste neu starten?') . '">' . ($art === 'server' ? 'Server jetzt neu starten' : 'Dienste jetzt neu starten') . '</button></form></section>';
        return Response::html(V::page('Neu starten', $body, $this->nav(), $this->config->practice), $error ? 422 : 200);
    }

    /** Speicherplatz aufräumen, ausführliches Protokoll (core/php/Wartung.php). */
    private function wartungDo(Request $r, string $admin): Response {
        try {
            [$ziel, $meldung, $eintrag] = (new Wartung($this->db))->aktion($r);
        } catch (Problem $e) {
            $this->flash($e->getMessage(), true);
            return Response::redirect($r->field('aktion', 20) === 'protokoll' ? '/verwaltung/sicherheit?bereich=diagnose#ausfuehrlich' : '/verwaltung/server?bereich=zustand#platz');
        }
        if ($eintrag !== '') $this->audit->write($admin, ...explode(' ', $eintrag, 2));
        $this->flash($meldung);
        return Response::redirect($ziel);
    }

    private function restartDo(Request $r, string $admin): Response {
        $art = $r->field('art', 12);
        $auto = in_array($art, ['sofort', 'verschieben', 'einstellung', 'pruefen'], true);   // Neustart nach Sicherheitsupdates (ServerNeustart)
        $wert = $r->field('wert', 10);
        $trotzdem = $art === 'sofort' && $r->field('trotzdem', 1) === '1';   // auch ein Telefonat oder eine Kartenzahlung abbrechen
        try {
            if (!$auto && !in_array($art, ['dienste', 'server'], true) || $art === 'einstellung' && !isset(ServerNeustart::WAHL[$wert])) throw new Problem('Unbekannte Art des Neustarts.', 422);
            if (!is_file(self::$restartUnit)) throw new Problem('Der Neustart-Dienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
            $file = $this->db->directory . '/anfragen/neustart.json';
            if (is_file($file)) throw new Problem('Ein Neustart wurde schon angefordert.', 409);
            $dir = dirname($file);
            if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
            $tmp = $dir . '/.neustart.' . bin2hex(random_bytes(4));
            if (file_put_contents($tmp, json_encode(['art' => $art] + ($art === 'einstellung' ? ['wert' => $wert] : []) + ($trotzdem ? ['trotzdem' => true] : []), JSON_THROW_ON_ERROR)) === false || !rename($tmp, $file)) { @unlink($tmp); throw new Problem('Anfrage konnte nicht gespeichert werden.', 500); }
        } catch (Problem $e) {
            if ($auto) { $this->flash($e->getMessage(), true); return Response::redirect('/verwaltung/server?bereich=neustart#sicherheitsupdates'); }
            return $this->restartPage($e->getMessage());
        }
        $this->audit->write($admin, 'neustart', $art . ($art === 'einstellung' ? ' ' . $wert : '') . ($trotzdem ? ' trotzdem' : ''));
        if ($auto) {
            $this->flash(['sofort' => 'Angefordert. Läuft gerade etwas, steht es gleich hier; sonst startet der Server neu und ist etwa 3 Minuten weg.', 'pruefen' => 'Es wird noch einmal geprüft.', 'verschieben' => 'Um eine Stunde verschoben.', 'einstellung' => 'Gespeichert.'][$art]);
            return Response::redirect('/verwaltung/server?bereich=neustart#sicherheitsupdates');
        }
        return Response::html(V::page('Neu starten', V::notice($art === 'server' ? 'Der Server startet neu. In etwa 3 Minuten diese Seite neu laden.' : 'Die Dienste starten neu. Gleich diese Seite neu laden.')
            . '<p><a class="button" href="/">Zur Startseite</a></p>', $this->nav(), $this->config->practice))->with('Refresh', $art === 'server' ? '180; url=/' : '8; url=/');
    }

    // ---- Drucker ------------------------------------------------------------------------------------------------
    private function pr(): Printers {
        if (!$this->printers) throw new Problem('Die Druckerverwaltung ist auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->printers;
    }

    private const SAMBA_HINT = 'Alte Windows-Freigabe (Samba, Port 445). Standardmäßig aus und von neuem Windows (ab 11 24H2) nicht mehr unterstützt. IPP ist bereits für alle virtuellen Drucker freigegeben und der Standardweg für alle Betriebssysteme.';

    /** Name oder Adresse, unter der die Arbeitsplätze den Server erreichen (für die IPP-Adresse der virtuellen Drucker). */
    private function printerHost(): string {
        $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'server')));
        return $this->config->ownHost($host) ? $host : 'server';
    }

    /** Karte eines virtuellen Druckers: IPP-Adresse zum Kopieren, IPP immer an, Samba als Schalter (speichert sofort), Testseite. */
    /** Ein Satz, was der virtuelle Drucker macht (Beschriftung aus module.toml). */
    private function printerPurpose(array $q): string {
        foreach ((array)($this->modules->all()[$q['modul']]['printers'] ?? []) as $p) if (($p['name'] ?? '') === $q['name']) return (string)($p['label'] ?? '');
        return '';
    }

    private function virtualPrinterCard(array $q, string $host, string $dis): string {
        $url = 'http://' . $host . ':631/printers/' . rawurlencode((string)$q['name']);
        $samba = in_array('samba', $q['share'], true);
        return '<div class="vp-karte"><div class="vp-kopf"><strong>' . V::h($q['name']) . '</strong> <span class="tag ' . ($q['state'] === 'bereit' || $q['state'] === 'idle' ? 'ok' : 'warn') . '">' . V::h($q['state']) . '</span>'
            . '<span class="muted small vp-modul">Modul ' . V::h($this->modules->name($q['modul'])) . '</span></div>'
            . ($this->printerPurpose($q) !== '' ? '<p class="vp-zweck">' . V::h($this->printerPurpose($q)) . '</p>' : '')
            . '<div class="vp-adresse"><code>' . V::h($url) . '</code><button type="button" class="link" data-copy="' . V::h($url) . '" title="Adresse kopieren">Kopieren</button></div>'
            . '<div class="vp-fuss"><span class="muted small">Freigabe per IPP: immer an</span>'
            . '<form method="post" action="/verwaltung/drucker" class="inline vp-samba" data-auto>' . $this->hidden('freigabe', ['name' => $q['name']]) . '<input type="hidden" name="ipp" value="1">'
            . '<label><input type="checkbox" name="samba" value="1"' . ($samba ? ' checked' : '') . $dis . '> Windows-Freigabe (Samba, alt)</label>'
            . V::hilfe(self::SAMBA_HINT) . '<noscript><button' . $dis . '>Speichern</button></noscript></form>'
            . '<form method="post" action="/verwaltung/drucker" class="inline">' . $this->hidden('testseite', ['name' => $q['name']]) . '<button class="secondary"' . $dis . '>Testseite</button></form></div></div>';
    }

    public const PRINTER_ROLES = ['buero' => 'Praxisdrucker (A4, Rechnungen)', 'bon' => 'Bondrucker (Belege)', 'etikett' => 'Etikettendrucker (QR-Etiketten)'];

    // --- Arbeitsplatz-Starter (zentral für alle Module) ---------------------------------------------------------

    private function st(): Starter {
        if (!$this->starter) throw new Problem('Die Starterverwaltung ist auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->starter;
    }

    /** Prüfung für nginx (auth_request vor /starter/<modul>): 204 bei richtigem Starter-Schlüssel, sonst 401; Fehlversuche werden gebremst. */
    private function starterPruefen(Request $r): Response {
        $throttle = new Throttle($this->db, Throttle::normalize($r->remote));
        try { $throttle->check('starter'); } catch (Problem) { return new Response(429); }
        if ($this->starter && $this->starter->verify($r->header('authorization'))) {
            $throttle->clear('starter');
            // Der Schlüssel steht in jedem Paket: Er allein genügt nicht, der PC muss auch freigegeben sein (Einrichtung → Arbeitsplätze).
            if (!$this->ap()->starterDarf($r->remote, $r->header('x-praxisherz-platz'), $this->zu()->darf(...))) return new Response(403);
            // Aufruf aus T2med für dieses Modul abgeschaltet (Einrichtung → T2med → Zugang je Modul): richtiger Schlüssel, aber kein Zugang.
            // Aufruf des Agents mit einer GDT-Datei (Kopf X-Praxisherz-Weg: gdt) braucht den Haken GDT, der Deep Link „FHIR mit Aufruf“; beide gehen nebeneinander.
            $mid = str_starts_with($r->path, '/_starter-pruefen/') ? substr($r->path, 18) : '';
            $weg = strtolower($r->header('x-praxisherz-weg'));
            $gdt = $weg === 'gdt';
            // Weg „tel“: Link tel:… am PC (z. B. „Anrufen“ in T2med) – kein Aufruf mit Patientenkontext, deshalb unabhängig vom Zugang zu T2med;
            // nur für das Telefon-Modul. Das Modul nimmt auf diesem Weg nur „wählen“ an.
            // Dazu die Rechner, deren Agent gerade von dieser Adresse aus arbeitet: Anrufer, Suche und Akte gibt das Modul nur für einen von ihnen heraus.
            if ($weg === 'tel') return $mid === self::TEL_MODUL && $this->modules->has($mid) ? (new Response(204))->with('X-Praxisherz-Plaetze', implode(',', $this->ap()->vonAdresse($r->remote))) : new Response(403);
            if ($mid !== '' && ($gdt ? !$this->gdtWeg($mid) : !$this->aufrufErlaubt($mid))) return new Response(403);
            // Erster Aufruf über GDT: Damit ist „T2med verbinden“ auf der Startseite erledigt (nur einmal geschrieben, ohne Angaben zum Patienten).
            if ($mid !== '' && $gdt && $this->db->setting(self::GDT_GESEHEN) !== '1') $this->db->store(self::GDT_GESEHEN, '1');
            return new Response(204);
        }
        $throttle->fail('starter', 10, 600);
        return new Response(401);
    }

    private function serverUrl(): string {
        $name = array_values(array_filter($this->config->hostnames, fn($n) => !filter_var($n, FILTER_VALIDATE_IP)))[0] ?? $this->config->hostnames[0];
        return 'https://' . $name;
    }

    /**
     * IPv4-Adressen des Servers aus dem Zertifikat (Einrichtung → Server). Kennt ein PC den Servernamen nicht (kein Eintrag im Router
     * oder in der hosts-Datei), verbinden Agent und Starter über diese Adressen; geprüft wird das Zertifikat weiter auf den Namen.
     * @return list<string>
     */
    /**
     * Pfade einer Windows-Freigabe zum Kopieren: zuerst mit der IP-Adresse des Servers (Scanner und Multifunktionsgeräte finden den
     * Servernamen oft nicht), dann mit dem Namen.
     */
    private function freigabePfade(string $name): string {
        $ips = $this->serverIps();
        // Adresse, über die dieser Browser den Server erreicht (nginx: $server_addr), wenn sie nicht im Zertifikat steht.
        $hier = (string)($_SERVER['SERVER_ADDR'] ?? '');
        if (filter_var($hier, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && !str_starts_with($hier, '127.') && !in_array($hier, $ips, true)) $ips[] = $hier;
        $pfade = [];
        foreach ($ips as $ip) $pfade[] = ['\\\\' . $ip . '\\' . $name, 'IP-Adresse (für Scanner)'];
        if (!in_array($this->printerHost(), $ips, true)) $pfade[] = ['\\\\' . $this->printerHost() . '\\' . $name, 'Servername'];
        $o = '';
        foreach ($pfade as [$pfad, $was]) $o .= '<div class="vp-adresse"><code>' . V::h($pfad) . '</code><button type="button" class="link" data-copy="' . V::h($pfad) . '" title="Pfad kopieren">Kopieren</button> <small class="muted">' . V::h($was) . '</small></div>';
        return $o . '<small class="muted">Am Scanner als Ziel die IP-Adresse des Servers eintragen (Server: IP-Adresse, Pfad/Freigabe: ' . V::h($name) . '), Anmeldung NTLMv2.</small>';
    }

    private function serverIps(): array {
        return array_values(array_slice(array_filter($this->config->hostnames, fn($n) => filter_var($n, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false), 0, 5));
    }

    /** @return array<string,string> Aktion aus T2med (praxisherz://?aktion=…) → Pfad auf dem Server; ohne Module, deren Aufruf aus ist. */
    /** Modul, das Links tel:… der PCs annimmt (der Agent schickt sie an /starter/<Modul> mit dem Kopf X-Praxisherz-Weg: tel). */
    public const TEL_MODUL = 'telefon';

    /** Einstellung der Basis: T2med hat schon einmal ein Modul über GDT geöffnet. */
    private const GDT_GESEHEN = 't2med.gdt.gesehen';

    private function starterKontexte(): array {
        $out = [];
        foreach ($this->modules->starters() as $s) if ($this->aufrufErlaubt($s['modul']) || $this->gdtWeg($s['modul'])) $out[$s['aktion']] = '/starter/' . $s['modul'];
        return $out;
    }

    /** Ist GDT für dieses Modul eingeschaltet (Einrichtung → T2med → Zugang je Modul)? */
    private function gdtWeg(string $mid): bool {
        if (!$this->connections) return false;
        return T2medZugang::von($this->zugaenge(), $mid)['gdt'];
    }

    /** Zugang der Module zu T2med, je Anfrage einmal gelesen: Der Agent fragt alle zwei Sekunden und braucht ihn für jeden Einstieg. */
    private ?array $zugaenge = null;
    private function zugaenge(): array { return $this->zugaenge ??= $this->connections?->status()['t2med_zugang'] ?? []; }

    /** Auftragsdateien der GDT-Geräte (<PHxx>T2MD.gdt) → Aktion, für den Agent; nur Module mit GDT. @return array<string,string> */
    private function gdtGeraete(): array {
        $out = [];
        $aktionen = $this->starterKontexte();
        foreach (T2medZugang::module($this->modules) as $mid => $_) {
            if (!$this->gdtWeg($mid)) continue;
            foreach (T2medZugang::geraete($this->modules, $mid) as $g) {
                if (isset($aktionen[$g['aktion']])) $out[T2medZugang::kennungen($g['aktion'])['auftrag']] = $g['aktion'];
            }
        }
        return $out;
    }

    /** Ergebnis eines Moduls auf dem GDT-Weg in einen Auftrag für den Agent umsetzen (null: GDT für das Modul aus). */
    /** GDT-Ergebnis, das nicht beim Agent ankommt: einmal je Datei und Grund ins Protokoll (der Agent fragt alle 2 s). */
    private function gdtFehlerMelden(string $mid, string $datei, string $grund): void {
        $schluessel = substr(hash('sha256', $mid . '|' . $datei . '|' . $grund), 0, 16);
        $gemeldet = json_decode((string)($this->db->setting('gdt.gemeldet') ?? '[]'), true);
        if (!is_array($gemeldet)) $gemeldet = [];
        if (in_array($schluessel, $gemeldet, true)) return;
        $gemeldet[] = $schluessel;
        $this->db->store('gdt.gemeldet', (string)json_encode(array_slice($gemeldet, -100)));
        $this->audit->write('agent', 'gdt-ergebnis-fehler', $mid . ': ' . mb_substr($grund, 0, 160));
    }

    private function gdtErgebnisBauen(array $j, string $mid, string $system): ?array {
        if (!$this->gdtWeg($mid)) return null;
        $aktion = T2medZugang::rueckAktion($this->modules, $mid, (string)($j['aktion'] ?? ''));
        return T2medZugang::ergebnisAuftrag($j, $aktion, $mid, $system);
    }

    /** Darf T2med dieses Modul per Deep Link (FHIR mit Aufruf) öffnen? Ohne Verbindungsdienst gibt es keine Wahl: ja. */
    private function aufrufErlaubt(string $mid): bool {
        if (!$this->connections) return true;
        return T2medZugang::von($this->zugaenge(), $mid)['aufruf'];
    }

    /** Abschnitt „Paket“ der Seite Arbeitsplätze (nur Admins): Startkontexte, Pakete je System, Schlüssel. */
    /** @return list<array{name:string,url:string,papier:string}> virtuelle Drucker der Module für das Arbeitsplatz-Paket */
    private function starterDrucker(): array {
        $host = $this->printerHost();
        $out = [];
        foreach ($this->printers ? $this->printers->status()['queues'] : [] as $q) {
            if (($q['modul'] ?? '') === '') continue;
            $name = (string)$q['name'];
            $out[] = ['name' => $name, 'url' => 'http://' . $host . ':631/printers/' . rawurlencode($name), 'papier' => preg_match('/terminzettel/i', $name) ? 'A6' : 'A4'];
        }
        return $out;
    }

    private function starterAbschnitt(?string $error = null, ?string $notice = null): string {
        $st = $this->st();
        $list = $this->modules->starters();
        $body = V::error($error) . ($notice ? '<p class="notice">' . V::h($notice) . '</p>' : '')
            . '<p class="hilfe-zeile">Ein Paket pro Arbeitsplatz richtet den <strong>Praxisherz-Agent</strong> ein.'
            . V::hilfe('Der Agent öffnet Module direkt aus T2med (der aktuelle Patient wird mitgegeben) und läuft als Dienst mit Symbol in der Taskleiste bzw. Menüleiste. '
                . 'Er fragt Praxisherz alle paar Sekunden und hält Starter, Aufrufe, Zertifikat und virtuelle Drucker selbst aktuell. „Akte öffnen“ legt er als GDT-Datei in C:\Praxisherz\GDT ab '
                . '(Mac: /Users/Shared/Praxisherz/GDT); in T2med beim GDT-Gerät „Telefonaufruf“ als Importdatei C:\Praxisherz\GDT\AUFRUFi.gdt eintragen. '
                . 'Er führt keine Befehle von Praxisherz aus, nur diese festen Aufgaben.') . '</p>';
        if ($list) $body .= '<h3>Aufrufe aus T2med</h3><p>T2med ruft Praxisherz über einen Eintrag „Praxisherz“ auf; die Einstiege in die Module stehen unter '
            . '<a href="/verwaltung/t2med?reiter=drittanbieter">Einrichtung → T2med → Drittanbieter</a>.</p>';
        $body .= '<h3>Paket laden</h3><p>Das Paket enthält Starterprogramm, Zertifikat, Starter-Schlüssel, die virtuellen Drucker der Module und das Einrichtungsskript. Schlägt etwas fehl, steht jeder Schritt unten unter „Von Hand einrichten“. Nur für Admins, nach der Einrichtung löschen.</p><p class="row-buttons">';
        if (is_file($this->clientDist() . '/' . self::SETUP_PROGRAMM)) {
            $body .= '<a class="button primary" href="/verwaltung/arbeitsplaetze/' . self::SETUP_DATEI . '">Windows: ' . self::SETUP_DATEI . '</a></p>'
                . '<p class="muted small">Herunterladen und doppelklicken, Windows fragt nach Administratorrechten; danach läuft die Einrichtung im eigenen Fenster. '
                . 'Weil das Programm nicht kostenpflichtig signiert ist, warnt Windows beim ersten Start („Der Computer wurde durch Windows geschützt“): '
                . '„Weitere Informationen“ → „Trotzdem ausführen“. Entfernen: Windows-Einstellungen → Apps → „Praxisherz-Agent“ → Deinstallieren.</p><p class="row-buttons">Als ZIP: ';
        }
        foreach (Starter::SYSTEMS as $key => $spec) {
            $body .= '<a class="button secondary" href="/verwaltung/arbeitsplaetze/' . $key . '.zip">' . V::h($spec['label']) . '</a> ';
            if (!$st->hasPrograms($key)) $missing[] = $spec['label'];
        }
        $body .= '</p>' . (!empty($missing) ? '<p class="muted">Für ' . V::h(implode(', ', $missing)) . ' liegen auf dem Server noch keine Starterprogramme; das Paket enthält dann nur die Skripte.</p>' : '');
        if (!$this->ap()->annahmeBis()) $body .= '<h3>Mehrere PCs einrichten</h3><p>Jeder neue PC wartet nach der Einrichtung auf Ihre Freigabe. Richten Sie gerade viele ein, nimmt Praxisherz neue PCs eine Stunde lang ohne Rückfrage an.</p>' . $this->annahmeKnopf();
        $body .= '<h3>Starter-Schlüssel</h3><p class="muted">Ein Schlüssel für alle Module. Er muss nur im Fehlerfall erneuert werden, zum Beispiel wenn ein Paket in falsche Hände geraten ist.</p>'
            . '<details class="fold"><summary><h3>Schlüssel erneuern (nur im Fehlerfall)</h3></summary>'
            . '<p class="error">Achtung: Nach dem Erneuern funktionieren alle bisher eingerichteten Arbeitsplätze nicht mehr. Auf jedem Arbeitsplatz muss danach ein neues Paket ausgeführt werden.</p>'
            . '<form method="post" action="/verwaltung/arbeitsplaetze">' . $this->hidden('erneuern')
            . '<p><label><input type="checkbox" name="bestaetigt" value="1" required> Ja, ich will den Schlüssel erneuern und alle Arbeitsplätze neu einrichten.</label></p>'
            . '<button class="danger" data-loeschen="Schlüssel erneuern?">Schlüssel jetzt erneuern</button></form></details>';
        return $body;
    }

    // --- Praxisherz-Agent (ein Programm am PC: Starter für T2med und Dienst mit Systemrechten) ------------------------

    private ?Arbeitsplaetze $ap = null;
    public static string $clientDist = '';             // Ordner der Programme (Tests); leer = <Basis>/client-dist

    private function ap(): Arbeitsplaetze { return $this->ap ??= new Arbeitsplaetze($this->db); }
    private function bereiche(): Bereiche { return new Bereiche($this->db); }
    private ?Zustaendigkeiten $zst = null;
    private function zst(): Zustaendigkeiten { return $this->zst ??= new Zustaendigkeiten($this->db, $this->users, $this->modules); }
    private function zu(): T2medZuordnung { return new T2medZuordnung($this->db, $this->liz(), $this->agentVersion()); }
    private function frei(): Freischaltung { return new Freischaltung($this->db, $this->liz()); }
    private function ds(): T2medDatensicherung { return new T2medDatensicherung($this->db); }
    private function sw(): SicherungsWeg { return new SicherungsWeg($this->db); }
    private function hw(): SicherungsWeg { return new SicherungsWeg($this->db, 'hinweise'); }
    private const KALENDER = 'kalender';
    private function oz(): OffeneZiffern { return new OffeneZiffern($this->db); }
    /** Fenster „Offene Ziffern“: Modul da, Lizenz gültig und „Hinweise je Patient“ eingeschaltet. */
    private function offenAn(): bool { return $this->modules->wantsWindow(SicherungsWeg::MODUL) && $this->hw()->conf()['an']; }
    /** Zugang der Personen, die an diesem PC gerade angemeldet sind; sind es mehrere (zwei Browser), zählt nur, was alle dürfen. @return array{person:string, darf:bool, aufgaben:bool} */
    private function offenPerson(string $platz): array {
        $ids = $this->oz()->personen($platz, $this->karten()->an() ? $this->karten()->lage($platz) : null);
        $alle = array_map(fn(int $id): array => $this->users->access($id), $ids);
        $darf = static fn(string $modul, string $recht): bool => $alle !== [] && !array_filter($alle, static fn(array $z): bool => !isset($z[$modul]) || ($recht !== '' && !$z[$modul]['admin'] && !in_array($recht, $z[$modul]['rights'], true)));
        return ['person' => OffeneZiffern::kennung($platz, $ids), 'darf' => $darf(SicherungsWeg::MODUL, OffeneZiffern::RECHT), 'aufgaben' => $darf('tasks', '')];
    }
    private function ls(): T2medLieferstand { return new T2medLieferstand($this->db, (string)$this->modules->webPath(SicherungsWeg::MODUL), null, $this->agentVersion()); }
    /** @return array<string, SicherungsWeg> Lieferung → Schalter; ohne das Modul Auswertung nur das Patientenverzeichnis */
    private function t2medWege(): array {
        $da = $this->modules->has(SicherungsWeg::MODUL);
        return ($da ? ['auswertung' => $this->sw()] : []) + ['verzeichnis' => $this->va()->schalter()] + ($da ? ['hinweise' => $this->hw(), 'rechnungen' => $this->rw()] : []);
    }
    /** @param ?list<string> $arten null = alle */
    private function tl(?array $arten = null): T2medLesen {
        return new T2medLesen($this->db, $this->ls(), $arten === null ? $this->t2medWege() : array_intersect_key($this->t2medWege(), array_flip($arten)), array_column($this->ap()->liste(), null, 'id'), $this->ds()->bericht(...));
    }
    /** GET /verwaltung/t2med/stand: fragt die offene Seite im Hintergrund (core.js); schreibt nichts */
    private function lieferstandJson(): Response { return Response::json($this->tl()->daten()); }

    private function rw(): SicherungsWeg { return new SicherungsWeg($this->db, 'rechnungen'); }
    private function va(): VerzeichnisAbgleich { return new VerzeichnisAbgleich($this->db, $this->users->secrets(), fn(bool $neu): ?Besuchsdaten => $neu || is_file($this->config->dataDir . '/hausbesuche.sqlite') ? $this->hausbesuchBuch()->daten() : null); }
    private function sicherungsStand(): array { $pc = $this->sw()->conf()['pc']; return $this->sw()->kopf($pc !== '' ? $this->ap()->holen($pc) : null, $this->agentVersion()) + (($h = $this->hw()->conf())['an'] ? ['hinweise' => $h['pc'], 'hinweise_stand' => $this->hinweiseLage($h), 'hinweise_neu' => !$this->hw()->bestaetigt()] : []) + (($h = $this->rw()->conf())['an'] ? ['rechnungen' => $h['pc']] : []); }
    /** Dieselben Sätze wie auf der Karte, für die Seite „Patienten“ des Moduls (ohne Patientendaten) */
    private function hinweiseLage(array $c): array {
        foreach ($this->ap()->liste() as $p) if ($p['id'] === $c['pc']) return $this->ls()->lage('hinweise', $c, $p, $this->ds()->bericht($c['pc'])) ?? [];
        return [];
    }
    private ?Druckplatz $druckplatz = null;            // je Anfrage eins: Es merkt sich nur die Warteschlangen, Zuordnungen liest es immer frisch
    private function dp(): Druckplatz { return $this->druckplatz ??= new Druckplatz($this->db, $this->printers); }
    private function nr(): Notruf { return new Notruf($this->db); }

    // ---- Notfallruf (Notruf.php; Einrichtung → Arbeitsplätze → Notfallruf) -----------------------------------------

    /** Marke gegen fremde Seiten, für Basis- und Modulseiten gleich (Module kennen die Marke der Basis nicht). */
    private static function notrufCsrf(string $sessionCsrf): string { return self::moduleCsrf($sessionCsrf, 'core-notruf'); }

    /** Angaben für den Seitenrahmen; ein Fehler hier darf nie eine Seite aufhalten. */
    private function notrufRahmen(?Request $r, string $sessionCsrf): ?array {
        if ($r === null) return null;
        try { return $this->nr()->rahmen($this->pcDesBrowsers($r), self::notrufCsrf($sessionCsrf)); } catch (\Throwable) { return null; }
    }

    private function notrufStand(string $schluessel): Response {
        $s = $this->nr()->stand($schluessel);
        return $s === null ? new Response(404) : new Response(200, $s, [['Content-Type', 'text/plain'], ['Cache-Control', 'no-store']]);
    }

    /**
     * Seiten von Praxisherz: GET = Lage dieses Geräts (?raeume=1 mit Räumen zur Auswahl), POST JSON {aktion, …} mit der eigenen Marke im Kopf. Jede angemeldete
     * Person darf rufen. GET liefert die Marke mit (fremde Seiten können die Antwort nicht lesen): Wer in einem anderen Tab neu angemeldet ist, kann trotzdem rufen. Die Abfrage im Hintergrund hält die Sitzung nicht am Leben.
     */
    private function notruf(Request $r): Response {
        $post = $r->method === 'POST';
        $s = $this->auth->session($this->token, 'full', $r->header('x-praxisherz-hintergrund') !== '1');
        if (!$s) return Response::json(['error' => 'Nicht angemeldet.'], 401);
        if ($post && !hash_equals(self::notrufCsrf((string)$s['csrf']), $r->header('x-praxisherz-csrf'))) return Response::json(['error' => 'Die Seite ist veraltet. Bitte neu laden.'], 403);
        $n = $this->nr();
        if ($n->conf()['stufe'] === 'aus') return Response::json(['aus' => true, 'rufe' => [], 'vorbei' => []] + ($post ? ['error' => 'Der Notfallruf ist ausgeschaltet.'] : []), $post ? 409 : 200);
        $name = (string)($s['display'] ?: $s['login']);
        $g = $n->geraet($this->ap()->fuerBrowser($r->remote, Arbeitsplaetze::cookieWert($r)), (string)$this->token, $name);
        $out = [];
        if ($post) {
            $j = json_decode($r->body, true);
            try { $out = $this->notrufAktion($n, $g, is_array($j) ? $j : [], (string)$s['login'], $name); }
            catch (Problem $e) { return Response::json(['error' => $e->getMessage()] + $n->lageSeite($g), $e->http); }
        }
        return Response::json($out + $n->lageSeite($g) + ['raum' => $g['raum']] + ($post ? [] : ['marke' => self::notrufCsrf((string)$s['csrf'])]) + ($r->get('raeume') === '1' ? ['raeume' => $n->raeume()] : []));
    }

    /** Gemeinsame Aktionen von Seite und Agent. $agent: das Symbol des Agents meldet (zeigt auch über dem Sichtschutz). */
    private function notrufAktion(Notruf $n, array $g, array $j, string $login, string $name, bool $agent = false): array {
        $text = static fn(string $k): string => is_string($j[$k] ?? null) ? mb_substr($j[$k], 0, 60) : '';
        $id = $text('id');
        $wer = $name !== '' ? $name : ($g['raum'] !== '' ? $g['raum'] : $g['name']);
        switch ($text('aktion')) {
            case 'ausloesen': return $n->ausloesen($text('art'), $g, $login, $name, $text('raum'), ($j['bestaetigt'] ?? false) === true);
            case 'gezeigt': $n->gezeigt($g, is_array($j['ids'] ?? null) ? $j['ids'] : [], $agent, $agent && ($j['gesperrt'] ?? false) === true); return [];
            case 'komme': $n->komme($g, $id, $login, $name); return [];
            case 'doch-nicht': $n->komme($g, $id, $login, $name, true); return [];
            case 'ton-aus': $n->tonAus($g, $id); return [];
            case 'beendet': case 'fehlalarm': $n->beenden($id, $text('aktion'), $wer); return [];
            case 'weiter': $n->weiter($id); return [];
            case 'raum': $n->raumAendern($g, $id, $text('raum')); return [];
        }
        throw new Problem('Unbekannte Aktion.', 400);
    }

    /** Symbol des Agents: POST JSON {arbeitsplatz, aktion, …} mit dem Starter-Schlüssel, nur vom PC des Agents selbst. Person nur mit aufliegender Karte. */
    private function starterNotruf(Request $r): Response {
        if ($r->method !== 'POST') return Response::json(['error' => 'Methode nicht erlaubt.'], 405);
        $throttle = new Throttle($this->db, Throttle::normalize($r->remote));
        try { $throttle->check('starter'); } catch (Problem) { return Response::json(['error' => 'Zu viele Versuche.'], 429); }
        if (!$this->starter || !$this->starter->verify($r->header('authorization'))) {
            $throttle->fail('starter', 10, 600);
            return Response::json(['error' => 'Starter-Schlüssel ungültig.'], 401);
        }
        $j = json_decode($r->body, true);
        $j = is_array($j) ? $j : [];
        $platz = is_string($j['arbeitsplatz'] ?? null) ? $this->ap()->holen($j['arbeitsplatz']) : null;
        if (!$platz || !Arbeitsplaetze::erkannt($platz, $r->remote)) return Response::json(['error' => 'Arbeitsplatz nicht erkannt.'], 404);
        $n = $this->nr();
        if ($n->conf()['stufe'] === 'aus') return Response::json(['error' => 'Der Notfallruf ist nicht eingeschaltet.'], 409);
        $karte = $this->karten()->an() ? $this->karten()->lage((string)$platz['id']) : null;
        $login = (string)($karte['login'] ?? '');
        $name = $login !== '' ? (string)($this->db->one('SELECT display FROM users WHERE login=?', [$login])['display'] ?? '') : '';
        $out = [];
        try { if (($j['aktion'] ?? '') !== 'lage') $out = $this->notrufAktion($n, $n->geraet($platz), $j, $login, $name !== '' ? $name : $login, true); }
        catch (Problem $e) { return Response::json(['error' => $e->getMessage(), 'notruf' => $n->fuerAgent($platz)], $e->http); }
        return Response::json($out + ['notruf' => $n->fuerAgent($platz)] + (($j['raeume'] ?? false) === true ? ['raeume' => $n->raeume()] : []));
    }

    private function notrufHinweisWeg(): Response {
        $this->db->store('notruf.hinweis.' . (int)$this->session['user_id'], '1');
        return Response::redirect('/');
    }

    /** Startseite: Admins einmal auf den Notfallruf hinweisen, solange er aus ist. */
    private function notrufHinweis(): string {
        $uid = (int)$this->session['user_id'];
        if ((int)$this->session['user_admin'] !== 1 || $this->db->setting('notruf.hinweis.' . $uid) === '1' || $this->nr()->conf()['stufe'] !== 'aus') return '';
        return '<section class="card nf-hinweis" id="notruf-hinweis">' . V::icon('warnung') . '<div><h2>Notfallruf an alle PCs</h2><p>Ein Knopf in der Seitenleiste ruft das Team in einen Raum – laut im Notfall oder leise bei Bedrohung. Noch aus.</p></div>'
            . '<p class="row-buttons"><a class="button" href="/hilfe/arbeitsplatz?ansicht=notruf">Einrichten</a></p>'
            . '<form method="post" action="/notruf/hinweis">' . $this->hidden('weg') . '<button class="secondary">Nicht jetzt</button></form></section>';
    }

    /** Aktionen des Reiters „Notfallruf“ (nur Basis-Admins). */
    private function notrufEinstellung(Request $r, string $aktion, string $admin): Response {
        $n = $this->nr();
        $ziel = '/hilfe/arbeitsplatz?ansicht=notruf';
        switch ($aktion) {
            case 'notruf-einrichten': $n->einrichten(); break;
            case 'notruf-an': $n->einschalten(); $this->flash('Notfallruf eingeschaltet. Die Knöpfe stehen ab jetzt in der Seitenleiste.'); break;
            case 'notruf-aus': $n->ausschalten(); $this->flash('Notfallruf ausgeschaltet.'); break;
            case 'notruf-raeume':
                try { $n->raeumeSetzen(array_filter((array)($r->post['raum'] ?? []), 'is_string'), $r->field('weitere', 1500)); }
                catch (\InvalidArgumentException $e) { throw new Problem($e->getMessage(), 422); }
                $this->flash('Räume gespeichert.');
                return Response::redirect($ziel . '#raeume');
            case 'notruf-probe':
                $n->probe($n->geraet($this->ap()->fuerBrowser($r->remote, Arbeitsplaetze::cookieWert($r)), (string)$this->token), $admin, (string)($this->session['display'] ?: $admin));
                return Response::redirect($ziel . '#probe');
        }
        if ($aktion !== 'notruf-einrichten') $this->audit->write($admin, $aktion, '');
        return Response::redirect($ziel);
    }

    private function clientDist(): string { return self::$clientDist !== '' ? self::$clientDist : dirname(__DIR__) . '/client-dist'; }

    /** Version des Agents auf diesem Server (client-dist/VERSION aus scripts/starter-bauen), '' = unbekannt. */
    private function agentVersion(): string {
        $v = trim((string)@file_get_contents($this->clientDist() . '/VERSION'));
        return preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/D', $v) ? $v : '';
    }

    /** Programme (Datei → SHA-256) aus client-dist/SHA256SUMS. */
    private function agentProgramme(): array {
        $out = [];
        foreach (preg_split('/\r?\n/', (string)@file_get_contents($this->clientDist() . '/SHA256SUMS')) ?: [] as $z) {
            if (preg_match('/^([0-9a-f]{64})\s+\*?(praxisherz-starter-[a-z0-9-]+(?:\.exe)?)$/D', trim($z), $m) && is_file($this->clientDist() . '/' . $m[2])) $out[$m[2]] = $m[1];
        }
        return $out;
    }

    /** Sollzustand für die Agents: Programme, Startkontexte, Drucker, Zertifizierungsstelle, Ablage der GDT-Datei.
     *  Zuordnungen als Objekt: leer wären sie sonst `[]`, und Agents bis 2.7.1 lesen dann gar keinen Sollzustand. */
    private function agentSoll(): array {
        return ['server_url' => $this->serverUrl(), 'server_ips' => $this->serverIps(), 'launcher_key' => $this->st()->key(), 'programme' => (object)$this->agentProgramme(), 'agent_version' => $this->agentVersion(), 'aktionen' => (object)$this->starterKontexte(), 'drucker' => $this->starterDrucker(),
            'ca' => (string)@file_get_contents(self::$caFile), 'gdt' => ['ordner' => 'C:\\Praxisherz\\GDT', 'geraete' => (object)$this->gdtGeraete()], 'karte' => ['an' => $this->karten()->an()],
            'tel' => $this->modules->has(self::TEL_MODUL) ? '/starter/' . self::TEL_MODUL : '',
            // Telefonieren im Agent (Agent ab 2.24.0): POST /agent/telefon und WebSocket /agent/telefon/ws am Zertifikats-Port
            'telefon' => $this->modules->has(self::TEL_MODUL) ? '/agent/' . self::TEL_MODUL : '',
            // Fenster „Offene Ziffern“ statt des Browsers (Agent offen.go): POST am Zertifikats-Port. Auch bei ausgeschalteten Hinweisen – das Fenster sagt dann, was fehlt
            'fenster' => $this->modules->wantsWindow(SicherungsWeg::MODUL) ? ['pfad' => '/agent/' . SicherungsWeg::MODUL . '/fenster', 'aktionen' => OffeneZiffern::AKTIONEN] : ['pfad' => '', 'aktionen' => []]];
    }

    /** Schnittstelle der Agents (ohne Sitzung; Starter-Schlüssel bzw. eigener Zugang je PC; Fehlversuche gebremst). */
    /** Zertifikats-Port der Agents (gleich AGENT_PORT in core/lib/praxisherz/nginx.py und AgentPort im Agent). */
    public const AGENT_PORT = 8444;
    /** Ports der Basis, die die Firewall immer für die freigegebenen Netze öffnet (gleich firewall.py: UMLEITUNG_PORT, WEB_PORT, AGENT_PORT). */
    private const FESTE_PORTS = [443 => 'HTTPS (Praxisherz im Browser)', 80 => 'leitet nur auf die sichere Adresse weiter',
        self::AGENT_PORT => 'Praxisherz-Agent an den Arbeitsplätzen (Anmeldung mit eigenem Zertifikat)'];

    /**
     * Prüfung für nginx (auth_request vor /agent/<modul> und /agent/<modul>/ws am Zertifikats-Port): Telefonieren im Agent. Anders als agentApi verlangt
     * sie IMMER das eingetragene Zertifikat. Den Arbeitsplatz nennt allein der Zugang – nie Cookie oder Adresse. Die Methode ist die der Hauptanfrage.
     */
    private function agentPruefen(Request $r, string $ziel): Response {
        $throttle = new Throttle($this->db, Throttle::normalize($r->remote));
        try { $throttle->check('agent'); } catch (Problem) { return new Response(403); }
        $platz = $this->ap()->pruefen($r->header('authorization'));
        if (!$platz && $this->ap()->wartet($r->header('authorization'))) return new Response(403);   // wartet auf Freigabe: kein Fehlversuch
        $soll = $platz ? $this->ap()->zertifikat((string)$platz['id']) : null;
        $ist = $r->agentZert === null ? '' : Arbeitsplaetze::zertAbdruck($r->agentZert);
        if (!$platz || $soll === null || $ist === '' || !hash_equals($soll, $ist)) {
            $throttle->fail('agent', 20, 600);
            return new Response(403);
        }
        if (str_ends_with($ziel, '-fenster')) return $this->offenPruefen((string)$platz['id'], (string)$platz['name'], substr($ziel, 0, -8));
        $ws = str_ends_with($ziel, '-ws');
        $mid = $ws ? substr($ziel, 0, -3) : $ziel;
        if (!$this->modules->has($mid)) return new Response(403);
        // Summen aus der T2med-Sicherung: nur der eine Rechner, für den ein Admin es eingeschaltet hat (kein Fehlversuch, wenn es inzwischen aus ist)
        if ($mid === SicherungsWeg::MODUL && ($ws || !($this->sw()->darf((string)$platz['id']) || $this->hw()->darf((string)$platz['id']) || $this->rw()->darf((string)$platz['id'])))) return new Response(403);
        $res = new Response(204);
        if ($ws) return in_array($platz['id'], $this->bereiche()->rechnerTelefone(), true) ? $res : new Response(403);
        return $res->with('X-Praxisherz-Arbeitsplatz', rawurlencode(json_encode(['id' => $platz['id'], 'name' => $platz['name'], 'online' => true, 'erkannt' => true]
            + ($mid === SicherungsWeg::MODUL ? ['t2med_zahlen' => ['an' => $this->sw()->darf((string)$platz['id']), 'marke' => $this->sw()->conf()['marke'], 'hinweise' => $this->hw()->darf((string)$platz['id']) ? (string)$platz['id'] : '', 'hinweise_marke' => $this->hw()->conf()['marke'], 'rechnungen_marke' => $this->rw()->conf()['marke'], 'rechnungen' => $this->rw()->darf((string)$platz['id']) ? (string)$platz['id'] : '']] : []), JSON_UNESCAPED_UNICODE)));
    }

    /**
     * Fenster „Offene Ziffern“ (/agent/auswertung/fenster): jeder PC mit eigenem Zertifikat darf fragen. Das Modul bekommt gesagt, ob an genau diesem PC jemand mit dem Recht angemeldet ist, und
     * nur dann gibt es dort Patientendaten. Die Kopfzeile bleibt im Server (nginx), sie steht in keinem Protokoll.
     */
    private function offenPruefen(string $platz, string $name, string $mid): Response {
        if (!$this->modules->wantsWindow($mid)) return new Response(403);
        $h = $this->hw()->conf(); $wer = $this->offenPerson($platz);
        return (new Response(204))->with('X-Praxisherz-Arbeitsplatz', rawurlencode((string)json_encode(['id' => $platz, 'name' => $name, 'online' => true, 'erkannt' => true,
            'fenster' => ['hinweise' => $h['an'] ? $h['pc'] : '', 'angebot' => $h['an'] && $wer['darf'] ? $this->oz()->angebot($platz) : null] + $wer], JSON_UNESCAPED_UNICODE)));
    }

    private function agentApi(Request $r): Response {
        $throttle = new Throttle($this->db, Throttle::normalize($r->remote));
        try { $throttle->check('agent'); } catch (Problem) { return Response::json(['error' => 'Zu viele Fehlversuche, bitte später erneut.'], 429); }
        $json = json_decode($r->body, true);
        $json = is_array($json) ? $json : [];
        $fail = function (int $code, string $text) use ($throttle): Response { $throttle->fail('agent', 20, 600); return Response::json(['error' => $text], $code); };
        if ($r->path === '/agent/anmelden' && $r->method === 'POST') {
            if (!$this->starter || !$this->starter->verify($r->header('authorization'))) return $fail(401, 'Starter-Schlüssel ungültig.');
            try {
                $throttle->check('anmelden');
                $a = $this->ap()->anmelden((string)($json['rechner'] ?? ''), (string)($json['system'] ?? ''), $r->remote);
            } catch (Problem $e) { return Response::json(['error' => $e->getMessage()], $e->http); }
            $throttle->fail('anmelden', 20, 600);   // jede Anmeldung zählt: Ein PC meldet sich einmal an, nicht laufend
            $this->audit->write('agent', $a['wartet'] ? 'arbeitsplatz-wartet' : 'arbeitsplatz-angemeldet', $a['name'] . ' ' . $r->remote);
            return Response::json($a);
        }
        // Sichtschutz am PC mit Anmeldename und Passwort aufheben: Das Fenster läuft als Benutzer des PCs und hat keinen Zugang
        // des Agents; es weist sich mit der Marke aus, die der Agent zur letzten anerkannten Karte bekommen hat.
        if ($r->path === '/agent/sichtschutz' && $r->method === 'POST') {
            $ziel = $this->karten()->schutzPlatz((string)($json['marke'] ?? ''));
            $p = $ziel !== null ? $this->ap()->holen($ziel) : null;
            if (!$p || !$this->karten()->an()) return $fail(403, 'Hier nicht möglich. Bitte die Karte auflegen.');
            try {
                $user = $this->auth->passwortPruefen(mb_substr((string)($json['login'] ?? ''), 0, 100), mb_substr((string)($json['passwort'] ?? ''), 0, 300), 'sichtschutz');
            } catch (Problem $e) {
                return Response::json(['error' => $e->getMessage()], $e->http);
            }
            $this->karten()->schutzOeffnen($p['id']);
            $this->audit->write((string)$user['login'], 'sichtschutz-auf', (string)$p['name']);
            return Response::json(['ok' => true]);
        }
        // Stempeln am Sichtschutz (Ausstempeln, Pause beginnen): wie oben mit der Marke des PCs; gilt für die zuletzt anerkannte Karte.
        if ($r->path === '/agent/stempel' && $r->method === 'POST') {
            try {
                $w = $this->karten()->stempelWunsch((string)($json['marke'] ?? ''), (string)($json['art'] ?? ''));
            } catch (Problem $e) {
                return Response::json(['error' => $e->getMessage()], $e->http);
            }
            $this->audit->write($w['login'], 'karte-stempel', $w['art'] . ' an ' . (string)($this->ap()->holen($w['platz'])['name'] ?? ''));
            return Response::json(['ok' => true, 'zeit' => date('H:i', $w['zeit'])]);
        }
        $platz = $this->ap()->pruefen($r->header('authorization'));
        // Noch nicht freigegeben: nichts herausgeben und nicht als Fehlversuch zählen. Der Agent versucht es weiter (Fassungen vor 2.32.0 mit wachsendem
        // Abstand bis etwa eine Minute) und zeigt den Text am Symbol an.
        if (!$platz && $this->ap()->wartet($r->header('authorization'), (string)($json['version'] ?? ''))) {
            return Response::json(['error' => 'Dieser PC wartet auf die Freigabe: in Praxisherz unter Einrichtung → Arbeitsplätze.', 'wartet' => true], 403);
        }
        if (!$platz) return $fail(401, 'Arbeitsplatz unbekannt oder entfernt. Bitte das Paket auf diesem PC neu einrichten.');
        // Eigenes Zertifikat des Agents: am Zertifikats-Port (nginx, Port AGENT_PORT) einmal eintragen; danach gilt der Zugang nur noch
        // mit genau diesem Zertifikat (über Port 443 also gar nicht mehr).
        $eingetragen = $this->ap()->zertifikat((string)$platz['id']);
        $vorgelegt = $r->agentZert === null ? '' : Arbeitsplaetze::zertAbdruck($r->agentZert);
        if ($r->path === '/agent/zertifikat' && $r->method === 'POST') {
            if ($vorgelegt === '') return $fail(400, 'Zertifikat nur über den Zertifikats-Port eintragen.');
            if ($eingetragen !== null && !hash_equals($eingetragen, $vorgelegt)) {
                return $fail(409, 'Für diesen Arbeitsplatz ist schon ein anderes Zertifikat eingetragen. Bitte das Paket auf diesem PC neu ausführen.');
            }
            if ($eingetragen === null && $this->ap()->zertifikatEintragen((string)$platz['id'], $vorgelegt)) {
                $this->audit->write('agent', 'arbeitsplatz-zertifikat', (string)$platz['name']);
            }
            return Response::json(['ok' => true]);
        }
        if ($eingetragen !== null && ($vorgelegt === '' || !hash_equals($eingetragen, $vorgelegt))) {
            return $fail(401, 'Dieser Arbeitsplatz meldet sich nur mit seinem eigenen Zertifikat an (Port ' . self::AGENT_PORT . '). Ist der Port in der Firewall gesperrt, oder wurde der Agent kopiert? Sonst das Paket auf diesem PC neu ausführen.');
        }
        if (in_array($r->path, ['/agent/abholen', '/agent/karte'], true)) $this->kartenSperren();
        if ($r->path === '/agent/abholen' && $r->method === 'POST') {
            $auftraege = $this->ap()->abholen($platz, $r->remote, (string)($json['version'] ?? ''), (string)($json['zustand'] ?? ''));
            // Ergebnisse der Module auf dem GDT-Weg (6310 mit PDF) für diesen PC (oder ohne bestimmten PC). Ins Protokoll kommen
            // nur Fehler; Gelungenes steht im Modul und in T2med.
            foreach ($this->ap()->gdtErgebnisse($platz, fn(array $j, string $mid, string $system): ?array => $this->gdtErgebnisBauen($j, $mid, $system), null,
                fn(string $mid, string $datei, string $grund) => $this->gdtFehlerMelden($mid, $datei, $grund)) as $e) {
                unset($e['modul']);
                $auftraege[] = $e;
            }
            // „Akte öffnen“ am Fenster „Praxisherz“ dieses PCs (letzte Anrufer des Moduls Telefon). Wird nicht protokolliert.
            foreach ($this->ap()->akten((string)$platz['id'], self::TEL_MODUL) as $a) {
                $auftraege[] = $a;
            }
            // Lebenszeichen zur aufliegenden Karte: Meldet der Agent keine (mehr), enden die Sitzungen dieses Lesers.
            $wer = $this->karten()->gesehen((string)$platz['id'], ($json['karte'] ?? false) === true);
            if ($wer !== null) $this->audit->write('agent', 'karte-abgenommen', $wer . ' an ' . $platz['name']);
            $soll = $this->agentSoll();
            $stand = hash('sha256', (string)json_encode($soll));
            $out = ['auftraege' => $auftraege, 'stand' => $stand, 'name' => $platz['name'], 'id' => $platz['id']];   // id: neu eingerichteter PC, der seinen alten Eintrag weiterführt
            if (($json['stand'] ?? '') !== $stand) $out['soll'] = $soll;
            if ($this->karten()->schutzOffen((string)$platz['id'])) $out['sichtschutz_offen'] = true;
            if ($this->karten()->t2medWeg((string)$platz['id'])) $out['t2med_weg'] = true;
            // Klingelt das Telefon dieses Arbeitsplatzes mit bekanntem Anrufer (Modul Telefon, Verbindung „arbeitsplatz“): „Akte öffnen“ anbieten.
            if (($anruf = $this->ap()->anruf((string)$platz['id'], null, (string)($json['version'] ?? ''))) !== null) $out['anruf'] = $anruf;
            // Notfallruf: Knöpfe im Menü, Kürzel und Fenster auch ohne offenen Browser; fehlt das Feld, ist er aus.
            if (($notruf = $this->nr()->fuerAgent($platz)) !== null) $out['notruf'] = $notruf;
            // Summen aus der T2med-Sicherung: nur für den gewählten Rechner; fehlt das Feld, bricht der Agent ab.
            if ($this->modules->has(SicherungsWeg::MODUL) && ($zahlen = $this->sw()->fuerAgent((string)$platz['id'])) !== null) $out['auswertung'] = $zahlen;
            if ($this->modules->has(SicherungsWeg::MODUL) && ($weg = $this->hw()->fuerAgent((string)$platz['id'])) !== null) $out['hinweise'] = $weg;
            // Fenster „Offene Ziffern“ ohne Klick: nur eine Kennung; den Inhalt holt der Agent am Zertifikats-Port, dort wird die Person geprüft
            if ($this->offenAn() && ($w = $this->oz()->wahl()) !== ['t2med' => false, 'kalender' => false]) {
                if ($w['kalender'] && ($nr = $this->ap()->istDa((string)$platz['id'], self::KALENDER)) !== null) $this->oz()->anbieten((string)$platz['id'], $nr);
                if (($a = $this->oz()->angebot((string)$platz['id'])) !== null) $out['offen'] = $a['kennung'];
            }
            if (($weg = $this->va()->fuerAgent((string)$platz['id'])) !== null) $out['verzeichnis'] = $weg;
            if ($this->modules->has(SicherungsWeg::MODUL) && ($weg = $this->rw()->fuerAgent((string)$platz['id'])) !== null) $out['rechnungen'] = $weg;
            // Zuordnungsdatei und Angaben zur Datensicherung: nur für einen gewählten T2med-Server; gelten erst, wenn ein Administrator dort zustimmt
            if ($this->zu()->darf((string)$platz['id']) && ($weg = $this->zu()->fuerAgent((string)$platz['id'], $json['zuordnung'] ?? null, $eingetragen !== null)) !== null) $out['zuordnung'] = $weg;
            if ($this->zu()->darf((string)$platz['id']) && ($weg = $this->ds()->fuerAgent((string)$platz['id'], $json['datensicherung'] ?? null, $eingetragen !== null)) !== null) $out['datensicherung'] = $weg;
            return Response::json($out);
        }
        if ($r->path === '/agent/zuordnung' && $r->method === 'POST') {
            if ($eingetragen === null || !$this->zu()->darf((string)$platz['id'])) return Response::json(['error' => 'Nicht erlaubt.'], 403);
            return ($p = $this->zu()->paket()) === null ? Response::json(['error' => 'Keine Zuordnung geladen.'], 404) : Response::json($p);
        }
        // Patientenverzeichnis aus der Datensicherung: nur mit eingetragenem Zertifikat und nur der gewählte Rechner (kein Fehlversuch, wenn es inzwischen aus ist)
        if ($r->path === '/agent/verzeichnis' && $r->method === 'POST') {
            if ($eingetragen === null || !$this->va()->schalter()->darf((string)$platz['id'])) return Response::json(['error' => 'Nicht erlaubt.'], 403);
            if (strlen($r->body) > VerzeichnisAbgleich::KOERPER) return Response::json(['error' => 'Zu groß.'], 413);
            try { return Response::json($this->va()->antwort((string)$platz['id'], $json, fn(string $t) => $this->audit->write('agent', 'verzeichnis-abgleich', $t))); }
            catch (\InvalidArgumentException $e) { return Response::json(['error' => $e->getMessage()], 400); }
        }
        if ($r->path === '/agent/karte' && $r->method === 'POST') {
            $out = $this->karten()->agent($platz, $json);
            if (isset($out['_protokoll'])) $this->audit->write('agent', (string)$out['_protokoll'][0], (string)$out['_protokoll'][1]);
            unset($out['_protokoll']);
            if (isset($out['schutz'])) $out['schutz']['praxis'] = mb_substr((string)$this->config->practice, 0, 80);
            return Response::json($out);
        }
        if ($r->path === '/agent/ergebnis' && $r->method === 'POST') {
            $text = (string)($json['text'] ?? '');
            if ($this->ap()->ergebnis($platz, (string)($json['auftrag'] ?? ''), ($json['ok'] ?? false) === true, $text)) {
                $this->audit->write('agent', 'gdt-ergebnis-fehler', $platz['name'] . ': ' . mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', $text)), 0, 120));
            }
            return Response::json(['ok' => true]);
        }
        if ($r->method === 'GET' && preg_match('#^/agent/programm/(praxisherz-starter-[a-z0-9-]+(?:\.exe)?)$#D', $r->path, $m) && isset($this->agentProgramme()[$m[1]])) {
            // X-Praxisherz-Groesse: für die Prozentanzeige des Agents (nginx schickt gepackt, ohne Content-Length der Datei).
            $daten = (string)file_get_contents($this->clientDist() . '/' . $m[1]);
            return new Response(200, $daten, [['Content-Type', 'application/octet-stream'], ['Cache-Control', 'no-store'], ['X-Praxisherz-Groesse', (string)strlen($daten)]]);
        }
        return Response::json(['error' => 'Unbekannt.'], 404);
    }

    /** Darf eine Patientenkarte unter diesem Namen fragen? Module dieser Person; „core“ = Übersicht des Patienten in der Basis (Recht auf das Verzeichnis). */
    private function kartenModul(string $modul): bool {
        return $modul === 'core' ? $this->darfPatienten() : preg_match('/^[a-z][a-z0-9-]{1,28}$/D', $modul) === 1 && isset($this->users->access((int)$this->session['user_id'])[$modul]);
    }

    /** „Akte öffnen“: GDT-Aufruf an den Agent des PCs, an dem der Browser sitzt. Wird nicht protokolliert (Alltag, keine Änderung). */
    private function akteOeffnen(Request $r): Response {
        $json = json_decode($r->body, true);
        $json = is_array($json) ? $json : [];
        $modul = (string)($json['modul'] ?? '');
        if (!$this->kartenModul($modul) || !hash_equals(self::moduleCsrf((string)$this->session['csrf'], $modul), (string)($json['csrf'] ?? ''))) {
            return Response::json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        }
        $platz = $this->ap()->fuerBrowser($r->remote, Arbeitsplaetze::cookieWert($r));
        if (!$platz) return Response::json(['error' => 'Dieser PC ist noch nicht erkannt (Mein Konto → Mein Arbeitsplatz).', 'waehlen' => '/konto#arbeitsplatz'], 409);
        if (time() - (int)$platz['zuletzt'] > Arbeitsplaetze::ONLINE) return Response::json(['error' => 'Der Agent auf „' . $platz['name'] . '“ antwortet gerade nicht. Bitte den PC einschalten oder neu starten (Einrichtung → Arbeitsplätze zeigt den Stand).'], 409);
        $gdt = Arbeitsplaetze::gdt((string)($json['patientennummer'] ?? ''));
        $id = $this->ap()->auftrag($platz['id'], 'gdt', ['datei' => 'AUFRUFi.gdt', 'inhalt' => $gdt]);
        return Response::json(['ok' => true, 'auftrag' => $id, 'platz' => $platz['name']]);
    }

    /** Teil der Basis an der Patientenkarte mit dem, was diese Person darf. */
    private function kartenBasis(): PatientenKarte {
        return new PatientenKarte($this->darfPatienten(), isset($this->patientenNutzer()['fragebogen']), $this->darfRecall() ? fn(): ?Recall => is_file($this->config->dataDir . '/recall.sqlite') ? $this->recallBuch() : null : null, $this->nurGdt(...),
            $this->darfHausbesuche() ? $this->hausbesuchBuch(...) : null,
            $this->listenBuch(...), array_keys($this->users->access((int)$this->session['user_id'])),
            fn(int $rid): array => is_file($this->config->dataDir . '/hausbesuche.sqlite') ? $this->hausbesuchBuch()->daten()->patient($rid) : []);
    }

    /**
     * Patientenkarte der Module (core.js, docs/MODUL-SCHNITTSTELLE.md „Patientenkarte“): POST /patienten/karte mit {modul, csrf, patient} und der CSRF-Marke
     * des Moduls (wie „Akte öffnen“). Der Patient steht nur im Körper der Anfrage, nie in der Adresse und nie im Protokoll.
     * Antwort: Module, die diese Person öffnen darf und die der Karte antworten; Einwilligungen nur mit dem Recht auf das Verzeichnis.
     */
    private function patientenKarte(Request $r): Response {
        $json = json_decode($r->body, true);
        $json = is_array($json) ? $json : [];
        $uid = (int)$this->session['user_id'];
        $modul = is_string($json['modul'] ?? null) ? $json['modul'] : '';
        $zugang = $this->users->access($uid);
        if (!$this->kartenModul($modul)
            || !hash_equals(self::moduleCsrf((string)$this->session['csrf'], $modul), is_string($json['csrf'] ?? null) ? $json['csrf'] : '')) {
            return Response::json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        }
        $karte = $this->kartenBasis();
        $wer = ($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : (string)$this->session['login'];
        // Nur die Übersicht der Basis nennt den Eintrag über seine Kennung (ihr Patient steht fest, auch ohne Nummer); Module immer über den Patienten
        $rid = $modul === 'core' && is_int($json['rid'] ?? null) ? $json['rid'] : 0;
        try {
            if (is_string($json['aktion'] ?? null) && $json['aktion'] !== '') return Response::json(['ok' => true] + $karte->aktion($json, $wer, $rid));
            $module = [];
            foreach ($zugang as $id => $_) {
                if (!$this->modules->wantsPatient($id) || ($pfad = $this->modules->webPath($id)) === null) continue;
                $module[] = ['id' => $id, 'name' => $this->modules->name($id), 'pfad' => $pfad, 'csrf' => self::moduleCsrf((string)$this->session['csrf'], $id)];
            }
            // Gerät dieses PCs für „Daten prüfen“ (Einrichtung → Arbeitsplätze → PCs)
            $pc = $this->ap()->fuerBrowser($r->remote, Arbeitsplaetze::cookieWert($r));
            $geraet = $pc ? ($this->bereiche()->pruefgeraetJePc()[$pc['id']] ?? '') : '';
            $patient = is_array($json['patient'] ?? null) ? $json['patient'] : [];
            // Gerade aus T2med geöffnet: auf Wunsch kommt an diesem PC das Fenster „Offene Ziffern“
            if (($json['frisch'] ?? false) === true && $pc && Arbeitsplaetze::erkannt($pc, $r->remote) && $this->offenAn() && $this->oz()->wahl()['t2med']
                && isset($zugang[SicherungsWeg::MODUL]) && ($zugang[SicherungsWeg::MODUL]['admin'] || in_array(OffeneZiffern::RECHT, $zugang[SicherungsWeg::MODUL]['rights'], true))) {
                $this->oz()->da((string)$pc['id'], (string)$this->session['token_hash']);
                $this->oz()->anbieten((string)$pc['id'], is_scalar($patient['nummer'] ?? null) ? (string)$patient['nummer'] : '');
            }
            $stand = $rid > 0 ? $karte->standVon($rid, $patient) : $karte->stand($patient);
            return Response::json(['module' => $module, 'pruefgeraet' => $geraet, 'verzeichnis' => $stand] + (!$stand && $rid === 0 && $karte->aufnehmbar($patient) ? ['aufnehmen' => true] : []));
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    /** Arbeitet die Praxis nur mit GDT (kein Modul bekommt Patienten per FHIR-Aufruf)? Dann kann kein Modul Kontaktdaten in T2med ändern. Ohne jede Anbindung: nein. */
    private function nurGdt(): bool {
        $st = $this->connections?->status() ?? [];
        $mit = array_column($this->modules->starters(), 'modul');
        $gdt = false;
        foreach (array_keys(T2medZugang::module($this->modules)) as $mid) {
            $z = T2medZugang::von($st['t2med_zugang'] ?? [], $mid);
            if (!empty($st['t2med']) && $z['aufruf'] && in_array($mid, $mit, true)) return false;
            $gdt = $gdt || $z['gdt'];
        }
        return $gdt;
    }

    // ---- Medikationsplan und Impfungen aus T2med (AkteLesen) ----------------------------------------------------------
    private function akteLesen(): AkteLesen { return new AkteLesen($this->users->secrets(), $this->connections?->status()['t2med_akte'] ?? []); }

    private function darfAkte(): bool { return in_array(AkteLesen::RECHT, $this->users->basisRechte((int)$this->session['user_id']), true); }

    /** Karte „Medikamente und Impfungen“ am Hausbesuch und in der Übersicht; '' ohne Recht, ohne Freigabe oder wenn der Patient kein Testpatient ist. */
    private function akteKarte(array $e, string $marke): string { return $this->darfAkte() ? $this->akteLesen()->karte($e, $marke) : ''; }

    // ---- Ausdrucke aus T2med (Drucker „Hausbesuch“) ----

    private function ausdruckSeite(Hausbesuche $h): BesuchsdruckSeite { return new BesuchsdruckSeite($h->drucke($this->users->secrets()), (string)$this->session['csrf'], $this->darfAkte(), $this->darfPatienten()); }

    /** GET /patienten/ausdruck/<Kennung>[/<Seite>]: ansehen. In der Adresse steht nur die Zufallskennung, im Protokoll nur, dass gelesen wurde. */
    private function ausdruck(Request $r): Response {
        if (!$this->darfAkte() || (!$this->darfPatienten() && !$this->darfHausbesuche())) throw new Problem('Für Ausdrucke aus T2med fehlt das Recht „Akte“ (Einrichtung → Benutzer und Gruppen).', 403);
        if (!preg_match('#^([0-9a-f]{32})(?:/([1-9]\d?))?$#D', substr($r->path, strlen(BesuchsdruckSeite::ANSICHT)), $m) || !is_file($this->config->dataDir . '/hausbesuche.sqlite')) throw new Problem('Seite nicht gefunden.', 404);
        $h = $this->hausbesuchBuch();
        $d = $h->drucke($this->users->secrets());
        $z = $d->eins($m[1]) ?? throw new Problem('Diesen Ausdruck gibt es nicht mehr.', 404);
        if (isset($m[2])) {
            $b = $d->bild($m[1], (int)$m[2]) ?? throw new Problem('Diese Seite fehlt. Bitte neu drucken.', 404);
            // Gelesen ist, wessen Bild hinausgeht, gleich ob in der großen Ansicht, beim Zuordnen oder am Besuch; die erste Seite steht für den Ausdruck
            if ((int)$m[2] === 1) $this->audit->write((string)$this->session['login'], 'ausdruck-gelesen', '');
            return new Response(200, $b, [['Content-Type', Besuchsdruck::typ($b)], ['Content-Disposition', 'inline; filename="Seite"'], ['Cache-Control', 'no-store'], ['X-Content-Type-Options', 'nosniff']]);
        }
        $von = $this->darfHausbesuche() ? $h->besuch((int)$r->get('von', 12)) : null;
        $zurueck = match (true) {
            $von !== null => HausbesuchSeite::PFAD . '?id=' . (int)$von['id'] . ($von['stand'] === 'offen' ? '' : '&ansicht=erledigt') . '#ausdrucke',
            (int)$z['rid'] === 0 && $this->darfHausbesuche() => BesuchsdruckSeite::LISTE . '&d=' . $z['kennung'],
            (int)$z['rid'] > 0 && $this->darfPatienten() => PatientenSeite::uebersichtAdresse((int)$z['rid']) . '#ausdrucke',
            default => '/',
        };
        $loesen = match (true) {
            (int)$z['rid'] === 0 => null,
            $von !== null && (int)$von['rid'] === (int)$z['rid'] => [HausbesuchSeite::PFAD, ['wo' => 'besuch', 'id' => (int)$von['id']]],
            $this->darfPatienten() => [PatientenSeite::PFAD, ['wo' => 'uebersicht', 'rid' => (int)$z['rid']]],
            default => null,
        };
        return Response::html($this->ausdruckSeite($h)->ansicht($z, $zurueck, $loesen));
    }

    /** Zuordnen, lösen, Art ändern, löschen: vom Besuch, aus der Liste (Hausbesuche) und aus der Patientenübersicht (Verzeichnis). */
    private function ausdruckAktion(Request $r, string $aktion, string $wer): Response {
        if (!$this->darfAkte()) throw new Problem('Dafür fehlt das Recht „Akte“ (Einrichtung → Benutzer und Gruppen).', 403);
        $h = $this->hausbesuchBuch();
        $d = $h->drucke($this->users->secrets());
        $k = $r->field('ausdruck', 32);
        $wo = $r->field('wo', 12);
        $besuch = $wo === 'besuch' ? ($h->besuch((int)$r->field('id', 12)) ?? throw new \InvalidArgumentException('Diesen Besuch gibt es nicht mehr.')) : null;
        // Bei wem die Seite den Ausdruck gezeigt hat (0 = wartete): Hat ihn inzwischen jemand anders zugeordnet, gelöst oder umgehängt, geschieht nichts
        $war = $aktion === 'ausdruck-zuordnen' || !in_array($wo, ['besuch', 'uebersicht'], true) ? 0 : ($besuch ? (int)$besuch['rid'] : max(1, (int)$r->field('rid', 12)));
        $noch = $war > 0 && $aktion !== 'ausdruck-art' ? ($this->unterwegsBuch()?->mitDruck($k) ?? []) : [];
        switch ($aktion) {
            case 'ausdruck-zuordnen':
                $vorschlag = (int)$r->field('vorschlag', 12);
                $rid = $besuch ? (int)$besuch['rid'] : ($vorschlag ?: (int)$r->field('rid', 12));
                // Ohne das Recht auf das Verzeichnis nur, wen die Person ohnehin vor sich hat: den Patienten des Besuchs oder den vorgeschlagenen
                if (!$besuch && !$this->darfPatienten() && $rid !== (int)($d->eins($k)['vorschlag'] ?? 0)) throw new Problem('Dafür fehlt das Recht auf das Verzeichnis (Einrichtung → Benutzer und Gruppen).', 403);
                $text = $d->zuordnen($k, $rid, $r->field('art', 12), $wer, null, 0);
                break;
            case 'ausdruck-loesen': $text = $d->loesen($k, null, $war); break;
            case 'ausdruck-art': $text = $d->artSetzen($k, $r->field('art', 12), null, $war); break;
            case 'ausdruck-loeschen': $text = $d->loeschen($k, $war); break;
            default: throw new Problem('Unbekannte Aktion.', 400);
        }
        $this->audit->write((string)$this->session['login'], $aktion, '');
        // Gelöst: gleich weiter zu „Zu wem gehört das?“
        $weiter = $aktion === 'ausdruck-loesen' && $this->darfHausbesuche();
        $this->flash($text . ($weiter ? ' Zu wem gehört er?' : '') . ($noch ? ' Achtung: Er ist noch auf dem Handy von ' . implode(' und ', $noch) . '. Bitte dort „Abgleichen“.' : ''));
        if ($weiter) return Response::redirect(BesuchsdruckSeite::LISTE . '&d=' . $k);
        if ($besuch) return Response::redirect(HausbesuchSeite::PFAD . '?id=' . (int)$besuch['id'] . ($besuch['stand'] === 'offen' ? '' : '&ansicht=erledigt') . '#ausdrucke');
        if ($wo === 'uebersicht' && $this->darfPatienten() && ($rid = (int)$r->field('rid', 12)) > 0) return Response::redirect(PatientenSeite::uebersichtAdresse($rid) . '#ausdrucke');
        return Response::redirect($this->darfHausbesuche() ? ($d->wartend() ? BesuchsdruckSeite::LISTE : HausbesuchSeite::PFAD) : '/');
    }

    /** Inhalt der Karte (akte.js): POST /patienten/akte mit {rid, marke, was}. Der Patient steht nur im Körper; im Protokoll nur, dass gelesen wurde. */
    private function patientenAkte(Request $r): Response {
        $j = json_decode($r->body, true);
        $j = is_array($j) ? $j : [];
        if (!hash_equals(self::moduleCsrf((string)$this->session['csrf'], 'core'), is_string($j['marke'] ?? null) ? $j['marke'] : '')) return Response::json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!$this->darfAkte() || (!$this->darfPatienten() && !$this->darfHausbesuche())) return Response::json(['error' => 'Für die Akte fehlt das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        $e = is_int($j['rid'] ?? null) ? Verzeichnis::eintrag($j['rid']) : null;
        $l = $this->akteLesen();
        if (!$e || $l->fuer($e) === '') return Response::json(['error' => 'Für diesen Patienten ist das Lesen der Akte nicht eingeschaltet (Einrichtung → T2med).'], 404);
        $was = in_array($j['was'] ?? '', ['oeffnen', 'neu'], true) ? $j['was'] : 'stand';
        if ($was !== 'stand') $this->audit->write((string)$this->session['login'], 'akte-gelesen');
        $d = $l->holen($e, $was);
        return Response::json(['stand' => $d['stand'], 'html' => AkteLesen::inhalt($d)])->with('Cache-Control', 'no-store');
    }

    private function akteStand(Request $r): Response {
        $platz = $this->ap()->fuerBrowser($r->remote, Arbeitsplaetze::cookieWert($r));
        return Response::json(['stand' => $platz ? $this->ap()->stand($r->get('id', 20), $platz['id']) : 'unbekannt']);
    }

    /**
     * Starterprogramm (Aufruf aus T2med, „Praxisherz öffnen“): POST /starter-arbeitsplatz mit dem Starter-Schlüssel und {arbeitsplatz}.
     * Antwort {code} – nur für einen verbundenen Agent mit derselben Adresse wie die Anfrage. Fehlversuche mit dem Schlüssel werden gebremst.
     */
    private function starterArbeitsplatz(Request $r): Response {
        if ($r->method !== 'POST') return Response::json(['error' => 'Methode nicht erlaubt.'], 405);
        $throttle = new Throttle($this->db, Throttle::normalize($r->remote));
        try { $throttle->check('starter'); } catch (Problem) { return Response::json(['error' => 'Zu viele Versuche.'], 429); }
        if (!$this->starter || !$this->starter->verify($r->header('authorization'))) {
            $throttle->fail('starter', 10, 600);
            return Response::json(['error' => 'Starter-Schlüssel ungültig.'], 401);
        }
        $json = json_decode($r->body, true);
        $code = $this->ap()->koppelCode(is_array($json) && is_string($json['arbeitsplatz'] ?? null) ? $json['arbeitsplatz'] : '', $r->remote);
        return $code === null ? Response::json(['error' => 'Arbeitsplatz nicht erkannt.'], 404) : Response::json(['code' => $code]);
    }

    /**
     * Browser vom Starterprogramm: GET /arbeitsplatz/koppeln?code=&weiter=<Pfad mit Abfrage und #…>. Gilt der Code, merkt sich der
     * Browser den Arbeitsplatz (Cookie wie unter „Mein Arbeitsplatz“, ersetzt eine frühere Wahl); dann weiter zur eigentlichen Seite.
     * Ohne gültigen Code geht es ohne Änderung weiter (keine Fehlerseite: der Aufruf aus T2med soll nie daran scheitern).
     */
    private function arbeitsplatzKoppeln(Request $r): Response {
        $weiter = $r->get('weiter', 2000);
        if (!preg_match('#^/(?![/\\\\])[\x21-\x7e]*$#D', $weiter) || str_contains($weiter, '\\')) $weiter = '/';
        $antwort = Response::redirect($weiter);
        $p = $this->ap()->koppeln($r->get('code', 40), $r->remote);
        if (!$p) return $antwort;
        $this->audit->write('', 'arbeitsplatz-erkannt', (string)$p['name']);
        return $antwort->with('Set-Cookie', Arbeitsplaetze::COOKIE . '=' . $p['id'] . '; Path=/; Secure; HttpOnly; SameSite=Lax; Max-Age=31536000');
    }

    /** Mein Konto → „Mein Arbeitsplatz“: Wahl im Browser merken (Cookie, ein Jahr); leer = automatisch über die Adresse. */
    private function meinArbeitsplatz(Request $r): Response {
        $id = $r->field('platz', 20);
        if ($id !== '' && !$this->ap()->holen($id)) throw new Problem('Arbeitsplatz nicht gefunden.', 404);
        $this->flash($id === '' ? 'Arbeitsplatz wird wieder automatisch erkannt.' : 'Gespeichert: Dieser Browser gehört zu „' . $this->ap()->holen($id)['name'] . '“.');
        $cookie = Arbeitsplaetze::COOKIE . '=' . $id . '; Path=/; Secure; HttpOnly; SameSite=Lax; Max-Age=' . ($id === '' ? 0 : 31536000);
        return Response::redirect('/konto#arbeitsplatz')->with('Set-Cookie', $cookie);
    }

    /** „Heute woanders drucken“: Ausnahme für den PC, an dem dieser Browser sitzt; gilt bis Mitternacht für alle, die an diesem PC arbeiten. */
    private function heuteDrucken(Request $r): Response {
        $pc = $this->pcId($r) ?? throw new Problem('Dieser Browser gehört zu keinem PC. Bitte zuerst unter „Mein Arbeitsplatz“ „Diesen PC erkennen“ wählen.', 422);
        $wahl = [];
        foreach (Druckplatz::ROLLEN as $rolle) if (isset($r->post[$rolle])) $wahl[$rolle] = $r->field($rolle, 40);
        try {
            $this->dp()->heuteSetzen($pc, $wahl);
        } catch (\InvalidArgumentException $e) {
            throw new Problem($e->getMessage(), 422);
        }
        $this->druckerMelden();
        $this->flash(($this->dp()->nurHeute()[$pc] ?? []) ? 'Gespeichert. Das gilt bis heute Abend; morgen druckt dieser PC wieder wie eingerichtet.' : 'Dieser PC druckt wie eingerichtet.');
        return Response::redirect('/konto#drucken');
    }

    /** Mein Konto → „Drucker an diesem PC“: nur, wenn es für eine Aufgabe mehrere Drucker gibt. */
    private function druckenFold(callable $fold, string $csrf): string {
        $d = $this->dp();
        $p = $this->req === null ? null : $this->ap()->fuerBrowser($this->req->remote, Arbeitsplaetze::cookieWert($this->req));
        $heute = $p ? $d->nurHeute()[$p['id']] ?? [] : [];
        // Auch eine Ausnahme, deren Drucker inzwischen entfernt ist, muss sich zurücknehmen lassen.
        $rollen = array_values(array_filter(Druckplatz::ROLLEN, static fn($r) => isset($heute[$r]) || in_array($r, $d->mehrere(), true)));
        if (!$rollen) return '';
        if (!$p) return '<div id="drucken">' . $fold('Drucker an diesem PC', '<span class="tag fold-status">für alle</span>', '<p class="muted">Dieser Browser gehört zu keinem PC. Er druckt dort, wo es für alle eingestellt ist. '
            . 'Sitzen Sie an einem Praxis-PC? Dann oben unter „Mein Arbeitsplatz“ „Diesen PC erkennen“ wählen.</p>') . '</div>';
        $sonst = array_merge($d->fuerAlle(), $d->jePc()[$p['id']] ?? []);
        $felder = '';
        foreach ($rollen as $rolle) {
            $jetzt = $heute[$rolle] ?? '';
            $felder .= '<label>' . Druckplatz::NAMEN[$rolle] . '<select name="' . $rolle . '"><option value="">' . V::h($sonst[$rolle] === '' ? 'wie eingerichtet (keiner)' : $sonst[$rolle] . ' (wie eingerichtet)') . '</option>';
            foreach ($d->kandidaten($rolle) as $q) if ($q !== $sonst[$rolle]) $felder .= '<option value="' . V::h($q) . '"' . ($q === $jetzt ? ' selected' : '') . '>' . V::h($q) . '</option>';
            if ($jetzt !== '' && !in_array($jetzt, $d->kandidaten($rolle), true)) $felder .= '<option value="' . V::h($jetzt) . '" selected>' . V::h($jetzt) . ' – nicht mehr da</option>';
            $felder .= '</select></label>';
        }
        return '<div id="drucken">' . $fold('Drucker an diesem PC', $heute ? '<span class="tag warn fold-status">heute woanders</span>' : '<span class="tag ok fold-status">wie eingerichtet</span>',
            '<p class="muted">Papierstau oder Drucker defekt? Wählen Sie hier für heute einen anderen Drucker. Das gilt für alle an „' . V::h($p['name']) . '“ und endet um Mitternacht von selbst.</p>'
            . '<form method="post" action="/konto/drucken">' . $csrf . $felder . '<button>Für heute speichern</button></form>', (bool)$heute) . '</div>';
    }

    /** Knopf, der das Starterprogramm des PCs aufruft: Es holt den Code für diesen PC und öffnet die Seite neu (Arbeitsplatz erkannt). */
    public const ERKENNEN = 'praxisherz://?weiter=%2Fkonto%23arbeitsplatz';

    private function arbeitsplatzFold(callable $fold, string $csrf): string {
        $liste = $this->ap()->liste();
        if (!$liste) return '<div id="arbeitsplatz">' . $fold('Mein Arbeitsplatz', '<span class="tag fold-status">noch kein PC</span>', '<p class="leerstand">Noch kein PC ist mit Praxisherz verbunden. ' . V::ziel('paket') . '</p>') . '</div>';
        $gewaehlt = Arbeitsplaetze::cookieWert($this->req);
        $jetzt = $this->ap()->fuerBrowser($this->req?->remote ?? '', $gewaehlt);
        $opt = '<option value="">Automatisch</option>';
        foreach ($liste as $p) $opt .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $gewaehlt ? ' selected' : '') . '>' . V::h($p['name'] . ($p['online'] ? '' : ' (nicht verbunden)')) . '</option>';
        $tag = $jetzt ? '<span class="tag ok fold-status">' . V::h($jetzt['name']) . '</span>' : '<span class="tag warn fold-status">nicht erkannt</span>';
        return '<div id="arbeitsplatz">' . $fold('Mein Arbeitsplatz', $tag, '<p class="muted">An welchem PC dieser Browser läuft, z. B. für „Akte öffnen“ in T2med und Ergebnisse per GDT. '
            . 'Praxisherz erkennt das von selbst, sobald der Praxisherz-Agent die Seite öffnet: beim Aufruf aus T2med oder mit „Praxisherz öffnen“ am Symbol in der Taskleiste. Sonst gilt die Adresse des PCs.</p>'
            . ($jetzt ? '<p>Erkannt: <strong>' . V::h($jetzt['name']) . '</strong></p>' : '<p>Dieser Browser ist noch keinem PC zugeordnet.</p>')
            . '<p><a class="button' . ($jetzt ? '' : ' primary') . '" href="' . self::ERKENNEN . '">Diesen PC erkennen</a> <span class="muted">(öffnet die Seite über den Agent dieses PCs neu)</span></p>'
            . '<details class="how"><summary>Von Hand wählen (nur wenn die Erkennung nicht geht, z. B. ohne Agent)</summary>'
            . '<form method="post" action="/konto/arbeitsplatz">' . $csrf . '<p><label>Arbeitsplatz <select name="platz">' . $opt . '</select></label></p><button>Speichern</button></form></details>') . '</div>';
    }

    /** Knopfleiste der Seite Arbeitsplätze, auf allen drei Ansichten gleich: Bereiche (Empfang, Labor …) | PCs (Agent, Paket) | Notfallruf | Handy verbinden | PC einrichten. */
    private function arbeitsplatzReiter(string $ansicht): string {
        return V::reiter('/hilfe/arbeitsplatz?ansicht=bereiche', 'Bereiche', 'team', $ansicht === 'bereiche') . V::reiter('/hilfe/arbeitsplatz', 'PCs', '/hilfe/arbeitsplatz', $ansicht === '')
            . V::reiter('/hilfe/arbeitsplatz?ansicht=notruf', 'Notfallruf', 'warnung', $ansicht === 'notruf')
            . V::reiter('/hilfe/arbeitsplatz#handy', 'Handy verbinden', 'qr', false) . V::reiter('/hilfe/arbeitsplatz?einrichten=1#paket', 'PC einrichten', 'st:plus', false);
    }

    /**
     * Reiter „Bereiche“ (Entwurf A, Wahl des Nutzers 21.12.2026): je Bereich eine Zeile mit Farbe, Name und den PCs darin, „+“ im Kartenkopf,
     * Stift öffnet die Zeile zum Ändern (?b=<id>), „+“ eine leere (?neu=1). Aufgaben und Dienstplan nehmen die Liste von hier.
     */
    private function bereicheSeite(): string {
        $q = $this->req?->query ?? [];
        $be = $this->bereiche();
        $liste = $be->alle();
        $zu = $be->zuordnung();
        $pcs = array_column($this->ap()->liste(), 'name', 'id');
        $aufgaben = $be->aufgaben();
        $wahl = (int)($q['b'] ?? 0);
        $farben = function (int $f): string {
            $o = '<select name="farbe" aria-label="Farbe">';
            foreach (Bereiche::FARBEN as $n => $l) $o .= '<option value="' . $n . '"' . ($n === $f ? ' selected' : '') . '>' . V::h($l) . '</option>';
            return $o . '</select>';
        };
        $formular = fn(int $id, string $name, int $f) => '<form method="post" action="/verwaltung/arbeitsplaetze" class="bereich-form">' . $this->hidden('bereich-speichern', ['id' => (string)$id])
            . '<span class="bereich-punkt' . ($f > 0 ? ' pf-' . $f : '') . '" aria-hidden="true"></span><input name="name" value="' . V::h($name) . '" maxlength="' . Bereiche::NAME_MAX . '" required placeholder="z. B. Labor" aria-label="Name des Bereichs"'
            . ($id === 0 ? ' autofocus' : '') . '>' . $farben($f) . '<button class="primary small">' . ($id === 0 ? 'Hinzufügen' : 'Speichern') . '</button> <a href="/hilfe/arbeitsplatz?ansicht=bereiche">Abbrechen</a></form>';
        $zeilen = '';
        foreach ($liste as $b) {
            $chips = '';
            foreach ($zu as $pc => $z) if ($z['bereich'] === $b['id'] && isset($pcs[$pc])) $chips .= '<span class="bereich-pc">' . V::icon('/hilfe/arbeitsplatz') . V::h($pcs[$pc]) . '</span>';
            if ($wahl === $b['id']) { $zeilen .= '<tr id="b-' . $b['id'] . '"><td colspan="3">' . $formular($b['id'], $b['name'], $b['farbe']) . '</td></tr>'; continue; }
            $n = $aufgaben[$b['id']] ?? 0;
            $zeilen .= '<tr id="b-' . $b['id'] . '"><td><span class="bereich-punkt' . ($b['farbe'] > 0 ? ' pf-' . $b['farbe'] : '') . '" aria-hidden="true"></span><strong>' . V::h($b['name']) . '</strong></td>'
                . '<td>' . ($chips !== '' ? $chips : '<span class="muted">kein PC</span>') . '</td><td class="bereich-knoepfe">'
                . '<a class="ib" href="/hilfe/arbeitsplatz?ansicht=bereiche&amp;b=' . $b['id'] . '#b-' . $b['id'] . '" title="Bearbeiten" aria-label="' . V::h($b['name']) . ' bearbeiten">' . V::icon('bearbeiten') . '</a>'
                . '<form method="post" action="/verwaltung/arbeitsplaetze" class="inline">' . $this->hidden('bereich-loeschen', ['id' => (string)$b['id']])
                . '<button class="ib rot" title="' . V::h($n > 0 ? 'Löschen geht erst, wenn im Modul Aufgaben keine Aufgaben mehr dazu gehören' : 'Löschen') . '" aria-label="' . V::h($b['name']) . ' löschen"'
                . ' data-loeschen="Bereich „' . V::h($b['name']) . '“ löschen?">' . V::icon('st:papierkorb') . '</button></form></td></tr>';
        }
        if (isset($q['neu'])) $zeilen .= '<tr id="neu"><td colspan="3">' . $formular(0, '', 0) . '</td></tr>';
        $ohne = [];
        foreach ($pcs as $id => $name) if (($zu[$id]['bereich'] ?? 0) === 0) $ohne[] = $name;
        return '<section class="card" id="bereiche"><div class="kartenkopf"><h2>Bereiche</h2>' . V::hilfe('Bereiche sind Orte wie Empfang oder Labor. Aufgaben und Dienstplan nutzen diese Liste. Wer sich an einem PC anmeldet, bekommt dessen Bereich für heute vorgeschlagen.') . self::plus('/hilfe/arbeitsplatz?ansicht=bereiche&neu=1#neu', 'Bereich hinzufügen') . '</div>'
            . ($zeilen !== '' ? '<div class="tabelle-rollen"><table class="bereich-tabelle"><thead><tr><th>Bereich</th><th>PCs</th><th></th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
                : '<p class="muted leerstand">Noch kein Bereich. Mit „+“ den ersten anlegen, z. B. Empfang.</p>')
            . ($ohne ? '<p class="muted">Noch ohne Bereich: ' . V::h(implode(', ', $ohne)) . ' – zuordnen unter dem Reiter <a href="/hilfe/arbeitsplatz#zuordnung">„PCs“</a>.</p>' : '')
            . '</section>';
    }

    /** Reiter „PCs“: je PC Bereich und Telefon in einem Formular (Telefon nur mit dem Modul Telefon). */
    private function pcZuordnungKarte(): string {
        $pcs = $this->ap()->liste();
        if (!$pcs) return '';
        $be = $this->bereiche();
        $bereiche = $be->alle();
        $telefone = $be->telefone();
        $mitTel = $be->mitTelefon();
        $geraete = $be->pruefgeraete();
        $jePc = $be->pruefgeraetJePc();
        $mitGeraet = $geraete || $jePc;
        [$druckerTabelle, $druckerFehler] = $this->pcDruckerTabelle($pcs);
        $mitBereich = $bereiche || $mitTel || $mitGeraet;
        if (!$mitBereich && $druckerTabelle === '') return '';
        $zu = $be->zuordnung();
        $ohneAnrufer = $be->ohneAnrufer();
        $warte = $be->abWarteschlange();
        $pcMoeglich = $be->pcMoeglich();
        $pcNr = $be->pcNebenstellen();
        $pcFehler = $be->pcFehler();
        $pcWartet = false;
        $zeilen = '';
        foreach ($pcs as $p) {
            $id = $p['id'];
            $b = '<select name="bereich[' . V::h($id) . ']" aria-label="Bereich von ' . V::h($p['name']) . '"><option value="0">– kein Bereich –</option>';
            foreach ($bereiche as $x) $b .= '<option value="' . $x['id'] . '"' . (($zu[$id]['bereich'] ?? 0) === $x['id'] ? ' selected' : '') . '>' . V::h($x['name']) . '</option>';
            $t = '<select name="telefon[' . V::h($id) . ']" aria-label="Telefon an ' . V::h($p['name']) . '"><option value="">– kein Telefon –</option>';
            $selbst = ($zu[$id]['telefon'] ?? '') === Bereiche::PC_TELEFON;
            if ($pcMoeglich || $selbst) $t .= '<option value="' . Bereiche::PC_TELEFON . '"' . ($selbst ? ' selected' : '') . '>Dieser Rechner ist das Telefon</option>';
            if ($selbst && !isset($pcNr[$id])) $pcWartet = true;
            $pcZeile = !$selbst ? '' : '<small class="muted pc-nebenstelle">' . (isset($pcNr[$id]) ? 'Nebenstelle ' . V::h($pcNr[$id]['nummer']) : 'Nebenstelle wird angelegt') . '</small>';
            foreach ($telefone as $x) $t .= '<option value="' . V::h($x['nummer']) . '"' . (($zu[$id]['telefon'] ?? '') === $x['nummer'] ? ' selected' : '') . '>' . V::h($x['nummer'] . ($x['name'] !== '' ? ' ' . $x['name'] : '')) . '</option>';
            $zeilen .= '<tr><td><strong>' . V::h($p['name']) . '</strong><input type="hidden" name="pc[]" value="' . V::h($id) . '"></td><td data-t="Bereich">' . ($bereiche ? $b . '</select>' : '<span class="muted">–</span>') . '</td>'
                . ($mitTel ? '<td data-t="Telefon">' . $t . '</select>' . $pcZeile . '</td><td data-t="Letzte Anrufer"><label class="checkbox"><input type="checkbox" name="anrufer[]" value="' . V::h($id) . '"' . (in_array($id, $ohneAnrufer, true) ? '' : ' checked')
                    . ' aria-label="Letzte Anrufer an ' . V::h($p['name']) . '"> zeigen</label></td><td data-t="Fenster „Anruf“"><label class="checkbox"><input type="checkbox" name="warteschlange[]" value="' . V::h($id) . '"' . (in_array($id, $warte, true) ? ' checked' : '')
                    . ' aria-label="Fenster „Anruf“ an ' . V::h($p['name']) . ' schon ab Warteschlange"> ab Warteschlange</label></td>' : '');
            if ($mitGeraet) {
                $an = $jePc[$id] ?? '';
                $zeilen .= '<td data-t="Daten prüfen an"><select name="pruefgeraet[' . V::h($id) . ']" aria-label="Daten prüfen an ' . V::h($p['name']) . '"><option value="">– kein festes Gerät –</option>';
                foreach ($geraete as $g) $zeilen .= '<option value="' . V::h($g['id']) . '"' . ($g['id'] === $an ? ' selected' : '') . '>' . V::h($g['name']) . '</option>';
                if ($an !== '' && !in_array($an, array_column($geraete, 'id'), true)) $zeilen .= '<option value="' . V::h($an) . '" selected>Gerät nicht mehr da</option>';
                $zeilen .= '</select></td>';
            }
            $zeilen .= '</tr>';
        }
        $titel = !$mitBereich ? 'Drucker je PC' : 'Bereich' . ($druckerTabelle !== '' ? ($mitGeraet ? ', Telefon, Gerät und Drucker' : ', Telefon und Drucker') : ($mitGeraet ? ', Telefon und Gerät' : ' und Telefon')) . ' je PC';
        return '<section class="card" id="zuordnung"><div class="kartenkopf"><h2>' . $titel . '</h2>' . V::hilfe((!$mitBereich ? '' : 'Bereich: Wer sich an diesem PC anmeldet, bekommt den Bereich für heute vorgeschlagen (Modul Aufgaben). '
                . 'Telefon: Damit wählt Praxisherz an diesem PC, und bei einem Anruf erscheint hier das Fenster zum Öffnen des Patienten. '
                . ($pcMoeglich ? '„Dieser Rechner ist das Telefon“: Telefonieren mit dem Headset an diesem PC oder Mac, ohne Tischtelefon. Der Rechner bekommt eine eigene Nebenstelle; das kleine Telefonfenster öffnet sich nach der Anmeldung von selbst. Mit Tischtelefon: dieses hier wählen; jede Person kann am Praxisherz-Symbol zwischen Tischtelefon und Rechner umschalten. ' : '')
                . 'Letzte Anrufer: Das Fenster hinter dem Symbol neben der Uhr zeigt, wer heute angerufen hat, mit Rückruf und Akte. Jede Person an diesem PC sieht das ohne Anmeldung – an PCs mit Publikumsverkehr besser ausschalten. '
                . 'Fenster „Anruf“: Es kommt, sobald das Telefon dieses PCs klingelt. Mit „ab Warteschlange“ kommt es schon, wenn ein Anrufer in die Warteschlange kommt, auch wenn das eigene Telefon besetzt oder abgemeldet ist. „Annehmen“ erscheint, sobald es hier klingelt.'
                . ($mitGeraet ? ' Daten prüfen an: Auf diesem Tablet oder Unterschriftenpad erscheint die Seite „Stimmen Ihre Daten?“ nach einem Klick in der Patientenkarte.' : '')
                . ($druckerTabelle !== '' ? ' ' : '')) . ($druckerTabelle !== '' ? 'Drucker: „wie für alle“ nimmt den Drucker aus Einrichtung → Drucker → Zuordnung. Steht an einem PC ein eigener Drucker, wählen Sie ihn hier; dann druckt alles, was an diesem PC beginnt, dort.' : '')) . '</div>'
            . ($bereiche || !$mitBereich ? '' : '<p class="muted">Bereiche legen Sie im Reiter <a href="/hilfe/arbeitsplatz?ansicht=bereiche">„Bereiche“</a> an.</p>')
            . '<form method="post" action="/verwaltung/arbeitsplaetze">' . $this->hidden('pc-zuordnen') . ($mitTel ? '<input type="hidden" name="anrufer_da" value="1">' : '') . ($mitGeraet ? '<input type="hidden" name="pruefgeraet_da" value="1">' : '')
            . (!$mitBereich ? '' : '<div class="tabelle-rollen"><table class="bereich-tabelle pc-tabelle"><thead><tr><th>PC</th><th>Bereich</th>' . ($mitTel ? '<th>Telefon</th><th>Letzte Anrufer</th><th>Fenster „Anruf“</th>' : '') . ($mitGeraet ? '<th>Daten prüfen an</th>' : '') . '</tr></thead><tbody>' . $zeilen . '</tbody></table></div>')
            . ($druckerTabelle === '' ? '' : ($mitBereich ? '<h3 id="pc-drucker">Drucker je PC</h3>' : '<span id="pc-drucker"></span>')) . $druckerFehler . $druckerTabelle
            . ($pcFehler !== '' && $pcWartet ? '<p class="error" role="alert">' . V::h($pcFehler) . '</p>' : '')
            . '<p><button class="primary">Speichern</button></p></form></section>';
    }

    /**
     * Drucker je PC: eine Spalte je Rolle, für die es mehr als einen Drucker gibt (oder für die ein PC schon eine Abweichung hat). Sonst leer.
     * Eigene Tabelle unter „Bereich und Telefon“, damit eine Zeile nie breiter wird als die Seite.
     * @param list<array<string,mixed>> $pcs @return array{0:string,1:string} Tabelle, Fehlermeldung
     */
    private function pcDruckerTabelle(array $pcs): array {
        $d = $this->dp();
        $je = $d->jePc();
        $rollen = array_values(array_filter(Druckplatz::ROLLEN, static fn($r) => count($d->kandidaten($r)) > 1 || array_filter($je, static fn($w) => isset($w[$r]))));
        if (!$rollen) return ['', ''];
        $alle = $d->fuerAlle();
        $zeilen = '';
        foreach ($pcs as $p) {
            $zeilen .= '<tr><td><strong>' . V::h($p['name']) . '</strong></td>';
            foreach ($rollen as $r) {
                $an = $je[$p['id']][$r] ?? '';
                $da = $d->kandidaten($r);
                $zeilen .= '<td data-t="' . Druckplatz::NAMEN[$r] . '"><select name="drucker_' . $r . '[' . V::h($p['id']) . ']" aria-label="' . Druckplatz::NAMEN[$r] . ' an ' . V::h($p['name']) . '">'
                    . '<option value="">' . V::h($alle[$r] !== '' ? $alle[$r] : 'keiner') . ' (wie für alle)</option>';
                // Der Drucker für alle steht schon in der ersten Zeile; ein zweites Mal nur, wenn er an diesem PC fest eingetragen ist.
                foreach ($da as $q) if ($q !== $alle[$r] || $q === $an) $zeilen .= '<option value="' . V::h($q) . '"' . ($q === $an ? ' selected' : '') . '>' . V::h($q) . '</option>';
                if ($an !== '' && !in_array($an, $da, true)) $zeilen .= '<option value="' . V::h($an) . '" selected>' . V::h($an) . ' – nicht mehr da</option>';
                $zeilen .= '</select></td>';
            }
            $zeilen .= '</tr>';
        }
        $kopf = implode('', array_map(static fn($r) => '<th>' . Druckplatz::NAMEN[$r] . '</th>', $rollen));
        return ['<div class="tabelle-rollen"><table class="bereich-tabelle pc-tabelle pc-drucker"><thead><tr><th>PC</th>' . $kopf . '</tr></thead><tbody>' . $zeilen . '</tbody></table></div>', $this->druckerFehlt($d, $pcs)];
    }

    /** Meldung für PCs, deren Drucker entfernt wurde: Dort scheitert der Druck, bis jemand neu wählt (nie still woanders). */
    private function druckerFehlt(Druckplatz $d, array $pcs): string {
        $da = $d->vorhandene();
        $je = $d->jePc();
        $saetze = [];
        foreach ($pcs as $p) foreach ($je[$p['id']] ?? [] as $r => $q) if (!in_array($q, $da, true)) $saetze[] = $p['name'] . ': ' . Druckplatz::NAMEN[$r] . ' „' . $q . '“';
        return $saetze ? '<p class="error">Diese Drucker gibt es nicht mehr: ' . V::h(implode('; ', $saetze)) . '. Dort wird nichts gedruckt, bis unter <a href="/hilfe/arbeitsplatz#pc-drucker">Einrichtung → Arbeitsplätze</a> ein anderer gewählt ist.</p>' : '';
    }

    /** Eingerichtete Arbeitsplätze als Liste (Entwurf B): Name, Rechner, Adresse, Stand, Version, „⋯“ mit Umbenennen und Entfernen. */
    private function arbeitsplatzListe(): string {
        $liste = $this->ap()->liste();
        if (!$liste) return '<section class="card" id="plaetze"><h2>Eingerichtete Arbeitsplätze</h2><p class="muted leerstand">Noch keiner. Oben „PC einrichten“ wählen; nach dem Ausführen des Pakets meldet sich der PC hier und wartet auf Ihre Freigabe.</p></section>';
        $o = '<section class="card mod-liste" id="plaetze">'; $neu = $this->agentVersion();
        foreach ($liste as $p) {
            $zuletzt = (int)$p['zuletzt'] > 0 ? date('d.m.Y H:i', (int)$p['zuletzt']) : '–';
            $o .= '<div class="mod-zeile platz-zeile"><span class="t-ico">' . V::icon('/hilfe/arbeitsplatz') . '</span><div><p class="mod-name">' . V::h($p['name']) . '</p><p class="muted mod-desc">' . V::h($p['rechner'])
                . ($p['zustand'] !== '' ? ' · ' . V::h($p['zustand']) : '') . '</p></div><p class="muted mod-ver">' . V::h($p['ip']) . '</p>'
                . '<span class="mod-zustand">' . ($p['online'] ? '<span class="pkt an"></span><span class="muted">verbunden</span>' : '<span class="pkt"></span><span class="muted">zuletzt ' . V::h($zuletzt) . '</span>') . '</span>'
                . '<span class="muted mod-desc">Version ' . V::h($p['version'] ?: '–') . (SicherungsWeg::alt((string)$p['version'], $neu) && $this->zu()->darf((string)$p['id']) && !$this->zu()->vonSelbst((string)$p['id']) ? ' · <a class="tag warn" href="/verwaltung/t2med?reiter=auswertung#agent-neu" title="Auf dem T2med-Server bestätigt ein Administrator die neue Version selbst.">neu ist ' . V::h($neu) . ' – so aktualisieren Sie</a>' : '') . ($p['zertifikat'] ? ' · <span class="tag ok" title="Der Agent meldet sich nur mit seinem eigenen Zertifikat an.">Zertifikat</span>' : '') . '</span>'
                . '<details class="mod-more"><summary class="icon-btn" title="Mehr" aria-label="Mehr zu ' . V::h($p['name']) . '">' . V::icon('st:mehr') . '</summary><div class="mod-menu">'
                . '<form method="post" action="/verwaltung/arbeitsplaetze">' . $this->hidden('platz-umbenennen') . '<input type="hidden" name="id" value="' . V::h($p['id']) . '">'
                . '<label class="muted">Name<input name="name" value="' . V::h($p['name']) . '" maxlength="40"></label><button class="small secondary">Umbenennen</button></form>'
                . '<form method="post" action="/verwaltung/arbeitsplaetze">' . $this->hidden('platz-entfernen') . '<input type="hidden" name="id" value="' . V::h($p['id']) . '">'
                . '<button class="mod-item danger-text" data-loeschen="Arbeitsplatz „' . V::h($p['name']) . '“ entfernen?">' . V::icon('st:papierkorb') . ' Entfernen</button></form></div></details></div>';
        }
        return $o . '</section>';
    }

    /**
     * Neue PCs, die auf die Freigabe warten (nur Admins; ohne Wartende leer): Startseite und ganz oben unter Einrichtung → Arbeitsplätze. Dort steht auch,
     * solange neue PCs ohne Rückfrage angenommen werden ($seite).
     */
    private function wartendKarte(bool $seite = false): string {
        $o = '';
        $bis = $this->ap()->annahmeBis();
        if ($bis && $seite) {
            $o = '<section class="card nf-hinweis" id="annahme">' . V::icon('warnung') . '<div><h2>Neue PCs werden ohne Rückfrage angenommen</h2><p>Noch ' . max(1, (int)ceil(($bis - time()) / 60)) . ' Minuten, bis ' . date('H:i', $bis)
                . ' Uhr. Danach wartet jeder neue PC wieder auf Ihre Freigabe.</p></div><form method="post" action="/verwaltung/arbeitsplaetze">' . $this->hidden('annahme-aus') . '<button class="secondary">Jetzt beenden</button></form></section>';
        }
        $liste = $this->ap()->wartend();
        if (!$liste) return $o;
        $zeilen = '';
        foreach ($liste as $w) {
            $knopf = fn(string $aktion, string $innen): string => '<form method="post" action="/verwaltung/arbeitsplaetze" class="inline">' . $this->hidden($aktion, ['id' => (string)$w['id']] + ($seite ? [] : ['zurueck' => 'start'])) . $innen . '</form>';
            $zeilen .= '<div class="offen-zeile"><span class="todo-dot" aria-hidden="true"></span><span><strong>' . V::h($w['rechner']) . '</strong><small>'
                . V::h($w['ip'] . ' · ' . (['windows' => 'Windows', 'macos' => 'Mac', 'linux' => 'Linux'][$w['system']] ?? '') . ' · angemeldet ' . date('d.m.Y H:i', (int)$w['erstellt'])
                    . ($w['ersetzt'] !== '' ? ' · neu eingerichtet, führt „' . $w['ersetzt'] . '“ weiter' : '')) . '</small></span><span class="offen-knoepfe">'
                . $knopf('platz-freigeben', '<button class="primary small">Freigeben</button>') . $knopf('platz-ablehnen', '<button class="danger small" data-loeschen="PC ablehnen?">Ablehnen</button>') . '</span></div>';
        }
        $n = count($liste);
        return $o . '<section class="card" id="wartend"><h2>' . ($n === 1 ? 'Ein neuer PC wartet' : $n . ' neue PCs warten') . ' auf Freigabe</h2><p>Geben Sie nur PCs frei, die gerade jemand aus der Praxis einrichtet. Der Name steht am PC im Fenster der Einrichtung.</p>'
            . $zeilen . ($bis || !$seite ? '' : $this->annahmeKnopf()) . '</section>';
    }

    private function annahmeKnopf(): string {
        return '<form method="post" action="/verwaltung/arbeitsplaetze">' . $this->hidden('annahme-an') . '<p class="row-buttons"><button class="secondary">Neue PCs 60 Minuten lang ohne Rückfrage annehmen</button></p></form>';
    }

    /** Freigeben, Ablehnen und das Zeitfenster „Mehrere PCs einrichten“ (nur Admins, aus starterAction). */
    private function annahmeAktion(Request $r, string $aktion, string $admin): Response {
        if ($aktion === 'annahme-an' || $aktion === 'annahme-aus') {
            $an = $aktion === 'annahme-an';
            $this->ap()->annahme($an);
            $this->audit->write($admin, $an ? 'arbeitsplatz-annahme-an' : 'arbeitsplatz-annahme-aus');
            $this->flash($an ? 'Neue PCs werden 60 Minuten lang ohne Rückfrage angenommen.' : 'Beendet. Neue PCs warten wieder auf Ihre Freigabe.');
            return Response::redirect('/hilfe/arbeitsplatz');
        }
        $ja = $aktion === 'platz-freigeben';
        $id = $r->field('id', 20);
        $wartete = in_array($id, array_column($this->ap()->wartend(), 'id'), true);
        $name = $ja ? $this->ap()->freigeben($id) : $this->ap()->ablehnen($id);
        if ($name === null) $this->flash('Dieser PC wartet nicht mehr. Er wurde schon freigegeben oder abgelehnt, oder er hat sich neu angemeldet.');
        elseif (!$wartete) $this->flash('„' . $name . '“ ist schon freigegeben.');
        else {
            $this->audit->write($admin, $ja ? 'arbeitsplatz-freigegeben' : 'arbeitsplatz-abgelehnt', $name);
            $this->flash($ja ? '„' . $name . '“ ist freigegeben. Der PC macht innerhalb einer Minute von selbst weiter.' : '„' . $name . '“ ist abgelehnt und bekommt keinen Zugang.');
        }
        return Response::redirect($r->field('zurueck', 10) === 'start' ? '/' : '/hilfe/arbeitsplatz');
    }

    private function starterPage(?string $error = null, ?string $notice = null): Response {
        return $this->workstationHelp($error, $notice);
    }

    private function starterAction(Request $r, string $admin): Response {
        $aktion = $r->field('aktion');
        if (in_array($aktion, ['notruf-einrichten', 'notruf-an', 'notruf-aus', 'notruf-raeume', 'notruf-probe'], true)) return $this->notrufEinstellung($r, $aktion, $admin);
        if (in_array($aktion, ['platz-freigeben', 'platz-ablehnen', 'annahme-an', 'annahme-aus'], true)) return $this->annahmeAktion($r, $aktion, $admin);
        if (in_array($aktion, ['bereich-speichern', 'bereich-loeschen', 'pc-zuordnen'], true)) {
            $be = $this->bereiche();
            $zurueck = '/hilfe/arbeitsplatz?ansicht=bereiche';
            try {
                if ($aktion === 'bereich-speichern') {
                    $id = $be->speichern((int)$r->field('id', 10), $r->field('name', 200), (int)$r->field('farbe', 3));
                    $this->flash('Bereich gespeichert.');
                    return Response::redirect($zurueck . '#b-' . $id);
                }
                if ($aktion === 'bereich-loeschen') {
                    $name = $be->loeschen((int)$r->field('id', 10));
                    $this->audit->write($admin, 'bereich-geloescht', $name);
                    $this->flash('Bereich „' . $name . '“ gelöscht.');
                    return Response::redirect($zurueck);
                }
                $pcs = array_values(array_filter((array)($r->post['pc'] ?? []), 'is_string'));
                $pcs = array_values(array_intersect($pcs, array_column($this->ap()->liste(), 'id')));
                if ($r->field('anrufer_da', 1) === '1') {
                    $be->anruferSetzen($pcs, array_values(array_filter((array)($r->post['anrufer'] ?? []), 'is_string')));
                    $be->abWarteschlangeSetzen($pcs, array_values(array_filter((array)($r->post['warteschlange'] ?? []), 'is_string')));
                }
                $be->zuordnen($pcs, array_map('strval', array_filter((array)($r->post['bereich'] ?? []), 'is_string')),
                    array_map('strval', array_filter((array)($r->post['telefon'] ?? []), 'is_string')));
                $dr = [];
                foreach (Druckplatz::ROLLEN as $rolle) if (is_array($r->post['drucker_' . $rolle] ?? null)) $dr[$rolle] = $r->post['drucker_' . $rolle];
                if ($dr) $this->dp()->setzen($pcs, $dr);
                $this->druckerMelden();
                if ($r->field('pruefgeraet_da', 1) === '1') $be->pruefgeraetSetzen($pcs, array_filter((array)($r->post['pruefgeraet'] ?? []), 'is_string'));
                $this->flash('Zuordnung je PC gespeichert.');
                return Response::redirect('/hilfe/arbeitsplatz#zuordnung');
            } catch (\InvalidArgumentException $e) {
                throw new Problem($e->getMessage(), 422);
            }
        }
        if ($aktion === 'platz-umbenennen' || $aktion === 'platz-entfernen') {
            $p = $this->ap()->holen($r->field('id', 20)) ?? throw new Problem('Arbeitsplatz nicht gefunden.', 404);
            if ($aktion === 'platz-umbenennen') {
                $this->ap()->umbenennen($p['id'], $r->field('name', 60));
                $this->flash('Arbeitsplatz umbenannt.');
            } else {
                $this->ap()->entfernen($p['id']);
                $this->bereiche()->pcEntfernt($p['id']);
                $this->dp()->pcEntfernt($p['id']);
                $this->audit->write($admin, 'arbeitsplatz-entfernt', $p['name']);
                $this->flash('Arbeitsplatz „' . $p['name'] . '“ entfernt. Sein Agent hat keinen Zugang mehr; zum erneuten Einrichten das Paket auf dem PC ausführen.');
            }
            $this->druckerMelden();
            return Response::redirect('/hilfe/arbeitsplatz#plaetze');
        }
        if ($aktion !== 'erneuern') throw new Problem('Unbekannte Aktion.', 400);
        if ($r->field('bestaetigt', 1) !== '1') throw new Problem('Bitte das Erneuern des Schlüssels ausdrücklich bestätigen.', 422);
        $this->st()->renew();
        $this->audit->write($admin, 'starter-schluessel-erneuert', '');
        $this->flash('Neuer Starter-Schlüssel erzeugt. Die Pakete bitte neu laden und die Arbeitsplätze neu einrichten.');
        return Response::redirect('/hilfe/arbeitsplatz#paket');
    }

    /** Kasten „Einträge in T2med“: je Modul mit Startkontext die Adresse. */
    /**
     * Anmeldung ohne Aufruf aus der Akte (OAuth Device Flow nach dem Integrationsleitfaden von T2med, Abschnitt 1a): vorbereitet,
     * standardmäßig zugeklappt. Erst nutzen, wenn T2med die Erweiterung in der Anlage 2 freigegeben hat.
     */
    /**
     * Reiter „Zugang je Modul“ (Entscheidung des Nutzers 21.12.2026): die einzige Stelle, an der geschaltet wird, wie ein Modul mit T2med
     * spricht – drei unabhängige Haken: GDT, FHIR mit Aufruf aus der Akte, Device Flow ohne Aufruf (nur mit Datum der Freigabe).
     * Jede Zeile hat den Anker „zugang-<modul>“; die Module verweisen dorthin.
     */
    private function t2medZugangTeil(array $st): string {
        $module = T2medZugang::module($this->modules);
        $o = '<h2>Zugang je Modul</h2>' . V::quellen(['fhir', 'gdt'], 'Wege') . '<p class="muted hilfe-zeile">Hier legen Sie für jedes Modul fest, wie es mit T2med spricht.'
            . V::hilfe('Jeder Haken gilt für sich. GDT: Dateien über den Praxisherz-Agent am PC, ohne Freigabe; das ist ab Werk an. FHIR mit Aufruf: Klick auf den Eintrag „Praxisherz“, den T2med anlegt, erst nach der Freigabe durch T2med. '
            . 'Device Flow: Das Modul schreibt auch in die Akte, wenn sie nicht geöffnet ist – nur mit dem Datum, an dem T2med ihn für genau dieses Modul freigegeben hat. '
            . 'Zurück in die Akte geht es über FHIR, solange der Aufruf gilt (4 Stunden), sonst über den Device Flow, sonst als GDT-Datei. '
            . 'Weiß Praxisherz nicht, ob T2med schon gespeichert hat, wechselt es den Weg nicht von selbst, damit nichts doppelt in der Akte steht.') . '</p>';
        $api = $st['t2med_api'];
        if (!$api) $o .= '<p class="notice">FHIR und Device Flow sind gesperrt, bis T2med sie für Praxisherz freigegeben hat. GDT können Sie frei wählen. <a href="/verwaltung/t2med#t2med-api">Code eingeben</a></p>';
        if (!$module) return $o . '<p class="leerstand">Kein installiertes Modul nutzt T2med. ' . V::ziel('module') . '</p>';
        $stand = $st['t2med_zugang'] ?? [];
        $geraetDa = (bool)($st['t2med_geraet']['verbunden'] ?? false);
        $zeilen = '';
        $ohneAnmeldung = false;
        $mitKlick = array_column($this->modules->starters(), 'modul');
        foreach ($module as $mid => $name) {
            $z = T2medZugang::von($stand, $mid);
            $klick = in_array($mid, $mitKlick, true);
            $roh = is_array($stand[$mid] ?? null) ? $stand[$mid] : [];
            $id = V::h($mid);
            $haken = static fn(string $feld, bool $an, string $was): string => '<label class="inline t2-stufe' . (($grau = !$api && $feld !== 'gdt') ? ' api-grau" title="Gesperrt bis zur Freigabe durch T2med' : '') . '"><input type="checkbox" name="' . $feld . '_' . $id . '" value="1"' . ($an ? ' checked' : '') . ($grau ? ' disabled' : '')
                . ' aria-label="' . V::h($name . ': ' . $was) . '"> <span class="an">An</span><span class="aus">Aus</span></label>';
            // Das Datumsfeld erscheint erst mit gesetztem Haken (CSS :has, kein Skript); der Wert bleibt im Formular.
            $ohne = '<span class="t2-ohne">' . $haken('ohne', ($roh['ohne'] ?? false) === true, 'Device Flow ohne Aufruf')
                . '<label class="small t2-freigabe"><span>Freigabe am</span> <input title="Tag, an dem T2med den Device Flow für dieses Modul freigegeben hat" type="date" name="freigabe_' . $id . '" value="' . V::h((string)($roh['freigabe'] ?? '')) . '"></label></span>';
            $teile = ['<span class="small">' . V::h(T2medZugang::zustand($z, $klick, $hin = T2medZugang::nurHin($this->modules, $mid))) . '</span>'];
            if (!$klick) $teile[] = '<span class="small muted">Dieses Modul wird nicht aus T2med geöffnet.</span>';
            if ($klick && !$z['gdt'] && !$z['aufruf'] && !in_array($mid, T2medZugang::AUS, true)) $teile[] = '<span class="tag warn">Kein Aufruf per Klick aus T2med</span>' . ($api ? '' : ' <span class="small">Bitte GDT einschalten.</span>');
            if ($z['gdt']) {
                $dateien = '';
                foreach (T2medZugang::geraete($this->modules, $mid) as $g) {
                    $k = T2medZugang::kennungen($g['aktion']);
                    $dateien .= '<li><a href="/verwaltung/t2med/gdt/' . V::h($g['aktion']) . '.json" download>' . V::h($g['name']) . '</a> <span class="t2-datei">' . V::h($k['gdt_id'] . ' · ' . $k['auftrag'] . ' / ' . $k['ergebnis']) . '</span></li>';
                }
                $teile[] = '<span class="small">Gerätedatei für T2med:</span><ul class="small">' . $dateien . '</ul>';
            }
            if ($z['ohne']) {
                $teile[] = '<span class="tag ok">Device Flow, frei seit ' . V::h(date('d.m.Y', (int)strtotime((string)$roh['freigabe']))) . '</span>';
                if (!$geraetDa) { $ohneAnmeldung = true; $teile[] = '<span class="tag warn">Anmeldung bei T2med fehlt</span> ' . V::ziel('t2med-geraet'); }
            }
            $zeilen .= '<tr id="zugang-' . $id . '"><td><strong>' . V::h($name) . '</strong></td><td data-t="GDT">' . $haken('gdt', $z['gdt'], 'GDT') . '</td><td data-t="FHIR mit Aufruf">' . ($klick ? $haken('fhir', $z['aufruf'], 'FHIR mit Aufruf aus der Akte') : '<span class="muted" aria-hidden="true">–</span>')
                . '</td><td data-t="Device Flow">' . ($hin ? '<span class="muted" aria-hidden="true">–</span>' : $ohne) . '</td><td data-t="Zustand">' . implode(' ', $teile) . '</td></tr>';
        }
        $gdtModule = array_filter(array_keys($module), fn($mid) => T2medZugang::von($stand, $mid)['gdt']);
        $o .= '<form method="post" action="/verwaltung/verbindungen">' . $this->hidden('t2med-zugang', ['zurueck' => 'zugang'] + ($api ? [] : ['grau' => '1']))
            . '<div class="tabelle-rollen"><table class="t2-zugang"><thead><tr><th>Modul</th><th>GDT<br><small>ohne Freigabe</small></th><th>FHIR mit Aufruf<br><small>nach Freigabe, auch neben GDT</small></th><th>Device Flow<br><small>nur mit Freigabe</small></th><th>Zustand</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
            . '<p class="row-buttons"><button class="primary">Speichern</button>'
            . ($gdtModule ? ' <a class="button secondary mit-icon" href="/verwaltung/t2med/gdt/alle.zip" download>' . V::icon('herunter') . 'Alle Gerätedateien (ZIP)</a>' : '') . '</p></form>'
            . '<details class="how"><summary>Was geht womit?</summary><div class="tabelle-rollen"><table><thead><tr><th></th><th>GDT</th><th>FHIR mit Aufruf</th><th>Device Flow</th></tr></thead><tbody>'
            . '<tr><td>Patient aus der geöffneten Akte übernehmen</td><td>ja (Auftrag als GDT-Datei, Satzart 6302)</td><td>ja (Aufruf aus T2med)</td><td>nein</td></tr>'
            . '<tr><td>Reihenfolge beim Zurückschreiben</td><td>zuletzt, als Ersatz</td><td>zuerst, bis 4 Stunden nach dem Aufruf</td><td>danach</td></tr>'
            . '<tr><td>Dokument (PDF) in die Akte</td><td>ja (als Anhang am Ergebnis, Satzart 6310)</td><td>ja</td><td>ja</td></tr>'
            . '<tr><td>Eintrag in die Karteikarte</td><td>ja, als Befundtext des Geräts</td><td>ja, mit Kürzel</td><td>ja, mit Kürzel</td></tr>'
            . '<tr><td>Telefon und E-Mail in T2med ändern</td><td>nein (nur lesen; das Modul sagt, was offen bleibt)</td><td>ja</td><td>ja</td></tr>'
            . '<tr><td>Diagnosen</td><td>nur im Text</td><td>ja</td><td>ja</td></tr>'
            . '<tr><td>Ohne geöffnete Akte ablegen</td><td>ja, nach Patientennummer</td><td>nein, nur bis 4 Stunden nach dem Aufruf</td><td>ja, nur mit Freigabe durch T2med</td></tr></tbody></table></div></details>'
            . '<details class="how"><summary>GDT-Gerät in T2med anlegen</summary><ol class="steps">'
            . '<li>Oben beim Modul „GDT“ einschalten, speichern und die Gerätedatei(en) herunterladen.</li>'
            . '<li>In T2med „Externe Aufträge“ → „Geräteverwaltung“ öffnen (Administratorrechte) und die Datei importieren. Name, GDT-IDs, Kürzel und Dateinamen sind schon eingetragen; Austauschordner ist <code>' . V::h(T2medZugang::ORDNER) . '</code>.</li>'
            . '<li>Prüfen, dass auf dem PC der Praxisherz-Agent läuft (<a href="/hilfe/arbeitsplatz#plaetze">Arbeitsplätze ansehen</a>, Agent ab 2.10.1) und dort jemand angemeldet ist: Das Symbol in der Taskleiste liest den Auftrag von T2med und öffnet das Modul im Browser.</li>'
            . '<li>In T2med in der Akte das Gerät aufrufen. Praxisherz öffnet das Modul mit dem Patienten; was das Modul danach in die Akte gibt, kommt als Ergebnis des Geräts zurück (Befundtext, PDF als Anhang).</li></ol>'
            . '<p class="muted small">Ergebnisse gehen an den PC, von dem der Auftrag kam; ohne Auftrag (z. B. Dokumente, Fragebogen von unterwegs) an den PC, an dem Sie arbeiten oder der Vorgang angelegt wurde. '
            . 'Hat T2med das vorige Ergebnis noch nicht übernommen, wartet das nächste (höchstens einen Tag).</p></details>';
        V::$status['Zugang je Modul'] = [!$ohneAnmeldung, count($module) . ' Module', 'Anmeldung fehlt'];
        return $o;
    }

    /** Reiter GDT: Gerätedateien aller Module mit GDT zum Herunterladen (Wunsch des Nutzers 19.12.2026). */
    private function t2medGdtDownloads(array $st): string {
        $stand = $st['t2med_zugang'] ?? [];
        $zeilen = '';
        foreach (T2medZugang::module($this->modules) as $mid => $name) {
            if (!T2medZugang::von($stand, $mid)['gdt']) continue;
            foreach (T2medZugang::geraete($this->modules, $mid) as $g) {
                $k = T2medZugang::kennungen($g['aktion']);
                $zeilen .= '<tr><td>' . V::h($name) . '</td><td>' . V::h($g['name']) . '</td><td data-t="GDT-ID"><span class="t2-datei">' . V::h($k['gdt_id']) . '</span></td><td data-t="Auftrag / Ergebnis"><span class="t2-datei">' . V::h($k['auftrag'] . ' / ' . $k['ergebnis']) . '</span></td>'
                    . '<td><a class="ib" href="/verwaltung/t2med/gdt/' . V::h($g['aktion']) . '.json" download title="Gerätedatei herunterladen" aria-label="Gerätedatei ' . V::h($g['name']) . ' herunterladen">' . V::icon('herunter') . '</a></td></tr>';
            }
        }
        $o = '<h2 id="gdt-dateien">' . V::heading('Gerätedateien für T2med') . '</h2>' . V::quellen('gdt', 'Weg');
        if ($zeilen === '') return $o . '<p class="leerstand">Noch kein Modul nutzt GDT. Schalten Sie GDT je Modul ein im Reiter <a href="/verwaltung/t2med?reiter=zugang">Zugang je Modul</a>; danach stehen die Gerätedateien hier.</p>';
        return $o . '<p>Jede Datei in T2med unter „Externe Aufträge“ → „Geräteverwaltung“ importieren (Administratorrechte). Name, GDT-IDs, Kürzel und Dateinamen sind schon eingetragen; Austauschordner ist <code>' . V::h(T2medZugang::ORDNER) . '</code>.</p>'
            . '<div class="tabelle-rollen"><table class="t2-karten"><thead><tr><th>Modul</th><th>Gerät</th><th>GDT-ID</th><th>Auftrag / Ergebnis</th><th></th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
            . '<p><a class="button mit-icon" href="/verwaltung/t2med/gdt/alle.zip" download>' . V::icon('herunter') . 'Alle Gerätedateien (ZIP)</a></p>';
    }

    /** Gerätedatei eines Moduls (bzw. eines Einstiegs) zum Import in T2med. */
    private function t2medGdtDatei(string $aktion, string $admin): Response {
        $g = T2medZugang::geraet($this->modules, $aktion);
        if (!$g) return Response::html(V::page('T2med', V::error('Dieses Gerät gibt es nicht.'), $this->nav()), 404);
        $this->audit->write($admin, 't2med-gdt-geraet', $aktion);
        $json = (string)json_encode(T2medZugang::geraetDatei($g), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return (new Response(200, $json . "\n", [['Content-Type', 'application/json; charset=utf-8']]))
            ->with('Content-Disposition', 'attachment; filename="' . T2medZugang::dateiname($g) . '"')->with('Cache-Control', 'no-store');
    }

    /** Alle Gerätedateien der Module mit GDT als ZIP. */
    private function t2medGdtAlle(string $admin): Response {
        $stand = $this->connections ? $this->connections->status()['t2med_zugang'] : [];
        $files = [];
        foreach (T2medZugang::module($this->modules) as $mid => $_) {
            if (!T2medZugang::von($stand, $mid)['gdt']) continue;
            foreach (T2medZugang::geraete($this->modules, $mid) as $g) {
                $files[T2medZugang::dateiname($g)] = ['data' => (string)json_encode(T2medZugang::geraetDatei($g), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"];
            }
        }
        if (!$files) return Response::html(V::page('T2med', V::error('Noch kein Modul benutzt GDT. Bitte zuerst bei einem Modul einschalten (Einrichtung → T2med → Zugang je Modul).'), $this->nav()), 404);
        $this->audit->write($admin, 't2med-gdt-geraet', 'alle (' . count($files) . ')');
        $out = '';
        Starter::zip($files, function (string $b) use (&$out) { $out .= $b; });
        return (new Response(200, $out, [['Content-Type', 'application/zip']]))
            ->with('Content-Disposition', 'attachment; filename="Praxisherz-GDT-Geraete.zip"')->with('Cache-Control', 'no-store');
    }

    private function t2medGeraetTeil(array $st, array $zurueck): string {
        $g = $st['t2med_geraet'] ?? null;
        $vorgang = is_array($g['vorgang'] ?? null) ? $g['vorgang'] : null;
        $verbunden = (bool)($g['verbunden'] ?? false);
        $knopf = fn(string $schritt, string $text, string $klasse = '') => '<form method="post" action="/verwaltung/verbindungen" class="inline">'
            . $this->hidden('t2med-geraet-schritt', ['schritt' => $schritt] + $zurueck) . '<button' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '>' . V::h($text) . '</button></form> ';
        $zustand = !$g ? '<span class="tag">nicht eingerichtet</span>'
            : ($verbunden ? '<span class="tag ok">angemeldet seit ' . V::h(date('d.m.Y H:i', (int)$g['seit'])) . '</span>'
            : ($vorgang ? '<span class="tag warn">wartet auf Bestätigung</span>' : '<span class="tag warn">nicht angemeldet</span>'));
        $o = '<details class="fold"' . ($vorgang ? ' open' : '') . ' id="t2med-geraet"><summary><strong>Anmeldung ohne Aufruf aus der Akte (Device Flow)</strong> ' . $zustand . '</summary>'
            . V::quellen('fhir') . '<p class="notice">Vorbereitet für eine spätere Freigabe durch T2med. Bitte erst nutzen, wenn T2med diese Anmeldung für Praxisherz freigegeben hat; zum Ausprobieren nur mit einer Testumgebung.</p>'
            . '<p>Damit kann Praxisherz auch ohne Klick in der Akte auf T2med zugreifen, z. B. um einen ausgefüllten Fragebogen später abzulegen. Die Praxis bestätigt die Anmeldung einmal in T2med; danach erneuert Praxisherz den Zugang selbst. '
            . 'Für jeden solchen Eintrag sucht Praxisherz den Patienten nach Name und Geburtsdatum, nimmt ihn nur bei genau einem Treffer mit derselben Patientennummer und legt dann einen Kontext an (Arzt aus der LANR, Betriebsstätte aus der BSNR). '
            . 'Welche Module das dürfen, legen Sie unter Einrichtung → T2med → Zugang je Modul fest (nur mit Datum der Freigabe). Nur diese Module bekommen ein kurzlebiges Zugangstoken; Client-Secret und Refresh-Token bleiben verschlüsselt in der Basis.</p>'
            . (trim((string)($st['t2med']['base_url'] ?? '')) === '' ? '<p class="error">Zuerst fehlt die Adresse des FHIR-Servers. ' . V::ziel('t2med-adresse') . '</p>' : '')
            . '<ol class="steps"><li>In T2med unter <strong>„Drittanbieter-Zugriffe verwalten“</strong> den Zugang für Praxisherz anlegen. Das <strong>Client-Secret</strong> zeigt T2med dabei nur einmal an: gleich kopieren.</li>'
            . '<li>Client-ID und Client-Secret unten eintragen und speichern.</li><li><strong>„Anmelden“</strong> klicken und die angezeigte Adresse im Browser öffnen.</li>'
            . '<li>Dort einmal mit den <strong>Benutzerdaten aus T2med</strong> anmelden (Benutzername und Passwort wie im T2med-Client), dann den Code eingeben und den Zugriff bestätigen.</li></ol>'
            . '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $this->hidden('t2med-geraet', $zurueck)
            . V::input('client_id', 'Client-ID (aus der Drittanbieter-Definition in T2med)', 'text', (string)($g['client_id'] ?? ''), 'maxlength="200" autocomplete="off" required')
            . V::input('client_secret', 'Client-Secret', 'password', '', 'maxlength="500" autocomplete="new-password" placeholder="' . V::h(($g['secret_gesetzt'] ?? false) ? 'gespeichert – leer lassen für unverändert' : '') . '"')
            . V::checkbox('client_secret_entfernen', '1', 'Gespeichertes Client-Secret entfernen', false)
            . V::input('auth_url', 'Adresse des Anmeldeservers (leer = wie FHIR-Adresse, Port 16596)', 'url', (string)($g['auth_url'] ?? ''), 'placeholder="https://t2med-server:16596"')
            . V::input('lanr', 'LANR des Arztes für Einträge ohne Aufruf aus der Akte', 'text', (string)($g['lanr'] ?? ''), 'id="t2-lanr" inputmode="numeric" pattern="[0-9]{9}" maxlength="9"')
            . V::input('bsnr', 'BSNR der Betriebsstätte (nur nötig, wenn der Arzt in mehreren arbeitet)', 'text', (string)($g['bsnr'] ?? ''), 'id="t2-bsnr" inputmode="numeric" pattern="[0-9]{9}" maxlength="9"')
            . '<button>Speichern</button></form>';
        if ($g) {
            if ($vorgang) {
                $o .= '<div class="box wide"><h4>In T2med bestätigen</h4><p>Die Seite fragt zuerst nach den Benutzerdaten aus T2med (wie im T2med-Client); danach den Code eingeben und bestätigen.</p><p>Adresse öffnen: <a href="' . V::h((string)$vorgang['uri']) . '" target="_blank" rel="noopener noreferrer">' . V::h((string)$vorgang['uri']) . '</a></p>'
                    . '<p>Code: <strong class="secret">' . V::h((string)$vorgang['user_code']) . '</strong> · gültig bis ' . V::h(date('H:i', (int)$vorgang['bis'])) . ' Uhr</p>'
                    . $knopf('pruefen', 'Ich habe bestätigt – jetzt prüfen') . '<p class="muted small">Praxisherz fragt außerdem jede Minute selbst nach.</p></div>';
            }
            $kand = (string)($st['zertifikate']['t2med_geraet']['fingerprint'] ?? '');
            $zform = fn(string $fp, string $text) => '<form method="post" action="/verwaltung/verbindungen" class="inline">'
                . $this->hidden('t2med-geraet-zertifikat', ($fp !== '' ? ['fingerprint' => $fp] : []) + $zurueck) . '<button>' . V::h($text) . '</button></form> ';
            $o .= '<h4>Zertifikat des Anmeldeservers</h4><p>' . (($g['zertifikat'] ?? '') !== '' ? 'Fest hinterlegt: SHA-256 <code>' . V::h((string)$g['zertifikat']) . '</code>'
                : 'Wie bei der FHIR-Verbindung. Hat der Anmeldeserver ein eigenes Zertifikat, hier abrufen, prüfen und übernehmen.') . '</p>'
                . $zform('', 'Zertifikat des Anmeldeservers abrufen')
                . ($kand !== '' ? '<div class="box"><p>Abgerufen: SHA-256 <code>' . V::h($kand) . '</code>. Nur übernehmen, wenn der Fingerabdruck mit dem Zertifikat des Anmeldeservers übereinstimmt '
                    . '(z. B. im Browser die Adresse des Anmeldeservers öffnen und „Zertifikat anzeigen“).</p>' . $zform($kand, 'Übernehmen und fest hinterlegen') . '</div>' : '');
            if (($g['fehler'] ?? '') !== '') $o .= '<p class="error">' . V::h((string)$g['fehler']) . '</p>';
            $o .= '<p>' . (($g['secret_gesetzt'] ?? false) ? $knopf('starten', $verbunden ? 'Neu anmelden' : 'Anmelden') : '')
                . ($verbunden || $vorgang ? $knopf('trennen', 'Anmeldung beenden', 'secondary') : '') . $knopf('entfernen', 'Einstellungen entfernen', 'danger') . '</p>';
        }
        return $o . '</details>';
    }

    private function t2medAufrufe(): string {
        $list = $this->modules->starters();
        $out = '<div class="box wide" id="t2med">';
        if (!$list) return $out . '<p class="muted">Kein installiertes Modul wird aus T2med aufgerufen.</p></div>';
        $rows = '';
        foreach ($list as $s) $rows .= '<tr><td>' . V::h($this->modules->name($s['modul'])) . '</td><td>' . V::h($s['label']) . '</td><td data-t="Aktion"><span class="t2-datei">' . V::h($s['aktion']) . '</span></td><td data-t="Deep Link"><span class="t2-datei">'
            . V::h(Starter::adresse($s['aktion'])) . '</span></td></tr>';
        return $out . '<p>Praxisherz ist in T2med <strong>ein</strong> Produkt mit einem Eintrag. Deep Link der Drittanbieter-Stammdatei (öffnet die Startseite von Praxisherz):</p>'
            . '<p><code class="secret">' . V::h(Starter::adresse()) . '</code></p>'
            . '<p>Die Einstiege in einzelne Funktionen sind zusätzliche Deep Links derselben Adresse mit dem Parameter <code>aktion</code>. T2med legt sie in der Drittanbieter-Verwaltung an; sie erscheinen in der Funktionsleiste.</p>'
            . '<table class="t2-karten"><thead><tr><th>Modul</th><th>Bezeichnung</th><th>Aktion</th><th>Deep Link</th></tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p class="muted small">Anleitung mit Bildern für die Kasse: Kasse → Einstellungen → T2med.</p></div>';
    }

    public const SETUP_DATEI = 'Praxisherz-Setup.exe';
    private const SETUP_PROGRAMM = 'praxisherz-starter-windows-amd64.exe';

    /** Selbstentpackendes Setup für Windows: Starterprogramm mit angehängtem Paket (ZIP); per Doppelklick richtet es den PC ein. */
    private function starterSetup(string $admin): Response {
        $exe = $this->clientDist() . '/' . self::SETUP_PROGRAMM;
        if (!is_file($exe)) return Response::html(V::page('Arbeitsplätze einrichten', V::error('Auf dem Server liegen keine Starterprogramme für Windows. Bitte das ZIP-Paket nehmen.'), $this->nav()), 404);
        $files = $this->st()->files('windows', $this->starterKontexte(), $this->serverUrl(), $this->starterDrucker(), $this->serverIps(), (string)($_SERVER['SERVER_ADDR'] ?? ''));
        $out = (string)file_get_contents($exe);
        Starter::zip($files, function (string $b) use (&$out) { $out .= $b; });
        $this->audit->write($admin, 'starter-paket-geladen', 'windows-setup');
        return (new Response(200, $out, [['Content-Type', 'application/vnd.microsoft.portable-executable']]))
            ->with('Content-Disposition', 'attachment; filename="' . self::SETUP_DATEI . '"')->with('Cache-Control', 'no-store');
    }

    private function starterPaket(string $system, string $admin): Response {
        $files = $this->st()->files($system, $this->starterKontexte(), $this->serverUrl(), $this->starterDrucker(), $this->serverIps(), (string)($_SERVER['SERVER_ADDR'] ?? ''));
        $out = '';
        Starter::zip($files, function (string $b) use (&$out) { $out .= $b; });
        $this->audit->write($admin, 'starter-paket-geladen', $system);
        return (new Response(200, $out, [['Content-Type', 'application/zip']]))
            ->with('Content-Disposition', 'attachment; filename="' . Starter::filename($system) . '"')->with('Cache-Control', 'no-store');
    }

    /** Bereich der Druckerseite, zu dem eine Aktion gehört (für Rückkehr und Fehlermeldung). */
    private const DRUCKER_BEREICH = ['abgleichen' => 'virtuell', 'freigabe' => 'virtuell', 'rollen' => 'zuordnung', 'abbrechen' => 'auftraege', 'alle-abbrechen' => 'auftraege'];

    /** Drucker (Entwurf A, 28.11.2026): Reiter Drucker | Virtuelle Drucker | Zuordnung | Aufträge, Drehpfeil = Drucker suchen (`?bereich=`). */
    private function printersPage(?string $error = null, ?string $bereich = null): Response {
        $st = $this->pr()->status();
        $busy = $st['pending'];
        $dis = $busy ? ' disabled' : '';
        $bereiche = ['drucker' => ['Drucker', '/verwaltung/drucker'], 'virtuell' => ['Virtuelle Drucker', 'st:wolke'], 'zuordnung' => ['Zuordnung', 'st:link'], 'auftraege' => ['Aufträge', 'st:liste']];
        $bereich ??= (string)($this->req?->query['bereich'] ?? '');
        if (!isset($bereiche[$bereich])) $bereich = 'drucker';
        $werkzeuge = '';
        foreach ($bereiche as $id => [$text, $icon]) {
            $werkzeuge .= V::reiter('/verwaltung/drucker' . ($id === 'drucker' ? '' : '?bereich=' . $id), $text, $icon, $id === $bereich, $id === 'auftraege' ? count($st['jobs']) : 0);
        }
        $werkzeuge .= V::drehpfeil('/verwaltung/drucker', 'suchen', 'Netzwerk und USB nach Druckern durchsuchen', V::csrf($this->session['csrf']), $busy);
        $body = V::error($error) . ($st['last'] ? '<p class="' . (($st['last']['ok'] ?? false) ? 'notice' : 'error') . '">' . V::h((string)($st['last']['meldung'] ?? '')) . '</p>' : '')
            . ($busy ? '<p class="notice">Vorgang läuft …</p>' : '') . ($st['error'] !== '' ? '<p class="error">' . V::h($st['error']) . '</p>' : '')
            . (!$st['service'] ? '<p class="error">Der Druckerdienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>' : '');
        $host = $this->printerHost();
        $fold = fn(string $id, string $titel, string $inhalt, bool $offen = false) => '<details class="fold" id="' . $id . '"' . ($offen ? ' open' : '') . '><summary><h2>' . V::h($titel) . '</h2></summary>' . $inhalt . '</details>';
        $dp = $this->dp();
        $pcs = $this->ap()->liste();
        $namen = array_column($pcs, 'name', 'id');
        $unterscheidet = $dp->gibtWahl();   // sonst bleibt die Seite wie für kleine Praxen
        if ($bereich === 'drucker') {
            $body .= $this->druckerFehlt($dp, $pcs);
            $zeilen = '';
            foreach ($st['queues'] as $q) {
                if ($q['modul'] !== '') continue;
                $nutzung = $unterscheidet ? $dp->nutzung((string)$q['name'], $namen) : [];
                $menu = '<form method="post" action="/verwaltung/drucker">' . $this->hidden('testseite', ['name' => $q['name']]) . '<button class="mod-item"' . $dis . '>' . V::icon('/verwaltung/drucker') . ' Testseite</button></form>'
                    . ($q['managed'] ? '<form method="post" action="/verwaltung/drucker">' . $this->hidden('entfernen', ['name' => $q['name']]) . '<button class="mod-item danger-text" data-loeschen="Drucker „' . V::h($q['name']) . '“ entfernen?"' . ($nutzung ? ' title="Hier drucken: ' . V::h(implode('; ', $nutzung)) . '"' : '') . $dis . '>' . V::icon('st:papierkorb') . ' Entfernen</button></form>' : '');
                $zeilen .= '<div class="mod-zeile"><span class="t-ico">' . V::icon('/verwaltung/drucker') . '</span><div><p class="mod-name">' . V::h($q['name']) . '</p><p class="muted mod-desc">' . V::h($q['description']) . '</p>'
                    . ($nutzung ? '<p class="mod-desc dr-nutzung">' . implode('<br>', array_map([V::class, 'h'], $nutzung)) . '</p>' : ($unterscheidet ? '<p class="muted mod-desc dr-nutzung">wird noch von keinem PC benutzt – <a href="/hilfe/arbeitsplatz#pc-drucker">beim PC wählen</a></p>' : '')) . '</div>'
                    . '<p class="muted mod-ver">' . V::h($q['address']) . '</p><span class="mod-zustand"><span class="pkt' . ($q['state'] === 'bereit' ? ' an' : '') . '"></span><span class="muted">' . V::h($q['state']) . '</span></span>'
                    . '<span class="muted mod-desc">' . ($q['managed'] ? 'von Praxisherz' : 'fremd') . '</span>'
                    . '<details class="mod-more"><summary class="icon-btn" title="Mehr" aria-label="Mehr zu ' . V::h($q['name']) . '">' . V::icon('st:mehr') . '</summary><div class="mod-menu">' . $menu . '</div></details></div>';
            }
            $neu = $error !== null || ($this->req?->query['neu'] ?? '') === '1';
            $kopf = '<div class="kartenkopf"><h2>Drucker der Praxis</h2>' . V::hilfe('Echte Drucker und Bondrucker, die in der Praxis stehen. Einmal hier eingerichtet, können alle Module sie nutzen; sie brauchen keine Freigabe. Zweiter Anmeldeplatz mit eigenem Drucker? Auch ihn hier hinzufügen, danach unter Einrichtung → Arbeitsplätze beim PC wählen.')
                . self::plus('/verwaltung/drucker?neu=1#neu', 'Drucker hinzufügen') . '</div>';
            $body .= '<section class="card mod-liste dr-liste">' . $kopf . ($zeilen !== '' ? $zeilen : '<p class="muted leerstand">Noch keine Drucker. Mit dem „+“ einen Drucker suchen oder von Hand eintragen.</p>') . '</section>';
            $found = '';
            foreach ($st['found'] as $f) {
                $found .= '<tr><td>' . V::h($f['name']) . '</td><td>' . V::h($f['connection']) . '</td><td><form method="post" action="/verwaltung/drucker" class="inline">'
                    . $this->hidden('anlegen', ['adresse' => $f['uri']]) . '<select name="art">'
                    . implode('', array_map(fn($k, $l) => '<option value="' . V::h($k) . '"' . ($f['kind'] === $k ? ' selected' : '') . '>' . V::h($l) . '</option>', array_keys(Printers::KINDS), Printers::KINDS))
                    . '</select> <input name="name" type="text" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9_\-]*" placeholder="Name (leer = Vorschlag)" aria-label="Name"> <button class="secondary"' . $dis . '>Anlegen</button></form></td></tr>';
            }
            $kinds = implode('', array_map(fn($k, $l) => '<option value="' . V::h($k) . '">' . V::h($l) . '</option>', array_keys(Printers::KINDS), Printers::KINDS));
            // „+“ (19.12.2026): Suchen und Eintragen von Hand stehen nur nach dem Klick auf das „+“ (oder nach einer Suche) da, nicht dauernd aufgeklappt.
            if ($neu) {
                $body .= '<section class="card" id="neu"><div class="kartenkopf"><h2>Drucker hinzufügen</h2><a class="button secondary small" href="/verwaltung/drucker">Abbrechen</a></div>'
                    . '<div class="form-zwei"><div><h3>Im Netzwerk suchen</h3><form method="post" action="/verwaltung/drucker">' . $this->hidden('suchen') . '<button class="secondary"' . $dis . '>Netzwerk und USB durchsuchen</button></form>'
                    . ($st['searched'] ? '<p><small>Zuletzt gesucht: ' . V::date($st['searched']) . '</small></p>' : '') . '</div>'
                    . '<div><h3>Von Hand eintragen</h3><form method="post" action="/verwaltung/drucker">' . $this->hidden('anlegen')
                    . '<label>Art<select name="art">' . $kinds . '</select></label>'
                    . V::input('adresse', 'IP-Adresse oder Name des Druckers', 'text', '', 'placeholder="192.0.2.80" required maxlength="300"')
                    . V::input('name', 'Name, ohne Leerzeichen (leer = Vorschlag)', 'text', '', 'maxlength="40" placeholder="z. B. Bon-Anmeldung2"')
                    . '<button' . $dis . '>Anlegen</button></form></div></div>'
                    . ($found !== '' ? '<table class="dr-gefunden"><tr><th>Gefunden</th><th>Anschluss</th><th></th></tr>' . $found . '</table>' : ($st['searched'] ? '<p class="muted">Bei der letzten Suche wurde kein weiterer Drucker gefunden.</p>' : '')) . '</section>';
            } elseif ($found !== '') {
                $body .= '<p class="notice">' . count($st['found']) . ' ' . (count($st['found']) === 1 ? 'Drucker' : 'Drucker') . ' im Netzwerk gefunden. <a href="/verwaltung/drucker?neu=1#neu">Hinzufügen</a></p>';
            }
            if ($st['fileshares']) {
                $fs = '<p>Module können einen Ordner anbieten, in den Arbeitsplätze Dateien ziehen. Die Anmeldung in Windows '
                    . 'erfolgt mit dem angezeigten Benutzer und einem Kennwort, das Sie hier vergeben (8 bis 64 Zeichen). Erreichbar nur, wenn die Firewall '
                    . '„Drucken über Windows-Freigabe (445)“ für das Praxisnetz freigegeben ist (Einrichtung → Sicherheit → Firewall).</p>';
                foreach ($st['fileshares'] as $f) {
                    $user = 'ph-' . $f['modul'];
                    $fs .= '<form method="post" action="/verwaltung/drucker" class="box">' . $this->hidden('dateifreigabe', ['key' => $f['key']])
                        . '<p><strong>' . V::h($f['name']) . '</strong> – ' . V::h($f['label']) . ' <small>(Modul ' . V::h($f['modul']) . ')</small><br>'
                        . ($f['on'] ? 'Eingeschaltet, Benutzer <code>' . V::h($user) . '</code>.' . $this->freigabePfade((string)$f['name'])
                            : 'Ausgeschaltet. Benutzer für die Anmeldung wird <code>' . V::h($user) . '</code>.') . '</p>'
                        . V::input('kennwort', $f['on'] ? 'Neues Kennwort (leer = unverändert)' : 'Kennwort', 'password', '', 'autocomplete="new-password" minlength="8" maxlength="64"' . ($f['on'] ? '' : ' required'))
                        . '<button name="an" value="1"' . $dis . '>' . ($f['on'] ? 'Kennwort ändern' : 'Einschalten') . '</button>'
                        . ($f['on'] ? ' <button class="secondary" name="an" value="0"' . $dis . '>Ausschalten</button>' : '') . '</form>';
                }
                $body .= $fold('ablage', 'Ordner zum Ablegen (Windows-Freigabe)', $fs);
            }
            $net = $st['net'];
            $body .= $fold('netz', 'Windows-Netz', '<p>Arbeitsgruppe: <strong>' . V::h($net['arbeitsgruppe']) . '</strong>. Hinweis: Windows 11 Pro lässt Gastzugriff auf Windows-Freigaben ab 24H2 '
                . 'nicht mehr zu; dort besser über IPP drucken.</p>'
                . '<form method="post" action="/verwaltung/drucker" class="box">' . $this->hidden('arbeitsgruppe')
                . V::input('arbeitsgruppe', 'Arbeitsgruppe', 'text', $net['arbeitsgruppe'], 'required maxlength="15" pattern="[A-Za-z0-9][A-Za-z0-9\\-]*"')
                . '<button' . $dis . '>Speichern</button></form>');
        } elseif ($bereich === 'virtuell') {
            $virtualRows = '';
            foreach ($st['queues'] as $q) if ($q['modul'] !== '') $virtualRows .= $this->virtualPrinterCard($q, $host, $dis);
            $body .= '<section class="card"><h2>Virtuelle Drucker</h2><p class="muted">Legen Module an (z. B. „vKasse“, „vTermine“): In T2med oder anderen Programmen drucken, das Modul verarbeitet den Auftrag. Sie werden nicht von Hand angelegt. '
                . 'Virtuelle Drucker sind immer per IPP freigegeben; das wirkt erst, wenn die <a href="/verwaltung/sicherheit?bereich=firewall">Firewall</a> Drucken (IPP, Port 631) aus den Praxisnetzen zulässt.</p>'
                . ($virtualRows !== '' ? '<div class="vp-liste">' . $virtualRows . '</div>' : '<p>Noch keine.</p>')
                . $this->virtualPrinterHelp($st['queues'])
                . '<form method="post" action="/verwaltung/drucker">' . $this->hidden('abgleichen') . '<button class="secondary"' . $dis . '>Virtuelle Drucker der Module abgleichen</button></form></section>';
        } elseif ($bereich === 'zuordnung') {
            $roles = $dp->fuerAlle();
            $pick = '';
            $keiner = !array_filter($st['queues'], static fn($q) => $q['modul'] === '');
            foreach (self::PRINTER_ROLES as $k => $label) {
                $opts = '<option value="">– keiner –</option>';
                foreach ($st['queues'] as $q) if ($q['modul'] === '') $opts .= '<option value="' . V::h($q['name']) . '"' . ($roles[$k] === $q['name'] ? ' selected' : '') . '>' . V::h($q['name']) . '</option>';
                $pick .= '<label>' . V::h($label) . '<select name="' . $k . '" id="rolle-' . $k . '">' . $opts . '</select></label>';
            }
            // Papierbreite und Etikettengröße gehören zum Drucker: ein Feld wie bisher, bei mehreren Druckern je Drucker eines.
            $bons = count($dp->kandidaten('bon')) > 1 ? $dp->kandidaten('bon') : [''];
            foreach ($bons as $q) {
                $width = $dp->format($q === '' ? $roles['bon'] : $q)['bonbreite'];
                $pick .= '<label>' . ($q === '' ? 'Papierbreite des Bondruckers' : 'Papierbreite von „' . V::h($q) . '“') . V::hilfe('Gilt für alle Module, die Bons drucken (Kasse, Terminzettel). 58 mm: Epson TM-m10, 80 mm: Epson TM-m30III.')
                    . '<select name="' . ($q === '' ? 'bonbreite' : 'breite[' . V::h($q) . ']') . '"><option value="58"' . ($width === 58 ? ' selected' : '') . '>58 mm (Epson TM-m10)</option><option value="80"' . ($width === 80 ? ' selected' : '') . '>80 mm (Epson TM-m30III)</option></select></label>';
            }
            $etiketten = count($dp->kandidaten('etikett')) > 1 ? $dp->kandidaten('etikett') : [''];
            foreach ($etiketten as $q) {
                $et = $dp->format($q === '' ? $roles['etikett'] : $q)['etikettformat'];
                $pick .= '<label>' . ($q === '' ? 'Etikettengröße' : 'Etikettengröße von „' . V::h($q) . '“') . V::hilfe('Gilt für alle Module, die Etiketten drucken (z. B. QR-Etiketten unter Aufgaben → Bestellung). Zebra ZD411: meist 50 × 25 mm.')
                    . '<select name="' . ($q === '' ? 'etikettgroesse' : 'groesse[' . V::h($q) . ']') . '">'
                    . implode('', array_map(static fn($k, $l) => '<option value="' . V::h($k) . '"' . ($et['groesse'] === $k ? ' selected' : '') . '>' . V::h($l) . '</option>', array_keys(Druckplatz::ETIKETTEN), Druckplatz::ETIKETTEN)) . '</select></label>'
                    . '<label>' . ($q === '' ? 'Auflösung des Etikettendruckers' : 'Auflösung von „' . V::h($q) . '“') . '<select name="' . ($q === '' ? 'etikett_dpi' : 'dpi[' . V::h($q) . ']') . '"><option value="203"' . ($et['dpi'] === 203 ? ' selected' : '') . '>203 dpi (8 Punkte je mm, z. B. ZD411d)</option>'
                    . '<option value="300"' . ($et['dpi'] === 300 ? ' selected' : '') . '>300 dpi (12 Punkte je mm)</option></select></label>';
            }
            $body .= '<section class="card"><div class="kartenkopf"><h2>Wofür welcher Drucker?</h2>' . V::hilfe('Module drucken auf diese Zuordnung; in den Einstellungen der Module wird kein Drucker und keine Papierbreite mehr gewählt.') . '</div>'
                . ($keiner ? '<p class="error">Es gibt noch keinen Drucker zur Auswahl. Bitte zuerst einen eintragen (Einrichtung → Drucker → Drucker hinzufügen).</p>' : '')
                . '<form method="post" action="/verwaltung/drucker">' . $this->hidden('rollen') . '<div class="form-zwei">' . $pick . '</div><button>Zuordnung speichern</button></form>'
                . (!$unterscheidet ? '' : '<p class="hilfe-zeile">Diese Auswahl gilt für alle PCs. Steht an einem PC ein eigener Drucker? <a href="/hilfe/arbeitsplatz#pc-drucker">Drucker je PC wählen</a></p>') . '</section>';
        } else {
            $jobRows = '';
            foreach ($st['jobs'] as $j) {
                $jobRows .= '<tr><td><code>' . V::h($j['id']) . '</code></td><td>' . V::h($j['drucker']) . '</td><td>' . V::h($j['benutzer']) . '</td><td>' . max(1, (int)($j['groesse'] / 1024)) . ' KB</td><td>'
                    . V::h($j['zeit']) . '</td><td><form method="post" action="/verwaltung/drucker" class="inline">' . $this->hidden('abbrechen', ['auftrag' => $j['id']])
                    . '<button class="danger" data-loeschen="Auftrag abbrechen?"' . $dis . '>Abbrechen</button></form></td></tr>';
            }
            $body .= '<section class="card"><h2>Druckaufträge</h2>' . ($jobRows !== '' ? '<table><tr><th>Auftrag</th><th>Drucker</th><th>Von</th><th>Größe</th><th>Seit</th><th></th></tr>' . $jobRows . '</table>'
                . implode('', array_map(fn($q) => '<form method="post" action="/verwaltung/drucker" class="inline">' . $this->hidden('alle-abbrechen', ['name' => $q])
                    . '<button class="secondary" data-loeschen="Alle Aufträge abbrechen?"' . $dis . '>Alle Aufträge von ' . V::h($q) . ' abbrechen</button></form> ', array_values(array_unique(array_column($st['jobs'], 'drucker'))))) : '<p>Keine offenen Aufträge.</p>') . '</section>';
        }
        $response = Response::html(V::page('Drucker', $body, $this->nav(), $this->config->practice, null, ['werkzeuge' => $werkzeuge]), $error ? 422 : 200);
        return $busy ? $response->with('Refresh', '3') : $response;
    }

    /** Aufklappbare Anleitung: virtuelle Drucker der Module an den Arbeitsplätzen einrichten (Windows, Mac, T2med), im Format der Kasse. */
    private function virtualPrinterHelp(array $queues, bool $inline = false): string {
        $host = $this->printerHost();
        $ppd = ['vTermine' => '/terminzettel/assets/vTermine-PDF.ppd', 'vKasse' => '/kasse/assets/vKasse-PDF.ppd', 'vBriefversand' => '/kasse/assets/vBriefversand-PDF.ppd'];
        $blocks = '';
        foreach ($queues as $q) {
            if ($q['modul'] === '') continue;
            $name = (string)$q['name'];
            $url = 'http://' . $host . ':631/printers/' . rawurlencode($name);
            $paper = preg_match('/terminzettel/i', $name) ? 'A6' : 'A4';
            $script = "# Windows-Funktion fürs Drucken über IPP einschalten; nach dem ersten Einschalten kann ein Neustart von Windows nötig sein\n"
                . "\$f = Enable-WindowsOptionalFeature -Online -FeatureName Printing-Foundation-InternetPrinting-Client -NoRestart\n"
                . "if (\$f.RestartNeeded) { Write-Warning 'Windows bitte neu starten und dieses Skript danach noch einmal ausführen.' }\n"
                . "# Ist der Server im Netz erreichbar (Name und Port 631)?\n"
                . "if (-not (Test-NetConnection -ComputerName \"" . $host . "\" -Port 631 -InformationLevel Quiet)) { Write-Warning 'Server unter diesem Namen nicht erreichbar (Name oder Firewall, Port 631). Statt des Namens die IP-Adresse des Servers verwenden.' }\n"
                . "# Druckspooler neu starten und auf den laufenden Dienst warten; alten Drucker entfernen (behebt „Das Handle ist ungültig“)\n"
                . "Restart-Service Spooler -Force\n(Get-Service Spooler).WaitForStatus('Running', '00:00:30')\nStart-Sleep 3\n"
                . "Get-Printer -Name \"" . $name . "\" -ErrorAction SilentlyContinue | Remove-Printer\n"
                . "Add-PrinterDriver -Name \"Microsoft IPP Class Driver\"\n\$url = \"" . $url . "\"\n\$fehler = ''\n"
                . "# Anschluss und Drucker anlegen, bis zu viermal (direkt nach dem Neustart des Spoolers ist der Anschluss manchmal noch nicht nutzbar)\n"
                . "for (\$i = 1; \$i -le 4 -and -not (Get-Printer -Name \"" . $name . "\" -ErrorAction SilentlyContinue); \$i++) {\n"
                . "  if (-not (Get-PrinterPort -Name \$url -ErrorAction SilentlyContinue)) { try { Add-PrinterPort -Name \$url -ErrorAction Stop } catch { \$fehler = 'Anschluss: ' + \$_.Exception.Message } }\n  Start-Sleep 3\n"
                . "  try { Add-Printer -Name \"" . $name . "\" -DriverName \"Microsoft IPP Class Driver\" -PortName \$url -ErrorAction Stop } catch { \$fehler = (\$fehler + ' | Drucker: ' + \$_.Exception.Message).Trim(' |') }\n}\n"
                . "if (Get-Printer -Name \"" . $name . "\" -ErrorAction SilentlyContinue) { Get-Printer -Name \"" . $name . "\" | Select-Object Name, DriverName, PortName }\n"
                . "else { Write-Warning ('Drucker nicht angelegt. Grund: ' + \$fehler) }"
               ;
            $mac = isset($ppd[$name]) ? ' <a href="' . V::h($ppd[$name]) . '" download>PDF-Beschreibungsdatei (PPD) herunterladen</a>' : '';
            $blocks .= '<h3>Drucker „' . V::h($name) . '“</h3><ol>'
                . '<li>Windows: Drucker hinzufügen → „Freigegebenen Drucker über den Namen auswählen“: <code>' . V::h($url) . '</code> – Treiber „Microsoft IPP Class Driver“, Papier ' . $paper . '. '
                . 'Per IP-Adresse (z. B. aus dem VPN) statt des Namens: <code>http://&lt;IP-Adresse&gt;:631/printers/' . V::h(rawurlencode($name)) . '</code>.</li>'
                . '<li>Windows 11: Fehlt der Treiber „Microsoft IPP Class Driver“ oder akzeptiert Windows die Adresse nicht, PowerShell als Administrator öffnen und ausführen:<pre>' . V::h($script) . '</pre></li>'
                . '<li>' . V::h('Druckereigenschaften lassen sich nicht öffnen („Das Handle ist ungültig“) oder der Druck bleibt aus: Die Windows-Einrichtung ist veraltet, z. B. nach Neueinrichtung des Servers. Drucker entfernen und mit dem PowerShell-Skript oben neu einrichten (es startet den Druckspooler neu und entfernt den alten Drucker). Eine Meldung beim Löschen alter Anschlüsse („Anschluss unbekannt“) ist harmlos. Möglichst die IP-Adresse statt des Namens verwenden.') . '</li>'
                . '<li>Mac: „' . V::h($name) . '“ hinzufügen, als Treiber die Datei wählen.' . $mac . '</li></ol>';
        }
        if ($blocks === '') return '';
        return ($inline ? '<div class="box">' : '<details class="box"><summary><strong>Anleitung: virtuelle Drucker an den Arbeitsplätzen einrichten</strong></summary>')
            . '<p>Nur die virtuellen Drucker der Module werden an den Arbeitsplätzen (T2med-PC) eingerichtet. Echte Drucker und der Bondrucker brauchen keine Freigabe und keine Einrichtung am Arbeitsplatz: die Module drucken von hier aus.</p>'
            . '<p><strong>Voraussetzung:</strong> In der <a href="/verwaltung/sicherheit?bereich=firewall">Firewall</a> Drucken (IPP, Port 631) aus dem Praxisnetz erlauben. IPP ist bei jedem virtuellen Drucker immer freigegeben und der Standardweg für Windows, Mac und alle anderen. '
            . 'Die Windows-Freigabe (Samba) ist optional und standardmäßig aus; neues Windows (ab 11 24H2) unterstützt sie nicht mehr.</p>'
            . $blocks
            . '<h3>In T2med</h3><ul><li>„vTermine“: Einstellungen → Kalender → Terminliste (DIN A6), Drucker „vTermine“ wählen.</li>'
            . '<li>„vKasse“: Rechnung aus T2med auf diesen Drucker drucken, sie erscheint danach beim Patienten in der Kasse.</li>'
            . '<li>„vBriefversand“: Für den Sammelversand per Post in T2med vorübergehend den Rechnungsdrucker auf diesen Drucker umstellen; jede Rechnung geht sofort an Letterxpress.</li></ul>' . ($inline ? '</div>' : '</details>');
    }

    /** Zuordnung für alle PCs; dazu Papierbreite und Etikettengröße: ein Feld für alle (nur ein Drucker) oder je Drucker eines. */
    private function saveRoles(Request $r): void {
        $names = array_map('strval', array_column($this->pr()->status()['queues'], 'name'));
        $out = [];
        foreach (self::PRINTER_ROLES as $k => $_) {
            $v = $r->field($k, 40);
            if ($v !== '' && !in_array($v, $names, true)) throw new Problem('Unbekannter Drucker.', 422);
            $out[$k] = $v;
        }
        $dp = $this->dp();
        $je = $alle = [];
        // Angabe => [Rolle, Feld für alle, Feld je Drucker, erlaubt, Meldung, Einstellung für alle]
        foreach (['bonbreite' => ['bon', 'bonbreite', 'breite', ['58', '80'], 'Bitte 58 mm oder 80 mm als Papierbreite wählen.', 'drucker.bonbreite'],
            'groesse' => ['etikett', 'etikettgroesse', 'groesse', array_keys(Druckplatz::ETIKETTEN), 'Bitte eine Etikettengröße aus der Liste wählen.', 'drucker.etikett'],
            'dpi' => ['etikett', 'etikett_dpi', 'dpi', ['203', '300'], 'Bitte 203 oder 300 dpi wählen.', 'drucker.etikett_dpi']] as $k => [$rolle, $feld, $feldJe, $erlaubt, $meldung, $einst]) {
            $werte = array_filter((array)($r->post[$feldJe] ?? []), static fn($q) => in_array((string)$q, $names, true), ARRAY_FILTER_USE_KEY);
            $wert = $r->field($feld, 10);
            foreach ([...array_values($werte), ...($wert !== '' ? [$wert] : [])] as $w) if (!in_array($w, $erlaubt, true)) throw new Problem($meldung, 422);
            foreach ($werte as $q => $w) $je[$q][$k] = $w;
            // Der Wert des Druckers für alle ist zugleich der Rückfall für Drucker ohne eigene Angabe.
            $drucker = $out[$rolle];
            if (isset($werte[$drucker])) $wert = $werte[$drucker];
            elseif ($wert !== '' && $drucker !== '') $je[$drucker][$k] = $wert;
            if ($wert !== '') $alle[$einst] = $wert;
        }
        $this->db->store('drucker.rollen', json_encode($out, JSON_THROW_ON_ERROR));
        foreach ($alle as $einst => $wert) $this->db->store($einst, $wert);
        $dp->formatSetzen($je);
        $this->druckerMelden();
    }

    /** Neuer Drucker: Die Art nennt beim Bondrucker schon die Papierbreite (TM-m10 = 58 mm, TM-m30III = 80 mm); sie gilt nur für diesen Drucker. */
    private function druckerAnlegen(Request $r, array $share): void {
        $art = $r->field('art', 20);
        $name = trim($r->field('name', 60)) ?: $this->pr()->vorschlag($art, $r->field('adresse', 400));
        $this->pr()->add($art, $name, $r->field('adresse', 400), $share);
        $mm = ['tm-m10' => 58, 'tm-m30iii' => 80][$art] ?? 0;
        if ($mm > 0) $this->dp()->formatSetzen([$name => ['bonbreite' => $mm]]);
    }

    private function printersAction(Request $r, string $admin): Response {
        $p = $this->pr();
        $a = $r->field('aktion', 20);
        $share = array_keys(array_filter(['samba' => $r->field('samba') === '1', 'ipp' => $r->field('ipp') === '1']));
        try {
            match ($a) {
                'suchen' => $p->search(),
                'rollen' => $this->saveRoles($r),
                'anlegen' => $this->druckerAnlegen($r, $share),
                'entfernen' => $p->remove($r->field('name', 60)),
                'testseite' => $p->testPage($r->field('name', 60)),
                'freigabe' => $p->share($r->field('name', 60), $share),
                'dateifreigabe' => $p->fileShare($r->field('key', 60), $r->field('an') === '1', $r->field('kennwort', 64)),
                'abgleichen' => $p->sync(),
                'abbrechen' => $p->cancelJob($r->field('auftrag', 60)),
                'alle-abbrechen' => $p->cancelAll($r->field('name', 60)),
                'arbeitsgruppe' => $p->setWorkgroup($r->field('arbeitsgruppe', 20)),
                default => throw new Problem('Unbekannte Aktion.', 422),
            };
        } catch (Problem $e) {
            if ($e->http === 422 || $e->http === 409 || $e->http === 404) return $this->printersPage($e->getMessage(), self::DRUCKER_BEREICH[$a] ?? 'drucker');
            throw $e;
        }
        $this->audit->write($admin, 'drucker-' . $a, $a === 'abbrechen' ? $r->field('auftrag', 60) : ($a === 'arbeitsgruppe' ? $r->field('arbeitsgruppe', 20) : ($a === 'dateifreigabe' ? $r->field('key', 60) . ($r->field('an') === '1' ? ' an' : ' aus') : $r->field('name', 60))));
        $this->flash('Auftrag an den Druckerdienst übergeben.');
        return Response::redirect('/verwaltung/drucker' . (isset(self::DRUCKER_BEREICH[$a]) ? '?bereich=' . self::DRUCKER_BEREICH[$a] : ($a === 'suchen' ? '?neu=1#neu' : '')));
    }

    // ---- Einrichtungs-Überblick ----------------------------------------------------------------------------------
    private ?Overview $ov = null;   // je Anfrage eins, damit eine angezeigte Seite den Überblick nur einmal rechnet

    private function ov(): Overview {
        if ($this->ov === null) {
            $this->ov = $this->overview ?? new Overview($this->db, $this->users, $this->modules, $this->firewall, $this->updates, $this->connections, $this->backup, $this->config, $this->store);
            $this->ov->fuerSeite($this->req !== null && ($this->req->method === 'GET' || str_starts_with($this->req->path, '/_auth/')));   // die Prüfung für nginx ändert hier nichts, trägt aber die Methode der Hauptanfrage
        }
        return $this->ov;
    }

    private function overviewList(array $items): string {
        $rows = '';
        foreach ($items as $i) {
            $class = ['done' => 'done', 'open' => 'open', 'error' => 'error', 'info' => 'info'][$i['state']] ?? 'open';
            $icon = ['done' => '✓', 'error' => '!', 'info' => 'i'][$i['state']] ?? '';
            $title = $i['link'] !== '' ? '<a href="' . V::h($i['link']) . '">' . V::h($i['title']) . '</a>' : V::h($i['title']);
            $manual = !empty($i['manuell']) ? '<form method="post" action="/verwaltung/einrichtung" class="inline">'
                . $this->hidden('bestaetigen', ['punkt' => $i['manuell'], 'erledigt' => $i['state'] === 'done' ? '0' : '1'])
                . '<button class="secondary small">' . ($i['state'] === 'done' ? 'Zurücknehmen' : 'Erledigt') . '</button></form>' : '';
            if (!empty($i['knopf'])) $manual .= '<form method="post" action="' . V::h($i['knopf'][0]) . '" class="inline">' . V::csrf($this->session['csrf']) . '<button class="small">' . V::h($i['knopf'][1]) . '</button></form>';
            $skip = $i['state'] !== 'done' && empty($i['optional']) && isset($i['key']) ? '<form method="post" action="/verwaltung/einrichtung" class="inline">'
                . $this->hidden('ignorieren', ['punkt' => $i['key'], 'an' => !empty($i['ignoriert']) ? '0' : '1'])
                . '<button class="secondary small">' . (!empty($i['ignoriert']) ? 'Wieder beachten' : 'Ignorieren') . '</button></form>' : '';
            // Der Ort steht nur als grauer Text dabei, wenn der Punkt nicht hier am Bildschirm erledigt wird.
            $ort = $i['state'] !== 'done' && ($i['ort'] ?? 'web') !== 'web' ? (Overview::PLACES[$i['ort']][0] ?? '') : '';
            $klein = implode(' · ', array_filter([$ort, $i['hint']], fn($t) => $t !== ''));
            $rows .= '<li class="' . $class . '"><span class="mark-icon" aria-hidden="true">' . $icon . '</span><span class="text">' . $title
                . ($klein !== '' ? '<small>' . V::h($klein) . '</small>' : '') . '</span>' . ($manual . $skip !== '' ? '<span class="knoepfe">' . $manual . $skip . '</span>' : '') . '</li>';
        }
        return '<ul class="einr">' . $rows . '</ul>';
    }

    /** Einrichtung → Übersichten (Löschfristen, KI, E-Mails); fragt die Module neu, wenn deren Angaben älter als zwei Minuten sind. */
    private function uebersichten(Request $r, bool $get): Response {
        $ansicht = mb_substr($r->query['ansicht'] ?? '', 0, 10);
        if (!isset(UebersichtSeite::ANSICHTEN[$ansicht])) $ansicht = 'fristen';
        $o = $this->ov();
        if (!$get && str_starts_with($r->field('aktion', 20), 'fristen')) return $this->fristenAktion($r, $o);
        if (!$get) {
            $o->refresh($ansicht === 'fristen');
            $this->flash('Die Module werden neu gefragt.');
            return Response::redirect('/verwaltung/uebersichten?ansicht=' . $ansicht);
        }
        $module = $this->auskunft();
        $fragt = $o->pruefung();
        if (!$fragt && $module && min(array_column($module, 'zeit')) < time() - UebersichtSeite::FRISCH) {
            try { $o->refresh($ansicht === 'fristen'); $fragt = true; } catch (Problem) { /* die letzten Angaben genügen */ }
        }
        $s = $o->uebersicht((string)$this->session['csrf'], $this->mailReady(), $ansicht === 'fristen');
        [$gut, $alle] = $o->verarbeitungen()->zahl();
        $a = Response::html(V::page('Übersichten', $s->body($ansicht, $fragt), $this->nav(), $this->config->practice, 'Einrichtung', ['werkzeuge' => $s->werkzeuge($ansicht, $alle - $gut)]));
        // Kurz warten und einmal neu laden, damit frisch Geändertes gleich stimmt. Löschfristen lädt core.js nach, solange niemand etwas angefasst hat.
        return $fragt && $ansicht !== 'fristen' && ($r->query['neu'] ?? '') === '' ? $a->with('Refresh', '4; url=/verwaltung/uebersichten?ansicht=' . $ansicht . '&neu=1') : $a;
    }

    /** Löschfristen ändern (nur Basis-Admin, siehe Route). */
    private function fristenAktion(Request $r, Overview $o): Response {
        $f = new Fristen($this->db, $this->config->dataDir);
        $weiter = Response::redirect('/verwaltung/uebersichten');
        $wer = (string)$this->session['login'];
        $s = $o->uebersicht((string)$this->session['csrf'], $this->mailReady(), true);
        $seite = fn(string $body): string => V::page('Übersichten', $body, $this->nav(), $this->config->practice, 'Einrichtung', ['werkzeuge' => $s->werkzeuge('fristen')]);
        $warten = $f->ruht() ? '' : ' Bei den Modulen kommt es an, sobald der Verbindungsdienst antwortet.';
        $fremd = $f->fremd($this->connections);      // vor dem Speichern fragen, danach unterscheidet sich der Stand immer
        switch ($r->field('aktion', 20)) {
            case 'fristen-gelten':
                $da = $f->gelten($this->connections, $s->einstellbare());
                $this->audit->write($wer, 'loeschfristen-gelten');
                $this->flash('Die Löschfristen gelten wieder.' . ($da ? '' : ' Bei den Modulen kommt es an, sobald der Verbindungsdienst antwortet.'));
                return $weiter;
            case 'fristen-zurueck':
                $k = $r->field('kennung', 80);
                if ($weg = $f->zuruecknehmen($s->einstellbare(), $k)) {
                    if ($fremd) $f->festhalten($s->einstellbare());
                    foreach ($weg as $k) $this->audit->write($wer, 'loeschfrist-zurueckgenommen', $k);
                    $this->flash((count($weg) === 1 ? 'Zurückgenommen. Es bleibt bei der bisherigen Frist.' : 'Zurückgenommen, auch bei den Fristen, die davon abhängen. Es bleibt bei den bisherigen.') . ($f->verteilen($this->connections) ? '' : $warten));
                } else $this->flash('Hier gibt es nichts mehr zurückzunehmen.');
                return $weiter;
        }
        $felder = static fn(mixed $x): array => array_filter(is_array($x) ? $x : [], 'is_string');
        [$neu, $marken] = [$felder($r->post['frist'] ?? null), $felder($r->post['vorher'] ?? null)];
        try {
            $erg = $f->speichern($s->einstellbare(), $neu, $marken, $r->field('bestaetigt', 1) === '1');
        } catch (Problem $e) {
            [$s->fehler, $s->veraltet, $s->wahl, $s->marken] = [$e->getMessage(), $e->http === 409, $neu, $marken];
            return Response::html($seite($s->body('fristen', false)), $e->http);
        }
        if ($erg['fragen']) return Response::html($seite($s->rueckfrage($erg, $neu, $marken)));
        if (!$erg['laenger'] && !$erg['kuerzer']) { $this->flash('Es war nichts geändert.'); return $weiter; }
        if ($fremd) $f->festhalten($s->einstellbare());
        $werte = $f->werte() ?? [];
        foreach ([...$erg['laenger'], ...$erg['kuerzer']] as $k) $this->audit->write($wer, 'loeschfrist', $k . ' ' . (($werte[$k]['wert'] ?? 0) ?: 'unbegrenzt'));
        $wann = Fristen::wann($erg['ab']);
        $this->flash('Gespeichert. ' . ($erg['kuerzer'] && $erg['laenger'] ? 'Längere Fristen gelten gleich, kürzere ab ' . $wann . '.' : ($erg['kuerzer'] ? 'Es gilt ab ' . $wann . '.' : 'Es gilt gleich.')) . ($f->verteilen($this->connections) ? '' : $warten));
        try { $o->refresh(); } catch (Problem) { /* die Angaben der Module kommen beim nächsten Mal nach */ }
        return $weiter;
    }

    /** Einrichtung → Übersichten → Verarbeitungen (Art. 30 DSGVO); für die QMB auch ohne Basis-Admin (Recht „verarbeitungen“). */
    private function verarbeitungen(Request $r, bool $get): Response {
        if (!in_array(Verarbeitungen::RECHT, $this->users->basisRechte((int)$this->session['user_id']), true)) throw new Problem('Für das Verzeichnis der Verarbeitungstätigkeiten fehlt das Recht (Einrichtung → Benutzer und Gruppen).', 403);
        $admin = (int)$this->session['user_admin'] === 1;
        $v = $this->ov()->verarbeitungen();
        $id = $get ? $r->get('e', 40) : $r->field('id', 40);
        $fehler = $eingabe = null;
        $aktion = '';
        if (!$get) {
            $aktion = $r->field('aktion', 20);
            $login = (string)$this->session['login'];
            $wer = (string)($this->session['display'] ?? '') !== '' ? (string)$this->session['display'] : $login;
            try {
                match ($aktion) {
                    'speichern' => $v->speichern($id, $r->post, $wer),
                    'weg', 'zeigen' => $v->wegSetzen($id, $aktion === 'weg'),
                    'loeschen' => $v->loeschen($id),
                    'allgemein' => $v->allgemeinSpeichern($r->post, $wer),
                    default => throw new Problem('Unbekannte Aktion.', 400),
                };
                $this->audit->write($login, 'verarbeitungen', $aktion . ($id !== '' ? ' ' . $id : ''));
                $this->flash($aktion === 'loeschen' ? 'Gelöscht.' : 'Gespeichert.');
                return Response::redirect(VerarbeitungenSeite::PFAD . ($aktion === 'allgemein' ? '#allgemein' : ''));
            } catch (Problem $e) {
                if ($e->http !== 422) throw $e;
                $fehler = $e->getMessage();
                $eingabe = $r->post;
            }
        }
        $s = new VerarbeitungenSeite($v, (string)$this->session['csrf']);
        $z = $id !== '' ? $v->eintrag($id) : null;
        if ($get && $id !== '' && !$z) throw new Problem('Diesen Eintrag gibt es nicht mehr.', 404);
        [$gut, $alle] = $v->zahl();
        $body = match (true) {
            $get && $r->get('ansicht', 10) === 'druck' => $s->druck($this->config->practice, $this->address()),
            $aktion === 'speichern', $z !== null && $get, $get && $r->get('neu', 1) === '1' => $s->formular($z, $eingabe),
            default => $s->liste($aktion === 'allgemein' ? $eingabe : null),
        };
        return Response::html(V::page('Verarbeitungen', V::error($fehler) . $body, $this->nav(), $this->config->practice, $admin ? 'Einrichtung' : 'Praxis',
            $admin ? ['werkzeuge' => $this->ov()->uebersicht()->werkzeuge('verarbeitungen', $alle - $gut)] : ['breit' => true]), $fehler ? 422 : 200);
    }

    private function overviewPage(): Response {
        $o = $this->ov();
        $core = $o->core();
        $modules = $o->modules();
        $sum = $o->summary();
        $pct = $sum['total'] ? (int)round(100 * $sum['done'] / $sum['total']) : 100;
        $again = count(array_filter($core, fn($i) => $i['state'] === 'error' && str_starts_with($i['hint'], 'Erneut nötig')));
        // Oben, was nötig und offen ist, danach Freiwilliges; Erledigtes und Ignoriertes zugeklappt. Gezählt wird überall gleich (Overview::summary).
        $fertig = fn(array $i): bool => $i['state'] === 'done';
        $ignoriert = fn(array $i): bool => !$fertig($i) && !empty($i['ignoriert']);
        $frei = array_values(array_filter($core, fn($i) => !$fertig($i) && !$ignoriert($i) && !Overview::needed($i)));
        $offen = $erledigt = '';
        foreach (Overview::GROUPS as $gid => $glabel) {
            $teil = array_filter($core, fn($i) => ($i['gruppe'] ?? 'betrieb') === $gid);
            $noetig = array_values(array_filter($teil, fn($i) => Overview::needed($i)));
            usort($noetig, fn($a, $b) => ($b['state'] === 'error') <=> ($a['state'] === 'error'));
            if ($noetig) $offen .= '<h3>' . V::h($glabel) . '</h3>' . $this->overviewList($noetig);
            if ($da = array_values(array_filter($teil, $fertig))) $erledigt .= '<h3>' . V::h($glabel) . '</h3>' . $this->overviewList($da);
        }
        $modOffen = $modFertig = '';
        $warten = [];
        foreach ($modules as $m) {
            $need = array_values(array_filter($m['items'], fn($i) => Overview::needed($i)));
            $err = (bool)array_filter($need, fn($i) => $i['state'] === 'error');
            // Ohne eigene Einstellungsseite (z. B. Homepage, QM, Aufgaben) führt die Zeile zur Startseite des Moduls – nie ins Leere.
            $url = $this->modules->settingsUrl($m['id']) ?? (($p = $this->modules->webPath($m['id'])) !== null ? $p . '/' : null);
            $name = $url !== null ? '<a href="' . V::h($url) . '">' . V::h($m['name']) . '</a>' : V::h($m['name']);
            if ($m['fehler'] === Overview::UNGEPRUEFT) { $warten[] = $name; continue; }   // gleich nach dem Installieren: eine Zeile für alle
            $text = $m['fehler'] !== '' ? 'Überblick nicht lesbar: ' . $m['fehler']
                : ($need ? count($need) . ' offen: ' . implode(', ', array_map(fn($i) => $i['title'], array_slice($need, 0, 3))) . (count($need) > 3 ? ' …' : '') : 'Alle nötigen Schritte sind erledigt.')
                    . ($m['zeit'] ? ' · Stand ' . V::date($m['zeit']) : '');
            $zeile = '<li class="' . ($err ? 'error' : ($need || $m['fehler'] !== '' ? 'open' : 'done')) . '"><span class="mark-icon" aria-hidden="true">' . ($err ? '!' : ($need || $m['fehler'] !== '' ? '' : '✓')) . '</span><span class="text">' . $name
                . '<small>' . V::h($text) . '</small></span>' . ($url !== null && $need ? '<span class="knoepfe"><a class="button secondary small" href="' . V::h($url) . '">Öffnen</a></span>' : '') . '</li>';
            if ($need || $m['fehler'] !== '') $modOffen .= $zeile; else $modFertig .= $zeile;
        }
        if ($warten) $modOffen .= '<li class="info"><span class="mark-icon" aria-hidden="true">i</span><span class="text">' . implode(', ', $warten) . '<small>' . V::h(Overview::UNGEPRUEFT) . ' – kommt von selbst oder mit „Module neu prüfen“.</small></span></li>';
        if ($modOffen !== '') $offen .= '<h3>Module</h3><ul class="einr">' . $modOffen . '</ul>';
        if ($modFertig !== '') $erledigt .= '<h3>Module</h3><ul class="einr">' . $modFertig . '</ul>';
        if ($weg = array_values(array_filter($core, $ignoriert))) $erledigt .= '<h3>Ignoriert</h3>' . $this->overviewList($weg);
        $zahl = $sum['total'] - $sum['done'];
        $body = '<p class="lead">' . $sum['done'] . ' von ' . $sum['total'] . ' nötigen Schritten erledigt</p>'
            . '<progress class="progress" value="' . $pct . '" max="100" aria-label="Fortschritt der Einrichtung">' . $pct . ' %</progress>'
            . ($again ? '<div class="notice warn"><p><strong>Der Servername wurde geändert.</strong> ' . $again . ' Punkt' . ($again === 1 ? '' : 'e') . ' unten ' . ($again === 1 ? 'steht' : 'stehen') . ' deshalb wieder rot und ' . ($again === 1 ? 'muss' : 'müssen') . ' erneut erledigt werden.</p></div>' : '')
            . '<section class="card group" id="noetig" data-wandert><h2>Noch nötig' . ($zahl ? ' <span class="tag warn">' . $zahl . ' offen</span>' : ' <span class="tag ok">✓ fertig</span>') . '</h2>' . ($offen !== '' ? $offen : '<p class="leerstand">Alle nötigen Schritte sind erledigt.</p>') . '</section>'
            . ($frei ? '<section class="card group" id="freiwillig" data-wandert><h2>Freiwillig</h2>' . $this->overviewList($frei) . '</section>' : '')
            . ($erledigt !== '' ? '<details class="card group klappkarte" id="erledigt" data-wandert><summary><h2>Erledigt' . ($weg ? ' und ignoriert' : '') . '</h2></summary>' . $erledigt . '</details>' : '');
        if ($modules) $body .= '<form method="post" action="/verwaltung/einrichtung">' . $this->hidden('neu') . '<button class="secondary">Module neu prüfen</button></form>';
        return Response::html(V::page('Einrichtung', $body, $this->nav(), $this->config->practice));
    }

    private function overviewAction(Request $r, string $admin): Response {
        $a = $r->field('aktion', 20);
        if ($a === 'bestaetigen') {
            $this->ov()->confirm($r->field('punkt', 20), $r->field('erledigt') === '1');
            $this->audit->write($admin, 'einrichtung-' . ($r->field('erledigt') === '1' ? 'erledigt' : 'zurueck'), $r->field('punkt', 20));
        } elseif ($a === 'ignorieren') {
            $this->ov()->ignore($r->field('punkt', 20), $r->field('an') === '1');
            $this->audit->write($admin, 'einrichtung-' . ($r->field('an') === '1' ? 'ignoriert' : 'beachtet'), $r->field('punkt', 20));
        } elseif ($a === 'neu') {
            $this->ov()->refresh();
        } else {
            throw new Problem('Unbekannte Aktion.', 422);
        }
        $this->flash('Gespeichert.');
        // Vom Kasten „Auf dieser Seite noch offen“ aus: zurück auf die Seite, von der bestätigt wurde (nur eigene Pfade).
        $zurueck = $r->field('zurueck', 60);
        return Response::redirect(preg_match('#^/(verwaltung|hilfe|konto)[a-z/-]{0,40}$#D', $zurueck) ? $zurueck : '/verwaltung/einrichtung');
    }

    // ---- Sicherung ----------------------------------------------------------------------------------------------
    private function bk(): Backup {
        if (!$this->backup) throw new Problem('Die Sicherung ist auf diesem Server nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        return $this->backup;
    }

    private function result(?array $r, string $label): string {
        if (!$r) return '<tr><td>' . V::h($label) . '</td><td>–</td></tr>';
        return '<tr><td>' . V::h($label) . '</td><td class="' . (($r['ok'] ?? false) ? 'ok' : 'error') . '">' . V::date((int)($r['zeit'] ?? 0)) . ' – '
            . (($r['ok'] ?? false) ? 'in Ordnung' : 'Fehler') . (isset($r['meldung']) ? ': ' . V::h((string)$r['meldung']) : '')
            . (isset($r['bytes']) ? ' (' . (int)($r['bytes'] / 1048576) . ' MB geprüft, ' . (int)(($r['neu'] ?? 0) / 1048576) . ' MB neu)' : '') . '</td></tr>';
    }

    /** Sicherung (Entwurf B, 28.11.2026): Zustand oben, alles andere eingeklappt; Reiter Sicherung | Protokoll, „Jetzt sichern“ oben rechts. */
    private function backupPage(?string $error = null, ?Request $req = null): Response {
        $st = $this->bk()->status();
        $busy = $st['pending'] || $st['laeuft'] !== '';
        $dis = $busy ? ' disabled' : '';
        $form = fn(string $action, string $label, string $class = '', array $extra = []) => '<form method="post" action="/verwaltung/sicherung" class="inline">'
            . $this->hidden($action, $extra) . '<button' . ($class ? ' class="' . $class . '"' : '') . $dis . '>' . V::h($label) . '</button></form> ';
        $protokoll = ($req?->query['ansicht'] ?? '') === 'protokoll';
        $werkzeuge = V::reiter('/verwaltung/sicherung', 'Sicherung', 'st:backup', !$protokoll, count($st['warnungen']))
            . V::reiter('/verwaltung/sicherung?ansicht=protokoll', 'Protokoll', 'st:liste', $protokoll);
        // „Jetzt sichern“ stand in der Reiterzeile wie ein dritter Reiter; es ist die Hauptaktion der Zustandskarte (19.12.2026).
        $jetzt = '<form method="post" action="/verwaltung/sicherung" class="inline">' . $this->hidden('jetzt') . '<button class="primary mit-icon"' . $dis . '>' . V::icon('st:backup') . 'Jetzt sichern</button></form> ';
        $opts = ['werkzeuge' => $werkzeuge];
        $body = V::error($error)
            . ($st['letzte'] ? '<p class="' . ($st['letzte']['ok'] ? 'notice' : 'error') . '">' . V::h((string)$st['letzte']['meldung']) . '</p>' : '')
            . ($busy ? '<p class="notice">Vorgang läuft: ' . V::h($st['laeuft'] ?: 'wird übernommen') . ' …</p>' : '')
            . (!$st['service'] ? '<p class="error">Der Sicherungsdienst ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).</p>' : '');
        if ($protokoll) {
            $zeilen = array_values(array_filter($this->audit->recent(500), fn($l) => str_contains($l, 'sicherung') || str_contains($l, 'einstellungen-export')));
            $body .= '<section class="card"><h2>Protokoll</h2><p class="muted">Aufträge an die Sicherung und Exporte, neueste zuerst.</p>'
                . ($zeilen ? '<ol class="log">' . implode('', array_map(fn($l) => '<li><code>' . V::h($l) . '</code></li>', array_slice($zeilen, 0, 200))) . '</ol>' : '<p class="muted leerstand">Noch keine Einträge.</p>') . '</section>';
            $response = Response::html(V::page('Sicherung', $body, $this->nav(), $this->config->practice, null, $opts), $error ? 422 : 200);
            return $busy ? $response->with('Refresh', '3') : $response;
        }
        if ($st['eingerichtet']) $body .= implode('', array_map(fn($w) => '<p class="error">' . V::h($w) . '</p>', $st['warnungen']));
        $schutzOk = !in_array('Schreibgeschützte Schnappschüsse am NAS sind nicht als eingerichtet bestätigt (Schutz vor Erpressungstrojanern).', $st['warnungen'], true);
        $fold = fn(string $id, string $titel, string $inhalt, string $tag = '', bool $offen = false) => '<details class="fold" id="' . $id . '"' . ($offen ? ' open' : '') . '><summary><h2>' . V::h($titel) . '</h2>' . $tag . '</summary>' . $inhalt . '</details>';
        if (!$st['eingerichtet']) {
            $targets = $this->connections ? $this->connections->status()['ablage'] : [];
            $zopts = implode('', array_map(fn($t) => '<option value="' . V::h((string)$t['id']) . '">' . V::h((string)$t['name']) . ' (' . V::h(strtoupper((string)$t['art'])) . ')</option>', $targets));
            $body .= '<section class="card"><div class="update-state err"><span class="big" aria-hidden="true">!</span><div><strong>Die Datensicherung ist noch nicht eingerichtet</strong>'
                . '<span class="muted">Ohne Sicherung gehen Daten bei einem Ausfall verloren.</span></div></div></section>';
            $body .= '<p class="muted" id="online">Ein Onlinespeicher kommt als zweite Sicherung dazu, sobald das Ziel hier eingerichtet ist.</p>';
            $body .= $fold('ziel', 'Ziel der Sicherung', '<p>Die Sicherung wird auf dem Server verschlüsselt (restic). Das Passwort wird zufällig erzeugt und einmal auf einem Schlüsselblatt '
                . 'ausgegeben – ohne dieses Blatt lässt sich die Sicherung nach einem Totalausfall nicht lesen.</p>'
                . '<form method="post" action="/verwaltung/sicherung" class="box wide">' . $this->hidden('einrichten')
                . '<label class="check"><input type="radio" name="art" value="ziel" checked> Netzwerkspeicher aus „Verbindungen“ (SFTP empfohlen)</label>'
                . ($zopts !== '' ? '<label>Ziel<select name="id">' . $zopts . '</select></label>' : '<p class="error">Bitte zuerst den Netzwerkspeicher (NAS) eintragen (Einrichtung → Verbindungen → Netzwerkspeicher).</p>')
                . V::input('ordner', 'Unterordner auf dem Ziel', 'text', 'praxisherz-sicherung')
                . '<label class="check"><input type="radio" name="art" value="rest"> restic-REST-Server (z. B. im Nur-Anfügen-Modus auf dem NAS)</label>'
                . V::input('url', 'Adresse', 'url', '', 'placeholder="https://nas.example.org:8000/praxisherz"') . V::input('benutzer', 'Benutzer (REST)', 'text')
                . V::input('passwort', 'Passwort (REST)', 'password', '', 'autocomplete="new-password"')
                . '<label class="check"><input type="radio" name="art" value="lokal"> Ordner auf diesem Server (z. B. eingehängte USB-Platte)</label>'
                . V::input('pfad', 'Ordner', 'text', '', 'placeholder="/media/sicherung"')
                . '<button' . $dis . '>Sicherung einrichten</button></form>', '<span class="tag err">nicht eingerichtet</span>', true);
            $body .= $fold('export', 'Einstellungen exportieren', $this->exportSection($st, $dis), $st['export'] ? '<span class="tag ok">bereit</span>' : '', (bool)$st['export']);
            $response = Response::html(V::page('Sicherung', $body, $this->nav(), $this->config->practice, null, $opts), $error ? 422 : 200);
            return $busy ? $response->with('Refresh', '3') : $response;
        }
        $l = $st['letzte_sicherung'];
        $kind = !$l ? 'new' : (($l['ok'] ?? false) ? 'ok' : 'err');
        $kopf = !$l ? 'Noch keine Sicherung gelaufen' : 'Letzte Sicherung ' . V::date((int)($l['zeit'] ?? 0)) . (($l['ok'] ?? false) ? ' – erfolgreich' : ' – fehlgeschlagen');
        $z = $st['zeitplan'];
        $plan = ['taeglich' => 'täglich', 'woechentlich' => 'wöchentlich', 'monatlich' => 'monatlich'][$z['haeufigkeit']] ?? $z['haeufigkeit'];
        $body .= '<section class="card"><div class="update-state ' . $kind . '"><span class="big" aria-hidden="true">' . ($kind === 'ok' ? '✓' : ($kind === 'err' ? '!' : '…')) . '</span><div><strong>' . V::h($kopf) . '</strong>'
            . '<span class="muted">Zeitplan: ' . V::h($plan . ' um ' . $z['uhrzeit']) . ' · ' . count($st['schnappschuesse']) . ' Sicherungen vorhanden</span></div></div>'
            . '<table>' . $this->result($st['letzte_sicherung'], 'Letzte Sicherung') . $this->result($st['letzte_pruefung'], 'Letzte Prüfung')
            . $this->result($st['letzte_probe'], 'Probe-Wiederherstellung') . $this->result($st['letztes_aufraeumen'], 'Aufräumen') . '</table>'
            . '<p class="sich-aktionen">' . $jetzt
            . $form('pruefen', 'Prüfen', 'secondary') . $form('pruefen', 'Prüfen und 5 % lesen', 'secondary', ['lesen' => '1'])
            . $form('probe', 'Probe-Wiederherstellung', 'secondary') . $form('aufraeumen', 'Aufräumen', 'secondary')
            . V::hilfe('Nachts sichern, sonntags aufräumen und prüfen, am ersten Sonntag im Monat zusätzlich lesen und probeweise wiederherstellen.') . '</p></section>';
        if ($st['reste']) {
            $body .= '<section class="card" id="reste"><h2>Unterbrochenes Wiederherstellen</h2><p>Ein Wiederherstellen wurde nicht zu Ende geführt. Die Daten von davor liegen noch auf dem Server. Bitte prüfen Sie den betroffenen Teil und stellen Sie ihn '
                . 'bei Bedarf unten noch einmal wieder her. Danach können Sie die alten Daten löschen.</p><ul>'
                . implode('', array_map(fn($x) => '<li><code>' . V::h($x['pfad']) . '</code> (' . SystemStatus::bytes($x['bytes']) . ', ' . V::date($x['zeit']) . ')</li>', $st['reste']))
                . '</ul><form method="post" action="/verwaltung/sicherung" class="inline">' . $this->hidden('reste-loeschen') . '<button class="danger" data-loeschen="Alte Daten löschen?" title="Die Daten von vor dem Wiederherstellen werden endgültig gelöscht."' . $dis . '>Alte Daten löschen</button></form></section>';
        }
        $sel = fn(string $v, string $cur) => $v === $cur ? ' selected' : '';
        $days = '';
        foreach (['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'] as $i => $d) $days .= '<option value="' . $i . '"' . $sel((string)$i, (string)$z['wochentag']) . '>' . $d . '</option>';
        $body .= $fold('zeitplan', 'Zeitplan', '<form method="post" action="/verwaltung/sicherung" class="box">' . $this->hidden('zeitplan')
            . '<label>Häufigkeit<select name="haeufigkeit"><option value="taeglich"' . $sel('taeglich', $z['haeufigkeit']) . '>täglich</option>'
            . '<option value="woechentlich"' . $sel('woechentlich', $z['haeufigkeit']) . '>wöchentlich</option><option value="monatlich"' . $sel('monatlich', $z['haeufigkeit']) . '>monatlich</option></select></label>'
            . V::input('uhrzeit', 'Uhrzeit', 'time', $z['uhrzeit'], 'required') . '<label>Wochentag (bei wöchentlich)<select name="wochentag">' . $days . '</select></label>'
            . V::input('tag', 'Tag im Monat (bei monatlich, 1–28)', 'number', (string)$z['tag'], 'min="1" max="28"')
            . '<p>Aufräumen und Prüfen laufen höchstens wöchentlich, Lesen und Probe-Wiederherstellung höchstens monatlich – jeweils im Anschluss an eine Sicherung.</p>'
            . '<button' . $dis . '>Zeitplan speichern</button></form>', '<span class="tag">' . V::h($plan . ' ' . $z['uhrzeit']) . '</span>');
        $body .= $fold('schutz', 'Schutz vor Erpressungstrojanern', '<form method="post" action="/verwaltung/sicherung" class="box wide">' . $this->hidden('nas-schnappschuesse')
            . '<p>Wer den Server übernimmt, könnte Sicherungen löschen. Schutz: schreibgeschützte Schnappschüsse des Sicherungsordners <strong>am NAS</strong> '
            . '(z. B. täglich, 30 Tage) oder ein REST-Server im Nur-Anfügen-Modus. Das wird am NAS eingerichtet, nicht hier.</p>'
            . V::checkbox('bestaetigt', '1', 'Am NAS sind schreibgeschützte Schnappschüsse eingerichtet', $schutzOk)
            . '<button' . $dis . '>Speichern</button></form>', $schutzOk ? '<span class="tag ok">bestätigt</span>' : '<span class="tag warn">nicht bestätigt</span>');
        $body .= $fold('online', 'Onlinespeicher (zweite Sicherung)', $this->onlineSection($st, $dis, $form),
            !$st['online'] ? '<span class="tag opt">nicht eingerichtet</span>' : (!$st['online_sicherung'] ? '<span class="tag warn">noch keine Sicherung</span>'
                : (($st['online_sicherung']['ok'] ?? false) ? '<span class="tag ok">in Ordnung</span>' : '<span class="tag err">Fehler</span>')), $st['online'] && !($st['online_sicherung']['ok'] ?? true));
        $body .= $fold('benachrichtigung', 'Benachrichtigung bei Fehlern', '<form method="post" action="/verwaltung/sicherung" class="box">' . $this->hidden('mail-an')
            . V::input('an', 'E-Mail-Empfänger (bis zu 5, durch Komma getrennt; leer = keine)', 'text', implode(', ', $st['mail_an']), 'maxlength="1300"')
            . '<p>Verschickt über die <a href="/verwaltung/verbindungen?v=mail">zentrale E-Mail-Verbindung</a>, wenn Sicherung, Prüfung oder Probe fehlschlagen.</p>'
            . ($this->mailReady() ? '' : '<p class="error">Es kommt noch keine Warnung an: Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).</p>')
            . ($st['letzte_mail'] && !($st['letzte_mail']['ok'] ?? false) ? '<p class="error">Letzter Versand fehlgeschlagen: ' . V::h((string)($st['letzte_mail']['meldung'] ?? '')) . '</p>' : '')
            . '<button' . $dis . '>Speichern</button></form>', !empty($st['mail_an']) ? '<span class="tag ok">eingerichtet</span>' : '<span class="tag opt">nicht eingerichtet</span>');
        $body .= $fold('platz', 'Platzbedarf', self::platzTeil($st['platz'], (array)$st['teile'] + array_combine(array_map(static fn($i) => 'netz-' . $i, array_keys($st['netzordner'])), array_map(static fn($n) => 'Netzwerkordner ' . $n['name'], $st['netzordner']))), ($st['platz']['ziel'] ?? null) ? '<span class="tag opt">' . V::h(self::groesse($st['platz']['ziel']['belegt'])) . ' belegt</span>' : '');
        $body .= $fold('umfang', 'Umfang', $this->umfangTeil((array)$st['umfang'], (array)$st['netzordner'], $dis));
        $body .= $fold('aufbewahrung', 'Aufbewahrung', $this->aufbewahrungTeil((array)$st['aufbewahren'], $dis));
        $body .= $fold('blatt', 'Schlüsselblatt', '<p>Passwort der Sicherung, SSH-Schlüssel für das NAS, Zugangsdaten und Passwort des Onlinespeichers, Fingerabdrücke und der Schlüssel für die Stiftdaten der Unterschriften zum Ausdrucken für den Tresor.</p>'
            // Solange das Blatt auf dem Server liegt, steht hier (aufgeklappt) der einzige Ort zum Drucken – kein zweiter Kasten oben auf der Seite.
            . ($st['blatt'] ? '<p><strong>Jetzt drucken</strong> und im Praxistresor aufbewahren.</p><p><a class="button" href="/verwaltung/sicherung/blatt" target="_blank" rel="noopener">Blatt anzeigen und drucken</a> '
                . $form('blatt-gedruckt', 'Blatt ist gedruckt – vom Server löschen', 'secondary') . '</p>' : $form('blatt-neu', 'Schlüsselblatt neu erzeugen', 'secondary')),
            $st['blatt'] ? '<span class="tag warn">noch nicht gedruckt</span>' : '<span class="tag ok">gedruckt</span>', (bool)$st['blatt']);
        $rows = '';
        $parts = '';
        foreach ($st['teile'] as $id => $name) $parts .= '<option value="' . V::h($id) . '">' . V::h($name) . '</option>';
        foreach (array_reverse(array_slice($st['schnappschuesse'], -20)) as $snap) {
            $rows .= '<tr><td><code>' . V::h((string)$snap['id']) . '</code></td><td>' . V::h(str_replace('T', ' ', (string)$snap['zeit'])) . '</td><td>'
                . '<form method="post" action="/verwaltung/sicherung" class="inline">' . $this->hidden('wiederherstellen', ['snapshot' => (string)$snap['id']])
                . '<select name="teil">' . $parts . '</select> <button class="danger" data-loeschen="Daten ersetzen?" title="Ersetzt die Daten des gewählten Teils durch den Stand dieser Sicherung"' . $dis . '>Wiederherstellen</button></form></td></tr>';
        }
        $body .= $fold('wiederherstellen', 'Vorhandene Sicherungen und Wiederherstellen', $form('schnappschuesse', 'Liste aktualisieren')
            . ($rows !== '' ? '<p><strong>Achtung:</strong> Wiederherstellen ersetzt die Daten des gewählten Teils durch den Stand der Sicherung; spätere Änderungen gehen verloren.</p>'
                . '<table><tr><th>Sicherung</th><th>Zeit</th><th></th></tr>' . $rows . '</table>' : '<p>Noch keine.</p>'), '<span class="tag">' . count($st['schnappschuesse']) . '</span>');
        $body .= $fold('export', 'Einstellungen exportieren', $this->exportSection($st, $dis), $st['export'] ? '<span class="tag ok">bereit</span>' : '', (bool)$st['export']);
        $response = Response::html(V::page('Sicherung', $body, $this->nav(), $this->config->practice, null, $opts), $error ? 422 : 200);
        return $busy ? $response->with('Refresh', '3') : $response;
    }

    /** Onlinespeicher: zweite, getrennt verschlüsselte Sicherung bei einem Anbieter mit Rechenzentrum in Deutschland (S3-Schnittstelle). */
    /**
     * Aufbewahrung der Sicherungen (Wunsch des Nutzers 20.12.2026): Zahlen mit Erklärung und ein Zeitstrahl, welche Sicherungen erhalten bleiben
     * (core.js zeichnet ihn beim Ändern neu). Gilt für NAS und Onlinespeicher gleich; ältere Sicherungen löscht das Aufräumen.
     */
    private function aufbewahrungTeil(array $k, string $dis): string {
        $feld = fn(string $name, string $label, string $hilfe) => '<label class="aufb-feld"><span class="hilfe-zeile">' . V::h($label) . V::hilfe($hilfe) . '</span>'
            . '<input type="number" name="' . $name . '" value="' . (int)$k[$name] . '" min="0" max="1000" data-aufb="' . $name . '"></label>';
        return '<form method="post" action="/verwaltung/sicherung" class="box" data-aufbewahrung>' . $this->hidden('aufbewahren')
            . '<p>Praxisherz sichert nach dem Zeitplan. Damit der Speicher nicht voll läuft, löscht das Aufräumen alte Sicherungen – bis auf die, die hier behalten werden. '
            . 'Je weiter zurück, desto weniger bleiben: erst jeder Tag, dann eine je Woche, dann eine je Monat, dann eine je Jahr.</p>'
            . '<div class="aufb-felder">'
            . $feld('daily', 'Tägliche', 'Von den letzten so vielen Tagen, an denen gesichert wurde, bleibt je Tag die letzte Sicherung. 7 = eine Woche lang lässt sich jeder Tag zurückholen.')
            . $feld('weekly', 'Wöchentliche', 'Von den letzten so vielen Wochen bleibt je Woche die letzte Sicherung (die jüngste ist oft zugleich eine tägliche). 4 = rund ein Monat zurück, je eine Woche Abstand.')
            . $feld('monthly', 'Monatliche', 'Von den letzten so vielen Monaten bleibt je Monat die letzte Sicherung. 12 = ein Jahr zurück, je ein Monat Abstand.')
            . $feld('yearly', 'Jährliche', 'Von den letzten so vielen Jahren bleibt je Jahr die letzte Sicherung. 3 = drei Jahre zurück. 0 = keine.')
            . '</div>'
            . '<div class="aufb-strahl" data-aufb-strahl aria-hidden="true">' . self::aufbewahrungStrahl($k) . '</div>'
            . '<p class="muted" data-aufb-text>' . V::h(self::aufbewahrungText($k)) . '</p>'
            . '<p class="muted">Eine Sicherung kann mehrfach zählen (die letzte des Tages kann zugleich die der Woche und des Monats sein). Gilt für NAS und Onlinespeicher. '
            . 'Die schreibgeschützten Schnappschüsse am NAS folgen ihren eigenen Regeln am NAS.</p>'
            . '<button' . $dis . '>Speichern</button></form>';
    }

    /** Zeitstrahl: heute rechts, zurück nach links (logarithmisch, damit Tage und Jahre zugleich sichtbar sind); je behaltener Sicherung ein Punkt. */
    public static function aufbewahrungStrahl(array $k): string {
        $max = max(365 * 3, 365 * (int)$k['yearly'], 30 * (int)$k['monthly'], 7 * (int)$k['weekly'], (int)$k['daily']) + 1;
        // x von 20 (ganz alt) bis 980 (heute); SVG statt Stilangaben (Sicherheitsregel style-src 'self')
        $x = fn(int $tage): string => number_format(980 - 960 * log(1 + $tage) / log(1 + $max), 1, '.', '');
        $o = '<svg viewBox="0 0 1000 74" class="aufb-svg"><line x1="20" y1="30" x2="980" y2="30" class="aufb-linie"/>';
        foreach (['yearly' => [365, 'jahr', 18], 'monthly' => [30, 'monat', 24], 'weekly' => [7, 'woche', 36], 'daily' => [1, 'tag', 42]] as $art => [$tage, $klasse, $y]) {
            for ($i = 0; $i < min((int)$k[$art], 60); $i++) $o .= '<circle cx="' . $x($i * $tage) . '" cy="' . $y . '" r="5" class="aufb-' . $klasse . '"/>';
        }
        foreach ([[0, 'heute'], [7, '1 Woche'], [30, '1 Monat'], [365, '1 Jahr'], [365 * 3, '3 Jahre'], [365 * 10, '10 Jahre']] as [$tage, $text]) {
            if ($tage <= $max) $o .= '<line x1="' . $x($tage) . '" y1="50" x2="' . $x($tage) . '" y2="56" class="aufb-strich"/><text x="' . $x($tage) . '" y="70" text-anchor="' . ($tage === 0 ? 'end' : 'middle') . '">' . V::h($text) . '</text>';
        }
        return $o . '</svg><div class="aufb-legende"><span class="aufb-l aufb-tag">täglich</span><span class="aufb-l aufb-woche">wöchentlich</span><span class="aufb-l aufb-monat">monatlich</span><span class="aufb-l aufb-jahr">jährlich</span></div>';
    }

    /** Platzbedarf der Sicherung (Wunsch des Nutzers 20.12.2026): je Teil die Datenmenge der letzten Sicherung als Balken, dazu der belegte Platz im Ziel. */
    public static function platzTeil(?array $p, array $namen): string {
        if ($p === null || !$p['teile']) return '<p class="muted">Steht nach der nächsten Sicherung hier.</p>';
        $summe = array_sum($p['teile']);
        $max = max(1, max($p['teile']));
        $o = '<p>Datenmenge der letzten Sicherung (' . V::h(date('d.m.Y H:i', $p['zeit'])) . ') je Teil, vor Kompression: zusammen <strong>' . V::h(self::groesse($summe)) . '</strong>.'
            . V::hilfe('So viel geht bei jeder Sicherung durch. Gespeichert wird davon nur, was sich seit der letzten Sicherung geändert hat – gleiche Daten liegen nur einmal im Speicher und werden komprimiert. Viel Platz brauchen meist Aufnahmen, Bilder und Dokumente der Module.') . '</p>'
            . '<table class="platz-tabelle"><tbody>';
        foreach ($p['teile'] as $id => $b) {
            $o .= '<tr><td>' . V::h((string)($namen[$id] ?? $id)) . '</td><td class="platz-balken"><svg viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="8" rx="2" class="platz-leer"/>'
                . '<rect width="' . number_format(max(0.5, 100 * $b / $max), 1, '.', '') . '" height="8" rx="2" class="platz-voll"/></svg></td><td class="zahl">' . V::h(self::groesse($b)) . '</td></tr>';
        }
        $o .= '</tbody></table>';
        // Alle vorhandenen Sicherungen zusammen (Wunsch des Nutzers 20.12.2026): belegter Platz je Ziel, dazu die Summe ihrer vollen Größen
        $zeilen = '';
        foreach (['ziel' => 'Netzwerkspeicher (NAS)', 'online' => 'Onlinespeicher'] as $k => $wo) {
            $z = $p[$k] ?? null;
            if (!$z) continue;
            $zeilen .= '<tr><td>' . V::h($wo) . '</td><td>' . ($z['anzahl'] > 0 ? V::h((string)$z['anzahl']) . ' Sicherungen' : '') . '</td><td class="zahl"><strong>' . V::h(self::groesse($z['belegt'])) . '</strong> belegt</td>'
                . '<td class="zahl muted">' . ($z['voll'] > 0 ? 'einzeln zusammen ' . V::h(self::groesse($z['voll'])) : '') . '</td></tr>';
        }
        if ($zeilen !== '') {
            $o .= '<h3 class="hilfe-zeile">Alle vorhandenen Sicherungen' . V::hilfe('„Belegt“ ist der tatsächliche Platz im Speicher für alle Sicherungen, die die Aufbewahrung behält – komprimiert, gleiche Daten nur einmal. '
                . '„Einzeln zusammen“ wäre der Platz, wenn jede Sicherung eine volle Kopie wäre; der Unterschied ist die Ersparnis. Weniger behalten (Aufbewahrung) spart Platz nach dem nächsten Aufräumen.') . '</h3>'
                . '<table class="platz-tabelle"><tbody>' . $zeilen . '</tbody></table>';
        }
        return $o;
    }

    public static function groesse(int $b): string {
        foreach ([[1 << 40, 'TB'], [1 << 30, 'GB'], [1 << 20, 'MB'], [1 << 10, 'KB']] as [$f, $e]) if ($b >= $f) return number_format($b / $f, $b >= 10 * $f ? 0 : 1, ',', '.') . ' ' . $e;
        return $b . ' Bytes';
    }

    /** Umfang der Sicherung (Wunsch des Nutzers 20.12.2026): was immer gesichert wird und welche Teile der Module sich wählen lassen. */
    private function umfangTeil(array $umfang, array $netz, string $dis): string {
        $o = '<form method="post" action="/verwaltung/sicherung" class="box">' . $this->hidden('umfang')
            . '<p>Hier steht, was in die Sicherung kommt. Mit allen Haken genügt diese eine Sicherung für die ganze Praxis.</p>'
            . '<h3>Auf dem Praxisherz-Server</h3><ul class="umfang-liste">'
            . '<li><strong>Basis</strong> <span class="tag ok">immer dabei</span><span class="muted">Benutzer, Einstellungen, Verbindungen, Verzeichnis, Protokoll</span></li>';
        foreach ($umfang as $mid => $m) {
            $o .= '<li><strong>' . V::h((string)$m['name']) . '</strong> <span class="tag ok">immer dabei</span><span class="muted">alle Daten des Moduls auf dem Server</span>';
            foreach ($m['teile'] as $tid => $t) {
                $o .= '<label class="check"><input type="checkbox" name="teil[' . V::h($mid . ':' . $tid) . ']" value="1"' . ($t['an'] ? ' checked' : '') . '> ' . V::h((string)$t['label']) . '</label>';
            }
            $o .= '</li>';
        }
        $o .= '</ul><p class="muted">Nie gesichert wird, was sich neu laden oder erzeugen lässt (z. B. Firmware der Telefone, Sprachmodelle).</p>'
            . '<h3>Netzwerkordner ' . V::hilfe('Ordner auf dem Netzwerkspeicher, in die Module ablegen – zum Beispiel exportierte Sonobilder, Befunde oder Dokumente. '
                . 'Mit Haken holt die Sicherung sie nur lesend dazu. Ein Ordner kommt nie in eine Sicherung auf demselben Gerät (das brächte keine Sicherheit), '
                . 'sondern in die Sicherung auf einem anderen Gerät oder im Onlinespeicher. Der erste Lauf kann je nach Menge viele Stunden dauern, danach gehen nur Änderungen durch.') . '</h3>';
        if (!$netz) $o .= '<p class="muted">Noch kein Netzwerkspeicher eingerichtet (Einrichtung → Verbindungen → Netzwerkspeicher).</p>';
        else {
            $o .= '<ul class="umfang-liste">';
            foreach ($netz as $id => $n) {
                $wohin = array_keys(array_filter(['erste Sicherung' => $n['erstes'], 'Onlinespeicher' => $n['online']]));
                $o .= '<li><label class="check"><input type="checkbox" name="netz[' . V::h((string)$id) . ']" value="1"' . ($n['an'] ? ' checked' : '') . ($wohin ? '' : ' disabled') . '> <strong>' . V::h($n['name']) . '</strong></label> '
                    . ($wohin ? '<span class="tag ' . ($n['an'] ? 'ok' : 'opt') . '">' . ($n['an'] ? 'wird gesichert in: ' : 'möglich in: ') . V::h(implode(' und ', $wohin)) . '</span>'
                        : '<span class="tag warn">liegt auf dem Gerät der Sicherung</span><span class="muted">Dafür braucht es einen Onlinespeicher (Einrichtung → Sicherung → Onlinespeicher) oder ein Sicherungsziel auf einem anderen Gerät.</span>')
                    . '</li>';
            }
            $o .= '</ul>';
        }
        $o .= '<p class="muted">Gilt ab der nächsten Sicherung. Abgewählte Teile bleiben in älteren Sicherungen erhalten, bis die Aufbewahrung sie löscht.</p><button' . $dis . '>Speichern</button></form>';
        foreach ($netz as $id => $n) {
            if (!$n['an'] || !($n['erstes'] || $n['online'])) continue;
            $o .= '<form method="post" action="/verwaltung/sicherung" class="box">'
                . $this->hidden('netz-zurueck') . '<input type="hidden" name="id" value="' . V::h((string)$id) . '"><button class="secondary" data-frage="Netzwerkordner „' . V::h($n['name']) . '“ aus der letzten Sicherung zurückholen? Er kommt in einen neuen Unterordner, vorhandene Dateien bleiben."' . $dis . '>„' . V::h($n['name']) . '“ aus der Sicherung zurückholen</button></form>';
        }
        return $o;
    }

    public static function aufbewahrungText(array $k): string {
        $t = [];
        foreach (['daily' => ['Tag', 'Tage'], 'weekly' => ['Woche', 'Wochen'], 'monthly' => ['Monat', 'Monate'], 'yearly' => ['Jahr', 'Jahre']] as $art => [$e, $m]) {
            if ((int)$k[$art] > 0) $t[] = (int)$k[$art] . ' ' . ((int)$k[$art] === 1 ? $e : $m);
        }
        return $t ? 'Zurückholen lässt sich: ' . implode(', ', $t) . ' – höchstens ' . array_sum(array_map('intval', $k)) . ' Sicherungen bleiben.' : 'Keine Sicherung bliebe erhalten.';
    }

    private function onlineSection(array $st, string $dis, \Closure $form): string {
        $o = $st['online'];
        $text = '<p>Zusätzlich zur Sicherung auf dem Netzwerkspeicher legt Praxisherz eine zweite Sicherung außer Haus ab – für den Fall, dass Server <strong>und</strong> NAS '
            . 'gleichzeitig ausfallen (Brand, Einbruch, Wasserschaden, Erpressungstrojaner). Die Daten werden vor dem Hochladen auf diesem Server verschlüsselt (restic, AES-256) '
            . 'und haben ein eigenes Passwort; der Anbieter kann sie nicht lesen.</p>';
        if ($o) {
            return $text . '<table><tr><td>Anbieter</td><td>' . V::h($o['name'] . ($o['ort'] !== '' ? ' (' . $o['ort'] . ')' : '')) . '</td></tr>'
                . '<tr><td>Adresse</td><td><code>' . V::h($o['endpunkt']) . '</code></td></tr><tr><td>' . ($o['anbieter'] === 'sftp' ? 'Ordner' : 'Bucket und Ordner') . '</td><td><code>'
                . V::h(($o['anbieter'] === 'sftp' ? '' : $o['bucket'] . '/') . $o['ordner']) . '</code></td></tr>'
                . $this->result($st['online_sicherung'], 'Letzte Sicherung') . $this->result($st['online_pruefung'], 'Aufräumen und Prüfen') . '</table>'
                . '<p class="muted">Gesichert wird bei jeder Sicherung in beide Ziele – auch wenn das erste Ziel gerade nicht erreichbar ist. Aufgeräumt und geprüft wird wöchentlich, '
                . 'mit derselben Aufbewahrung. Zugangsdaten und Passwort stehen auf dem Schlüsselblatt.</p><p>' . $form('online-pruefen', 'Jetzt aufräumen und prüfen', 'secondary')
                . '<form method="post" action="/verwaltung/sicherung" class="inline">' . $this->hidden('online-entfernen')
                . '<button class="danger" data-loeschen="Onlinespeicher entfernen?"' . $dis . '>Entfernen</button></form></p>'
                . '<p class="muted">Entfernen beendet nur das Sichern dorthin. Die Daten beim Anbieter löschen Sie dort selbst.</p>';
        }
        $wahl = '<option value="">Bitte wählen</option>';
        foreach (Backup::ANBIETER as $id => [$name, $orte]) {
            foreach ($orte as $host => $ort) $wahl .= '<option value="' . V::h($id . '|' . $host) . '">' . V::h($name . ' – ' . $ort) . '</option>';
            if (!$orte) $wahl .= '<option value="' . V::h($id . '|') . '">' . V::h($name . ' – Adresse unten eintragen') . '</option>';
        }
        $sftp = array_values(array_filter($this->connections ? $this->connections->status()['ablage'] : [], fn($t) => ($t['art'] ?? '') === 'sftp'));
        foreach ($sftp as $t) $wahl .= '<option value="' . V::h('sftp|' . (string)$t['id']) . '">' . V::h('SFTP-Speicher aus „Verbindungen“ – ' . (string)$t['name']) . '</option>';
        $text .= '<details class="how"><summary>Hetzner Storage Box oder anderer Speicher mit SFTP-Zugang</summary><ol>'
            . '<li>Beim Anbieter den Zugang per SSH/SFTP einschalten (Hetzner: in der Verwaltung der Storage Box „SSH-Support“).</li>'
            . '<li>Unter <a href="/verwaltung/verbindungen?v=ablage">Einrichtung → Verbindungen → Netzwerkspeicher</a> ein Ziel der Art „SFTP“ anlegen. '
            . 'Hetzner Storage Box: Server <code>uXXXXXX.your-storagebox.de</code>, Port <code>23</code>, Benutzer <code>uXXXXXX</code> (Ihre Nummer statt der X).</li>'
            . '<li>Den dort angezeigten öffentlichen Schlüssel beim Anbieter hinterlegen (Datei <code>.ssh/authorized_keys</code> auf dem Speicher) und den Fingerabdruck des Servers bestätigen.</li>'
            . '<li>Danach erscheint der Speicher unten in der Auswahl „Anbieter und Standort“. Bucket und Schlüssel bleiben dann leer.</li></ol>'
            . '<p class="muted">Hetzner betreibt Storage Boxen in Deutschland und in Finnland – bitte beim Bestellen einen Standort in Deutschland wählen.'
            . ($sftp ? '' : ' Bisher ist noch kein SFTP-Speicher eingetragen (Einrichtung → Verbindungen → Netzwerkspeicher).') . '</p></details>';
        return $text . '<details class="how"><summary>So bereiten Sie den Speicher beim Anbieter vor</summary><ol>'
            . '<li>Beim Anbieter ein Konto anlegen und den Vertrag zur Auftragsverarbeitung (AV-Vertrag) abschließen.</li>'
            . '<li>Einen Speicher („Bucket“) an einem Standort in Deutschland anlegen, nicht öffentlich. Den Namen notieren.</li>'
            . '<li>Einen Zugangsschlüssel erzeugen. Sie erhalten zwei Werte: den Zugangsschlüssel (Access Key) und den geheimen Schlüssel (Secret Key).</li>'
            . '<li>Wenn der Anbieter es anbietet: für den Bucket die Versionierung oder eine Objektsperre einschalten. Dann lassen sich Sicherungen auch von diesem Server aus nicht endgültig löschen.</li>'
            . '</ol><p class="muted">Synology C2: Ob „Europa 1“ oder „Europa 2“ gilt, zeigt die C2-Konsole bei Ihrem Bucket als Adresse (Endpunkt).</p></details>'
            . '<form method="post" action="/verwaltung/sicherung" class="box wide">' . $this->hidden('online-einrichten')
            . '<label>Anbieter und Standort<select name="wahl" required>' . $wahl . '</select></label>'
            . V::input('ordner', 'Ordner für die Sicherung', 'text', 'praxisherz', 'maxlength="60"')
            . V::input('bucket', 'Name des Buckets (nicht bei SFTP)', 'text', '', 'maxlength="63" placeholder="praxis-beispiel-sicherung"')
            . V::input('kennung', 'Zugangsschlüssel (Access Key, nicht bei SFTP)', 'text', '', 'maxlength="128" autocomplete="off"')
            . V::input('geheim', 'Geheimer Schlüssel (Secret Key, nicht bei SFTP)', 'password', '', 'maxlength="200" autocomplete="new-password"')
            . '<details class="how"><summary>Nur bei „Anderer Anbieter“</summary>' . V::input('endpunkt', 'Adresse des Anbieters (Endpunkt, ohne https://)', 'text', '', 'maxlength="253" placeholder="s3.example.org"')
            . V::input('region', 'Region (falls der Anbieter eine nennt)', 'text', '', 'maxlength="40"')
            . '<p class="muted">Bitte selbst prüfen, dass das Rechenzentrum in Deutschland steht.</p></details>'
            . '<p class="muted">Praxisherz prüft die Angaben sofort, erzeugt das Passwort der Online-Sicherung und legt ein neues Schlüsselblatt zum Drucken bereit.</p>'
            . '<button' . $dis . '>Onlinespeicher einrichten</button></form>';
    }

    private function exportSection(array $st, string $dis): string {
        $e = $st['export'];
        $out = '<p>Alle Einstellungen der Basis und der Module (Zertifizierungsstelle, Schlüssel, Verbindungen, '
            . 'Firewall, Einstellungen der Module, auf Wunsch die Benutzerkonten) in einer Datei, verschlüsselt mit einem Passwort Ihrer Wahl (Argon2id, XChaCha20-Poly1305). '
            . 'Ohne das Passwort ist die Datei wertlos – es wird nirgends gespeichert. Einspielen an der Konsole: '
            . '<code>sudo praxisherz-sicherung einstellungen-einspielen DATEI</code>.</p>';
        if ($e) {
            $out .= '<div class="box wide notice"><p>Bereit: <strong>' . V::h($e['datei']) . '</strong> (' . V::date($e['zeit']) . ', ' . $e['dateien'] . ' Dateien, '
                . max(1, (int)($e['groesse'] / 1024)) . ' KB' . ($e['mit_sicherungspasswort'] ? ', mit Sicherungspasswort' : '') . '). Wird nach 24 Stunden gelöscht.</p>'
                . '<p><a class="button" href="/verwaltung/sicherung/export">Herunterladen</a> '
                . '<form method="post" action="/verwaltung/sicherung" class="inline">' . $this->hidden('export-loeschen') . '<button' . $dis . '>Jetzt löschen</button></form></p></div>';
        }
        return $out . '<form method="post" action="/verwaltung/sicherung" class="box">' . $this->hidden('export')
            . V::input('export_passwort', 'Passwort (mindestens 12 Zeichen)', 'password', '', 'autocomplete="new-password" minlength="12" required')
            . V::input('export_wiederholung', 'Passwort wiederholen', 'password', '', 'autocomplete="new-password" minlength="12" required')
            . V::checkbox('mit_benutzern', '1', 'Benutzerkonten mit Rechten, Authenticator-Apps und Passkeys mit exportieren', true)
            . V::checkbox('mit_sicherungspasswort', '1', 'Passwort der Datensicherung mit exportieren', false)
            . '<button' . $dis . '>Exportieren</button></form>';
    }

    private function backupAction(Request $r, string $admin): Response {
        $b = $this->bk();
        $a = $r->field('aktion', 30);
        try {
            if ($a === 'einrichten') {
                $b->setup(['art' => $r->field('art', 10), 'id' => $r->field('id', 40), 'ordner' => $r->field('ordner'), 'url' => $r->field('url'), 'benutzer' => $r->field('benutzer', 100),
                    'passwort' => $r->field('passwort'), 'pfad' => $r->field('pfad')], $this->config->practice);
            } elseif ($a === 'online-einrichten') {
                $b->online(['wahl' => $r->field('wahl', 300), 'endpunkt' => $r->field('endpunkt', 300), 'region' => $r->field('region', 60), 'bucket' => $r->field('bucket', 100),
                    'ordner' => $r->field('ordner', 100), 'kennung' => $r->field('kennung', 300), 'geheim' => $r->field('geheim', 300)], $this->config->practice);
            } elseif ($a === 'umfang') {
                $wahl = [];
                $an = (array)($r->post['teil'] ?? []);
                foreach ($b->status()['umfang'] as $mid => $m) foreach ($m['teile'] as $tid => $_) $wahl[$mid][$tid] = !empty($an[$mid . ':' . $tid]);
                $netz = array_values(array_filter(array_keys($b->status()['netzordner']), static fn($id) => !empty(((array)($r->post['netz'] ?? []))[$id])));
                $b->action('umfang', ['umfang' => $wahl, 'netzordner' => array_map('strval', $netz)]);
            } elseif ($a === 'netz-zurueck') {
                $b->action('netz-zurueck', ['id' => $r->field('id', 40)]);
            } elseif ($a === 'aufbewahren') {
                $keep = [];
                foreach (['daily', 'weekly', 'monthly', 'yearly'] as $k) {
                    if (!ctype_digit($r->field($k, 5))) throw new Problem('Aufbewahrung: bitte ganze Zahlen.', 422);
                    $keep[$k] = (int)$r->field($k, 5);
                }
                $b->action('aufbewahren', ['aufbewahren' => $keep]);
            } elseif ($a === 'zeitplan') {
                $b->setSchedule($r->field('haeufigkeit', 20), $r->field('uhrzeit', 5), $r->field('wochentag', 2) ?: '6', $r->field('tag', 2) ?: '1');
            } elseif ($a === 'mail-an') {
                $b->setRecipients($r->field('an', 1300));
            } elseif ($a === 'blatt-neu') {
                $b->action('blatt-neu', ['praxis' => $this->config->practice]);
            } elseif ($a === 'export') {
                $b->export($r->field('export_passwort', 300), $r->field('export_wiederholung', 300), $r->field('mit_sicherungspasswort') === '1', $r->field('mit_benutzern') === '1');
            } elseif ($a === 'nas-schnappschuesse') {
                $b->action($a, ['bestaetigt' => $r->field('bestaetigt') === '1']);
            } elseif ($a === 'pruefen') {
                $b->action($a, ['lesen' => $r->field('lesen') === '1']);
            } elseif ($a === 'wiederherstellen') {
                $b->action($a, ['snapshot' => $r->field('snapshot', 20), 'teil' => $r->field('teil', 40)]);
            } else {
                $b->action($a);
            }
        } catch (Problem $e) {
            return $this->backupPage($e->getMessage());
        }
        $this->audit->write($admin, 'sicherung-' . $a, $a === 'wiederherstellen' ? $r->field('teil', 40) . ' ' . $r->field('snapshot', 20) : '');
        $this->flash('Auftrag an den Sicherungsdienst übergeben.');
        return Response::redirect('/verwaltung/sicherung');
    }

    // ---- Hilfen -------------------------------------------------------------------------------------------------
    /** Seiten mit noch offenen Schritten; für Modul-Einstellungen zählt der Pfadanfang (z. B. /kasse). */
    private function openPaths(): array {
        try {
            $paths = $this->ov()->openList();   // ein Eintrag je offenem Punkt: die Seitenleiste zeigt die Anzahl
            foreach ($paths as $p) if (preg_match('#^(/[a-z0-9-]+)/#', $p, $m) && !str_starts_with($p, '/verwaltung') && !str_starts_with($p, '/hilfe')) {
                foreach ($this->modules->all() as $id => $_) if (($u = $this->modules->settingsUrl($id)) !== null && str_starts_with($u, $m[1])) $paths[] = $u;
            }
            return array_values($paths);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Ruhige Zeilen „Auf dieser Seite noch offen (N)“: je offenem Einrichtungspunkt dieser Seite gelber Punkt, Titel, Erklärung und ein weißer Knopf;
     * „Zeigen“ springt an die Stelle (Reiter/Anker), „Erledigt“ bestätigt Handpunkte direkt hier. Nur für Basis-Admins, nur auf GET-Seiten.
     */
    private function offenKasten(Request $req, Response $response): Response {
        if (!$this->session || $req->method !== 'GET' || $response->status !== 200 || !str_starts_with((string)$response->header('Content-Type'), 'text/html')) return $response;
        if (($this->session['stage'] ?? '') !== 'full' || (int)($this->session['user_admin'] ?? 0) !== 1 || $req->path === '/verwaltung/einrichtung' || $req->path === '/') return $response;
        try {
            $punkte = array_values(array_filter($this->ov()->openOn($req->path), static fn(array $i): bool => !str_ends_with((string)$i['link'], '#wartend')));   // steht dort schon ganz oben
        } catch (\Throwable) {
            return $response;
        }
        // Sicherheit hat sechs Reiter: ein Punkt erscheint nur auf dem Reiter, auf den sein Link zeigt (19.12.2026: „Firewall …“ stand auch bei Passwörtern und Diagnose).
        // Genauso die Serverseite (Reiter Name | Zustand | Neustart): der Punkt zum Servernamen gehört nur auf den ersten Reiter.
        $erster = ['/verwaltung/sicherheit' => 'schutz', '/verwaltung/server' => 'name'][$req->path] ?? null;
        if ($erster !== null) {
            $hier = (string)($req->query['bereich'] ?? '') ?: $erster;
            $punkte = array_values(array_filter($punkte, static function (array $i) use ($hier, $erster): bool {
                parse_str((string)parse_url((string)$i['link'], PHP_URL_QUERY), $q);
                return ((string)($q['bereich'] ?? '') ?: $erster) === $hier;
            }));
        }
        // Geöffnete Verbindung: nur, was dort zu erledigen ist (der fehlende Vertrag steht schon als Zeile in der Karte)
        if ($req->path === '/verwaltung/verbindungen' && ($v = (string)($req->query['v'] ?? '')) !== '') $punkte = array_values(array_filter($punkte, static fn(array $i): bool => str_contains((string)$i['link'], '?v=' . $v) && !str_contains((string)$i['title'], '(AVV)')));
        if (!$punkte) return $response;
        $csrf = V::csrf($this->session['csrf']);
        $zeilen = '';
        foreach ($punkte as $i) {
            $ziel = (string)$i['link'];
            $zeigen = $ziel !== $req->path ? '<a class="button secondary small" href="' . V::h($ziel) . '">Zeigen</a>' : '';
            $erledigt = $i['manuell'] !== null ? '<form method="post" action="/verwaltung/einrichtung" class="inline">' . $csrf . '<input type="hidden" name="aktion" value="bestaetigen">'
                . '<input type="hidden" name="punkt" value="' . V::h((string)$i['manuell']) . '"><input type="hidden" name="erledigt" value="1"><input type="hidden" name="zurueck" value="' . V::h($req->path) . '">'
                . '<button class="secondary small offen-ok">' . V::icon('st:haken') . 'Erledigt</button></form>' : '';
            $zeilen .= '<div class="offen-zeile"><span class="todo-dot" aria-hidden="true"></span><span><strong>' . V::h((string)$i['title']) . '</strong>' . ($i['hint'] !== '' ? '<small>' . V::h((string)$i['hint']) . '</small>' : '') . '</span>'
                . '<span class="offen-knoepfe">' . $zeigen . $erledigt . '</span></div>';
        }
        $kasten = '<section class="offen-kasten" aria-label="Noch offen"><h2>Auf dieser Seite noch offen (' . count($punkte) . ')</h2><a class="offen-alle" href="/verwaltung/einrichtung">Alle Punkte</a>' . $zeilen
            . '</section>';
        // Wartet ein neuer PC auf die Freigabe, steht das über allem anderen (wartendKarte).
        if (str_contains($response->body, $wartend = '<section class="card" id="wartend">') && ($ende = strpos($response->body, '</section>', (int)strpos($response->body, $wartend))) !== false) {
            $response->body = substr_replace($response->body, $kasten, $ende + 10, 0);
            return $response;
        }
        $response->body = (string)preg_replace_callback('#<main\b[^>]*>(?:<header class="seitenkopf">.*?</header>|(?:<p class="eyebrow">.*?</p>)?<h1>.*?</h1>)?#s', static fn(array $m): string => $m[0] . $kasten, $response->body, 1);
        return $response;
    }

    /** Solange das ausführliche Protokoll an ist, sagt das jede Seite der Basis den Admins. */
    private function protokollHinweis(Request $req, Response $response): Response {
        if (!$this->session || $req->method !== 'GET' || $response->status !== 200 || !str_starts_with((string)$response->header('Content-Type'), 'text/html')) return $response;
        if (($this->session['stage'] ?? '') !== 'full' || (int)($this->session['user_admin'] ?? 0) !== 1 || ($hinweis = Wartung::hinweis()) === '') return $response;
        $response->body = (string)preg_replace_callback('#<main\b[^>]*>(?:<header class="seitenkopf">.*?</header>)?#s', static fn(array $m): string => $m[0] . $hinweis, $response->body, 1);
        return $response;
    }

    private function openSteps(): int {
        try {
            return $this->ov()->open();
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Wer ein Modul installiert hat, wird beim ersten Aufruf nach der Installation dessen Admin (einmalig; weitere Rechte vergibt er unter Benutzer). */
    private function claimFirstAdmin(int $uid): void {
        foreach ($this->db->query("SELECT key,value FROM settings WHERE key LIKE 'erstadmin:%'")->fetchAll() as $row) {
            $id = substr($row['key'], 10);
            if (!$this->modules->has($id)) continue;
            if ((int)$row['value'] === $uid && !isset($this->users->access($uid)[$id])) $this->users->setAccess($uid, $id, true, []);
            $this->db->query('DELETE FROM settings WHERE key=?', [$row['key']]);
        }
    }

    private function nav(): ?array {
        if (($this->session['stage'] ?? '') !== 'full') return null;
        $this->claimFirstAdmin((int)$this->session['user_id']);
        $admin = (int)$this->session['user_admin'] === 1;
        $apps = $settings = $meta = [];
        foreach ($this->users->access((int)$this->session['user_id']) as $id => $a) {
            if (($p = $this->modules->webPath($id)) === null) continue;
            $apps[$p . '/'] = $this->modules->name($id);
            $s = $a['admin'] ? $this->modules->settingsUrl($id) : null;
            if ($s !== null) $settings[$s] = $this->modules->name($id);
            $meta[$p . '/'] = ['id' => $id, 'settings' => $s, 'hinweise' => $this->modules->wantsHints($id), 'rechte' => $a['admin'] ? null : $a['rights']];
        }
        $offen = $admin ? $this->openPaths() : [];
        foreach ($meta as $k => $m) $meta[$k]['todo'] = $m['settings'] !== null ? count(array_keys($offen, $m['settings'], true)) : 0;
        return ['apps' => $apps, 'appmeta' => $meta, 'settings' => $settings, 'login' => $this->session['login'], 'name' => (string)($this->session['display'] ?? ''), 'farbe' => $this->users->farbe((int)$this->session['user_id']), 'admin' => $admin, 'csrf' => $this->session['csrf'],
            'sitzung' => (int)$this->session['remember'] === 1 ? 0 : $this->auth->idleSeconds(), 'karte' => !empty($this->session['karte']) || ($this->req !== null && $this->kartenBrowser($this->req)), 'ton' => $this->tonAn((int)$this->session['user_id']),
            'basis' => $this->users->basisRechte((int)$this->session['user_id']), 'recall' => $this->darfRecall() ? (int)$this->db->setting('recall.zahl') : 0, 'hausbesuche' => $this->darfHausbesuche() ? Hausbesuche::stand($this->db)['heute'] : 0,
            'updates' => $admin && $this->updates ? $this->updates->count() : 0, 'module' => $admin && $this->store ? $this->store->count() : 0, 'sicherung' => $admin && $this->backup ? $this->backup->count() : 0,
            'druckwahl' => $this->dp()->gibtWahl(), 'kimsuche' => KimSuche::an(), 'notruf' => $this->notrufRahmen($this->req, (string)$this->session['csrf']), 'pfad' => $this->req?->path ?? '', 'frage' => http_build_query($this->req?->query ?? []), 'einrichtung' => $admin ? $this->openSteps() : 0, 'offenLogo' => $admin && $this->openSteps() > 0, 'offen' => $admin ? $this->openPaths() : []];
    }

    private function issuer(): string { return $this->config->practice !== '' ? 'Praxisherz ' . $this->config->practice : 'Praxisherz'; }

    /** Nur eigene, einfache Pfade als Weiterleitungsziel (keine fremden Adressen, kein „//“). */
    private function next(string $target): string {
        // Pfad im eigenen Server, auf Wunsch mit einfacher Abfrage (?bereich=…&id=…) und Anker (#feld), damit man nach der Anmeldung wieder genau dort steht.
        return preg_match('#^/(?!/)[A-Za-z0-9/_.-]{0,200}(\?[A-Za-z0-9_.=&%+-]{0,300})?(\#[A-Za-z][A-Za-z0-9_-]{0,60})?$#D', $target) && !str_contains($target, '..') && !str_starts_with($target, '/_') ? $target : '/';
    }

    /** Ziel nach der Code-Eingabe bzw. OTP-Einrichtung (beim Passwortschritt gemerkt). */
    private function takeNext(?string $token): string {
        if (!$token) return '/';
        $key = 'next:' . hash('sha256', $token);
        $next = $this->db->setting($key) ?? '/';
        $this->db->query('DELETE FROM settings WHERE key=?', [$key]);
        return $this->next($next);
    }

    private function checkOrigin(Request $r): void {
        $origin = $r->header('origin');
        $site = $r->header('sec-fetch-site');
        // „null“ schicken Browser z. B. nach einer Weiterleitung oder bei strenger Referrer-Policy; dann zählt Sec-Fetch-Site.
        if ($origin !== '' && $origin !== 'null') {
            if (!preg_match('#^https://([^/]+)$#D', $origin, $m) || !$this->config->ownHost($m[1])) throw new Problem('Anfrage von einer fremden Seite abgelehnt.', 403);
        } elseif ($site !== 'same-origin') {
            throw new Problem('Anfrage ohne Herkunftsangabe abgelehnt.', 403);
        }
    }

    private function checkCsrf(Request $r): void {
        $sent = $r->field('csrf', 100);
        if ($sent === '') $sent = $r->header('x-praxisherz-csrf');
        if (!$this->session || !hash_equals((string)$this->session['csrf'], $sent)) throw new Problem('Die Seite ist veraltet. Bitte neu laden und noch einmal versuchen.', 403);
    }

    private static function jsonBody(Request $r): array {
        $raw = $r->post['json'] ?? '';
        $data = is_string($raw) && strlen($raw) <= 65536 ? json_decode($raw, true) : null;
        if (!is_array($data)) throw new Problem('Ungültige Anfrage.', 400);
        return $data;
    }

    private static function secure(Response $response): Response {
        // „no-cache“ setzt nur die Hülle von „Unterwegs“ (öffentlich, ohne Daten): Mit „no-store“ bleibt in Chromium die Installation ihres Service Workers hängen
        $response->with('Cache-Control', $response->header('Cache-Control') === 'no-cache' ? 'no-cache' : 'no-store')
            ->with('X-Content-Type-Options', 'nosniff')
            ->with('Referrer-Policy', 'same-origin')   // „no-referrer“ ließe Browser bei Formularen „Origin: null“ senden
            ->with('X-Frame-Options', 'DENY')
            ->with('Cross-Origin-Opener-Policy', 'same-origin')
            ->with('Cross-Origin-Resource-Policy', 'same-origin')
            ->with('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), publickey-credentials-get=(self), publickey-credentials-create=(self)');
        if ($response->header('Content-Security-Policy') === null && $response->header('Content-Type') !== null && str_starts_with((string)$response->header('Content-Type'), 'text/html')) {
            $response->with('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; media-src 'self'; frame-ancestors 'none'; base-uri 'none'");     // media-src: „Anhören“ der Telefonansage (Praxis → Öffnungszeiten)
        }
        return $response;
    }
}
