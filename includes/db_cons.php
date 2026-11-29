<?php
// Configure the local or deployed environment; do not commit credentials.
$servername = getenv('FUNDLINE_DB_HOST') ?: '127.0.0.1';
$db_user = getenv('FUNDLINE_DB_USER');
$db_password = getenv('FUNDLINE_DB_PASSWORD');
$database = getenv('FUNDLINE_DB_NAME');
if ($db_user === false || $db_password === false || !$database) {
    throw new RuntimeException('Set FUNDLINE_DB_USER, FUNDLINE_DB_PASSWORD and FUNDLINE_DB_NAME.');
}
ini_set('mysqli.default_port', getenv('FUNDLINE_DB_PORT') ?: '3306');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
