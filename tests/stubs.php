<?php
/**
 * Minimal WordPress / WooCommerce stand-ins so the plugin file loads outside WordPress.
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['ds_test_options']  = [ 'woocommerce_dimension_unit' => 'cm' ];
$GLOBALS['ds_test_settings'] = [];

function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function register_activation_hook( ...$args ) {}
function __( $text, $domain = 'default' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return (string) $url; }
function admin_url( $path = '' ) { return 'https://shop.test/wp-admin/' . $path; }
function absint( $n ) { return abs( (int) $n ); }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function get_option( $name, $default = false ) {
	return $GLOBALS['ds_test_options'][ $name ] ?? $default;
}

/** WooCommerce's conversion: store unit → cm → wanted unit. */
function wc_get_dimension( $dimension, $to_unit, $from_unit = '' ) {
	$from_unit = $from_unit ?: get_option( 'woocommerce_dimension_unit' );
	$to_cm     = [ 'in' => 2.54, 'm' => 100, 'mm' => 0.1, 'yd' => 91.44, 'cm' => 1 ];
	if ( $from_unit === $to_unit ) {
		return $dimension < 0 ? 0 : $dimension;
	}
	$cm = $dimension * $to_cm[ $from_unit ];
	return max( 0, $cm / $to_cm[ $to_unit ] );
}

class WooCommerce {}

/** Like WooCommerce's, it does not allow dynamic properties (deprecated in PHP 8.2). */
abstract class WC_Shipping_Method {
	public $id;
	public $instance_id;
	public $method_title;
	public $method_description;
	public $supports      = [];
	public $instance_form_fields = [];
	public $instance_settings    = [];
	public $title;
	public $tax_status;
	public $rates         = [];

	public function init_settings() {
		foreach ( $this->instance_form_fields as $key => $field ) {
			$this->instance_settings[ $key ] = $GLOBALS['ds_test_settings'][ $key ] ?? ( $field['default'] ?? '' );
		}
	}

	public function get_option( $key, $empty_value = null ) {
		return $this->instance_settings[ $key ] ?? $empty_value;
	}

	public function get_rate_id() {
		return $this->id . ':' . $this->instance_id;
	}

	public function add_rate( $args ) {
		$this->rates[] = $args;
	}
}

/** A cart product with dimensions in the store unit. */
class DS_Test_Product {
	private $dims;
	private $ships;

	public function __construct( $length, $width, $height, $ships = true ) {
		$this->dims  = [ $length, $width, $height ];
		$this->ships = $ships;
	}
	public function needs_shipping() { return $this->ships; }
	public function get_length() { return $this->dims[0]; }
	public function get_width() { return $this->dims[1]; }
	public function get_height() { return $this->dims[2]; }
}
