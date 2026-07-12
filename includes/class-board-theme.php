<?php
/**
 * Board appearance: aurora palette, accent, and glass settings.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persists and outputs CSS variables for the Kanban board skin.
 */
class NoteSync_Board_Theme {

	public const OPTION_THEME = 'notesync_board_theme';

	private const PLAIN_GLASS_MAX = 0.85;

	private const PLAIN_GLASS_DEFAULT = 0.72;

	/**
	 * Default PlumPlot-style aurora palette.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'base'           => '#f1f5f9',
			'accent'         => '#059669',
			'glass'          => 0.58,
			'aurora_enabled' => true,
			'aurora'         => array(
				'#d8b4fe',
				'#99f6e4',
				'#c4b5fd',
				'#a7f3d0',
				'#f5d0fe',
				'#bfdbfe',
				'#fbcfe8',
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_theme(): array {
		$stored = get_option( self::OPTION_THEME, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$defaults = self::defaults();
		$aurora   = isset( $stored['aurora'] ) && is_array( $stored['aurora'] ) ? $stored['aurora'] : array();
		$merged   = array(
			'base'           => self::sanitize_hex_color( (string) ( $stored['base'] ?? $defaults['base'] ), (string) $defaults['base'] ),
			'accent'         => self::sanitize_hex_color( (string) ( $stored['accent'] ?? $defaults['accent'] ), (string) $defaults['accent'] ),
			'glass'          => self::sanitize_glass( $stored['glass'] ?? $defaults['glass'] ),
			'aurora_enabled' => self::sanitize_aurora_enabled( $stored['aurora_enabled'] ?? $defaults['aurora_enabled'] ),
			'aurora'         => array(),
		);

		foreach ( $defaults['aurora'] as $index => $fallback ) {
			$merged['aurora'][] = self::sanitize_hex_color(
				(string) ( $aurora[ $index ] ?? $fallback ),
				(string) $fallback
			);
		}

		$merged['glass'] = self::effective_glass( $merged );

		return $merged;
	}

	/**
	 * @param array<string, mixed> $theme Raw theme payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function save_theme( array $theme ) {
		$defaults     = self::defaults();
		$stored_theme = get_option( self::OPTION_THEME, array() );
		$stored_theme = is_array( $stored_theme ) ? $stored_theme : array();
		$aurora_in    = isset( $theme['aurora'] ) && is_array( $theme['aurora'] ) ? $theme['aurora'] : array();
		$aurora    = array();

		foreach ( $defaults['aurora'] as $index => $fallback ) {
			$aurora[] = self::sanitize_hex_color(
				(string) ( $aurora_in[ $index ] ?? $fallback ),
				(string) $fallback
			);
		}

		$normalized = array(
			'base'           => self::sanitize_hex_color( (string) ( $theme['base'] ?? $defaults['base'] ), (string) $defaults['base'] ),
			'accent'         => self::sanitize_hex_color( (string) ( $theme['accent'] ?? $defaults['accent'] ), (string) $defaults['accent'] ),
			'glass'          => self::sanitize_glass( $theme['glass'] ?? $defaults['glass'] ),
			'aurora_enabled' => self::sanitize_aurora_enabled(
				$theme['aurora_enabled'] ?? $stored_theme['aurora_enabled'] ?? $defaults['aurora_enabled']
			),
			'aurora'         => $aurora,
		);

		if ( ! $normalized['aurora_enabled'] ) {
			$normalized['glass'] = self::effective_glass( $normalized );
		}

		update_option( self::OPTION_THEME, $normalized );

		return $normalized;
	}

	/**
	 * Inline style attribute for board wrappers.
	 */
	public static function css_variables_attr(): string {
		$theme = self::get_theme();
		$vars  = array(
			'--notesync-board-base'       => $theme['base'],
			'--notesync-board-accent'     => $theme['accent'],
			'--notesync-board-accent-on'  => self::contrasting_text_color( (string) $theme['accent'] ),
			'--notesync-glass-opacity'    => (string) self::effective_glass( $theme ),
		);

		foreach ( $theme['aurora'] as $index => $color ) {
			$vars[ '--notesync-aurora-' . ( $index + 1 ) ] = $color;
		}

		$parts = array();

		foreach ( $vars as $name => $value ) {
			$parts[] = $name . ':' . $value;
		}

		return implode( ';', $parts );
	}

