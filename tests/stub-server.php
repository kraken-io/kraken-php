<?php

/**
 * Router for `php -S`: a tiny stand-in for api.kraken.io used by tests/run.php.
 * Written for PHP 5.4+ so it runs on every PHP version the 1.x SDK supports.
 *
 * Every endpoint echoes back what it received. Special path prefixes:
 *   /status/{code}/...  respond with that HTTP status and a non-JSON body
 */

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#^/status/(\d{3})/#', $path, $m)) {
    http_response_code((int) $m[1]);
    header('Content-Type: text/html');
    echo '<html><body>Stub error ' . $m[1] . '</body></html>';

    return;
}

$received = array(
    'success' => true,
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $path,
    // PHP 5.4/5.5's built-in server only exposes HTTP_CONTENT_TYPE.
    'content_type' => isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE']
        : (isset($_SERVER['HTTP_CONTENT_TYPE']) ? $_SERVER['HTTP_CONTENT_TYPE'] : null),
);

if (!empty($_FILES)) {
    $received['file'] = array(
        'name' => $_FILES['file']['name'],
        'size' => $_FILES['file']['size'],
        'sha1' => sha1_file($_FILES['file']['tmp_name']),
    );
    $received['data'] = json_decode(isset($_POST['data']) ? $_POST['data'] : 'null', true);
} else {
    $received['data'] = json_decode((string) file_get_contents('php://input'), true);
}

header('Content-Type: application/json');
echo json_encode($received);
