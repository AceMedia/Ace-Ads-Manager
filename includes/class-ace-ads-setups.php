<?php
/**
 * Ad setups: the front-end admin bar menu and panel, the REST routes behind it,
 * and a "Setups" page under the Ads menu. The setup data and links themselves
 * come from Ace_Ads_Creative; this class only exposes them.
 *
 * @package AceAdsManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ace_Ads_Setups {

	const NS     = 'ace-ads/v1';
	const HANDLE = 'ace-ads-setups-panel';

	/** Query args that belong to a preview and are dropped for "Live". */
	const QUERY_ARGS = [ 'ace_ads_demo', 'ace_ads_setup', 'ace_ads_preview', 'ace_ads_expires', 'ace_ads_sig', 'ace_ads_market' ];

	public function __construct() {
		add_action( 'admin_bar_menu', [ $this, 'admin_bar' ], 90 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'admin_menu', [ $this, 'admin_menu' ] );
	}

	// ---------------------------------------------------------------- helpers

	/** The current front-end URL without any preview arguments. */
	public static function current_url(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return remove_query_arg( self::QUERY_ARGS, home_url( $uri ) );
	}

	/** Strip preview args from a URL and keep it on this site. */
	private static function clean_url( string $url ): string {
		$url = esc_url_raw( $url );
		if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$url = home_url( '/' );
		}
		return remove_query_arg( self::QUERY_ARGS, $url );
	}

	/** Ads for the pickers: every status except trash. */
	public static function ads(): array {
		$posts = get_posts( [
			'post_type'      => Ace_Ads_Manager::POST_TYPE,
			'post_status'    => [ 'publish', 'future', 'draft', 'pending', 'private' ],
			'posts_per_page' => 300,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		] );
		$out = [];
		foreach ( $posts as $post ) {
			$out[] = [
				'id'          => (int) $post->ID,
				'title'       => html_entity_decode( get_the_title( $post ) ?: __( '(no title)', 'ace-ads-manager' ), ENT_QUOTES ),
				'status'      => $post->post_status,
				'variants'    => (object) Ace_Ads_Creative::variants( (int) $post->ID ),
				'collapsible' => (bool) get_post_meta( $post->ID, '_ace_ad_collapse_to', true ),
			];
		}
		return $out;
	}

	/**
	 * Page backgrounds for the picker: the IDs in the deco_page_bg_choices setting, or else image
	 * attachments titled "Xmas takeover 247: …" with bg or background in the title.
	 */
	public static function backgrounds(): array {
		$ids = array_filter( array_map( 'absint', explode( ',', (string) Ace_Ads_Manager_Settings::get( 'deco_page_bg_choices', '' ) ) ) );
		if ( ! $ids ) {
			global $wpdb;
			$ids = array_map( 'absint', $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- small admin-only lookup.
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE %s AND post_title LIKE %s AND ( post_title LIKE %s OR post_title LIKE %s ) ORDER BY post_title ASC LIMIT 50",
				'image/%',
				$wpdb->esc_like( 'Xmas takeover 247: ' ) . '%',
				'%' . $wpdb->esc_like( 'bg' ) . '%',
				'%' . $wpdb->esc_like( 'background' ) . '%'
			) ) );
		}
		$out = [];
		foreach ( array_unique( $ids ) as $id ) {
			if ( ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$out[] = [
				'id'    => $id,
				'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES ),
				'url'   => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			];
		}
		return $out;
	}

	private static function setups_list(): array {
		return array_values( Ace_Ads_Creative::saved_setups() );
	}

	// ---------------------------------------------------------------- admin bar

	public function admin_bar( WP_Admin_Bar $bar ): void {
		if ( is_admin() || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$active = Ace_Ads_Creative::active_setup();
		$url    = self::current_url();
		$title  = __( 'Ad setups', 'ace-ads-manager' );
		if ( null !== $active ) {
			/* translators: %s: setup name. */
			$title = sprintf( __( 'Ad setup: %s', 'ace-ads-manager' ), '' !== ( $active['name'] ?? '' ) ? $active['name'] : __( 'Unsaved', 'ace-ads-manager' ) );
		}
		$bar->add_node( [
			'id'    => 'ace-ads-setups',
			'title' => '<span class="ab-icon dashicons dashicons-megaphone" aria-hidden="true"></span><span class="ab-label">' . esc_html( $title ) . '</span>',
			'href'  => '#ace-ads-setups',
			'meta'  => [ 'class' => null !== $active ? 'ace-ads-setups-ab is-active' : 'ace-ads-setups-ab' ],
		] );
		foreach ( Ace_Ads_Creative::saved_setups() as $id => $setup ) {
			$bar->add_node( [
				'parent' => 'ace-ads-setups',
				'id'     => 'ace-ads-setups-' . $id,
				'title'  => esc_html( '' !== $setup['name'] ? $setup['name'] : $id ),
				'href'   => Ace_Ads_Creative::preview_link( $setup, $url ),
			] );
		}
		$bar->add_node( [
			'parent' => 'ace-ads-setups',
			'id'     => 'ace-ads-setups-live',
			'title'  => esc_html__( 'Live (no preview)', 'ace-ads-manager' ),
			'href'   => $url,
		] );
		$bar->add_node( [
			'parent' => 'ace-ads-setups',
			'id'     => 'ace-ads-setups-customise',
			'title'  => esc_html__( 'Customise…', 'ace-ads-manager' ),
			'href'   => '#ace-ads-setups',
			'meta'   => [ 'class' => 'ace-ads-setups-open' ],
		] );
	}

	// ---------------------------------------------------------------- front-end panel

	public function enqueue(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_others_posts' ) || ! is_admin_bar_showing() ) {
			return;
		}
		$asset_file = ACE_ADS_PATH . 'build/setups-panel.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : [ 'dependencies' => [], 'version' => ACE_ADS_VERSION ];
		wp_enqueue_script( self::HANDLE, ACE_ADS_URL . 'build/setups-panel.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( self::HANDLE, ACE_ADS_URL . 'assets/css/setups-panel.css', [ 'dashicons' ], ACE_ADS_VERSION );
		wp_add_inline_script( self::HANDLE, 'window.aceAdsSetups=' . wp_json_encode( [
			'rest'    => esc_url_raw( rest_url( self::NS . '/setups' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'url'     => self::current_url(),
			'active'  => Ace_Ads_Creative::active_setup(),
			'canEdit' => current_user_can( 'edit_others_posts' ),
		] ) . ';', 'before' );
	}

	// ---------------------------------------------------------------- REST

	public function routes(): void {
		$read  = static fn() => current_user_can( 'edit_others_posts' );
		$write = static fn() => current_user_can( 'edit_others_posts' );

		register_rest_route( self::NS, '/setups', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list' ],
				'permission_callback' => $read,
			],
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_save' ],
				'permission_callback' => $write,
			],
		] );
		register_rest_route( self::NS, '/setups/(?P<id>[a-z0-9_-]+)', [
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => [ $this, 'rest_delete' ],
			'permission_callback' => $write,
		] );
		register_rest_route( self::NS, '/setups/link', [
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_link' ],
			'permission_callback' => $write, // A demo link shares drafts publicly.
		] );
	}

	public function rest_list(): WP_REST_Response {
		return rest_ensure_response( [
			'setups' => self::setups_list(),
			'ads'    => self::ads(),
			'slots'       => (object) Ace_Ads_Manager::slots(),
			'backgrounds' => self::backgrounds(),
		] );
	}

	public function rest_save( WP_REST_Request $request ) {
		$setup = Ace_Ads_Creative::sanitise_setup( $request->get_param( 'setup' ) ?? $request->get_json_params() );
		if ( '' === $setup['name'] ) {
			return new WP_Error( 'ace_ads_setup_name', __( 'Give the setup a name.', 'ace-ads-manager' ), [ 'status' => 400 ] );
		}
		$list = Ace_Ads_Creative::saved_setups();
		if ( '' === $setup['id'] ) {
			$setup['id'] = sanitize_key( wp_generate_password( 8, false ) );
		}
		$list[ $setup['id'] ] = $setup;
		$saved                = Ace_Ads_Creative::save_setups( $list );
		return rest_ensure_response( [ 'setups' => array_values( $saved ), 'saved' => $saved[ $setup['id'] ] ?? $setup ] );
	}

	public function rest_delete( WP_REST_Request $request ) {
		$id   = sanitize_key( (string) $request['id'] );
		$list = Ace_Ads_Creative::saved_setups();
		if ( ! isset( $list[ $id ] ) ) {
			return new WP_Error( 'ace_ads_setup_missing', __( 'That setup no longer exists.', 'ace-ads-manager' ), [ 'status' => 404 ] );
		}
		unset( $list[ $id ] );
		return rest_ensure_response( [ 'setups' => array_values( Ace_Ads_Creative::save_setups( $list ) ) ] );
	}

	public function rest_link( WP_REST_Request $request ): WP_REST_Response {
		$setup = Ace_Ads_Creative::sanitise_setup( $request->get_param( 'setup' ) );
		$url   = self::clean_url( (string) $request->get_param( 'url' ) );
		return rest_ensure_response( [
			'preview' => Ace_Ads_Creative::preview_link( $setup, $url ),
			'demo'    => Ace_Ads_Creative::demo_url( $setup, $url, WEEK_IN_SECONDS ),
		] );
	}

	// ---------------------------------------------------------------- wp-admin page

	public function admin_menu(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . Ace_Ads_Manager::POST_TYPE,
			__( 'Ad setups', 'ace-ads-manager' ),
			__( 'Setups', 'ace-ads-manager' ),
			'edit_others_posts',
			'ace-ads-setups',
			[ $this, 'admin_page' ]
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, [ $this, 'admin_actions' ] );
		}
	}

	/** Handle the Put live, Take down and Delete buttons (no JS needed). */
	public function admin_actions(): void {
		if ( isset( $_POST['ace_ads_live_go'] ) || isset( $_POST['ace_ads_live_stop'] ) ) {
			check_admin_referer( 'ace_ads_live' );
			if ( ! self::can_go_live() ) {
				wp_die( esc_html__( 'You cannot publish ads.', 'ace-ads-manager' ), 403 );
			}
			$result = 'down';
			if ( isset( $_POST['ace_ads_live_go'] ) ) {
				$field = static fn( string $key ): string => isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
				$done  = Ace_Ads_Live::go( sanitize_key( $field( 'ace_ads_live_setup' ) ), $field( 'ace_ads_live_from' ), $field( 'ace_ads_live_to' ), explode( ',', $field( 'ace_ads_live_exclude' ) ) );
				$result = is_wp_error( $done ) ? 'dates' : 'up';
			} else {
				Ace_Ads_Live::stop();
			}
			wp_safe_redirect( add_query_arg( 'live', $result, menu_page_url( 'ace-ads-setups', false ) ) );
			exit;
		}
		if ( ! isset( $_POST['ace_ads_setup_delete'] ) ) {
			return;
		}
		check_admin_referer( 'ace_ads_setup_delete' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You cannot delete setups.', 'ace-ads-manager' ), 403 );
		}
		$id   = sanitize_key( wp_unslash( $_POST['ace_ads_setup_delete'] ) );
		$list = Ace_Ads_Creative::saved_setups();
		unset( $list[ $id ] );
		Ace_Ads_Creative::save_setups( $list );
		wp_safe_redirect( add_query_arg( 'deleted', 1, menu_page_url( 'ace-ads-setups', false ) ) );
		exit;
	}

	/** Going live publishes ads, so it needs the right to publish as well as to edit others' ads. */
	private static function can_go_live(): bool {
		return current_user_can( 'edit_others_posts' ) && current_user_can( 'publish_posts' );
	}

	/** What is live, and the form that puts a setup live or takes it down. */
	private static function live_panel( array $setups ): void {
		$config = Ace_Ads_Live::config();
		$name   = $config ? ( $setups[ $config['id'] ]['name'] ?? $config['id'] ) : '';
		$notice = isset( $_GET['live'] ) ? sanitize_key( wp_unslash( $_GET['live'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$texts  = [
			'up'    => __( 'Saved. Cached pages catch up as they are next visited.', 'ace-ads-manager' ),
			'down'  => __( 'Taken down. Cached pages catch up as they are next visited.', 'ace-ads-manager' ),
			'dates' => __( 'Not saved: pick a setup and an end date in the future, after the start.', 'ace-ads-manager' ),
		];
		if ( isset( $texts[ $notice ] ) ) {
			echo '<div class="notice notice-' . ( 'dates' === $notice ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $texts[ $notice ] ) . '</p></div>';
		}
		echo '<h2>' . esc_html__( 'Live for visitors', 'ace-ads-manager' ) . '</h2><p>';
		if ( ! $config ) {
			esc_html_e( 'No setup is live.', 'ace-ads-manager' );
		} elseif ( Ace_Ads_Live::setup() ) {
			/* translators: 1: setup name, 2: end date. */
			echo '<strong>' . esc_html( sprintf( __( '%1$s is live until %2$s.', 'ace-ads-manager' ), $name, str_replace( 'T', ' ', $config['end'] ) ) ) . '</strong>';
		} else {
			/* translators: 1: setup name, 2: start date, 3: end date. */
			echo esc_html( sprintf( __( '%1$s is set for %2$s to %3$s and is not showing now.', 'ace-ads-manager' ), $name, str_replace( 'T', ' ', $config['start'] ), str_replace( 'T', ' ', $config['end'] ) ) );
		}
		echo '</p>';
		if ( ! self::can_go_live() ) {
			return;
		}
		?>
		<form method="post">
			<?php wp_nonce_field( 'ace_ads_live' ); ?>
			<p>
				<label><?php esc_html_e( 'Setup', 'ace-ads-manager' ); ?>
					<select name="ace_ads_live_setup">
						<?php foreach ( $setups as $id => $setup ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $config['id'] ?? '', $id ); ?>><?php echo esc_html( '' !== $setup['name'] ? $setup['name'] : $id ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><?php esc_html_e( 'Start (empty: now)', 'ace-ads-manager' ); ?> <input type="datetime-local" name="ace_ads_live_from" value="<?php echo esc_attr( $config['start'] ?? '' ); ?>"></label>
				<label><?php esc_html_e( 'End', 'ace-ads-manager' ); ?> <input type="datetime-local" name="ace_ads_live_to" required value="<?php echo esc_attr( $config['end'] ?? '' ); ?>"></label>
				<label><?php esc_html_e( 'Never on these post or page IDs', 'ace-ads-manager' ); ?> <input type="text" name="ace_ads_live_exclude" class="regular-text" placeholder="12, 34" value="<?php echo esc_attr( implode( ', ', $config['exclude'] ?? [] ) ); ?>"></label>
			</p>
			<p>
				<button type="submit" class="button button-primary" name="ace_ads_live_go" value="1"><?php echo esc_html( $config ? __( 'Update live setup', 'ace-ads-manager' ) : __( 'Put live', 'ace-ads-manager' ) ); ?></button>
				<?php if ( $config ) : ?>
					<button type="submit" class="button" name="ace_ads_live_stop" value="1" formnovalidate><?php esc_html_e( 'Take down now', 'ace-ads-manager' ); ?></button>
				<?php endif; ?>
			</p>
			<p class="description"><?php esc_html_e( 'Everyone sees the whole setup: ads, lights, snow and background. Draft ads in it are published, all of its ads take these dates (site time), and everything comes down together after the end.', 'ace-ads-manager' ); ?></p>
		</form>
		<?php
	}

	public function admin_page(): void {
		$setups = Ace_Ads_Creative::saved_setups();
		$slots  = Ace_Ads_Manager::slots();
		$home   = home_url( '/' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Ad setups', 'ace-ads-manager' ); ?></h1>
			<?php if ( isset( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Setup deleted.', 'ace-ads-manager' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'A setup is a saved combination of ads per slot, background variants, market, collapsed state and seasonal decorations. Previewing one changes nothing for visitors.', 'ace-ads-manager' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'Open any page on the site while signed in.', 'ace-ads-manager' ); ?></li>
				<li><?php esc_html_e( 'In the admin bar choose Ad setups, then Customise…', 'ace-ads-manager' ); ?></li>
				<li><?php esc_html_e( 'Pick ads, variants and market, Preview, then Save as new to keep it.', 'ace-ads-manager' ); ?></li>
				<li><?php esc_html_e( 'Copy demo link gives a signed link anyone can open for 7 days.', 'ace-ads-manager' ); ?></li>
			</ol>
			<?php
			if ( $setups ) {
				self::live_panel( $setups );
				echo '<h2>' . esc_html__( 'Saved setups', 'ace-ads-manager' ) . '</h2>';
			}
			?>
			<?php if ( ! $setups ) : ?>
				<p><em><?php esc_html_e( 'No setups saved yet.', 'ace-ads-manager' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Name', 'ace-ads-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Slots', 'ace-ads-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Market', 'ace-ads-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Lights / Snow / Settle', 'ace-ads-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Page background', 'ace-ads-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Snow amount', 'ace-ads-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'ace-ads-manager' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $setups as $id => $setup ) : ?>
						<tr>
							<td><strong><?php echo esc_html( '' !== $setup['name'] ? $setup['name'] : $id ); ?></strong></td>
							<td>
								<?php
								$parts = [];
								foreach ( $setup['slots'] as $slug => $ad_id ) {
									$parts[] = ( $slots[ $slug ] ?? $slug ) . ': ' . ( $ad_id ? get_the_title( $ad_id ) : __( 'Empty', 'ace-ads-manager' ) );
								}
								echo esc_html( $parts ? implode( ', ', $parts ) : __( 'All live', 'ace-ads-manager' ) );
								?>
							</td>
							<td><?php echo esc_html( [ '' => __( 'Auto', 'ace-ads-manager' ), 'uk' => __( 'UK', 'ace-ads-manager' ), 'row' => __( 'Ireland and rest of world', 'ace-ads-manager' ) ][ $setup['market'] ] ?? '' ); ?></td>
							<td>
								<?php
								$decor = [];
								foreach ( [ 'lights', 'snow', 'settle' ] as $key ) {
									$value   = $setup[ $key ] ?? null;
									$decor[] = null === $value ? __( 'Site', 'ace-ads-manager' ) : ( $value ? __( 'On', 'ace-ads-manager' ) : __( 'Off', 'ace-ads-manager' ) );
								}
								echo esc_html( implode( ' / ', $decor ) );
								?>
							</td>
							<td>
								<?php
								$page_bg = $setup['page_bg'] ?? null;
								if ( null === $page_bg ) {
									esc_html_e( 'Site setting', 'ace-ads-manager' );
								} elseif ( ! $page_bg ) {
									esc_html_e( 'None', 'ace-ads-manager' );
								} else {
									echo esc_html( get_the_title( (int) $page_bg ) ?: '#' . (int) $page_bg );
								}
								if ( is_array( $setup['bg_on'] ?? null ) ) {
									echo '<br><small>' . esc_html( implode( ', ', $setup['bg_on'] ) ?: __( 'nowhere', 'ace-ads-manager' ) ) . '</small>';
								}
								?>
							</td>
							<td><?php echo esc_html( [ 'light' => __( 'Light', 'ace-ads-manager' ), 'medium' => __( 'Medium', 'ace-ads-manager' ), 'heavy' => __( 'Heavy', 'ace-ads-manager' ) ][ $setup['snow_amount'] ?? '' ] ?? __( 'Site setting', 'ace-ads-manager' ) ); ?></td>
							<td>
								<a class="button" href="<?php echo esc_url( Ace_Ads_Creative::preview_link( $setup, $home ) ); ?>"><?php esc_html_e( 'Preview on home', 'ace-ads-manager' ); ?></a>
								<?php if ( current_user_can( 'edit_others_posts' ) ) : // A demo link shares drafts publicly. ?>
									<button type="button" class="button ace-ads-setups-copy" data-link="<?php echo esc_url( Ace_Ads_Creative::demo_url( $setup, $home, WEEK_IN_SECONDS ) ); ?>"><?php esc_html_e( 'Copy demo link', 'ace-ads-manager' ); ?></button>
									<form method="post" style="display:inline">
										<?php wp_nonce_field( 'ace_ads_setup_delete' ); ?>
										<button type="submit" class="button button-link-delete" name="ace_ads_setup_delete" value="<?php echo esc_attr( $id ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this setup?', 'ace-ads-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'ace-ads-manager' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description" role="status" id="ace-ads-setups-copied"></p>
				<script>
				document.querySelectorAll( '.ace-ads-setups-copy' ).forEach( function ( b ) {
					b.addEventListener( 'click', function () {
						var out = document.getElementById( 'ace-ads-setups-copied' );
						var link = b.getAttribute( 'data-link' );
						var done = function () { out.textContent = <?php echo wp_json_encode( __( 'Copied:', 'ace-ads-manager' ) ); ?> + ' ' + link; };
						if ( navigator.clipboard ) { navigator.clipboard.writeText( link ).then( done, done ); } else { done(); }
					} );
				} );
				</script>
			<?php endif; ?>
		</div>
		<?php
	}
}