	/**
	 * @return list<array{id: string, label: string}>
	 */
	public static function presets(): array {
		return array(
			array(
				'id'    => 'flat',
				'label' => __( 'Flat / Plain', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'plum',
				'label' => __( 'Plum aurora', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'lime',
				'label' => __( 'Lime garden', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'ocean',
				'label' => __( 'Ocean dusk', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'sunset',
				'label' => __( 'Sunset glow', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'lavender',
				'label' => __( 'Lavender haze', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'rose',
				'label' => __( 'Rose quartz', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'arctic',
				'label' => __( 'Arctic frost', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'meadow',
				'label' => __( 'Golden meadow', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'sage',
				'label' => __( 'Sage mist', 'notesync-ai-notes-to-tasks' ),
			),
			array(
				'id'    => 'berry',
				'label' => __( 'Berry dusk', 'notesync-ai-notes-to-tasks' ),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function preset_definitions(): array {
		$flat_aurora = array_fill( 0, 7, '#f0f0f1' );

		return array(
			'flat'     => array(
				'base'           => '#f0f0f1',
				'accent'         => '#2271b1',
				'glass'          => self::PLAIN_GLASS_DEFAULT,
				'aurora_enabled' => false,
				'aurora'         => $flat_aurora,
			),
			'plum'     => self::defaults(),
			'lime'     => array(
				'base'   => '#f4f7f2',
				'accent' => '#65a30d',
				'glass'  => 0.6,
				'aurora' => array( '#d9f99d', '#bbf7d0', '#86efac', '#a7f3d0', '#ecfccb', '#bef264', '#fde68a' ),
			),
			'ocean'    => array(
				'base'   => '#eff6ff',
				'accent' => '#0284c7',
				'glass'  => 0.55,
				'aurora' => array( '#93c5fd', '#67e8f9', '#7dd3fc', '#a5f3fc', '#bae6fd', '#c4b5fd', '#99f6e4' ),
			),
			'sunset'   => array(
				'base'   => '#fff7ed',
				'accent' => '#ea580c',
				'glass'  => 0.58,
				'aurora' => array( '#fdba74', '#fda4af', '#fcd34d', '#f9a8d4', '#fed7aa', '#fbcfe8', '#fde68a' ),
			),
			'lavender' => array(
				'base'   => '#f5f3ff',
				'accent' => '#7c3aed',
				'glass'  => 0.56,
				'aurora' => array( '#ddd6fe', '#e9d5ff', '#c4b5fd', '#f5d0fe', '#a5b4fc', '#fbcfe8', '#e0e7ff' ),
			),
			'rose'     => array(
				'base'   => '#fff1f2',
				'accent' => '#e11d48',
				'glass'  => 0.57,
				'aurora' => array( '#fecdd3', '#fda4af', '#fbcfe8', '#f9a8d4', '#ffe4e6', '#fdba74', '#e9d5ff' ),
			),
			'arctic'   => array(
				'base'   => '#f0f9ff',
				'accent' => '#0369a1',
				'glass'  => 0.54,
				'aurora' => array( '#e0f2fe', '#bae6fd', '#a5f3fc', '#cffafe', '#dbeafe', '#e0e7ff', '#f0fdfa' ),
			),
			'meadow'   => array(
				'base'   => '#fffbeb',
				'accent' => '#d97706',
				'glass'  => 0.59,
				'aurora' => array( '#fde68a', '#fcd34d', '#fef08a', '#bbf7d0', '#fed7aa', '#fde047', '#d9f99d' ),
			),
			'sage'     => array(
				'base'   => '#f6f7f4',
				'accent' => '#0d9488',
				'glass'  => 0.58,
				'aurora' => array( '#d1fae5', '#a7f3d0', '#ccfbf1', '#bef264', '#99f6e4', '#ecfccb', '#d9f99d' ),
			),
			'berry'    => array(
				'base'   => '#faf5ff',
				'accent' => '#9333ea',
				'glass'  => 0.55,
				'aurora' => array( '#c084fc', '#a855f7', '#f0abfc', '#818cf8', '#e879f9', '#fda4af', '#bfdbfe' ),
			),
		);
	}

	/**
	 * Returns the preset ID that matches the saved theme, if any.
	 */
	public static function detect_active_preset(): string {
		$current = self::get_theme();

		foreach ( self::presets() as $preset ) {
			$definition = self::preset_definitions()[ $preset['id'] ] ?? null;

			if ( is_array( $definition ) && self::themes_equal( $current, $definition ) ) {
				return (string) $preset['id'];
			}
		}

		return '';
	}

	/**
	 * @param array<string, mixed> $left  Theme array.
	 * @param array<string, mixed> $right Theme array.
	 */
	private static function themes_equal( array $left, array $right ): bool {
		if ( (string) ( $left['base'] ?? '' ) !== (string) ( $right['base'] ?? '' ) ) {
			return false;
		}

		if ( (string) ( $left['accent'] ?? '' ) !== (string) ( $right['accent'] ?? '' ) ) {
			return false;
		}

		if ( abs( (float) ( $left['glass'] ?? 0 ) - (float) ( $right['glass'] ?? 0 ) ) > 0.001 ) {
			return false;
		}

		$left_enabled  = self::sanitize_aurora_enabled( $left['aurora_enabled'] ?? true );
		$right_enabled = self::sanitize_aurora_enabled( $right['aurora_enabled'] ?? true );

		if ( $left_enabled !== $right_enabled ) {
			return false;
		}

		$left_aurora  = isset( $left['aurora'] ) && is_array( $left['aurora'] ) ? $left['aurora'] : array();
		$right_aurora = isset( $right['aurora'] ) && is_array( $right['aurora'] ) ? $right['aurora'] : array();

		return $left_aurora === $right_aurora;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function preset_theme( string $preset_id ): array {
		$preset_id = sanitize_key( $preset_id );
		$presets   = self::preset_definitions();

		if ( isset( $presets[ $preset_id ] ) ) {
			return self::save_theme( array_merge( self::defaults(), $presets[ $preset_id ] ) );
		}

		return self::save_theme( self::defaults() );
	}

	private static function sanitize_hex_color( string $color, string $fallback ): string {
		$color = sanitize_hex_color( $color );

		return is_string( $color ) && '' !== $color ? $color : $fallback;
	}

	private static function sanitize_glass( mixed $value ): float {
		$glass = is_numeric( $value ) ? (float) $value : 0.58;

		return max( 0.25, min( 1.0, $glass ) );
	}

	/**
	 * Glass opacity used for rendering (plain mode is capped so columns stay translucent).
	 *
	 * @param array<string, mixed> $theme Theme array.
	 */
	public static function effective_glass( array $theme ): float {
		$glass = self::sanitize_glass( $theme['glass'] ?? self::defaults()['glass'] );

		if ( empty( $theme['aurora_enabled'] ) ) {
			return min( $glass, self::PLAIN_GLASS_MAX );
		}

		return $glass;
	}

	/**
	 * Returns #ffffff or #0f172a for readable text on top of an accent colour.
	 */
	public static function contrasting_text_color( string $hex_color, string $fallback = '#059669' ): string {
		$hex = ltrim( self::sanitize_hex_color( $hex_color, $fallback ), '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}

		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );

		$yiq = ( ( $r * 299 ) + ( $g * 587 ) + ( $b * 114 ) ) / 1000;

		return $yiq >= 150 ? '#0f172a' : '#ffffff';
	}

	private static function sanitize_aurora_enabled( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}

		return (bool) $value;
	}
}
