<?php
declare(strict_types=1);

/** Tiny zero-dependency test runner. Usage: php tests/run.php */
require dirname(__DIR__) . '/app/bootstrap.php';

$GLOBALS['__t'] = ['pass' => 0, 'fail' => 0, 'current' => ''];

function test(string $name, callable $fn): void
{
    $GLOBALS['__t']['current'] = $name;
    try {
        $fn();
    } catch (Throwable $e) {
        $GLOBALS['__t']['fail']++;
        echo "  ✗ $name — exception: " . $e->getMessage() . "\n";
    }
}

function eq(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected === $actual) {
        $GLOBALS['__t']['pass']++;
        return;
    }
    $GLOBALS['__t']['fail']++;
    echo '  ✗ ' . $GLOBALS['__t']['current'] . ($msg ? " [$msg]" : '') . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    echo basename($file) . "\n";
    require $file;
}

$t = $GLOBALS['__t'];
echo "\n{$t['pass']} assertions passed, {$t['fail']} failed.\n";
exit($t['fail'] > 0 ? 1 : 0);
