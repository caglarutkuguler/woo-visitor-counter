<?php
/**
 * Assert tests: php tests/RulesTest.php
 *
 * @package Megventure\Woo\VisitorCounter
 */

// phpcs:disable

if ( ! defined( 'ABSPATH' ) ) {
	// Outside WordPress only the command line test may load this file.
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ );
}

require __DIR__ . '/../includes/class-rules.php';

use Megventure\Woo\VisitorCounter\Rules;

$n    = 0;
$fail = 0;
function check( $label, $ok ) {
	global $n, $fail;
	++$n;
	if ( ! $ok ) {
		++$fail;
		echo "FAIL: $label\n";
	}
}

$chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
check( 'person', ! Rules::is_bot( $chrome ) );
check( 'empty name', Rules::is_bot( '' ) );
check( 'googlebot', Rules::is_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1)' ) );
check( 'headless', Rules::is_bot( str_replace( 'Chrome/', 'HeadlessChrome/', $chrome ) ) );
check( 'curl', Rules::is_bot( 'curl/8.5.0' ) );
check( 'wp-cron', Rules::is_bot( 'WordPress/7.2; https://example.test' ) );

check( 'new visitor', 'new' === Rules::admit( 0, 1000, 0, 0, 10, 0 ) );
check( 'seen a moment ago: no write', '' === Rules::admit( 990, 1000, 1, 1, 10, 0 ) );
check( 'seen earlier: refresh', 'refresh' === Rules::admit( 940, 1000, 1, 1, 10, 0 ) );
check( 'list full', '' === Rules::admit( 0, 1000, 10, 0, 10, 0 ) );
check( 'address ceiling', '' === Rules::admit( 0, 1000, 5, 5, 100, 5 ) );
check( 'other address counted', 'new' === Rules::admit( 0, 1000, 5, 0, 100, 5 ) );
check( 'listed visitor refreshed in a full list', 'refresh' === Rules::admit( 100, 1000, 10, 5, 10, 5 ) );

check( 'whole', 0 === Rules::whole( '0', 0, 999999999 ) && 12500 === Rules::whole( ' 12500 ', 0, 999999999 ) && 7 === Rules::whole( 7, 1, 1000 ) );
foreach ( array( 'INF', 'NAN', 'Infinity', '1e3', '1E9', '-1', '+5', '1.5', '1,000', '0x1A', 'abc', '12abc', '', '  ', "5\n6", '1000000000', str_repeat( '9', 40 ), array( 5 ), null, true, 1.5, INF, NAN, -3 ) as $bad ) {
	check( 'whole refuses ' . var_export( $bad, true ), null === Rules::whole( $bad, 0, 999999999 ) );
}
check( 'whole limits', null === Rules::whole( '0', 1, 1000 ) && null === Rules::whole( '1001', 1, 1000 ) );
check( 'total without start', 5 === Rules::total( 5, 0 ) );
check( 'total with start', 1005 === Rules::total( 5, 1000 ) );
check( 'total never below counted', 5 === Rules::total( 5, -100 ) );

check( 'below threshold hidden', ! Rules::visible( 2, 3 ) );
check( 'at threshold shown', Rules::visible( 3, 3 ) );
check( 'zero never shown', ! Rules::visible( 0, 0 ) );

$sold = Rules::units_sold( array( array( 5, 3, -1 ), array( 5, 2, 0 ), array( 6, 1, -1 ), array( 0, 4, 0 ), array( 7, 2, 1 ) ) );
check( 'refunds removed', 4 === $sold[5] && ! isset( $sold[6] ) && 1 === $sold[7] && ! isset( $sold[0] ) );

check( 'choice allowed', 7 === Rules::choice( '7', array( 1, 7, 30 ), 1 ) );
check( 'choice refused', 1 === Rules::choice( '9999', array( 1, 7, 30 ), 1 ) );
check( 'choice refuses text', 1 === Rules::choice( '30abc', array( 1, 7, 30 ), 1 ) && 1 === Rules::choice( INF, array( 1, 7, 30 ), 1 ) );
check( 'ids cleaned', array( 3, 4 ) === Rules::ids( array( '3', 3, -1, '1e3', 'x', array(), 4, '99999999999' ), 48 ) );
check( 'ids capped', 48 === count( Rules::ids( range( 1, 500 ), 48 ) ) );
check( 'ids not a list', array() === Rules::ids( '1,2', 48 ) );

check( 'same origin', Rules::from_shop_page( 'same-origin', '', 'shop.test', 'shop.test' ) );
check( 'old browser', Rules::from_shop_page( '', '', '', 'shop.test' ) );
check( 'cross site', ! Rules::from_shop_page( 'cross-site', '', '', 'shop.test' ) );
check( 'prefetch', ! Rules::from_shop_page( 'same-origin', 'prefetch;prerender', '', 'shop.test' ) );
check( 'foreign origin', ! Rules::from_shop_page( '', '', 'evil.test', 'shop.test' ) );

echo "$n checks, $fail failed\n";
exit( $fail ? 1 : 0 );
