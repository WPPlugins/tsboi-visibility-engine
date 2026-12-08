<?php
/**
 * Admin screen: what the key is doing, what was submitted, and one manual submit.
 *
 * @package tsboi-visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page and manual submission.
 */
class TSBOI_Visibility_Admin {

	const PAGE_SLUG   = 'tsboi-visibility-engine';
	const ACTION      = 'tsboi_visibility_action';
	const NONCE       = 'tsboi_visibility_nonce';

	/**
	 * Hook the admin screen.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_notices', array( __CLASS__, 'key_notice' ) );
	}

	/**
	 * Add the settings page.
	 */
	public static function add_menu() {
		add_options_page(
			__( 'TSBOI Visibility Engine', 'tsboi-visibility-engine' ),
			__( 'TSBOI Visibility', 'tsboi-visibility-engine' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Register the two settings.
	 */
	public static function register_settings() {
		register_setting(
			'tsboi_visibility_group',
			TSBOI_Visibility_Engine::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => TSBOI_Visibility_Engine::default_settings(),
			)
		);
	}

	/**
	 * Sanitize the settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();

		$post_types = array();
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$allowed = get_post_types( array( 'public' => true ) );
			foreach ( $input['post_types'] as $type ) {
				$type = sanitize_key( $type );
				if ( isset( $allowed[ $type ] ) ) {
					$post_types[] = $type;
				}
			}
		}
		if ( empty( $post_types ) ) {
			$post_types = array( 'post', 'page' );
		}

		return array(
			'auto_submit' => empty( $input['auto_submit'] ) ? 0 : 1,
			'post_types'  => array_values( array_unique( $post_types ) ),
		);
	}

	/**
	 * Warn in the admin when the key is not readable.
	 */
	public static function key_notice() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( (string) $screen->id, self::PAGE_SLUG ) ) {
			return;
		}
		if ( 'unknown' !== TSBOI_Visibility_Engine::key_mode() ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'The IndexNow key has not been checked yet. Use "Re-check the key" below before relying on submissions.', 'tsboi-visibility-engine' )
		);
	}

	/**
	 * Handle the manual buttons.
	 */
	public static function handle_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'tsboi-visibility-engine' ), 403 );
		}
		check_admin_referer( self::ACTION, self::NONCE );

		$task = isset( $_POST['tsboi_task'] ) ? sanitize_key( wp_unslash( $_POST['tsboi_task'] ) ) : '';
		$back = add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'options-general.php' ) );

		if ( 'recheck' === $task ) {
			$check = TSBOI_Visibility_Engine::ensure_key_is_servable();
			$back  = add_query_arg( 'tsboi_done', $check['ok'] ? 'key_ok' : 'key_bad', $back );
		} elseif ( 'submit_all' === $task ) {
			$urls   = TSBOI_Visibility_Engine::site_urls();
			$result = TSBOI_Visibility_Engine::submit( $urls );
			$back   = add_query_arg(
				array(
					'tsboi_done' => $result['ok'] ? 'submitted' : 'failed',
					'tsboi_code' => (int) $result['code'],
				),
				$back
			);
		}

		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = TSBOI_Visibility_Engine::settings();
		$key        = TSBOI_Visibility_Engine::key();
		$key_url    = TSBOI_Visibility_Engine::key_url();
		$mode       = TSBOI_Visibility_Engine::key_mode();
		$results    = TSBOI_Visibility_Engine::results();
		$post_types = get_post_types( array( 'public' => true ), 'objects' );

		$done = isset( $_GET['tsboi_done'] ) ? sanitize_key( wp_unslash( $_GET['tsboi_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag for a message.
		$code = isset( $_GET['tsboi_code'] ) ? absint( wp_unslash( $_GET['tsboi_code'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag for a message.
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'TSBOI Visibility Engine', 'tsboi-visibility-engine' ); ?></h1>

			<?php if ( 'key_ok' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The key is live and IndexNow can read it.', 'tsboi-visibility-engine' ); ?></p></div>
			<?php elseif ( 'key_bad' === $done ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'The key is still not readable. Create the file shown below by hand, then re-check.', 'tsboi-visibility-engine' ); ?></p></div>
			<?php elseif ( 'submitted' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					printf(
						/* translators: %d: HTTP status code */
						esc_html__( 'IndexNow answered HTTP %d. The exact reply is in the log below.', 'tsboi-visibility-engine' ),
						(int) $code
					);
					?>
				</p></div>
			<?php elseif ( 'failed' === $done ) : ?>
				<div class="notice notice-error is-dismissible"><p>
					<?php
					printf(
						/* translators: %d: HTTP status code */
						esc_html__( 'The submission did not succeed. IndexNow answered HTTP %d, or the request never left the server. See the log below.', 'tsboi-visibility-engine' ),
						(int) $code
					);
					?>
				</p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'The key', 'tsboi-visibility-engine' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Key', 'tsboi-visibility-engine' ); ?></th>
					<td><code><?php echo esc_html( $key ); ?></code></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Key location', 'tsboi-visibility-engine' ); ?></th>
					<td>
						<a href="<?php echo esc_url( $key_url ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $key_url ); ?></code></a>
						<p class="description">
							<?php
							if ( 'file' === $mode ) {
								esc_html_e( 'Served as a real file in the site root.', 'tsboi-visibility-engine' );
							} elseif ( 'rewrite' === $mode ) {
								esc_html_e( 'Served by a WordPress route, because the site root is not writable. This is valid: IndexNow only needs to read the key at this URL.', 'tsboi-visibility-engine' );
							} else {
								esc_html_e( 'Not checked yet.', 'tsboi-visibility-engine' );
							}
							?>
						</p>
					</td>
				</tr>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<input type="hidden" name="tsboi_task" value="recheck" />
				<?php submit_button( __( 'Re-check the key', 'tsboi-visibility-engine' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Submission', 'tsboi-visibility-engine' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'tsboi_visibility_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Submit on publish', 'tsboi-visibility-engine' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( TSBOI_Visibility_Engine::SETTINGS_OPTION ); ?>[auto_submit]" value="1" <?php checked( ! empty( $settings['auto_submit'] ) ); ?> />
								<?php esc_html_e( 'Tell IndexNow whenever a published item is created or edited.', 'tsboi-visibility-engine' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Post types', 'tsboi-visibility-engine' ); ?></th>
						<td>
							<?php foreach ( $post_types as $type ) : ?>
								<label style="display:block;margin-bottom:4px;">
									<input
										type="checkbox"
										name="<?php echo esc_attr( TSBOI_Visibility_Engine::SETTINGS_OPTION ); ?>[post_types][]"
										value="<?php echo esc_attr( $type->name ); ?>"
										<?php checked( in_array( $type->name, (array) $settings['post_types'], true ) ); ?>
									/>
									<?php echo esc_html( $type->labels->singular_name . ' (' . $type->name . ')' ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'tsboi-visibility-engine' ) ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:-8px;">
				<?php wp_nonce_field( self::ACTION, self::NONCE ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<input type="hidden" name="tsboi_task" value="submit_all" />
				<?php submit_button( __( 'Submit the newest 100 URLs now', 'tsboi-visibility-engine' ), 'secondary', 'submit', false ); ?>
				<p class="description"><?php esc_html_e( 'Useful after a migration or a bulk import. Each submission is one IndexNow request.', 'tsboi-visibility-engine' ); ?></p>
			</form>

			<h2><?php esc_html_e( 'What actually happened', 'tsboi-visibility-engine' ); ?></h2>
			<?php if ( empty( $results ) ) : ?>
				<p><?php esc_html_e( 'Nothing submitted yet.', 'tsboi-visibility-engine' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:960px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'When', 'tsboi-visibility-engine' ); ?></th>
							<th><?php esc_html_e( 'URLs', 'tsboi-visibility-engine' ); ?></th>
							<th><?php esc_html_e( 'Example', 'tsboi-visibility-engine' ); ?></th>
							<th><?php esc_html_e( 'HTTP', 'tsboi-visibility-engine' ); ?></th>
							<th><?php esc_html_e( 'Reply', 'tsboi-visibility-engine' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $results as $row ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $row['time'] ) ); ?></td>
								<td><?php echo esc_html( (string) (int) $row['count'] ); ?></td>
								<td><code><?php echo esc_html( (string) $row['sample'] ); ?></code></td>
								<td><?php echo esc_html( (string) (int) $row['code'] ); ?></td>
								<td><?php echo esc_html( (string) $row['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'What this plugin does not do', 'tsboi-visibility-engine' ); ?></h2>
			<p style="max-width:760px;">
				<?php esc_html_e( 'It does not submit to Google. Google\'s Indexing API accepts only job postings and livestream pages, so ordinary pages are declared by sitemap in Search Console instead. It also cannot tell you whether a URL is indexed: IndexNow answers a request, and that answer is not an index status. If you want the daily work, onchain proof and a public receipt, that is what tsboi.ai does.', 'tsboi-visibility-engine' ); ?>
				<a href="https://tsboi.ai" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See how it works', 'tsboi-visibility-engine' ); ?></a>
			</p>
		</div>
		<?php
	}
}

TSBOI_Visibility_Admin::init();
