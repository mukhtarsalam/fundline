<?php
// Legacy Rave v2 verification. The registration integration still needs live review.

function fundline_payment_reference($value): ?string
{
    return is_string($value) && preg_match('/\A[A-Za-z0-9_.:-]{1,255}\z/', $value)
        ? $value : null;
}

function fundline_payment_amount($value): ?string
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
    $value = (string) $value;
    if (!preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $value)) return null;
    $parts = explode('.', $value, 2);
    $whole = ltrim($parts[0], '0');
    return ($whole === '' ? '0' : $whole) . '.' . str_pad($parts[1] ?? '', 2, '0');
}

function fundline_payment_matches(array $response, string $reference, $expectedAmount): bool
{
    $data = $response['data'] ?? null;
    if (($response['status'] ?? null) !== 'success' || !is_array($data)) return false;
    $expected = fundline_payment_amount($expectedAmount);
    return $expected !== null && $expected !== '0.00'
        && ($data['txref'] ?? null) === $reference
        && ($data['status'] ?? null) === 'successful'
        && in_array($data['chargecode'] ?? null, ['00', '0', 0], true)
        && ($data['currency'] ?? null) === 'NGN'
        && fundline_payment_amount($data['amount'] ?? null) === $expected;
}

function fundline_fetch_payment(string $reference, string $secret): ?array
{
    if ($secret === '' || !function_exists('curl_init')) {
        throw new RuntimeException('Payment verification is not configured.');
    }
    $handle = curl_init('https://api.ravepay.co/flwv3-pug/getpaidx/api/v2/verify');
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['txref' => $reference, 'SECKEY' => $secret], JSON_THROW_ON_ERROR),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    if (!is_string($body) || $status !== 200) return null;
    try {
        $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        return is_array($response) ? $response : null;
    } catch (JsonException $error) {
        return null;
    }
}

function fundline_complete_payment(mysqli $db, string $reference, callable $fetch): string
{
    $query = $db->prepare('SELECT id, amount, status FROM users WHERE txref = ? LIMIT 2');
    $query->bind_param('s', $reference);
    $query->execute();
    $result = $query->get_result();
    if ($result->num_rows !== 1) return 'not_found';
    $account = $result->fetch_assoc();
    $response = $fetch($reference);
    if ($response === null) return 'unavailable';
    if (!is_array($response) || !fundline_payment_matches($response, $reference, $account['amount'])) return 'rejected';
    if ((int) $account['status'] === 1) return 'success';
    if ((int) $account['status'] !== 0) return 'rejected';

    // Activate only the same pending account, reference and expected amount read above.
    $update = $db->prepare('UPDATE users SET status = 1 WHERE id = ? AND txref = ? AND amount = ? AND status = 0');
    $update->bind_param('iss', $account['id'], $reference, $account['amount']);
    $update->execute();
    if ($update->affected_rows === 1) return 'success';

    // A concurrent successful callback may already have activated the same account.
    $query->execute();
    $rows = $query->get_result();
    if ($rows->num_rows !== 1) return 'rejected';
    $current = $rows->fetch_assoc();
    return $current['id'] === $account['id'] && (int) $current['status'] === 1
        && fundline_payment_amount($current['amount']) === fundline_payment_amount($account['amount'])
        ? 'success' : 'rejected';
}
