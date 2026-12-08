<?php
/**
 * The submission engine: IndexNow key handling, event queue, request and log.
 *
 * @package tsboi-visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IndexNow key management, submission and result log.
 */
class TSBOI_Visibility_Engine {

	const KEY_OPTION     = 'tsboi_visibility_key';
	const MODE_OPTION    = 'tsboi_visibility_key_mode';
	const SETTINGS_OPTION = 'tsboi_visibility_settings';
	const RESULTS_OPTION = 'tsboi_visibility_results';
	const HASH_OPTION    = 'tsboi_visibility_post_hashes';
	const CRON_HOOK      = 'tsboi_visibility_submit_url';
	const ENDPOINT       = 'https://api.indexnow.org/indexnow';
	const MAX_URLS       = 100;
	const LOG_LIMIT      = 20;

	/**
	 * Wire up hooks.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_submission' ), 10, 1 );
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 10, 3 );
		add_action( 'init', array( __CLASS__, 'register_key_route' ) );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve_key_from_request' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_key' ), 1 );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'auto_submit' => 1,
			'post_types'  => array( 'post', 'page' ),
		);
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$settings = array_merge( self::default_settings(), $stored );
		if ( ! is_array( $settings['post_types'] ) ) {
			$settings['post_types'] = array( 'post', 'page' );
		}
		return $settings;
	}

	/**
	 * Activation: make sure a key exists and is actually servable.
	 */
	public static function activate() {
		self::key();

		// 'init' has already fired by the time a plugin is activated, so the key
		// route is not registered yet. Register it here, before flushing, or the
		// flush writes a rule set without it and the fallback key URL stays
		// broken until something else happens to flush the rules again.
		self::register_key_route();

		add_option( self::SETTINGS_OPTION, self::default_settings() );
		flush_rewrite_rules();

		// Now that the route exists, check the key URL once and store the mode.
		self::ensure_key_is_servable();
	}

