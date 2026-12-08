<?php
/**
 * Remove everything this plugin stored, and the key file it wrote.
 *
 * @package tsboi-visibility
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$tsboi_visibility_key = get_option( 'tsboi_visibility_key', '' );

if ( is_string( $tsboi_visibility_key ) && preg_match( '/^[a-f0-9]{32}$/', $tsboi_visibility_key ) ) {
	$tsboi_visibility_path = ABSPATH . $tsboi_visibility_key . '.txt';
	if ( file_exists( $tsboi_visibility_path ) ) {
		@unlink( $tsboi_visibility_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- removing the one key file this plugin created.
	}
}

delete_option( 'tsboi_visibility_key' );
delete_option( 'tsboi_visibility_key_mode' );
delete_option( 'tsboi_visibility_settings' );
delete_option( 'tsboi_visibility_results' );
delete_option( 'tsboi_visibility_post_hashes' );
