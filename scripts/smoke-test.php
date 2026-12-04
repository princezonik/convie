<?php
/**
 * End-to-end check of the whole marketplace through the public gateway:
 * vendor onboarding, moderation, checkout with the fake gateway, events,
 * shipping, delivery, notifications, refunds and the ledger.
 *
 * Run it with scripts/smoke-test.sh (inside the Docker network). Env:
 *   BASE_URL     gateway, default http://nginx
 *   MAILPIT_URL  to read verification codes, default http://mailpit:8025
 *   MAIL_LOG     alternatively, a log file the notification service writes mail to
 *   ADMIN_EMAIL / ADMIN_PASSWORD  an existing admin (the .sh wrapper creates one)
 */

$base = rtrim(getenv('BASE_URL') ?: 'http://nginx', '/');
$mailpit = rtrim(getenv('MAILPIT_URL') ?: 'http://mailpit:8025', '/');
$mailLog = getenv('MAIL_LOG') ?: null;
$run = substr(md5((string) microtime(true)), 0, 6);
$failures = 0;

function call(string $method, string $path, array $body = [], ?string $token = null, bool $raw = false): array
{
    global $base;
    $ch = curl_init($base.$path);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($body && $method !== 'GET') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    if ($raw) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $token ? ['Authorization: Bearer '.$token] : []);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($body));
    }
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $location = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);

    return ['status' => $status, 'json' => json_decode((string) $response, true) ?? [], 'body' => (string) $response, 'location' => $location];
}

function check(string $label, bool $ok, $detail = null): void
{
    global $failures;
    echo ($ok ? "  ✓ " : "  ✗ ").$label.($ok || $detail === null ? '' : ' — '.json_encode($detail)).PHP_EOL;
    $failures += $ok ? 0 : 1;
}

function expect(array $res, int $status, string $label): array
{
    check($label, $res['status'] === $status, ['status' => $res['status'], 'body' => mb_substr($res['body'], 0, 400)]);
    if ($res['status'] !== $status) {
        global $failures;
        echo PHP_EOL."Stopping: a later step depends on this one. {$failures} failure(s).".PHP_EOL;
        exit(1);
    }

    return $res['json'];
}

/** Events are asynchronous: poll until the condition holds. */
function eventually(string $label, callable $condition, int $seconds = 30)
{
    $until = time() + $seconds;
    do {
        $value = $condition();
        if ($value) {
            check($label, true);

            return $value;
        }
        usleep(500_000);
    } while (time() < $until);

    check($label, false, 'timed out after '.$seconds.'s');
    exit(1);
}

function verificationCode(string $email): string
{
    global $mailpit, $mailLog;

    return eventually("verification email reached {$email}", function () use ($email, $mailpit, $mailLog) {
        if ($mailLog) {
            $log = @file_get_contents($mailLog) ?: '';
            $pos = strrpos($log, 'To: '.$email);
            if ($pos !== false && preg_match('/\b(\d{6})\b/', substr($log, $pos), $m)) {
                return $m[1];
            }

            return null;
        }
        $search = json_decode((string) @file_get_contents($mailpit.'/api/v1/search?query='.urlencode('to:'.$email.' subject:"verification code"')), true);
        $id = $search['messages'][0]['ID'] ?? null;
        if (! $id) {
            return null;
        }
        $message = json_decode((string) file_get_contents($mailpit.'/api/v1/message/'.$id), true);

        return preg_match('/\b(\d{6})\b/', $message['Text'] ?? '', $m) ? $m[1] : null;
    });
}

