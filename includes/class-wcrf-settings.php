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

	const OPTION_KEY  = 'wcrf_options';
	const GROUP       = 'wcrf_settings_group';
	const MENU_SLUG   = 'wcrf-settings';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WCRF_PLUGIN_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'logo_url'      => '',
			'tracking_mode' => 'external', // external | embedded.
			'footer_text'   => '',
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

		if ( isset( $input['logo_url'] ) ) {
			$output['logo_url'] = esc_url_raw( trim( (string) $input['logo_url'] ) );
		}

		$output['tracking_mode'] = ( isset( $input['tracking_mode'] ) && 'embedded' === $input['tracking_mode'] )
			? 'embedded'
			: 'external';

		if ( isset( $input['footer_text'] ) ) {
			$output['footer_text'] = wp_kses_post( trim( (string) $input['footer_text'] ) );
		}

		return $output;
	}

	/**
	 * Load the media library on the settings screen (for the logo picker).
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_media();
	}

	/**
	 * Render the options page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$options   = wp_parse_args( (array) get_option( self::OPTION_KEY, array() ), self::defaults() );
		$field_name = self::OPTION_KEY;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Rastreio Frenet — Configurações', 'wc-rastreio-frenet' ); ?></h1>

			<p class="description">
				<?php
				printf(
					/* translators: %s: shortcode */
					esc_html__( 'Use o shortcode %s em uma página para exibir o rastreio por CPF.', 'wc-rastreio-frenet' ),
					'<code>[rastreio_frenet_cpf]</code>'
				);
				?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="wcrf_logo_url"><?php esc_html_e( 'Logo', 'wc-rastreio-frenet' ); ?></label>
						</th>
						<td>
							<input type="url" class="regular-text" id="wcrf_logo_url"
								name="<?php echo esc_attr( $field_name ); ?>[logo_url]"
								value="<?php echo esc_attr( $options['logo_url'] ); ?>" placeholder="https://" />
							<button type="button" class="button" id="wcrf_logo_upload">
								<?php esc_html_e( 'Selecionar imagem', 'wc-rastreio-frenet' ); ?>
							</button>
							<p class="description">
								<?php esc_html_e( 'URL da logo exibida no topo da página de rastreio por CPF.', 'wc-rastreio-frenet' ); ?>
							</p>
							<div id="wcrf_logo_preview">
								<?php if ( ! empty( $options['logo_url'] ) ) : ?>
									<img src="<?php echo esc_url( $options['logo_url'] ); ?>" alt="" style="max-width:220px;height:auto;margin-top:10px;" />
								<?php endif; ?>
							</div>
						</td>
					</tr>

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

					<tr>
						<th scope="row"><?php esc_html_e( 'Texto de rodapé / suporte', 'wc-rastreio-frenet' ); ?></th>
						<td>
							<?php
							wp_editor(
								$options['footer_text'],
								'wcrf_footer_text',
								array(
									'textarea_name' => $field_name . '[footer_text]',
									'textarea_rows' => 8,
									'media_buttons' => false,
								)
							);
							?>
							<p class="description">
								<?php esc_html_e( 'Exibido na página de rastreio por CPF e abaixo do rastreio embutido — use para contatos e informações de suporte.', 'wc-rastreio-frenet' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>

		<script>
		jQuery(function ($) {
			$('#wcrf_logo_upload').on('click', function (e) {
				e.preventDefault();
				var frame = wp.media({
					title: <?php echo wp_json_encode( __( 'Selecionar logo', 'wc-rastreio-frenet' ) ); ?>,
					library: { type: 'image' },
					multiple: false
				});
				frame.on('select', function () {
					var attachment = frame.state().get('selection').first().toJSON();
					$('#wcrf_logo_url').val(attachment.url);
					$('#wcrf_logo_preview').html(
						$('<img>', { src: attachment.url, css: { maxWidth: '220px', height: 'auto', marginTop: '10px' } })
					);
				});
				frame.open();
			});
		});
		</script>
		<?php
	}
}
