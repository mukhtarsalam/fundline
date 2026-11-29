<?php
session_start();
require_once __DIR__ . '/includes/security.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Use the delete form.');
}
$userId = fundline_positive_id($_SESSION['user_id'] ?? null);
if ($userId === null) {
    http_response_code(401);
    exit('Sign in first.');
}
if (!fundline_csrf_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('The form has expired. Reload the dashboard.');
}
$postId = fundline_positive_id($_POST['id'] ?? null);
if ($postId === null) {
    http_response_code(400);
    exit('Invalid post ID.');
}
require_once __DIR__ . '/includes/db_cons.php';
try {
    $db = mysqli_connect($servername, $db_user, $db_password, $database);
    // Posts use username as the existing ownership key. Resolve it from the user ID.
    $query = $db->prepare('DELETE p FROM posts p INNER JOIN users u ON u.username = p.username WHERE p.id = ? AND u.id = ?');
    $query->bind_param('ii', $postId, $userId);
    $query->execute();
    if ($query->affected_rows !== 1) {
        http_response_code(404);
        exit('Post not found.');
    }
    header('Location: dashboard.php', true, 303);
} catch (mysqli_sql_exception $error) {
    http_response_code(500);
    echo 'The post could not be deleted.';
}