function signUp(string $name, string $email): string
{
    $res = expect(call('POST', '/api/auth/register', ['name' => $name, 'email' => $email, 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1']), 201, "register {$email}");
    expect(call('POST', '/api/auth/email/verify', ['code' => verificationCode($email)], $res['token']), 200, "verify {$email}");

    return $res['token'];
}

function login(string $email, string $password = 'secret-pass-1'): string
{
    return expect(call('POST', '/api/auth/login', ['email' => $email, 'password' => $password]), 200, "sign in {$email}")['token'];
}

echo "Convie smoke test against {$base} (run {$run})".PHP_EOL.PHP_EOL;

echo "Admin".PHP_EOL;
$admin = login(getenv('ADMIN_EMAIL') ?: 'admin@convie.local', getenv('ADMIN_PASSWORD') ?: 'admin-pass-1');

echo PHP_EOL."Vendor onboarding".PHP_EOL;
$vendorEmail = "vendor-{$run}@example.com";
$vendorToken = signUp('Ada Obi', $vendorEmail);
$vendor = expect(call('POST', '/api/vendors', [
    'business_name' => "Ada Crafts {$run}", 'business_type' => 'individual', 'country' => 'NG',
    'email' => $vendorEmail, 'phone' => '+2348012345678', 'address' => '12 Allen Avenue, Ikeja, Lagos',
    'kyc_id_type' => 'bvn', 'kyc_id_number' => '22123456789',
    'payout_method' => 'bank', 'payout_bank_code' => '058', 'payout_bank_name' => 'GTBank',
    'payout_account_number' => '0123456789', 'payout_account_name' => 'Ada Obi',
], $vendorToken), 201, 'apply to sell')['data'];
check('KYC and account numbers are masked', ! str_contains(json_encode($vendor), '22123456789') && ! str_contains(json_encode($vendor), '0123456789'));

$pending = expect(call('GET', '/api/admin/vendors?status=pending', [], $admin), 200, 'admin sees pending vendors');
check('new vendor is in the queue', in_array($vendor['id'], array_column($pending['data'], 'id')));
expect(call('POST', "/api/admin/vendors/{$vendor['id']}/approve", [], $admin), 200, 'admin approves vendor');

eventually('vendor_owner role granted (auth consumed vendor.approved)', fn () => in_array('vendor_owner', call('GET', '/api/auth/user', [], $vendorToken)['json']['user']['roles'] ?? []));
$vendorToken = login($vendorEmail); // fresh token: services cache roles per token for 60 s

echo PHP_EOL."Catalogue".PHP_EOL;
$products = [];
foreach ([['Ankara tote', 2500000, 5], ['Beaded necklace', 850000, 3]] as [$name, $price, $stock]) {
    $p = null;
    eventually("product-service knows the vendor", function () use (&$p, $name, $price, $stock, $vendorToken) {
        $res = call('POST', '/api/products', ['name' => $name, 'category' => 'crafts', 'price_minor' => $price, 'stock' => $stock], $vendorToken);
        $p = $res['status'] === 201 ? $res['json']['data'] : null;

        return $p;
    });
    check("“{$name}” waits for review (first 10 listings)", $p['status'] === 'pending_review');
    expect(call('POST', "/api/admin/products/{$p['id']}/approve", [], $admin), 200, "admin approves “{$name}”");
    $products[] = $p;
}
$listed = expect(call('GET', '/api/products?vendor_id='.$vendor['id']), 200, 'public catalogue');
check('both products are listed', $listed['total'] === 2);

echo PHP_EOL."Buying".PHP_EOL;
$buyerEmail = "buyer-{$run}@example.com";
$buyer = signUp('Bola Ade', $buyerEmail);
expect(call('POST', '/api/cart/items', ['product_id' => $products[0]['id'], 'quantity' => 2], $buyer), 201, 'add 2 totes to cart');
$cart = expect(call('POST', '/api/cart/items', ['product_id' => $products[1]['id'], 'quantity' => 1], $buyer), 201, 'add a necklace')['data'];
check('cart groups by vendor', count($cart['vendors']) === 1 && $cart['item_count'] === 3);

$address = ['name' => 'Bola Ade', 'line1' => '3 Marina', 'city' => 'Lagos', 'country' => 'NG', 'phone' => '+2348011111111'];
$checkout = expect(call('POST', '/api/checkout', ['shipping_address' => $address], $buyer), 201, 'checkout')['data'];
$order = $checkout['order'];
$expectedTotal = 2 * 2500000 + 850000 + 300000;
check('total is goods plus one shipping fee', $order['total_minor'] === $expectedTotal, $order['total_minor']);
check('stock was reserved', call('GET', '/api/products/'.$products[1]['id'])['json']['data']['stock'] === 2);

$reference = $checkout['payment']['reference'];
$pay = call('POST', "/api/payments/fake/{$reference}", ['outcome' => 'success'], null, true);
check('fake gateway redirects back to the site', $pay['status'] === 302 && str_contains((string) $pay['location'], "reference={$reference}"), $pay);

eventually('order marked paid (payment.succeeded → order)', fn () => call('GET', "/api/orders/{$order['id']}", [], $buyer)['json']['data']['status'] === 'paid');
eventually('cart emptied (order.paid → cart)', fn () => call('GET', '/api/cart', [], $buyer)['json']['data']['item_count'] === 0);
eventually('buyer has an order receipt (order.paid → notification)', fn () => in_array('order_receipt', array_column(call('GET', '/api/notifications', [], $buyer)['json']['data'] ?? [], 'template')));

echo PHP_EOL."Fulfilment".PHP_EOL;
$sub = eventually('vendor sees the paid order', fn () => call('GET', '/api/vendor/orders', [], $vendorToken)['json']['data'][0] ?? null);
check('vendor net is subtotal + shipping − 8% commission', $sub['vendor_net_minor'] === 5850000 + 300000 - 468000, $sub['vendor_net_minor']);
expect(call('POST', "/api/vendor/orders/{$sub['id']}/ship", ['carrier' => 'GIG Logistics', 'tracking_number' => "GIG{$run}"], $vendorToken), 200, 'vendor marks shipped');
expect(call('POST', "/api/orders/{$order['id']}/sub-orders/{$sub['id']}/confirm-delivery", [], $buyer), 200, 'buyer confirms delivery');

$balance = eventually('vendor balance shows the earnings (order.paid → payout ledger)', fn () => ($b = call('GET', '/api/payouts/balance', [], $vendorToken)['json']['data'] ?? null) && $b['pending_minor'] === $sub['vendor_net_minor'] ? $b : null);
eventually('release scheduled after delivery (order.delivered → payout)', fn () => call('GET', '/api/payouts/balance', [], $vendorToken)['json']['data']['next_release_at'] ?? null);
eventually('buyer can review what was delivered (order.delivered → review)', fn () => count(call('GET', '/api/reviews/eligible', [], $buyer)['json']['data'] ?? []) === 2);
expect(call('POST', '/api/reviews', ['product_id' => $products[0]['id'], 'rating' => 5, 'title' => 'Lovely'], $buyer), 201, 'buyer leaves a review');

echo PHP_EOL."Refund".PHP_EOL;
expect(call('POST', '/api/cart/items', ['product_id' => $products[1]['id'], 'quantity' => 1], $buyer), 201, 'buy another necklace');
$second = expect(call('POST', '/api/checkout', ['shipping_address' => $address], $buyer), 201, 'checkout again')['data'];
call('POST', "/api/payments/fake/{$second['payment']['reference']}", ['outcome' => 'success'], null, true);
eventually('second order paid', fn () => call('GET', "/api/orders/{$second['order']['id']}", [], $buyer)['json']['data']['status'] === 'paid');
$subId = $second['order']['sub_orders'][0]['id'];
expect(call('POST', "/api/admin/orders/{$second['order']['id']}/sub-orders/{$subId}/refund", ['reason' => 'Smoke test refund'], $admin), 201, 'admin refunds it');
eventually('sub-order refunded (payment.refunded → order)', fn () => call('GET', "/api/orders/{$second['order']['id']}", [], $buyer)['json']['data']['sub_orders'][0]['status'] === 'refunded');

echo PHP_EOL."Ledger".PHP_EOL;
eventually('vendor balance back to the first order only (refund reversed)', fn () => call('GET', '/api/payouts/balance', [], $vendorToken)['json']['data']['pending_minor'] === $sub['vendor_net_minor']);
$tb = expect(call('GET', '/api/finance/trial-balance', [], $admin), 200, 'trial balance');
check('every currency balances', array_reduce($tb['data']['totals'], fn ($ok, $t) => $ok && $t['balanced'], true), $tb['data']['totals']);
$audit = expect(call('GET', '/api/admin/audit-log', [], $admin), 200, 'audit log');
check('admin actions were audited', count(array_filter($audit['data'], fn ($a) => $a['outcome'] === 'succeeded')) >= 4);

echo PHP_EOL.($failures ? "{$failures} check(s) failed." : 'All checks passed.').PHP_EOL;
exit($failures ? 1 : 0);
