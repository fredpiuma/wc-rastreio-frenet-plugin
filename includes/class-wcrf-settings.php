<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WCRF_Settings
 *
 * Options page under WooCommerce → Rastreio Frenet.
 */
class WCRF_Settings {

	const OPTION_KEY = 'wcrf_options';
	const GROUP      = 'wcrf_settings_group';
	const MENU_SLUG  = 'wcrf-settings';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WCRF_PLUGIN_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'tracking_mode' => 'external', // external | embedded.
		);
	}

	/**
	 * Get a single option value merged with defaults.
	 *
	 * @param string $key Option key.
	 * @return mixed|null
	 */
	public static function get( $key ) {
		$options = wp_parse_args( (array) get_option( self::OPTION_KEY, array() ), self::defaults() );

		return array_key_exists( $key, $options ) ? $options[ $key ] : null;
	}

	/**
	 * Register the submenu page.
	 */
	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Rastreio Frenet', 'wc-rastreio-frenet' ),
			__( 'Rastreio Frenet', 'wc-rastreio-frenet' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Add a "Configurações" link on the plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::MENU_SLUG );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Configurações', 'wc-rastreio-frenet' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Register the setting and its sanitizer.
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize submitted options.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$output = self::defaults();
		$input  = is_array( $input ) ? $input : array();

		$output['tracking_mode'] = ( isset( $input['tracking_mode'] ) && 'embedded' === $input['tracking_mode'] )
			? 'embedded'
			: 'external';

		return $output;
	}

	/**
	 * Render the options page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$options    = wp_parse_args( (array) get_option( self::OPTION_KEY, array() ), self::defaults() );
		$field_name = self::OPTION_KEY;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Rastreio Frenet — Configurações', 'wc-rastreio-frenet' ); ?></h1>

			<h2><?php esc_html_e( 'Rastreio por CPF', 'wc-rastreio-frenet' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %s: shortcode */
					esc_html__( 'Insira o shortcode %s em qualquer página para exibir a busca de rastreio por CPF.', 'wc-rastreio-frenet' ),
					'<code>[rastreio_frenet_cpf]</code>'
				);
				?>
			</p>
			<p class="description">
				<?php
				printf(
					/* translators: %d: number of days */
					esc_html__( 'O cliente informa o CPF e o plugin busca os pedidos em seu nome dos últimos %d dias, do mais recente para o mais antigo, exibindo o andamento da entrega até encontrar um pedido já entregue.', 'wc-rastreio-frenet' ),
					class_exists( 'WCRF_CPF_Tracking' ) ? WCRF_CPF_Tracking::LOOKBACK_DAYS : 60
				);
				?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Modo de rastreio', 'wc-rastreio-frenet' ); ?></th>
						<td>
							<label>
								<input type="checkbox"
									name="<?php echo esc_attr( $field_name ); ?>[tracking_mode]" value="embedded"
									<?php checked( $options['tracking_mode'], 'embedded' ); ?> />
								<?php esc_html_e( 'Exibir o rastreio embutido no próprio site', 'wc-rastreio-frenet' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Quando desmarcado, o botão de rastreio abre o link externo da Frenet em nova aba. Quando marcado, o andamento da entrega é exibido dentro do site.', 'wc-rastreio-frenet' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
