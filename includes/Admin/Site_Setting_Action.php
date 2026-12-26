<?php
/**
 * Admin-session handoff for one reviewed WordPress setting.
 *
 * @package Npcink_AI_Client_Adapter
 */

namespace Npcink\OpenClawAdapter\Admin;

use Npcink_Abilities_Toolkit\Support\Site_Settings;

defined( 'ABSPATH' ) || exit;

final class Site_Setting_Action {

	public const ACTION = 'npcink_adapter_change_site_setting';

	public static function available(): bool {
		return current_user_can( 'manage_options' ) && class_exists( Site_Settings::class ) && function_exists( 'wp_get_ability' ) && wp_get_ability( Site_Settings::ABILITY ) && class_exists( '\Npcink\GovernanceCore\Plugin' );
	}

	public static function nonce_action( string $setting, string $expected, string $value ): string {
		return self::ACTION . ':' . hash( 'sha256', (string) wp_json_encode( array( get_current_blog_id(), $setting, $expected, $value ) ) );
	}

	public static function handle(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::available() ) {
			wp_send_json_error( array(), 403 );
		}
		$input = array();
		foreach ( array( 'setting', 'expected', 'value' ) as $field ) {
			$value = filter_input( INPUT_POST, $field );
			if ( ! is_string( $value ) || strlen( $value ) > 512 ) {
				wp_send_json_error( array(), 400 );
			}
			$input[ $field ] = $value;
		}
		if ( ! check_ajax_referer( self::nonce_action( $input['setting'], $input['expected'], $input['value'] ), '_ajax_nonce', false ) ) {
			wp_send_json_error( array(), 403 );
		}
		$review = Site_Settings::review( $input );
		if ( is_wp_error( $review ) || $review['before'] === $review['after'] ) {
			wp_send_json_error( array(), 409 );
		}
		$input['value'] = $review['after'];
		$created        = Setting_Handoff::request(
			'/proposals',
			array(
				'ability_id' => Site_Settings::ABILITY,
				'title'      => $review['label'],
				'summary'    => $review['before'] . ' → ' . $review['after'],
				'input'      => $input,
			)
		);
		$id             = (string) ( $created['proposal_id'] ?? '' );
		$executed       = '' !== $id ? Setting_Handoff::request( '/proposals/' . rawurlencode( $id ) . '/approve-and-execute', array() ) : null;
		$current        = Site_Settings::current( $review['setting'] );
		$receipt_ok     = Setting_Handoff::confirmed( $executed, $id, Site_Settings::ABILITY );
		$readback_ok    = $review['after'] === $current;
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
				'setting' => $review['setting'],
				'value'   => $review['after'],
			)
		);
	}
}
