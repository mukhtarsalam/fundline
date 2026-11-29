<?php
require_once __DIR__ . '/includes/payment.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Invalid payment callback method.');
}
$reference = fundline_payment_reference($_GET['txref'] ?? null);
if ($reference === null) {
    http_response_code(400);
    exit('A valid payment reference is required.');
}
$secret = getenv('FUNDLINE_PAYMENT_SECRET');
if ($secret === false || $secret === '') {
    http_response_code(503);
    exit('Payment verification is unavailable. Your account has not been changed.');
}
try {
    require_once __DIR__ . '/includes/db_cons.php';
    $db = new mysqli($servername, $db_user, $db_password, $database);
    $outcome = fundline_complete_payment($db, $reference, fn($ref) => fundline_fetch_payment($ref, $secret));
    if ($outcome === 'success') {
        header('Location: success.php', true, 303);
        exit;
    }
    http_response_code($outcome === 'unavailable' ? 502 : 400);
    exit('Payment could not be verified. Your account has not been changed.');
} catch (Throwable $error) {
    http_response_code(503);
    exit('Payment verification is unavailable. Your account has not been changed.');
}
