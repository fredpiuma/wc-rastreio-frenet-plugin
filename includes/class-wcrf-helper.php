<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helper class for WC Rastreio Frenet.
 */
class WCRF_Helper {

	/**
	 * Detect carrier from tracking code and return the appropriate tracking URL.
	 *
	 * - Loggi:      8 uppercase alphanumeric chars (e.g. NSWC7NR6)   → /LOG/
	 * - J&T Standard: 15 digits (e.g. 888030733163445)             → /JTE/
	 * - Correios:   standard postal format AA000000000AA (13 chars) → /COR/
	 *
	 * @param string $tracking_code The tracking code.
	 * @return string Full tracking URL.
	 */
	public static function get_tracking_url( $tracking_code ) {
		// Normalize tracking code.
		$tracking_code = strtoupper( trim( $tracking_code ) );

		if ( preg_match( '/^[A-Z0-9]{8}$/', $tracking_code ) ) {
			$endpoint = 'LOG';
		} elseif ( preg_match( '/^[0-9]{15}$/', $tracking_code ) ) {
			$endpoint = 'JTE';
		} else {
			$endpoint = 'COR';
		}

		return 'https://rastreio.frenet.com.br/' . $endpoint . '/' . $tracking_code;
	}

	/**
	 * Get a plugin option value (from the settings page).
	 *
	 * @param string $key Option key (logo_url, tracking_mode, footer_text).
	 * @return mixed|null
	 */
	public static function get_option( $key ) {
		if ( class_exists( 'WCRF_Settings' ) ) {
			return WCRF_Settings::get( $key );
		}

		return null;
	}

	/**
	 * Fetch the Frenet tracking page for a code and extract the relevant blocks.
	 *
	 * Only the full content of `.tracking-result-header` and `.tracking__block--top`
	 * is kept. The result is cached in a transient to avoid hammering Frenet.
	 *
	 * @param string $tracking_code The tracking code.
	 * @return array|WP_Error {
	 *     @type string $header_html Sanitized HTML of `.tracking-result-header`.
	 *     @type string $block_html  Sanitized HTML of `.tracking__block--top`.
	 *     @type bool   $delivered   Whether the package looks delivered.
	 * }
	 */
	public static function get_tracking_blocks( $tracking_code ) {
		$tracking_code = mb_strtoupper( trim( (string) $tracking_code ), 'UTF-8' );

		if ( '' === $tracking_code ) {
			return new WP_Error( 'wcrf_empty_code', __( 'Código de rastreio vazio.', 'wc-rastreio-frenet' ) );
		}

		$cache_key = 'wcrf_track_' . md5( $tracking_code );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$url = self::get_tracking_url( $tracking_code );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 15,
				'redirection' => 3,
				'user-agent' => 'WCRastreioFrenet/' . WCRF_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );

		if ( 200 !== $status || '' === $body ) {
			return new WP_Error(
				'wcrf_http_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Não foi possível consultar o rastreio no momento (HTTP %d).', 'wc-rastreio-frenet' ),
					$status
				)
			);
		}

		$parsed = self::parse_tracking_html( $body );

		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$ttl = (int) apply_filters( 'wcrf_tracking_cache_ttl', 30 * MINUTE_IN_SECONDS, $tracking_code, $parsed );
		set_transient( $cache_key, $parsed, max( 60, $ttl ) );

		return $parsed;
	}

	/**
	 * Extract the tracking blocks from a full Frenet HTML page.
	 *
	 * @param string $html Raw HTML.
	 * @return array|WP_Error
	 */
	protected static function parse_tracking_html( $html ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return new WP_Error( 'wcrf_no_dom', __( 'A extensão DOM do PHP não está disponível.', 'wc-rastreio-frenet' ) );
		}

		$dom             = new DOMDocument();
		$libxml_previous = libxml_use_internal_errors( true );

		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );

		libxml_clear_errors();
		libxml_use_internal_errors( $libxml_previous );

		$xpath = new DOMXPath( $dom );

		$header_node = self::query_by_class( $xpath, 'tracking-result-header' );
		$block_node  = self::query_by_class( $xpath, 'tracking__block--top' );

		if ( ! $header_node && ! $block_node ) {
			return new WP_Error( 'wcrf_parse_failed', __( 'O rastreio ainda não está disponível para este pedido.', 'wc-rastreio-frenet' ) );
		}

		// Drop the "Novo rastreio" button — it redirects to the site root.
		if ( $block_node ) {
			$buttons = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " try-again-wrapper ")]', $block_node );
			foreach ( iterator_to_array( $buttons ) as $node ) {
				$node->parentNode->removeChild( $node );
			}
		}

		$header_html = $header_node ? $dom->saveHTML( $header_node ) : '';
		$block_html  = $block_node ? $dom->saveHTML( $block_node ) : '';

		return array(
			'header_html' => self::kses_tracking_html( $header_html ),
			'block_html'  => self::kses_tracking_html( $block_html ),
			'delivered'   => self::looks_delivered( $header_html . ' ' . $block_html ),
		);
	}

	/**
	 * Return the first element matching a CSS class via XPath.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $class Class name.
	 * @return DOMNode|null
	 */
	protected static function query_by_class( DOMXPath $xpath, $class ) {
		$nodes = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")]' );

		return ( $nodes && $nodes->length ) ? $nodes->item( 0 ) : null;
	}

	/**
	 * Heuristic: does the tracking content indicate the package was delivered?
	 *
	 * @param string $html Combined tracking HTML.
	 * @return bool
	 */
	protected static function looks_delivered( $html ) {
		$text = wp_strip_all_tags( html_entity_decode( $html, ENT_QUOTES, 'UTF-8' ) );
		$text = mb_strtolower( $text, 'UTF-8' );

		$needles = array(
			'foi entregue',
			'pacote entregue',
			'objeto entregue',
			'entrega realizada',
			'entrega efetuada',
			'entregue ao destinat',
		);

		foreach ( $needles as $needle ) {
			if ( false !== mb_strpos( $text, $needle ) ) {
				return true;
			}
		}

		return (bool) apply_filters( 'wcrf_tracking_is_delivered', false, $text );
	}

	/**
	 * Sanitize third-party tracking HTML before printing it on our site.
	 *
	 * @param string $html HTML fragment.
	 * @return string
	 */
	public static function kses_tracking_html( $html ) {
		if ( '' === trim( (string) $html ) ) {
			return '';
		}

		$allowed = wp_kses_allowed_html( 'post' );

		$global_attrs = array(
			'class' => true,
			'style' => true,
			'id'    => true,
		);

		$tags = array( 'div', 'span', 'i', 'label', 'p', 'a', 'img', 'button', 'strong', 'em', 'b', 'br', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'small', 'table', 'thead', 'tbody', 'tr', 'th', 'td' );

		foreach ( $tags as $tag ) {
			$allowed[ $tag ] = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] )
				? array_merge( $allowed[ $tag ], $global_attrs )
				: $global_attrs;
		}

		$allowed['img'] = array_merge(
			$allowed['img'],
			array(
				'src'     => true,
				'alt'     => true,
				'width'   => true,
				'height'  => true,
				'loading' => true,
			)
		);

		$allowed['a'] = array_merge(
			$allowed['a'],
			array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			)
		);

		return wp_kses( $html, $allowed );
	}
}
