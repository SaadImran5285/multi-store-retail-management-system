
<?php

require_once __DIR__ . '/database.php';

function getConnection($branch)
{
    global $servers;

    if (!isset($servers[$branch])) {
        throw new Exception("Invalid branch selected.");
    }

    $server = $servers[$branch];

    $conn = new mysqli(
        $server['host'],
        $server['username'],
        $server['password'],
        $server['database'],
        $server['port']
    );

    $conn->set_charset("utf8mb4");

    return $conn;
}

?>
