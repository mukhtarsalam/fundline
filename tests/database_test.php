<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db_cons.php';
if ($database !== 'fundline_test') throw new RuntimeException('Use the disposable fundline_test database only.');
$db = new mysqli($servername, $db_user, $db_password);
$db->query('CREATE DATABASE IF NOT EXISTS fundline_test');
$db->select_db('fundline_test');
foreach (['password_resets', 'posts', 'users', 'categories'] as $table) $db->query("DROP TABLE IF EXISTS $table");
$db->query('CREATE TABLE categories (id INT PRIMARY KEY, slug VARCHAR(255), description VARCHAR(255)) ENGINE=InnoDB');
$db->query('CREATE TABLE users (id INT PRIMARY KEY, username VARCHAR(255) UNIQUE, name VARCHAR(255), email VARCHAR(255) UNIQUE, contact VARCHAR(50), password VARCHAR(255), status INT) ENGINE=InnoDB');
$db->query('CREATE TABLE posts (id INT PRIMARY KEY, username VARCHAR(255), proposal_title VARCHAR(255), summary TEXT, post_date VARCHAR(20)) ENGINE=InnoDB');
$db->query('CREATE TABLE password_resets (email VARCHAR(255), token VARCHAR(100) UNIQUE) ENGINE=InnoDB');
$legacyPassword = "legacy'password\\value";
$users = [
    [1, 'owner', md5($db->real_escape_string($legacyPassword)), 1],
    [2, 'other', fundline_hash_password('other-test-password'), 1],
    [3, 'inactive', md5('inactive-test-password'), 0],
];
$insert = $db->prepare('INSERT INTO users VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ($users as [$id, $username, $password, $status]) {
    $name = 'Test Person'; $email = $username . '@example.invalid'; $contact = '';
    $insert->bind_param('isssssi', $id, $username, $name, $email, $contact, $password, $status);
    $insert->execute();
}
$db->query("INSERT INTO posts VALUES (1, 'owner', 'Test proposal', 'Fixture', '2026-11-29'), (2, 'other', 'Other proposal', 'Fixture', '2026-11-29')");
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
check(fundline_authenticate($db, 'owner', 'wrong') === null, 'Incorrect legacy login rejected');
$before = $db->query('SELECT password FROM users WHERE id = 1')->fetch_assoc()['password'];
check(strlen($before) === 32, 'Failed login did not upgrade a hash');
check(fundline_authenticate($db, 'owner', $legacyPassword)['id'] === 1, 'Escaped legacy password authenticates');
$upgraded = $db->query('SELECT password FROM users WHERE id = 1')->fetch_assoc()['password'];
check(password_verify($legacyPassword, $upgraded), 'Successful login persists a modern hash of the raw password');
check(fundline_authenticate($db, 'owner', $legacyPassword)['id'] === 1, 'Upgraded login remains compatible');
check(fundline_authenticate($db, "owner' OR 1=1 --", $legacyPassword) === null, 'Username is a bound value');
check(fundline_authenticate($db, 'inactive', 'inactive-test-password') === null, 'Inactive account remains rejected');
$token = bin2hex(random_bytes(50));
$reset = $db->prepare('INSERT INTO password_resets (email, token) VALUES (?, ?)');
$email = 'other@example.invalid'; $reset->bind_param('ss', $email, $token); $reset->execute();
check(!fundline_reset_password($db, 'invalid', 'replacement'), 'Malformed reset token fails');
check(fundline_reset_password($db, $token, 'replacement-test-password'), 'Valid reset succeeds');
check(!fundline_reset_password($db, $token, 'second-password'), 'Reset token cannot be reused');
check(fundline_authenticate($db, 'other', 'replacement-test-password')['id'] === 2, 'Reset stores a modern usable hash');
echo "Database authentication, migration and reset tests passed.\n";
