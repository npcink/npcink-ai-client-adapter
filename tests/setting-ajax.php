<?php
/** Exercise both production AJAX handlers with an offline REST transport. */
namespace Npcink\GovernanceCore { class Plugin {} }
namespace Npcink_Abilities_Toolkit\Support {
	class Site_Settings {
		const ABILITY = 'npcink-abilities-toolkit/set-site-setting';
		public static function can_review() { return $GLOBALS['allowed']; }
		public static function review( $input ) {
			return array( 'setting' => $input['setting'], 'label' => 'Posts', 'before' => $input['expected'], 'after' => $input['value'] );
		}
		public static function current() { return $GLOBALS['actual']; }
	}
}
namespace Npcink\OpenClawAdapter\Admin {
	function filter_input( $source, $key ) { return $GLOBALS['fields'][ $key ] ?? null; }
}
namespace {
	use Npcink\OpenClawAdapter\Admin\Site_Setting_Action;
	use Npcink\OpenClawAdapter\Admin\Site_Timezone_Action;
	define( 'ABSPATH', __DIR__ );
	require __DIR__ . '/../includes/Rest/Controller.php';
	require __DIR__ . '/../includes/Admin/Setting_Handoff.php';
	require __DIR__ . '/../includes/Admin/Site_Setting_Action.php';
	require __DIR__ . '/../includes/Admin/Site_Timezone_Action.php';
	class AjaxExit extends RuntimeException {}
	function wp_send_json_error( $data, $status ) { throw new AjaxExit( json_encode( $data ), $status ); }
	function wp_send_json_success( $data ) { throw new AjaxExit( 'success', 200 ); }
	function wp_get_ability() { return true; }
	function current_user_can() { return $GLOBALS['allowed']; }
	function check_ajax_referer() { return true; }
	function get_current_blog_id() { return 1; }
	function wp_json_encode( $data ) { return json_encode( $data ); }
	function is_wp_error() { return false; }
	function __( $text ) { return $text; }
	function wp_timezone() { return new DateTimeZone( 'Asia/Shanghai' ); }
	function wp_timezone_string() { return empty( $GLOBALS['calls'] ) ? 'UTC' : $GLOBALS['actual']; }
	class WP_REST_Request {
		public array $body;
		public function __construct( public string $method, public string $route ) {}
		public function set_body_params( $body ) { $this->body = $body; }
		public function get_status() { return 200; }
		public function get_data() { return $this->body; }
	}
	function rest_do_request( $request ) {
		global $calls, $recorded, $ability;
		$calls[] = clone $request;
		$request->body = array( 'proposal_id' => 'p1' );
		if ( 2 === count( $calls ) ) {
			$request->body['success'] = true;
			$request->body['execution_record'] = array(
				'proposal_id' => 'p1', 'proposal_ability_id' => $ability, 'status' => 'succeeded',
				'executed_count' => 1, 'failed_count' => 0, 'blocked_count' => 0, 'partial_success' => false,
				'core_execution_record' => array( 'recorded' => $recorded, 'status' => $recorded ? 'executed' : 'failed', 'ability_id' => $ability, 'proposal_id' => 'p1' ),
			);
		}
		return $request;
	}
	$_SERVER['REQUEST_METHOD'] = 'POST';
	foreach ( array( Site_Setting_Action::class, Site_Timezone_Action::class ) as $handler ) {
		$timezone = Site_Timezone_Action::class === $handler;
		$ability = 'npcink-abilities-toolkit/' . ( $timezone ? 'set-site-timezone' : 'set-site-setting' );
		$fields = $timezone ? array( 'expected_timezone' => 'UTC', 'timezone' => 'Asia/Shanghai' ) : array( 'setting' => 'posts_per_page', 'expected' => '10', 'value' => '15' );
		foreach ( array( 'success', 'receipt_failed', 'readback_failed', 'revoked' ) as $case ) {
			$allowed = 'revoked' !== $case;
			$recorded = 'receipt_failed' !== $case;
			$actual = 'readback_failed' === $case ? 'old' : ( $timezone ? 'Asia/Shanghai' : '15' );
			$calls = array();
			try {
				$handler::handle();
				throw new RuntimeException( 'No AJAX response' );
			} catch ( AjaxExit $response ) {
				if ( 409 === $response->getCode() ) {
					$data = json_decode( $response->getMessage(), true );
					if ( $data['receipt_confirmed'] !== $recorded || $data['readback_matches'] !== ( 'readback_failed' !== $case ) ) {
						throw new RuntimeException( 'Receipt and readback facts conflated' );
					}
				}
				if ( ( $allowed ? ( 'success' === $case ? 200 : 409 ) : 403 ) !== $response->getCode() || count( $calls ) !== ( $allowed ? 2 : 0 ) ) {
					throw new RuntimeException( $handler . ': unexpected status or retry in ' . $case );
				}
			}
			if ( $allowed && ( $calls[0]->body['input'] !== $fields || $calls[0]->body['ability_id'] !== $ability || ! str_ends_with( $calls[1]->route, '/proposals/p1/approve-and-execute' ) ) ) {
				throw new RuntimeException( 'Changed setting request shape' );
			}
		}
	}
	echo "Setting AJAX: ok\n";
}
