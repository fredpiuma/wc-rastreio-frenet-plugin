<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WCRF_Assets
 *
 * Registers and enqueues the shared front-end stylesheet used by the CPF
 * tracking page and by the embedded tracking display.
 */
class WCRF_Assets {

	const HANDLE = 'wcrf-frontend';

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the stylesheet (does not enqueue it).
	 */
	public static function register() {
		if ( wp_style_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		wp_register_style(
			self::HANDLE,
			WCRF_PLUGIN_URL . 'assets/css/wcrf-frontend.css',
			array(),
			WCRF_VERSION
		);
	}

	/**
	 * Enqueue the stylesheet. Safe to call late (during the_content) — WordPress
	 * prints late styles in the footer.
	 */
	public static function enqueue_frontend() {
		self::register();
		wp_enqueue_style( self::HANDLE );
	}
}
