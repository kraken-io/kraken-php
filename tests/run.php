<?php

/**
 * Dependency-free test runner for the 1.x SDK (PHP 5.5 - 8.5).
 *
 *   php tests/run.php
 *
 * Starts tests/stub-server.php with PHP's built-in web server and points the
 * client at it, so no request ever reaches api.kraken.io. Any PHP notice,
 * warning or deprecation raised while the tests run counts as a failure.
 */

error_reporting(-1);
ini_set('display_errors', 'stderr');

require dirname(__DIR__) . '/lib/Kraken.php';

/**
 * Points a client at another base URL. $baseUrl is private so that it can never
 * clash with properties of user subclasses, hence the reflection.
 */
function baseUrlProperty()
{
    $property = new ReflectionProperty('Kraken', 'baseUrl');
    if (PHP_VERSION_ID < 80100) {
        $property->setAccessible(true); // implicit since 8.1, deprecated in 8.5
    }

    return $property;
}

$failures = array();
$passed = 0;
$phpErrors = array();

set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$phpErrors) {
    if (!(error_reporting() & $errno)) {
        return false; // suppressed with @
    }
    $phpErrors[] = "$errstr in $errfile:$errline";

    return true;
});

function check($name, $condition, $details = null)
{
    global $failures, $passed;

    if ($condition) {
        $passed++;
    } else {
        $failures[] = $name . ($details === null ? '' : "\n    " . var_export($details, true));
    }
}

function startStubServer()
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr($name, strrpos($name, ':') + 1);

    $command = 'exec ' . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' '
        . escapeshellarg(__DIR__ . '/stub-server.php') . ' >/dev/null 2>&1';
    $process = proc_open($command, array(), $pipes);

    for ($i = 0; $i < 100; $i++) {
        $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($connection) {
            fclose($connection);

            return array($process, 'http://127.0.0.1:' . $port);
        }
        usleep(50000);
    }

    proc_terminate($process);
    fwrite(STDERR, "Could not start the stub server\n");
    exit(1);
}

function client($baseUrl)
{
    $kraken = new Kraken('key', 'secret', 5);
    baseUrlProperty()->setValue($kraken, $baseUrl);

    return $kraken;
}

list($server, $baseUrl) = startStubServer();
$auth = array('api_key' => 'key', 'api_secret' => 'secret');

// url()
$result = client($baseUrl)->url(array('url' => 'https://example.com/a.jpg', 'wait' => true));
check('url: posts JSON to /v1/url',
    $result['success'] === true && $result['method'] === 'POST' && $result['path'] === '/v1/url'
        && $result['content_type'] === 'application/json',
    $result);
check('url: sends auth and options',
    $result['data'] === array('auth' => $auth, 'url' => 'https://example.com/a.jpg', 'wait' => true),
    $result);

// upload()
$file = tempnam(sys_get_temp_dir(), 'kraken-test-');
$contents = str_repeat(sha1(uniqid('', true)), 2000);
file_put_contents($file, $contents);
$result = client($baseUrl)->upload(array('file' => $file, 'wait' => true));
unlink($file);
check('upload: posts multipart to /v1/upload',
    $result['success'] === true && $result['path'] === '/v1/upload'
        && strpos($result['content_type'], 'multipart/form-data') === 0,
    $result);
check('upload: sends the file unchanged',
    isset($result['file']) && $result['file']['size'] === strlen($contents) && $result['file']['sha1'] === sha1($contents),
    $result);
check('upload: sends auth and options without the local path',
    $result['data'] === array('auth' => $auth, 'wait' => true),
    $result);

$result = client($baseUrl)->upload(array('wait' => true));
check('upload: missing file parameter',
    $result === array('success' => false, 'error' => 'File parameter was not provided'),
    $result);

$result = client($baseUrl)->upload(array('file' => '/does/not/exist.jpg'));
check('upload: nonexistent file',
    $result === array('success' => false, 'error' => 'File `/does/not/exist.jpg` does not exist'),
    $result);

// status()
$result = client($baseUrl)->status();
check('status: posts only credentials to /user_status',
    $result['path'] === '/user_status' && $result['data'] === array('auth' => $auth),
    $result);

// Error handling
$result = client($baseUrl . '/status/502')->status();
check('non-JSON response reports HTTP status and body',
    $result === array(
        'success' => false,
        'error' => 'Unexpected response from Kraken.io API (HTTP 502): <html><body>Stub error 502</body></html>',
    ),
    $result);

$result = client('http://127.0.0.1:9')->status();
check('connection error reports the cURL error',
    $result['success'] === false && strpos($result['error'], 'cURL Error: ') === 0 && $result['error'] !== 'cURL Error: ',
    $result);

// Defaults
check('default base URL is the production API',
    baseUrlProperty()->getValue(new Kraken('key', 'secret')) === 'https://api.kraken.io');

// A user subclass declaring its own private $baseUrl must keep working.
eval('class UserKraken extends Kraken { private $baseUrl = "mine"; public function mine() { return $this->baseUrl; } }');
$userKraken = new UserKraken('key', 'secret');
check('user subclasses may declare their own $baseUrl', $userKraken->mine() === 'mine');

proc_terminate($server);
proc_close($server);
restore_error_handler();

check('no PHP notices, warnings or deprecations', $phpErrors === array(), $phpErrors);

echo 'PHP ' . PHP_VERSION . ': ' . $passed . ' passed, ' . count($failures) . ' failed' . PHP_EOL;
foreach ($failures as $failure) {
    echo '  FAIL ' . $failure . PHP_EOL;
}

exit($failures === array() ? 0 : 1);
