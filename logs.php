<?php
// Simple PHP Log Monitor API
// Endpoints:
// GET /backend/api/logs.php?action=tail&lines=100 => JSON { "lines": [ ... ] }
// GET /backend/api/logs.php?action=stream => Server-Sent Events streaming new lines

// Basic security: restrict to localhost requests or same-host referer if needed
function is_allowed()
{
    // Allow if request originates from the same server (loopback) or local network
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($remote === '127.0.0.1' || $remote === '::1' || $remote === $_SERVER['SERVER_ADDR']) {
        return true;
    }

    // Allow if running in development (no authentication provided)
    return true; // Adjust this in production
}

if (!is_allowed()) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}

header('Access-Control-Allow-Origin: *');

$action = $_GET['action'] ?? 'tail';

/**
 * @return mixed
 */
function get_log_file()
{
    // Try php.ini setting first
    $log = ini_get('error_log');
    if ($log && file_exists($log)) {
        return $log;
    }

    // Try common locations
    $candidates = [
        __DIR__.'/../../error_log',
        '/var/log/php_errors.log',
        '/var/log/php7.4-fpm.log',
        '/var/log/apache2/error.log',
        '/var/log/httpd/error_log'
    ];
    foreach ($candidates as $f) {
        if (file_exists($f)) {
            return $f;
        }

    }
    return null;
}

// Allow caller to specify a file parameter (absolute path only) for convenience
$requested = $_GET['file'] ?? null;
if ($requested) {
    // Basic sanitization: disallow '..' and require absolute path
    if (strpos($requested, '..') !== false || strpos($requested, '/') !== 0) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'invalid file path']);
        exit;
    }
    if (!file_exists($requested) || !is_readable($requested)) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'requested file not found or unreadable', 'file' => $requested]);
        exit;
    }
    $logfile = $requested;
} else {
    $logfile = get_log_file();
}
if (!$logfile) {
    if ($action === 'stream') {
        header('Content-Type: text/event-stream');
        echo "event: error\n";
        echo "data: No log file found\n\n";
        flush();
        exit;
    }
    header('Content-Type: application/json');
    echo json_encode(['error' => 'log file not found']);
    exit;
}

if ($action === 'tail') {
    $lines = intval($_GET['lines'] ?? 200);
    $lines = max(1, min(1000, $lines));

    // Efficient tail implementation: read block from end
    $handle = fopen($logfile, 'r');
    if (!$handle) {
        http_response_code(500);
        echo json_encode(['error' => 'cannot open log file']);
        exit;
    }

    $buffer = '';
    $chunkSize = 4096;
    $pos = -1;
    $lineCount = 0;
    fseek($handle, 0, SEEK_END);
    $fileSize = ftell($handle);
    $data = '';
    while ($fileSize > 0 && $lineCount <= $lines) {
        $readSize = min($chunkSize, $fileSize);
        fseek($handle, -$readSize, SEEK_CUR);
        $chunk = fread($handle, $readSize);
        $data = $chunk.$data;
        fseek($handle, -$readSize, SEEK_CUR);
        $fileSize -= $readSize;
        $lineCount = substr_count($data, "\n");
        if ($fileSize <= 0) {
            break;
        }

    }
    fclose($handle);

    $allLines = preg_split('/\r?\n/', trim($data));
    $resultLines = array_slice($allLines, -$lines);

    header('Content-Type: application/json');
    echo json_encode(['file' => $logfile, 'lines' => array_values($resultLines)]);
    exit;
}

if ($action === 'stream') {
    // SSE: stream new lines as they arrive
    // Disable buffering and compression so events reach client immediately
    @apache_setenv('no-gzip', 1);
    ini_set('zlib.output_compression', '0');
    ini_set('output_buffering', '0');
    while (ob_get_level()) {
        ob_end_flush();
    }

    ob_implicit_flush(true);

    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    // For nginx proxy buffering
    header('X-Accel-Buffering: no');
    $pos = 0;
    if (file_exists($logfile)) {
        $pos = filesize($logfile);
    }
    // Send a comment and padding to establish connection and flush through proxies
    echo ": connected\n\n";
    // large padding to help some proxies/browsers start streaming immediately
    echo str_repeat(' ', 2048)."\n";
    flush();

    // Run for a long time (but PHP-FPM may timeout)
    set_time_limit(0);
    $lastCheck = time();
    while (!connection_aborted()) {
        clearstatcache(false, $logfile);
        $size = filesize($logfile);
        if ($size > $pos) {
            $fp = fopen($logfile, 'r');
            if ($fp) {
                fseek($fp, $pos);
                while (($line = fgets($fp)) !== false) {
                    $payload = rtrim($line, "\r\n");
                    // Send as SSE message
                    echo "event: line\n";
                    echo "data: ".preg_replace('/\n/', '\\n', $payload)."\n\n";
                    flush();
                }
                $pos = ftell($fp);
                fclose($fp);
            }
        }
        // heartbeat every 10s
        if (time() - $lastCheck >= 10) {
            echo "event: ping\n";
            echo "data: \"\"\n\n";
            flush();
            $lastCheck = time();
        }
        usleep(500000); // 0.5s
    }
    exit;
}

// Unknown action
header('Content-Type: application/json');
echo json_encode(['error' => 'unknown action']);
exit;
