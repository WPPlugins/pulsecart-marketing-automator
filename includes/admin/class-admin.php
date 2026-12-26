<?php
/**
 * Admin menu registration, screen-scoped asset loading, action dispatcher.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Admin {

	private static ?Admin $instance = null;

	public const PARENT_SLUG = 'pulsecart-marketing-automator';

	public static function instance(): Admin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_post_pulsecart_save_workflow', [ Page_Workflows::class, 'handle_save' ] );
		add_action( 'admin_post_pulsecart_delete_workflow', [ Page_Workflows::class, 'handle_delete' ] );
		add_action( 'admin_post_pulsecart_toggle_workflow', [ Page_Workflows::class, 'handle_toggle' ] );
		add_action( 'admin_post_pulsecart_save_settings', [ Page_Settings::class, 'handle_save' ] );
		add_filter( 'plugin_action_links_' . PULSECART_PLUGIN_BASENAME, [ $this, 'plugin_action_links' ] );
	}

	/**
	 * @param string[]|mixed $links
	 * @return string[]
	 */
	public function plugin_action_links( $links ): array {
		$links = (array) $links;
		$own = [
			sprintf( '<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::PARENT_SLUG ) ),
				esc_html__( 'Dashboard', 'pulsecart-marketing-automator' )
			),
		];
		/**
		 * Links added after "Dashboard" in this plugin's row on the Plugins screen.
		 *
		 * @param string[] $own Ready-to-print links.
		 */
		$own = (array) apply_filters( 'pulsecart_plugin_action_links', $own );
		return array_merge( $own, $links );
	}

	/**
	 * Every screen of the plugin, in menu order. "tab" says whether it also shows in the tab bar.
	 *
	 * @return array<int, array{slug:string,label:string,callback:callable,tab:bool}>
	 */
	public static function pages(): array {
		$pages = [
			[ 'slug' => self::PARENT_SLUG,                'label' => __( 'Dashboard', 'pulsecart-marketing-automator' ),       'callback' => [ Page_Dashboard::class,     'render' ], 'tab' => true ],
			[ 'slug' => self::PARENT_SLUG . '-workflows', 'label' => __( 'Workflows', 'pulsecart-marketing-automator' ),       'callback' => [ Page_Workflows::class,     'render' ], 'tab' => true ],
			[ 'slug' => self::PARENT_SLUG . '-carts',     'label' => __( 'Cart Recovery', 'pulsecart-marketing-automator' ),   'callback' => [ Page_Cart_Recovery::class, 'render' ], 'tab' => true ],
			[ 'slug' => self::PARENT_SLUG . '-customers', 'label' => __( 'Customers', 'pulsecart-marketing-automator' ),       'callback' => [ Page_Customers::class,     'render' ], 'tab' => true ],
			[ 'slug' => self::PARENT_SLUG . '-reports',   'label' => __( 'Reports', 'pulsecart-marketing-automator' ),         'callback' => [ Page_Reports::class,       'render' ], 'tab' => true ],
			[ 'slug' => self::PARENT_SLUG . '-logs',      'label' => __( 'Logs', 'pulsecart-marketing-automator' ),            'callback' => [ Page_Logs::class,          'render' ], 'tab' => true ],
			[ 'slug' => self::PARENT_SLUG . '-settings',  'label' => __( 'Settings', 'pulsecart-marketing-automator' ),        'callback' => [ Page_Settings::class,      'render' ], 'tab' => true ],
		];

		/**
		 * Add screens to the plugin's menu.
		 *
		 * @param array<int, array{slug:string,label:string,callback:callable,tab:bool}> $pages
		 */
		$pages = (array) apply_filters( 'pulsecart_admin_pages', $pages );

		return array_values( array_filter( $pages, static function ( $page ) {
			return is_array( $page ) && isset( $page['slug'], $page['label'], $page['callback'] ) && is_callable( $page['callback'] );
		} ) );
	}

	public function register_menu(): void {
		$cap = 'manage_woocommerce';

		$screens   = [];
		$screens[] = add_menu_page(
			__( 'PulseCart Marketing Automator', 'pulsecart-marketing-automator' ),
			__( 'PulseCart', 'pulsecart-marketing-automator' ),
			$cap,
			self::PARENT_SLUG,
			[ Page_Dashboard::class, 'render' ],
			$this->menu_icon_svg(),
			56
		);

		foreach ( self::pages() as $page ) {
			$screens[] = add_submenu_page(
				self::PARENT_SLUG,
				(string) $page['label'],
				(string) $page['label'],
				$cap,
				sanitize_key( (string) $page['slug'] ),
				$page['callback']
			);
		}
		// Every screen reads the plugin's tables: make sure they are there before one is drawn.
		foreach ( array_unique( array_filter( $screens ) ) as $screen ) {
			add_action( 'load-' . $screen, [ Installer::class, 'check_on_own_screen' ] );
		}
	}

	/**
	 * @param string|mixed $hook_suffix The current admin screen. Untyped: other code may fire this hook without it.
	 */
	public function enqueue_assets( $hook_suffix = '' ): void {
		if ( ! is_string( $hook_suffix ) || false === strpos( $hook_suffix, self::PARENT_SLUG ) ) {
			return;
		}
		wp_enqueue_style(
			'pulsecart-admin',
			PULSECART_PLUGIN_URL . 'assets/css/admin.css',
			[],
			PULSECART_VERSION
		);
		wp_enqueue_script(
			'pulsecart-admin',
			PULSECART_PLUGIN_URL . 'assets/js/admin.js',
			[],
			PULSECART_VERSION,
			[
				'strategy'  => 'defer',
				'in_footer' => true,
			]
		);
	}

	private function menu_icon_svg(): string {
		// Same cart + heartbeat mark as the plugin icon, simplified for 20x20.
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256">'
			. '<g fill="none" stroke="currentColor" stroke-width="16" stroke-linecap="round" stroke-linejoin="round">'
			. '<path d="M36 70 L58 70 L72 100 L100 100 L114 64 L134 140 L148 100 L214 100"/>'
			. '<path d="M74 104 L94 166 L186 166 L208 104"/></g>'
			. '<circle cx="106" cy="200" r="14" fill="currentColor"/>'
			. '<circle cx="176" cy="200" r="14" fill="currentColor"/></svg>';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- add_menu_page() takes an SVG menu icon only as a base64 data URI; the SVG is the literal above.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * The screens shown in the tab bar.
	 *
	 * @return array<int, array{slug:string,label:string}>
	 */
	public static function tabs(): array {
		$tabs = [];
		foreach ( self::pages() as $page ) {
			if ( ! empty( $page['tab'] ) ) {
				$tabs[] = [ 'slug' => (string) $page['slug'], 'label' => (string) $page['label'] ];
			}
		}
		return $tabs;
	}

	public static function render_shell( string $title, callable $body ): void {
		?>
		<div class="wrap pulsecart-wrap">
			<h1 class="screen-reader-text"><?php echo esc_html( $title ); ?></h1>
			<hr class="wp-header-end">
			<header class="pulsecart-header">
				<div class="pulsecart-brand">
					<span class="pulsecart-brand-mark" aria-hidden="true">
						<svg viewBox="0 0 256 256" xmlns="http://www.w3.org/2000/svg" focusable="false">
							<g fill="none" stroke="#fff" stroke-width="13" stroke-linecap="round" stroke-linejoin="round">
								<path d="M36 70 L58 70 L72 100 L100 100 L114 64 L134 140 L148 100 L214 100"/>
								<path d="M74 104 L94 166 L186 166 L208 104"/>
							</g>
							<circle cx="106" cy="196" r="12" fill="#fff"/>
							<circle cx="176" cy="196" r="12" fill="#fff"/>
						</svg>
					</span>
					<div>
						<div class="pulsecart-header-title" aria-hidden="true"><?php echo esc_html( $title ); ?></div>
						<p class="pulsecart-tagline"><?php esc_html_e( 'Turn every cart into a conversation.', 'pulsecart-marketing-automator' ); ?></p>
					</div>
				</div>
			</header>
			<nav class="pulsecart-tabs" aria-label="<?php esc_attr_e( 'PulseCart screens', 'pulsecart-marketing-automator' ); ?>">
				<?php
				$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				foreach ( self::tabs() as $tab ) :
					$is_active = $tab['slug'] === $current;
					?>
					<a class="<?php echo esc_attr( $is_active ? 'pulsecart-tab is-active' : 'pulsecart-tab' ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( admin_url( 'admin.php?page=' . $tab['slug'] ) ); ?>"><?php echo esc_html( $tab['label'] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<main class="pulsecart-main"><?php call_user_func( $body ); ?></main>
		</div>
		<?php
	}

	/**
	 * Queue a one-shot admin notice for the current user.
	 *
	 * Kept in a short-lived transient, not in a query argument: security rules on some hosts
	 * strip long query values, and the message then never reached the screen.
	 */
	public static function flash( string $message, string $type = 'success' ): void {
		set_transient( self::flash_key(), [ 'message' => $message, 'type' => $type ], MINUTE_IN_SECONDS );
	}

	public static function render_flash(): void {
		$flash = get_transient( self::flash_key() );
		if ( ! is_array( $flash ) || empty( $flash['message'] ) ) {
			return;
		}
		delete_transient( self::flash_key() );
		self::notice( (string) $flash['message'], (string) ( $flash['type'] ?? 'success' ) );
	}

	private static function flash_key(): string {
		return 'pulsecart_flash_' . get_current_user_id();
	}

	public static function notice( string $message, string $type = 'success' ): void {
		$type = in_array( $type, [ 'success', 'error', 'warning', 'info' ], true ) ? $type : 'info';
		printf( '<div class="notice notice-%1$s is-dismissible pulsecart-flash"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}
}
