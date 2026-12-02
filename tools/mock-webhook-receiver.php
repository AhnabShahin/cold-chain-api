<?php

/**
 * Mock webhook receiver that verifies the HMAC-SHA256 signature.
 *
 * Usage:
 *   WEBHOOK_SECRET=whsec_xxx php -S 127.0.0.1:9000 tools/mock-webhook-receiver.php
 *
 * Point a webhook endpoint at http://127.0.0.1:9000 (enable private URLs in
 * local env: WEBHOOK_ALLOW_PRIVATE_URLS=true). Every delivery is logged with
 * whether the signature matched.
 */

$secret = getenv('WEBHOOK_SECRET') ?: 'whsec_test_secret_change_me';

$body = file_get_contents('php://input');
$headers = function_exists('getallheaders') ? getallheaders() : [];
$headers = array_change_key_case($headers, CASE_LOWER);

$received = $headers['x-signature'] ?? '';
$eventId = $headers['x-event-id'] ?? '(none)';
$expected = 'sha256='.hash_hmac('sha256', $body, $secret);

$valid = hash_equals($expected, $received);

$line = sprintf(
    "[%s] event=%s signature=%s %s\n%s\n\n",
    date('H:i:s'),
    $eventId,
    $valid ? 'VALID' : 'INVALID',
    $valid ? '' : "(expected {$expected}, got {$received})",
    $body
);

fwrite(STDERR, $line);

if (! $valid) {
    http_response_code(401);
    echo json_encode(['error' => 'invalid signature']);

    return;
}

// Simulate occasional failure to exercise retries:
//   FAIL_RATE=0.5 php -S ...   (fails ~50% of the time)
$failRate = (float) (getenv('FAIL_RATE') ?: 0);
if ($failRate > 0 && (mt_rand() / mt_getrandmax()) < $failRate) {
    http_response_code(500);
    echo json_encode(['error' => 'simulated failure']);

    return;
}

http_response_code(200);
echo json_encode(['ok' => true]);
