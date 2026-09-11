<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WCRF_CPF_Tracking
 *
 * Provides the [rastreio_frenet_cpf] shortcode: a public page where a customer
 * types a CPF and sees the delivery status of their most recent orders.
 */
class WCRF_CPF_Tracking {

	const SHORTCODE = 'rastreio_frenet_cpf';

	/**
	 * How many days back to search for orders.
	 */
	const LOOKBACK_DAYS = 60;

	/**
	 * Max orders to inspect per lookup.
	 */
	const MAX_ORDERS = 20;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
	}

	/**
	 * Enqueue the stylesheet when the shortcode is present on the current page.
	 */
	public function maybe_enqueue() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();

		if ( $post instanceof WP_Post && has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			WCRF_Assets::enqueue_frontend();
		}
	}

	/**
	 * Render the shortcode output.
	 *
	 * @param array|string $atts Shortcode attributes (unused).
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		WCRF_Assets::enqueue_frontend();

		$cpf_raw   = isset( $_GET['wcrf_cpf'] ) ? sanitize_text_field( wp_unslash( $_GET['wcrf_cpf'] ) ) : '';
		$cpf       = preg_replace( '/\D/', '', $cpf_raw );
		$submitted = ( '' !== $cpf_raw );

		ob_start();
		?>
		<div class="wcrf-cpf-tracking">
			<div class="wcrf-card wcrf-card--form">
				<div class="wcrf-card-body">
					<form method="get" class="wcrf-cpf-form">
						<label for="wcrf-cpf-field">
							<?php esc_html_e( 'Informe seu CPF para acompanhar a entrega dos seus pedidos', 'wc-rastreio-frenet' ); ?>
						</label>
						<div class="wcrf-cpf-form__row">
							<input type="text" inputmode="numeric" id="wcrf-cpf-field" name="wcrf_cpf"
								value="<?php echo esc_attr( $cpf_raw ); ?>" placeholder="000.000.000-00"
								autocomplete="off" maxlength="14" required />
							<button type="submit" class="wcrf-btn">
								<?php esc_html_e( 'Rastrear', 'wc-rastreio-frenet' ); ?>
							</button>
						</div>
					</form>
				</div>
			</div>

			<?php
			if ( $submitted ) {
				// The helper echoes already-escaped markup.
				echo $this->render_results( $cpf ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Build the results markup for a CPF lookup.
	 *
	 * @param string $cpf Digits-only CPF.
	 * @return string
	 */
	protected function render_results( $cpf ) {
		if ( strlen( $cpf ) !== 11 || ! $this->is_valid_cpf( $cpf ) ) {
			return $this->notice( __( 'CPF inválido. Confira o número e tente novamente.', 'wc-rastreio-frenet' ) );
		}

		if ( ! $this->check_throttle() ) {
			return $this->notice( __( 'Aguarde alguns segundos antes de fazer uma nova consulta.', 'wc-rastreio-frenet' ) );
		}

		$orders = $this->get_recent_orders( $cpf );

		if ( empty( $orders ) ) {
			return $this->notice(
				sprintf(
					/* translators: %d: number of days */
					__( 'Nenhum pedido localizado para este CPF nos últimos %d dias.', 'wc-rastreio-frenet' ),
					self::LOOKBACK_DAYS
				)
			);
		}

		ob_start();

		foreach ( $orders as $order ) {
			$code = $order->get_meta( '_wcrf_tracking_code' );

			echo '<div class="wcrf-card wcrf-card--result"><div class="wcrf-card-body">';

			// No tracking code yet — show the order status instead and keep looking at older orders.
			if ( empty( $code ) ) {
				printf(
					'<p class="wcrf-notice">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: order number, 2: order status message */
							__( 'Seu pedido #%1$s %2$s.', 'wc-rastreio-frenet' ),
							$order->get_order_number(),
							$this->get_status_message( $order )
						)
					)
				);
				echo '</div></div>';
				continue;
			}

			printf(
				'<div class="wcrf-result__meta"><span class="wcrf-result__order">%s</span><span class="wcrf-result__date">%s</span></div>',
				esc_html(
					sprintf(
						/* translators: %s: order number */
						__( 'Pedido #%s', 'wc-rastreio-frenet' ),
						$order->get_order_number()
					)
				),
				esc_html( wc_format_datetime( $order->get_date_created() ) )
			);

			$blocks = WCRF_Helper::get_tracking_blocks( $code );

			if ( is_wp_error( $blocks ) ) {
				echo '<p class="wcrf-notice">' . esc_html( $blocks->get_error_message() ) . '</p>';
				echo '</div></div>';
				continue;
			}

			echo '<div class="wcrf-frenet-tracking">';
			echo $blocks['header_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized in WCRF_Helper::kses_tracking_html().
			echo $blocks['timeline_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized in WCRF_Helper::kses_tracking_html().
			echo '</div>';
			echo '</div></div>';

			// Stop at the first order that has already been delivered.
			if ( ! empty( $blocks['delivered'] ) ) {
				break;
			}
		}

		return ob_get_clean();
	}

	/**
	 * Human-readable message for an order that has no tracking code yet.
	 *
	 * @param WC_Order $order The order.
	 * @return string
	 */
	protected function get_status_message( WC_Order $order ) {
		$messages = apply_filters(
			'wcrf_cpf_status_messages',
			array(
				'pending'    => __( 'está aguardando pagamento', 'wc-rastreio-frenet' ),
				'on-hold'    => __( 'está aguardando a confirmação do pagamento', 'wc-rastreio-frenet' ),
				'processing' => __( 'teve o pagamento confirmado e está em separação para envio', 'wc-rastreio-frenet' ),
				'completed'  => __( 'foi concluído', 'wc-rastreio-frenet' ),
			)
		);

		$status = $order->get_status();

		return isset( $messages[ $status ] )
			? $messages[ $status ]
			: __( 'está sendo processado', 'wc-rastreio-frenet' );
	}

	/**
	 * A simple notice card.
	 *
	 * @param string $message Message text.
	 * @return string
	 */
	protected function notice( $message ) {
		return '<div class="wcrf-card wcrf-card--result"><div class="wcrf-card-body wcrf-notice">' . esc_html( $message ) . '</div></div>';
	}

	/**
	 * Fetch the customer's orders from the last LOOKBACK_DAYS days, newest first.
	 *
	 * IMPORTANT: `wc_get_orders()`'s `meta_query` support is inconsistent across
	 * WooCommerce versions and, especially, HPOS — it can be silently ignored,
	 * in which case the query below would return the store's most recent orders
	 * regardless of CPF. This is a public, unauthenticated lookup, so the
	 * `meta_query` here is treated only as a best-effort optimization; the real
	 * security boundary is the exact PHP-side check in `order_matches_cpf()`,
	 * which every returned order must pass before it is ever used.
	 *
	 * @param string $cpf Digits-only CPF.
	 * @return WC_Order[]
	 */
	protected function get_recent_orders( $cpf ) {
		$formatted = substr( $cpf, 0, 3 ) . '.' . substr( $cpf, 3, 3 ) . '.' . substr( $cpf, 6, 3 ) . '-' . substr( $cpf, 9, 2 );

		$meta_keys = (array) apply_filters(
			'wcrf_cpf_meta_keys',
			array( '_billing_cpf', 'billing_cpf', '_billing_cnpj_cpf' )
		);

		$meta_query = array( 'relation' => 'OR' );

		foreach ( $meta_keys as $key ) {
			$meta_query[] = array(
				'key'     => $key,
				'value'   => array( $cpf, $formatted ),
				'compare' => 'IN',
			);
		}

		// Keep 'pending' — it still gets a status message (see get_status_message()) instead of a tracking card.
		$excluded = array( 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-checkout-draft', 'trash', 'auto-draft' );
		$statuses = array_values( array_diff( array_keys( wc_get_order_statuses() ), $excluded ) );

		// Do NOT cap this to the handful of orders we intend to display — since the
		// meta_query above is not trusted, a small DB-side limit could silently hide
		// a real match behind other customers' more recent orders. Bound only by the
		// date/status window; the true "how many to show" cap is applied after the
		// exact CPF check, in render_results().
		$args = array(
			'type'         => 'shop_order',
			'status'       => $statuses,
			'limit'        => (int) apply_filters( 'wcrf_cpf_order_fetch_limit', -1 ),
			'orderby'      => 'date',
			'order'        => 'DESC',
			'date_created' => '>=' . ( time() - ( self::LOOKBACK_DAYS * DAY_IN_SECONDS ) ),
			'meta_query'   => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'return'       => 'objects',
		);

		$args = apply_filters( 'wcrf_cpf_order_query_args', $args, $cpf );

		$orders = wc_get_orders( $args );
		$orders = is_array( $orders ) ? $orders : array();

		$matched = array();

		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order && $this->order_matches_cpf( $order, $cpf, $meta_keys ) ) {
				$matched[] = $order;
			}
		}

		return array_slice( $matched, 0, self::MAX_ORDERS );
	}

	/**
	 * Strictly verify that an order's billing CPF matches the CPF being searched.
	 *
	 * This is the actual security boundary for the public CPF lookup: it must be
	 * called on every order before it is shown, regardless of what the DB query
	 * already (supposedly) filtered by.
	 *
	 * @param WC_Order $order     The order to check.
	 * @param string   $cpf       Digits-only CPF being searched.
	 * @param string[] $meta_keys Meta keys that may hold the billing CPF.
	 * @return bool
	 */
	protected function order_matches_cpf( WC_Order $order, $cpf, $meta_keys ) {
		foreach ( $meta_keys as $key ) {
			$value = preg_replace( '/\D/', '', (string) $order->get_meta( $key ) );

			if ( '' !== $value && $value === $cpf ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Per-IP throttle to avoid abusing the remote Frenet endpoint.
	 *
	 * @return bool True when the request may proceed.
	 */
	protected function check_throttle() {
		$window = (int) apply_filters( 'wcrf_cpf_throttle_seconds', 5 );

		if ( $window < 1 ) {
			return true;
		}

		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'wcrf_cpf_rl_' . md5( $ip );

		if ( get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, 1, $window );

		return true;
	}

	/**
	 * Validate a Brazilian CPF (11 digits + check digits).
	 *
	 * @param string $cpf Digits-only CPF.
	 * @return bool
	 */
	protected function is_valid_cpf( $cpf ) {
		if ( strlen( $cpf ) !== 11 || preg_match( '/^(\d)\1{10}$/', $cpf ) ) {
			return false;
		}

		for ( $t = 9; $t < 11; $t++ ) {
			$sum = 0;

			for ( $i = 0; $i < $t; $i++ ) {
				$sum += (int) $cpf[ $i ] * ( ( $t + 1 ) - $i );
			}

			$digit = ( ( 10 * $sum ) % 11 ) % 10;

			if ( (int) $cpf[ $t ] !== $digit ) {
				return false;
			}
		}

		return true;
	}
}
