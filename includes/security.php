<?php
// Shared helpers for the maintenance fixes. These do not certify the rest of the app.

function fundline_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function fundline_csrf_valid($token): bool
{
    return is_string($token) && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function fundline_positive_id($value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function fundline_hash_password(string $password): string
{
    // Argon2id preserves long passwords without bcrypt's 72-byte truncation.
    if (!defined('PASSWORD_ARGON2ID')) {
        throw new RuntimeException('This maintenance version requires PHP Argon2id support.');
    }
    return password_hash($password, PASSWORD_ARGON2ID);
}

function fundline_password_matches(string $password, string $stored, ?string $legacyEscaped = null): bool
{
    if (preg_match('/\A[0-9a-f]{32}\z/i', $stored)) {
        // The old application hashed the database-escaped input, not the raw input.
        return hash_equals(strtolower($stored), md5($legacyEscaped ?? $password));
    }
    return password_verify($password, $stored);
}

function fundline_authenticate(mysqli $db, string $username, string $password): ?array
{
    $query = $db->prepare('SELECT * FROM users WHERE username = ? AND status = 1 LIMIT 2');
    $query->bind_param('s', $username);
    $query->execute();
    $result = $query->get_result();
    if ($result->num_rows !== 1) {
        return null;
    }
    $user = $result->fetch_assoc();
    $stored = $user['password'];
    if (!fundline_password_matches($password, $stored, $db->real_escape_string($password))) {
        return null;
    }
    if (password_needs_rehash($stored, PASSWORD_ARGON2ID)) {
        $replacement = fundline_hash_password($password);
        $update = $db->prepare('UPDATE users SET password = ? WHERE id = ? AND password = ?');
        $update->bind_param('sis', $replacement, $user['id'], $stored);
        $update->execute();
        if ($update->affected_rows !== 1) {
            return null;
        }
    }
    unset($user['password']);
    return $user;
}

function fundline_reset_password(mysqli $db, string $token, string $password): bool
{
    if (!preg_match('/\A[0-9a-f]{100}\z/i', $token)) {
        return false;
    }
    $hash = fundline_hash_password($password);
    $db->begin_transaction();
    try {
        $query = $db->prepare('SELECT email FROM password_resets WHERE token = ? FOR UPDATE');
        $query->bind_param('s', $token);
        $query->execute();
        $result = $query->get_result();
        if ($result->num_rows !== 1) {
            $db->rollback();
            return false;
        }
        $email = $result->fetch_assoc()['email'];
        $update = $db->prepare('UPDATE users SET password = ? WHERE email = ?');
        $update->bind_param('ss', $hash, $email);
        $update->execute();
        if ($update->affected_rows !== 1) {
            $db->rollback();
            return false;
        }
        $consume = $db->prepare('DELETE FROM password_resets WHERE email = ?');
        $consume->bind_param('s', $email);
        $consume->execute();
        $db->commit();
        return true;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
