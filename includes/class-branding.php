<?php
/**
 * NoteSync logo and admin branding helpers.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared logo asset paths and markup.
 */
class NoteSync_Branding {

	public const LOGO_RELATIVE_PATH = 'assets/images/notesync-logo.svg';

	/**
	 * Absolute path to the logo SVG.
	 */
	public static function logo_path(): string {
		return NOTESYNC_PLUGIN_DIR . self::LOGO_RELATIVE_PATH;
	}

	/**
	 * Public URL to the logo SVG.
	 */
	public static function logo_url(): string {
		return NOTESYNC_PLUGIN_URL . self::LOGO_RELATIVE_PATH;
	}

	/**
	 * Data URI for the WordPress admin menu icon.
	 */
	public static function menu_icon_data_uri(): string {
		static $icon = null;

		if ( null !== $icon ) {
			return $icon;
		}

		if ( ! is_readable( self::logo_path() ) ) {
			$icon = 'dashicons-rss';
			return $icon;
		}

		$svg  = (string) file_get_contents( self::logo_path() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$svg  = (string) preg_replace( '/fill="[^"]*"/', 'fill="#a7aaad"', $svg, 1 );
		$icon = 'data:image/svg+xml;base64,' . base64_encode( $svg );

		return $icon;
	}

	/**
	 * Renders the logo inside a branded mark container.
	 *
	 * @param array<string, string> $attrs Optional HTML attributes for the wrapper.
	 */
	public static function render_mark( array $attrs = array() ): void {
		$class = isset( $attrs['class'] ) ? trim( (string) $attrs['class'] ) : 'notesync-brand-mark';

		printf(
			'<span class="%1$s" aria-hidden="true"><img src="%2$s" alt="" decoding="async" /></span>',
			esc_attr( $class ),
			esc_url( self::logo_url() )
		);
	}
}
