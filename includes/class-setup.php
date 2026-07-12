<?php
/**
 * NoteSync setup state and helpers.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads AI provider readiness for NoteSync admin screens.
 */
class NoteSync_Setup {

	/**
	 * @return array{
	 *     ai_ready: bool,
	 *     is_ready: bool,
	 *     active_provider_id: ?string,
	 *     active_provider_name: string
	 * }
	 */
	public static function get_status(): array {
		$active_provider_id = notesync()->ai->get_active_provider_id();
		$ai_ready           = null !== $active_provider_id;

		return array(
			'ai_ready'             => $ai_ready,
			'is_ready'             => $ai_ready,
			'active_provider_id'   => $active_provider_id,
			'active_provider_name' => $active_provider_id ? NoteSync_AI_Provider::PROVIDERS[ $active_provider_id ] : '',
		);
	}
}
