<?php
/**
 * Test runner. Usage: php tests/run.php [filter]
 *
 * Loads every tests/cases/*Test.php, runs the registered tests, prints one
 * line per test and exits non-zero if any fail.
 */

declare( strict_types=1 );

require __DIR__ . '/bootstrap.php';

foreach ( glob( __DIR__ . '/cases/*Test.php' ) as $file ) {
	require $file;
}

$filter = $argv[1] ?? '';
$passed = 0;
$failed = 0;

foreach ( $GLOBALS['scvx_tests'] as $name => $fn ) {
	if ( '' !== $filter && false === stripos( $name, $filter ) ) {
		continue;
	}

	try {
		$fn();
		++$passed;
		echo "PASS  {$name}\n";
	} catch ( Throwable $e ) {
		++$failed;
		echo "FAIL  {$name}\n      " . $e->getMessage() . "\n";
	}
}

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
