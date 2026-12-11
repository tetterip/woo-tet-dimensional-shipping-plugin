<?php
/**
 * Zero-dependency tests for the shipping cost. Usage: php tests/run.php
 */

require __DIR__ . '/stubs.php';

// Any notice, warning or deprecation (e.g. a dynamic property on PHP 8.2+) fails the run.
set_error_handler( function ( $severity, $message, $file, $line ) {
	throw new ErrorException( $message, 0, $severity, $file, $line );
} );
require __DIR__ . '/../dimensional-shipping-plugin.php';
dimensional_shipping_init();

$pass = 0;
$fail = 0;

function check( string $label, $expected, $actual ) {
	global $pass, $fail;
	if ( $expected === $actual ) {
		$pass++;
		echo "  ✓ {$label}\n";
	} else {
		$fail++;
		echo "  ✗ {$label}: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n";
	}
}

/**
 * Rate cost for a cart. $items: [ [ DS_Test_Product, qty ], … ].
 */
function cost( array $items, array $settings = [], string $store_unit = 'cm' ) {
	$GLOBALS['ds_test_settings']                           = $settings;
	$GLOBALS['ds_test_options']['woocommerce_dimension_unit'] = $store_unit;
	$method   = new WC_Dimensional_Shipping_Method( 3 );
	$contents = [];
	foreach ( $items as $i => [ $product, $qty ] ) {
		$contents[ "k{$i}" ] = [ 'data' => $product, 'quantity' => $qty ];
	}
	$method->calculate_shipping( [ 'contents' => $contents ] );
	return count( $method->rates ) === 1 ? round( (float) $method->rates[0]['cost'], 4 ) : $method->rates;
}

echo "compute_cost\n";
check( 'value × multiplier', 25.0, WC_Dimensional_Shipping_Method::compute_cost( 10, 2.5, 0, 0 ) );
check( 'minimum cost floor', 8, WC_Dimensional_Shipping_Method::compute_cost( 1, 2.5, 8, 0 ) );
check( 'floor not applied above it', 25.0, WC_Dimensional_Shipping_Method::compute_cost( 10, 2.5, 8, 0 ) );
check( 'extra fee after the floor', 10, WC_Dimensional_Shipping_Method::compute_cost( 1, 2.5, 8, 2 ) );
check( 'negative fee ignored', 25.0, WC_Dimensional_Shipping_Method::compute_cost( 10, 2.5, 0, -5 ) );
check( 'multiplier 0 with a minimum', 8, WC_Dimensional_Shipping_Method::compute_cost( 10, 0, 8, 0 ) );

echo "\ncalculate_shipping\n";
$box = new DS_Test_Product( 50, 40, 30 ); // 60000 cm³ → 12 at DIM 5000.
check( 'defaults: 50×40×30 cm / 5000 × 1', 12.0, cost( [ [ $box, 1 ] ] ) );
check( 'quantity counts', 36.0, cost( [ [ $box, 3 ] ] ) );
check( 'several products add up', 13.0, cost( [ [ $box, 1 ], [ new DS_Test_Product( 25, 20, 10 ), 1 ] ] ) );
check( 'multiplier, minimum and fee', 32.0, cost( [ [ $box, 1 ] ], [ 'multiplier' => '2.5', 'min_cost' => '5', 'extra_fee' => '2' ] ) );
check( 'minimum for an empty volume', 5.0, cost( [ [ new DS_Test_Product( 0, 40, 30 ), 1 ] ], [ 'min_cost' => '5' ] ) );
check( 'product without a dimension is skipped', 12.0, cost( [ [ $box, 1 ], [ new DS_Test_Product( '', 10, 10 ), 5 ] ] ) );
check( 'virtual product is skipped', 12.0, cost( [ [ $box, 1 ], [ new DS_Test_Product( 100, 100, 100, false ), 1 ] ] ) );
check( 'empty cart: minimum + fee', 7.0, cost( [], [ 'min_cost' => '5', 'extra_fee' => '2' ] ) );
check( 'DIM factor 0 is treated as 1, not a division by zero', 60000.0, cost( [ [ $box, 1 ] ], [ 'dim_factor' => '0' ] ) );
check( 'store in mm, DIM unit cm', 12.0, cost( [ [ new DS_Test_Product( 500, 400, 300 ), 1 ] ], [], 'mm' ) );
check( 'store in cm, DIM unit inches (139)', round( ( 50 / 2.54 ) * ( 40 / 2.54 ) * ( 30 / 2.54 ) / 139, 4 ), cost( [ [ $box, 1 ] ], [ 'dim_unit' => 'in', 'dim_factor' => '139' ] ) );
check( 'store in m, DIM unit cm', 12.0, cost( [ [ new DS_Test_Product( 0.5, 0.4, 0.3 ), 1 ] ], [], 'm' ) );
check( 'empty DIM unit falls back to cm', 12.0, cost( [ [ $box, 1 ] ], [ 'dim_unit' => '' ] ) );
check( 'rate carries the tax status', 'none', ( function () use ( $box ) {
	$GLOBALS['ds_test_settings'] = [ 'tax_status' => 'none' ];
	$method = new WC_Dimensional_Shipping_Method( 3 );
	$method->calculate_shipping( [ 'contents' => [ [ 'data' => $box, 'quantity' => 1 ] ] ] );
	return $method->rates[0]['tax_status'];
} )() );
check( 'rate id is per instance', 'dimensional_shipping:3', ( function () use ( $box ) {
	$method = new WC_Dimensional_Shipping_Method( 3 );
	$method->calculate_shipping( [ 'contents' => [] ] );
	return $method->rates[0]['id'];
} )() );

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
