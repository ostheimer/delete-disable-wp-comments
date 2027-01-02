<?php
/**
 * Checks that every bundled translation is complete.
 *
 * Compares the texts used in the plugin code with each compiled .mo file:
 *   - every text has a translation,
 *   - placeholders such as %d and %s survive the translation,
 *   - texts used in JavaScript contain no straight quotes or ampersands, because
 *     esc_html__() would turn them into visible HTML entities there.
 *
 * Run:
 *   php tests/php/test-translations.php
 *
 * Exits 0 on success, 1 on any failed assertion.
 */

declare(strict_types=1);

$plugin_dir = dirname(__DIR__, 2) . '/wp-content/plugins/delete-disable-comments';
$failures   = array();

function placeholders(string $text): array {
    preg_match_all('/%(?:\d+\$)?[ds]/', $text, $m);
    sort($m[0]);
    return $m[0];
}

/** Returns the translations of a .mo file, keyed by the singular source text. */
function read_mo(string $file): array {
    $data   = (string) file_get_contents($file);
    $header = unpack('Vmagic/Vrevision/Vcount/Voriginals/Vtranslations', $data);
    if (0x950412de !== $header['magic']) {
        return array();
    }
    $entries = array();
    for ($i = 0; $i < $header['count']; $i++) {
        $o = unpack('Vlength/Voffset', $data, $header['originals'] + 8 * $i);
        $t = unpack('Vlength/Voffset', $data, $header['translations'] + 8 * $i);

        $source           = explode("\0", substr($data, $o['offset'], $o['length']))[0];
        $entries[$source] = explode("\0", substr($data, $t['offset'], $t['length']));
    }
    return $entries;
}

// Collect the source texts from the code, so a text missing in the .pot is found too.
$sources = array();
$js_only = array();
foreach (array('delete-disable-comments.php', 'admin/admin-page.php', 'includes/functions.php') as $file) {
    $code = (string) file_get_contents("$plugin_dir/$file");
    preg_match_all('/\b(?:esc_html__|esc_html_e|esc_attr__|esc_attr_e|__|_e|_n)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/', $code, $m);
    foreach ($m[1] as $text) {
        $sources[stripslashes($text)] = true;
    }
    preg_match_all('/=> esc_html__\(\'((?:[^\'\\\\]|\\\\.)*)\'/', $code, $m);
    foreach ($m[1] as $text) {
        $js_only[stripslashes($text)] = true;
    }
}
$sources = array_keys($sources);
if (count($sources) < 90 || count($js_only) < 25) {
    $failures[] = 'could not collect the source texts from the code';
}

// "en" and "en_US" show the source texts anyway and are not maintained.
$files = array_filter(
    (array) glob("$plugin_dir/languages/delete-disable-comments-*.mo"),
    static function ($file) {
        return !preg_match('/-en(?:_US)?\.mo$/', (string) $file);
    }
);
if (count($files) < 28) {
    $failures[] = 'translation files are missing, found ' . count($files);
}

foreach ($files as $file) {
    $locale  = substr(basename((string) $file, '.mo'), strlen('delete-disable-comments-'));
    $entries = read_mo((string) $file);
    $before  = count($failures);
    foreach ($sources as $source) {
        $forms = $entries[$source] ?? array('');
        foreach ($forms as $form) {
            if ('' === $form) {
                $failures[] = "$locale: not translated: $source";
            } elseif (placeholders($form) !== placeholders($source)) {
                $failures[] = "$locale: placeholders differ: $source";
            } elseif (isset($js_only[$source]) && false === strpos($source, '&') && preg_match('/[\'"&<>]/', $form)) {
                $failures[] = "$locale: character needs escaping in JavaScript text: $source";
            }
        }
    }
    echo ($before === count($failures) ? '  ok   ' : '  FAIL ') . "$locale\n";
}

echo "\n--- Summary ---\n";
if (0 === count($failures)) {
    echo count($sources) . ' texts complete in ' . count($files) . " translations.\n";
    exit(0);
}
echo count($failures) . " failed assertion(s):\n" . implode("\n", $failures) . "\n";
exit(1);