	/**
	 * Deactivation: drop scheduled events and rewrite rules.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		flush_rewrite_rules();
	}

	/**
	 * The site's IndexNow key, generated once.
	 *
	 * @return string
	 */
	public static function key() {
		$key = get_option( self::KEY_OPTION, '' );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( self::KEY_OPTION, $key, false );
		}
		return $key;
	}

	/**
	 * Where the key file should live.
	 *
	 * @return string
	 */
	public static function key_url() {
		return home_url( '/' . self::key() . '.txt' );
	}

	/**
	 * Current key serving mode: 'file' (real file in the site root) or 'rewrite'.
	 *
	 * @return string
	 */
	public static function key_mode() {
		$mode = get_option( self::MODE_OPTION, '' );
		return in_array( $mode, array( 'file', 'rewrite' ), true ) ? $mode : 'unknown';
	}

	/**
	 * Filesystem path of the directory that serves the home URL.
	 *
	 * ABSPATH is where WordPress is installed, which is not always the same
	 * directory that answers home_url() (WordPress in its own subdirectory, or
	 * a split wp-content layout). IndexNow fetches the key from home_url(), so
	 * the file has to land in the directory that actually serves it.
	 *
	 * @return string Absolute path with a trailing slash.
	 */
	public static function site_root_path() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$home = function_exists( 'get_home_path' ) ? get_home_path() : '';
		if ( '' === $home ) {
			$home = ABSPATH;
		}
		return trailingslashit( $home );
	}

	/**
	 * Write the key file to the site root and confirm it is reachable.
	 * Falls back to a rewrite route when the host will not allow the write.
	 *
	 * @return array{ok:bool,mode:string,detail:string}
	 */
	public static function ensure_key_is_servable() {
		// The key file must sit in the directory that serves the home URL:
		// IndexNow fetches it from https://example.com/{key}.txt and will not
		// accept it anywhere else. wp_upload_dir() is deliberately not used,
		// because a key under /wp-content/uploads/ would fail every submission.
		$key  = self::key();
		$path = self::site_root_path() . $key . '.txt';
		$note = '';

		if ( ! file_exists( $path ) ) {
			$written = @file_put_contents( $path, $key ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a one-line key file, written once, with no WP_Filesystem credentials prompt.
			if ( false === $written ) {
				$note = __( 'The site root is not writable, so the key is served by a WordPress route instead.', 'tsboi-visibility-engine' );
			}
		}

		$check = wp_remote_get( self::key_url(), array( 'timeout' => 10 ) );
		$body  = is_wp_error( $check ) ? '' : trim( (string) wp_remote_retrieve_body( $check ) );
		$code  = is_wp_error( $check ) ? 0 : (int) wp_remote_retrieve_response_code( $check );

		if ( 200 === $code && $body === $key ) {
			update_option( self::MODE_OPTION, file_exists( $path ) ? 'file' : 'rewrite', false );
			return array(
				'ok'     => true,
				'mode'   => self::key_mode(),
				'detail' => '' === $note ? __( 'The key file is live and returns the exact key.', 'tsboi-visibility-engine' ) : $note,
			);
		}

		update_option( self::MODE_OPTION, 'rewrite', false );
		flush_rewrite_rules();

		$retry = wp_remote_get( self::key_url(), array( 'timeout' => 10 ) );
		$body2 = is_wp_error( $retry ) ? '' : trim( (string) wp_remote_retrieve_body( $retry ) );
		$code2 = is_wp_error( $retry ) ? 0 : (int) wp_remote_retrieve_response_code( $retry );

		if ( 200 === $code2 && $body2 === $key ) {
			return array(
				'ok'     => true,
				'mode'   => 'rewrite',
				'detail' => __( 'The key is served by a WordPress route because the site root is not writable.', 'tsboi-visibility-engine' ),
			);
		}

		return array(
			'ok'     => false,
			'mode'   => 'rewrite',
			'detail' => sprintf(
				/* translators: 1: key URL, 2: HTTP status code */
				__( 'IndexNow cannot read the key at %1$s yet (HTTP %2$d). Create a text file there containing only the key, or check that permalinks are enabled.', 'tsboi-visibility-engine' ),
				self::key_url(),
				$code2
			),
		);
	}

	/**
	 * Rewrite route so the key is served even without a writable root.
	 */
	public static function register_key_route() {
		$key = self::key();
		add_rewrite_rule( '^' . preg_quote( $key, '/' ) . '\.txt$', 'index.php?tsboi_indexnow_key=' . $key, 'top' );
	}

	/**
	 * Register the query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function add_query_var( $vars ) {
		$vars[] = 'tsboi_indexnow_key';
		return $vars;
	}

	/**
	 * Serve the key as plain text when the rewrite route is hit.
	 */
	public static function maybe_serve_key() {
		$requested = get_query_var( 'tsboi_indexnow_key' );
		if ( empty( $requested ) || ! hash_equals( self::key(), (string) $requested ) ) {
			return;
		}
		self::serve_key();
	}

	/**
	 * Serve the key straight from the request path.
	 *
	 * Runs on parse_request, before permalinks are resolved and before any
	 * canonical redirect, so the key URL answers 200 even when permalinks are
	 * set to Plain and no rewrite rule can match. IndexNow fetches
	 * {key}.txt from the site root and needs the key itself in the body.
	 */
	public static function maybe_serve_key_from_request() {
		if ( is_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed as a URL path and compared with basename(), never used as a query or output.
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( '' === $path ) {
			return;
		}
		if ( basename( $path ) !== self::key() . '.txt' ) {
			return;
		}
		self::serve_key();
	}

	/**
	 * Print the key as plain text and stop the request.
	 */
	private static function serve_key() {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
		}
		echo esc_html( self::key() );
		exit;
	}

	/**
	 * Queue a URL when a public post is published or edited.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public static function on_save_post( $post_id, $post, $update ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			return;
		}

		$settings = self::settings();
		if ( empty( $settings['auto_submit'] ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, (array) $settings['post_types'], true ) ) {
			return;
		}

		$hashes = get_option( self::HASH_OPTION, array() );
		if ( ! is_array( $hashes ) ) {
			$hashes = array();
		}
		$hash = md5( (string) $post->post_modified_gmt . '|' . (string) $post->post_title );
		if ( isset( $hashes[ $post_id ] ) && $hashes[ $post_id ] === $hash ) {
			return;
		}
		$hashes[ $post_id ] = $hash;
		if ( count( $hashes ) > 500 ) {
			$hashes = array_slice( $hashes, -500, null, true );
		}
		update_option( self::HASH_OPTION, $hashes, false );

		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return;
		}

		wp_schedule_single_event( time() + 10, self::CRON_HOOK, array( $url ) );
	}

	/**
	 * Cron callback.
	 *
	 * @param string $url URL to submit.
	 */
	public static function run_scheduled_submission( $url ) {
		self::submit( array( $url ) );
	}

	/**
	 * Every public URL on the site, newest first.
	 *
	 * @param int $limit How many to return.
	 * @return array
	 */
	public static function site_urls( $limit = self::MAX_URLS ) {
		$settings = self::settings();
		$query    = new WP_Query(
			array(
				'post_type'              => (array) $settings['post_types'],
				'post_status'            => 'publish',
				'posts_per_page'         => $limit,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);

		$urls = array();
		foreach ( $query->posts as $post_id ) {
			$permalink = get_permalink( $post_id );
			if ( $permalink ) {
				$urls[] = $permalink;
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Submit URLs to IndexNow and log the literal result.
	 *
	 * @param array $urls URLs on this host.
	 * @return array{code:int,message:string,ok:bool}
	 */
	public static function submit( $urls ) {
		$urls = array_values( array_filter( array_map( 'esc_url_raw', (array) $urls ) ) );
		if ( empty( $urls ) ) {
			return array(
				'code'    => 0,
				'ok'      => false,
				'message' => __( 'Nothing to submit.', 'tsboi-visibility-engine' ),
			);
		}

		$urls = array_slice( $urls, 0, self::MAX_URLS );

		$payload = array(
			'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
			'key'         => self::key(),
			'keyLocation' => self::key_url(),
			'urlList'     => $urls,
		);

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => 20,
				'redirection' => 2,
				'headers'     => array(
					'Content-Type' => 'application/json; charset=utf-8',
					'User-Agent'   => 'TSBOI-Visibility-Engine/' . TSBOI_VISIBILITY_VERSION . '; ' . home_url(),
				),
				'body'        => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = array(
				'code'    => 0,
				'ok'      => false,
				'message' => $response->get_error_message(),
			);
		} else {
			$code    = (int) wp_remote_retrieve_response_code( $response );
			$body    = trim( (string) wp_remote_retrieve_body( $response ) );
			$result  = array(
				'code'    => $code,
				'ok'      => in_array( $code, array( 200, 202 ), true ),
				'message' => '' === $body ? self::explain_code( $code ) : self::explain_code( $code ) . ' ' . self::truncate( $body, 200 ),
			);
		}

		self::log( $urls, $result );
		return $result;
	}

	/**
	 * Cut a reply down to something readable without depending on mbstring.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters.
	 * @return string
	 */
	private static function truncate( $text, $limit ) {
		$text = (string) $text;
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $limit );
		}
		return substr( $text, 0, $limit );
	}

	/**
	 * Plain-language meaning of the IndexNow status codes.
	 *
	 * @param int $code HTTP status.
	 * @return string
	 */
	public static function explain_code( $code ) {
		switch ( $code ) {
			case 200:
				return __( 'Accepted: the URLs were received.', 'tsboi-visibility-engine' );
			case 202:
				return __( 'Accepted and queued: the key is being validated. This is not proof of acceptance yet.', 'tsboi-visibility-engine' );
			case 400:
				return __( 'Rejected: the request was malformed.', 'tsboi-visibility-engine' );
			case 403:
				return __( 'Rejected: the key was not valid at its key location.', 'tsboi-visibility-engine' );
			case 422:
				return __( 'Rejected: a URL does not belong to this host, or the key does not match.', 'tsboi-visibility-engine' );
			case 429:
				return __( 'Rejected: too many requests. Try again later.', 'tsboi-visibility-engine' );
			default:
				return sprintf(
					/* translators: %d: HTTP status code */
					__( 'HTTP %d.', 'tsboi-visibility-engine' ),
					(int) $code
				);
		}
	}

	/**
	 * Keep the last few results so the admin screen can show what actually happened.
	 *
	 * @param array $urls   URLs submitted.
	 * @param array $result Result array.
	 */
	public static function log( $urls, $result ) {
		$log = get_option( self::RESULTS_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift(
			$log,
			array(
				'time'    => time(),
				'count'   => count( $urls ),
				'sample'  => isset( $urls[0] ) ? $urls[0] : '',
				'code'    => (int) $result['code'],
				'ok'      => (bool) $result['ok'],
				'message' => (string) $result['message'],
			)
		);

		update_option( self::RESULTS_OPTION, array_slice( $log, 0, self::LOG_LIMIT ), false );
	}

	/**
	 * The stored result log.
	 *
	 * @return array
	 */
	public static function results() {
		$log = get_option( self::RESULTS_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}
}
