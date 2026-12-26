<?php
/**
 * Admin-session handoff for one site time zone change.
 *
 * @package Npcink_AI_Client_Adapter
 */

namespace Npcink\OpenClawAdapter\Admin;

use Npcink_Abilities_Toolkit\Support\Site_Settings;

defined( 'ABSPATH' ) || exit;

final class Site_Timezone_Action {

	public const ACTION   = 'npcink_adapter_change_site_timezone';
	private const ABILITY = 'npcink-abilities-toolkit/set-site-timezone';

	public static function available(): bool {
		return class_exists( Site_Settings::class ) && Site_Settings::can_review( 'timezone_string', 'general' )
			&& function_exists( 'wp_get_ability' ) && wp_get_ability( self::ABILITY ) && class_exists( '\Npcink\GovernanceCore\Plugin' );
	}

	public static function handle(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::available() || ! check_ajax_referer( self::ACTION, '_ajax_nonce', false ) ) {
			wp_send_json_error( array(), 403 );
		}

		$expected = self::input( 'expected_timezone' );
		$target   = self::input( 'timezone' );
		if ( ! in_array( $target, \DateTimeZone::listIdentifiers(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a valid time zone.', 'npcink-ai-client-adapter' ) ), 400 );
		}

		$current = wp_timezone_string();
		if ( $current !== $expected || $target === $current ) {
			wp_send_json_error( array( 'message' => __( 'The site time zone changed. Review its current value before applying.', 'npcink-ai-client-adapter' ) ), 409 );
		}

		$created     = Setting_Handoff::request(
			'/proposals',
			array(
				'ability_id' => self::ABILITY,
				'title'      => __( 'Change site time zone', 'npcink-ai-client-adapter' ),
				'summary'    => $expected . ' → ' . $target,
				'input'      => array(
					'expected_timezone' => $expected,
					'timezone'          => $target,
				),
			)
		);
		$id          = (string) ( $created['proposal_id'] ?? '' );
		$executed    = '' !== $id ? Setting_Handoff::request( '/proposals/' . rawurlencode( $id ) . '/approve-and-execute', array() ) : null;
		$actual      = wp_timezone_string();
		$receipt_ok  = Setting_Handoff::confirmed( $executed, $id, self::ABILITY );
		$readback_ok = $target === $actual;
		if ( ! $receipt_ok || ! $readback_ok ) {
			wp_send_json_error(
				array(
					'message'           => __( 'The change could not be verified. Check the current setting and review record.', 'npcink-ai-client-adapter' ),
					'readback_matches'  => $readback_ok,
					'receipt_confirmed' => $receipt_ok,
				),
				409
			);
		}

		wp_send_json_success(
			array(
				'message'       => __( 'Site time zone updated.', 'npcink-ai-client-adapter' ),
				'timeZone'      => $target,
				'offsetMinutes' => (int) floor( wp_timezone()->getOffset( new \DateTimeImmutable( 'now' ) ) / 60 ),
			)
		);
	}

	private static function input( string $key ): string {
		$value = filter_input( INPUT_POST, $key );
		return is_string( $value ) && strlen( $value ) <= 64 ? $value : '';
	}
}
