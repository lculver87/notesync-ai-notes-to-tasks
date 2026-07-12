<?php
/**
 * AI provider readiness checks for NoteSync.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\AiClient;

/**
 * Verifies that a supported AI provider is installed and configured.
 */
class NoteSync_AI_Provider {

	/**
	 * Supported WordPress AI connector IDs.
	 *
	 * @var array<string, string>
	 */
	public const PROVIDERS = array(
		'openai'    => 'OpenAI',
		'anthropic' => 'Anthropic',
		'google'    => 'Google Gemini',
	);

	/**
	 * Returns whether any supported provider is ready for task parsing.
	 */
	public function is_ready(): bool {
		return null !== $this->get_active_provider_id();
	}

	/**
	 * Returns the first configured provider ID, if any.
	 */
	public function get_active_provider_id(): ?string {
		foreach ( array_keys( self::PROVIDERS ) as $provider_id ) {
			if ( $this->is_provider_configured( $provider_id ) ) {
				return $provider_id;
			}
		}

		return null;
	}

	/**
	 * Returns a WP_Error when no supported AI provider is configured.
	 *
	 * @return true|WP_Error
	 */
	public function require_ready() {
		if ( $this->is_ready() ) {
			return true;
		}

		return new WP_Error(
			'notesync_ai_not_configured',
			__(
				'NoteSync requires a configured OpenAI, Anthropic, or Google Gemini API key before it can parse meeting notes.',
				'notesync-ai-notes-to-tasks'
			),
			array(
				'status' => 503,
			)
		);
	}

	/**
	 * Returns setup status for each supported provider.
	 *
	 * @return list<array{
	 *     id: string,
	 *     name: string,
	 *     plugin_installed: bool,
	 *     plugin_active: bool,
	 *     has_api_key: bool,
	 *     is_configured: bool,
	 *     credentials_url: string,
	 *     plugin_file: string
	 * }>
	 */
	public function get_provider_statuses(): array {
		$statuses = array();

		foreach ( self::PROVIDERS as $provider_id => $label ) {
			$connector = function_exists( 'wp_get_connector' ) ? wp_get_connector( $provider_id ) : null;
			$plugin    = is_array( $connector ) ? ( $connector['plugin'] ?? array() ) : array();
			$auth      = is_array( $connector ) ? ( $connector['authentication'] ?? array() ) : array();
			$plugin_file = isset( $plugin['file'] ) ? (string) $plugin['file'] : '';
			$is_connected = $this->is_ai_provider_connected( $provider_id );

			$statuses[] = array(
				'id'               => $provider_id,
				'name'             => $label,
				'plugin_installed' => $this->is_plugin_installed( $plugin_file ),
				'plugin_active'    => $this->is_plugin_active( $plugin ),
				'has_api_key'      => $is_connected,
				'is_configured'    => $is_connected,
				'credentials_url'  => isset( $auth['credentials_url'] ) ? (string) $auth['credentials_url'] : '',
				'plugin_file'      => $plugin_file,
			);
		}

		return $statuses;
	}

	/**
	 * URL for the WordPress Connectors settings screen.
	 */
	public function get_connectors_admin_url(): string {
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * Checks whether a provider is installed, keyed, and validated.
	 */
	private function is_provider_configured( string $provider_id ): bool {
		if ( ! function_exists( 'wp_supports_ai' ) || ! wp_supports_ai() ) {
			return false;
		}

		$connector = function_exists( 'wp_get_connector' ) ? wp_get_connector( $provider_id ) : null;

		if ( ! is_array( $connector ) || 'ai_provider' !== ( $connector['type'] ?? '' ) ) {
			return false;
		}

		if ( ! $this->is_plugin_active( $connector['plugin'] ?? array() ) ) {
			return false;
		}

		return $this->is_ai_provider_connected( $provider_id );
	}

	/**
	 * Uses the WordPress AI client registry to check provider readiness.
	 *
	 * Do not read connector API key options directly — credentials are managed by core.
	 */
	private function is_ai_provider_connected( string $provider_id ): bool {
		if ( ! class_exists( AiClient::class ) ) {
			return false;
		}

		try {
			$registry = AiClient::defaultRegistry();

			return $registry->hasProvider( $provider_id ) && $registry->isProviderConfigured( $provider_id );
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * @param array<string, mixed> $plugin Connector plugin metadata.
	 */
	private function is_plugin_active( array $plugin ): bool {
		if ( empty( $plugin['is_active'] ) || ! is_callable( $plugin['is_active'] ) ) {
			return false;
		}

		return (bool) call_user_func( $plugin['is_active'] );
	}

	/**
	 * @param string $plugin_file Plugin bootstrap file relative to wp-content/plugins.
	 */
	private function is_plugin_installed( string $plugin_file ): bool {
		if ( '' === $plugin_file ) {
			return false;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( is_plugin_active( $plugin_file ) ) {
			return true;
		}

		return 0 === validate_plugin( $plugin_file );
	}
}
