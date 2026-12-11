<?php
declare(strict_types=1);
// Nachgestelltes Stripe für die Tests (eingebauter PHP-Server):  php -S 127.0.0.1:<port> lizenzserver/tests/stripe-nachbau.php
// Zustand und alle Anfragen stehen in der Datei aus STRIPE_NACHBAU (JSON). Nur die Teile der Schnittstelle, die der Lizenzserver nutzt.

$datei = (string)getenv('STRIPE_NACHBAU');
$z = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : [];
$z += ['n' => 0, 'anfragen' => [], 'objekte' => []];
$methode = $_SERVER['REQUEST_METHOD'];
$pfad = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$roh = (string)file_get_contents('php://input');
$daten = [];
if ($methode === 'GET') parse_str((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $daten);
else parse_str($roh, $daten);
$z['anfragen'][] = ['methode' => $methode, 'pfad' => $pfad, 'daten' => $daten, 'version' => $_SERVER['HTTP_STRIPE_VERSION'] ?? '', 'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'einmal' => $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''];

function antwort(int $code, array $j): never {
    global $z, $datei;
    file_put_contents($datei, json_encode($z));
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($j);
    exit;
}
function neu(string $praefix): string { global $z; return $praefix . '_nachbau' . (++$z['n']); }

if (!preg_match('#^Bearer (sk|rk)_test_#', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''))) antwort(401, ['error' => ['message' => 'Invalid API Key provided: sk_test_****']]);
if (($z['fehler'] ?? '') === $pfad) antwort(400, ['error' => ['message' => 'Nachgestellter Fehler']]);

$einfach = ['/v1/products' => 'prod', '/v1/tax_rates' => 'txr', '/v1/prices' => 'price', '/v1/customers' => 'cus', '/v1/billing_portal/configurations' => 'bpc'];
if ($methode === 'POST' && isset($einfach[$pfad])) {
    $o = ['id' => neu($einfach[$pfad])] + $daten;
    $z['objekte'][$o['id']] = $o;
    antwort(200, $o);
}
if ($methode === 'GET' && $pfad === '/v1/products') antwort(200, ['object' => 'list', 'data' => []]);
if ($methode === 'POST' && $pfad === '/v1/checkout/sessions') {
    $id = neu('cs');
    $z['objekte'][$id] = ['id' => $id] + $daten;
    antwort(200, ['id' => $id, 'url' => 'https://checkout.stripe.example/c/pay/' . $id]);
}
if ($methode === 'POST' && $pfad === '/v1/billing_portal/sessions') antwort(200, ['id' => neu('bps'), 'url' => 'https://billing.stripe.example/p/session/' . $z['n']]);
if ($methode === 'POST' && preg_match('#^/v1/customers/(cus_\w+)/balance_transactions$#', $pfad, $m)) {
    $id = neu('cbtxn');
    $z['objekte'][$id] = ['id' => $id, 'customer' => $m[1]] + $daten;
    antwort(200, $z['objekte'][$id]);
}
if ($methode === 'POST' && $pfad === '/v1/webhook_endpoints') {
    $id = neu('we');
    $z['objekte'][$id] = ['id' => $id] + $daten;
    antwort(200, ['id' => $id, 'secret' => 'whsec_nachbau' . bin2hex(random_bytes(12))] + $daten);
}
if ($methode === 'DELETE' && preg_match('#^/v1/webhook_endpoints/(we_\w+)$#', $pfad, $m)) {
    unset($z['objekte'][$m[1]]);
    antwort(200, ['id' => $m[1], 'deleted' => true]);
}
// Abos: anlegen (nur für die Tests), lesen, Posten ändern, pausieren
if ($methode === 'POST' && $pfad === '/v1/subscriptions') {
    $id = neu('sub');
    $items = [];
    foreach ((array)($daten['items'] ?? []) as $it) $items[] = ['id' => neu('si'), 'price' => ['id' => $it['price']], 'quantity' => (int)($it['quantity'] ?? 1)];
    $z['objekte'][$id] = ['id' => $id, 'customer' => $daten['customer'] ?? '', 'metadata' => $daten['metadata'] ?? [], 'items' => ['data' => $items]];
    antwort(200, $z['objekte'][$id]);
}
if (preg_match('#^/v1/subscriptions/(sub_\w+)$#', $pfad, $m)) {
    $s = $z['objekte'][$m[1]] ?? antwort(404, ['error' => ['message' => 'No such subscription']]);
    if ($methode === 'POST') {
        if (isset($daten['items'])) {
            $neu = [];
            $alt = array_column($s['items']['data'], null, 'id');
            foreach ((array)$daten['items'] as $it) {
                if (isset($it['id'])) {
                    if (!isset($alt[$it['id']])) antwort(400, ['error' => ['message' => 'unknown item']]);
                    if (($it['deleted'] ?? '') === 'true') { unset($alt[$it['id']]); continue; }
                    $alt[$it['id']]['quantity'] = (int)$it['quantity'];
                } else {
                    $neu[] = ['id' => neu('si'), 'price' => ['id' => $it['price']], 'quantity' => (int)$it['quantity']];
                }
            }
            $s['items']['data'] = array_merge(array_values($alt), $neu);
            $s['proration_behavior'] = $daten['proration_behavior'] ?? '';
        }
        if (array_key_exists('pause_collection', $daten)) $s['pause_collection'] = $daten['pause_collection'] === '' ? null : $daten['pause_collection'];
        $z['objekte'][$m[1]] = $s;
    }
    antwort(200, $s);
}
antwort(404, ['error' => ['message' => 'Unrecognized request URL (' . $methode . ' ' . $pfad . ')']]);
