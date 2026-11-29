<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/payment.php';
require_once __DIR__ . '/../includes/db_cons.php';
if ($database !== 'fundline_test') throw new RuntimeException('Use fundline_test only.');
$db = new mysqli($servername, $db_user, $db_password, $database);
function payment_check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$db->query('ALTER TABLE users ADD txref VARCHAR(255), ADD amount DECIMAL(12,2)');
$db->query("UPDATE users SET txref = CONCAT('test-reference-', id), amount = 2000, status = 0");
$valid = ['status' => 'success', 'data' => ['txref' => 'test-reference-1', 'status' => 'successful', 'chargecode' => '00', 'currency' => 'NGN', 'amount' => 2000]];
payment_check(fundline_payment_matches($valid, 'test-reference-1', '2000.00'), 'Canonical amount matches');
payment_check(fundline_payment_reference("ref' OR 1=1") === null, 'Malformed reference rejected');
payment_check(fundline_payment_reference([]) === null, 'Array reference rejected');
payment_check(fundline_payment_amount('2e3') === null, 'Ambiguous amount rejected');
foreach (['txref' => 'another-reference', 'status' => 'failed', 'chargecode' => '99', 'currency' => 'USD', 'amount' => 1999.99] as $field => $value) {
    $bad = $valid; $bad['data'][$field] = $value;
    payment_check(fundline_complete_payment($db, 'test-reference-1', fn() => $bad) === 'rejected', 'Mismatched ' . $field . ' rejected');
}
payment_check(fundline_complete_payment($db, 'test-reference-1', fn() => null) === 'unavailable', 'Transport or JSON failure leaves account unchanged');
payment_check(fundline_complete_payment($db, 'test-reference-1', fn() => ['status' => 'error']) === 'rejected', 'Gateway failure rejected');
payment_check($db->query('SELECT COUNT(*) AS n FROM users')->fetch_assoc()['n'] == 3, 'Failure did not delete an account');
payment_check($db->query('SELECT SUM(status) AS n FROM users')->fetch_assoc()['n'] == 0, 'Failure did not activate an account');
payment_check(fundline_complete_payment($db, "test-reference-1' OR 1=1 --", fn() => $valid) === 'not_found', 'Lookup uses a bound reference');
payment_check(fundline_complete_payment($db, 'test-reference-1', fn() => $valid) === 'success', 'Verified payment activates account');
payment_check(fundline_complete_payment($db, 'test-reference-1', fn() => $valid) === 'success', 'Repeated verified callback is idempotent');
payment_check($db->query('SELECT SUM(status) AS n FROM users')->fetch_assoc()['n'] == 1, 'Only the matching account was activated');
// The amount changes while the provider response is in flight: do not activate.
$second = $valid; $second['data']['txref'] = 'test-reference-2';
$changed = function () use ($db, $second) { $db->query('UPDATE users SET amount = 3000 WHERE id = 2'); return $second; };
payment_check(fundline_complete_payment($db, 'test-reference-2', $changed) === 'rejected', 'Changed expected amount blocks activation');
payment_check($db->query('SELECT status FROM users WHERE id = 2')->fetch_assoc()['status'] == 0, 'Changed account stays pending');
// Restore the original authentication fixture state for the HTTP tests.
$db->query('UPDATE users SET status = CASE WHEN id = 3 THEN 0 ELSE 1 END');
echo "Mock payment verification, failure preservation, bound-reference and idempotency tests passed.\n";
