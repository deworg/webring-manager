<?php
/**
 * WebsiteData Class
 *
 * @package WebringManager
 */

namespace WebringManager\PostMeta;

/**
 * WebsiteData Class
 *
 * @package WebringManager
 */
class WebsiteData {
	/**
	 * Initializes the class.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', [ $this, 'register_post_meta' ] );
		add_action( 'added_post_meta', [ $this, 'save_sanitized_url_meta' ], 99, 3 );
		add_action( 'updated_postmeta', [ $this, 'save_sanitized_url_meta' ], 99, 3 );
		add_action( 'deleted_post_meta', [ $this, 'save_sanitized_url_meta' ], 99, 3 );
		add_action( 'admin_init', [ $this, 'add_missing_sanitized_urls' ] );
	}

	/**
	 * Registers custom post meta fields for webring websites.
	 *
	 * @return void
	 */
	public function register_post_meta() {
		register_post_meta(
			'webring_website',
			'webring_website_url',
			[
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_url',
			]
		);
	}

	/**
	 * Saves sanitized URL meta for webring websites.
	 *
	 * Runs whenever the URL is added, updated or deleted, so the sanitized URL always matches it.
	 *
	 * @param int|string[] $meta_id  Meta ID, or an array of meta IDs when the meta was deleted.
	 * @param int          $post_id  Post ID.
	 * @param string       $meta_key Meta key.
	 *
	 * @return void
	 */
	public function save_sanitized_url_meta( $meta_id, $post_id, $meta_key ) {
		if ( 'webring_website_url' !== $meta_key ) {
			return;
		}

		$url = get_post_meta( $post_id, 'webring_website_url', true );

		if ( '' === $url ) {
			delete_post_meta( $post_id, '_webring_website_url_sanitized' );

			return;
		}

		$sanitized = $this->normalize_url( $url );

		if ( '' === $sanitized ) {
			delete_post_meta( $post_id, '_webring_website_url_sanitized' );

			return;
		}

		update_post_meta( $post_id, '_webring_website_url_sanitized', $sanitized );
	}

	/**
	 * Adds the sanitized URL to websites that were saved without it.
	 *
	 * Up to version 1.2.0, the sanitized URL was only saved when an existing URL was changed. This method runs once
	 * to repair the websites affected by this.
	 *
	 * @return void
	 */
	public function add_missing_sanitized_urls() {
		if ( get_option( 'webring_manager_sanitized_urls_added' ) ) {
			return;
		}

		$website_ids = get_posts(
			[
				'post_type'   => 'webring_website',
				'post_status' => array_keys( get_post_stati() ),
				'numberposts' => -1,
				'fields'      => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'  => [
					[
						'key'     => 'webring_website_url',
						'compare' => 'EXISTS',
					],
					[
						'key'     => '_webring_website_url_sanitized',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);

		foreach ( $website_ids as $website_id ) {
			$this->save_sanitized_url_meta( 0, $website_id, 'webring_website_url' );
		}

		update_option( 'webring_manager_sanitized_urls_added', 1 );
	}

	/**
	 * Normalizes a URL by trimming it and handling bare domains.
	 *
	 * @param string $url The URL to normalize.
	 *
	 * @return string The normalized URL.
	 */
	public function normalize_url( $url ): string {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		// Accept bare domains too.
		if ( ! preg_match( '#^[a-z][a-z0-9+\-.]*://#i', $url ) ) {
			$url = 'https://' . $url;
		}

		$parts = wp_parse_url( $url );

		if ( empty( $parts['host'] ) ) {
			return '';
		}

		$host = strtolower( $parts['host'] );

		$path = '';

		if ( isset( $parts['path'] ) ) {
			$path = $parts['path'];
		}

		$path = trailingslashit( $path );

		return $host . $path;
	}
}
