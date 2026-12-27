<?php
/**
 * Checks the CSV rows on every supported PHP version.
 *
 * Uses only PHP 7.2 syntax, unlike test-bug-fix.php, so it can run on the
 * oldest supported version:
 *   docker run --rm -v "$PWD:/app:ro" php:7.2-cli php /app/tests/php/test-csv-export.php
 *
 * Exits 0 on success, 1 on failure.
 */

error_reporting(E_ALL);
define('ABSPATH', __DIR__ . '/');
function add_action() {}
function add_filter() {}
require dirname(__DIR__, 2) . '/wp-content/plugins/delete-disable-comments/includes/functions.php';

set_error_handler(function ($severity, $message) {
    throw new ErrorException($message, 0, $severity);
});

$rows = array(
    'plain'            => array(array('1', 'text', ''), "1,text,\n"),
    'quotes and comma' => array(array('a "b", c', 'x'), "\"a \"\"b\"\", c\",x\n"),
    'backslash quote'  => array(array('a \\" b', 'x'), "\"a \\\"\" b\",x\n"),
    'final backslash'  => array(array('C:\\dir, D:\\', 'x'), "\"C:\\dir, D:\\\",x\n"),
    'line break'       => array(array("one\ntwo", 'ä€😀'), "\"one\ntwo\",ä€😀\n"),
    'integers'         => array(array(5, 0), "5,0\n"),
);

$failed = 0;
foreach ($rows as $label => $case) {
    $stream = fopen('php://temp', 'w+');
    try {
        ddwpc_put_csv_row($stream, $case[0]);
        rewind($stream);
        $actual = stream_get_contents($stream);
    } catch (ErrorException $error) {
        $actual = $error->getMessage();
    }
    fclose($stream);
    if ($actual === $case[1]) {
        echo "  ok  CSV row: $label\n";
    } else {
        $failed++;
        echo "  FAIL CSV row: $label\n    expected: " . json_encode($case[1]) . "\n    actual:   " . json_encode($actual) . "\n";
    }
}

echo 0 === $failed ? 'All CSV assertions passed on PHP ' . PHP_VERSION . ".\n" : "$failed failed assertion(s) on PHP " . PHP_VERSION . ".\n";
exit(0 === $failed ? 0 : 1);
