<?php
/**
 * Focused behavior probes for the governed replacement review and receipts.
 *
 * @package NpcinkOpenClawAdapter
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

function sanitize_text_field( $value ): string {
	return trim( (string) $value );
}

function sanitize_key( $value ): string {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ) ?? '';
}

function absint( $value ): int {
	return abs( (int) $value );
}

class WP_Error {
	public function __construct( public string $code, public string $message, public array $data ) {}
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

function npcink_cloud_addon_receive_media_derivative_artifact(): void {
	throw new LogicException( 'Review must not fetch artifact bytes.' );
}

function wp_get_ability( $id ) {
	return $GLOBALS['maa_replacement_planners'][ $id ] ?? null;
}

function maa_replacement_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
}

require_once dirname( __DIR__ ) . '/includes/Rest/Contract_Metadata.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Upstream_Dispatch.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Signing_Auth.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Preflight_Handoffs.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Read_Governance.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Dependency_Status.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Controller.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Execution_Records.php';
require_once dirname( __DIR__ ) . '/includes/Rest/Supported_Plan_Abilities.php';

$planner = 'npcink-abilities-toolkit/build-media-replacement-plan';
$adopt   = 'npcink-abilities-toolkit/adopt-cloud-media-derivative';
maa_replacement_assert( \Npcink\OpenClawAdapter\Rest\Supported_Plan_Abilities::contains( $planner ), 'Existing intake route recognizes the exact replacement plan.' );
$controller = ( new ReflectionClass( \Npcink\OpenClawAdapter\Rest\Controller::class ) )->newInstanceWithoutConstructor();
$recheck    = new ReflectionMethod( $controller, 'recheck_media_replacement_plan' );
if ( PHP_VERSION_ID < 80100 ) {
	$recheck->setAccessible( true );
}
$proposal = array(
	'preview' => array( 'source' => array( 'plan_ability_id' => $planner ) ),
	'input'   => array(
		'write_actions' => array(
			array(
				'action_id'         => 'replace_media_9',
				'target_ability_id' => $adopt,
				'input'             => array(
					'attachment_id'                                => 9,
					'derivative_artifact'                          => array(
						'expires_at' => gmdate( 'c', time() + 60 ),
						'artifact_id' => 'fixture',
					),
					'expected_content_reference_replacement_count' => 2,
					'expected_content_reference_counting' => 'exact.v1',
				),
			),
		),
	),
);
$callback = new class( $proposal['input']['write_actions'] ) {
	public int $calls = 0;
	public array $actions;

	public function __construct( array $actions ) {
		$this->actions = $actions;
	}

	public function execute( array $input ): array {
		++$this->calls;
		maa_replacement_assert( array( 'attachment_id', 'derivative_artifact' ) === array_keys( $input['items'][0] ), 'Planner must derive the actual reference evidence.' );
		return array( 'success' => true, 'data' => array( 'write_actions' => $this->actions ) );
	}
};
$GLOBALS['maa_replacement_planners'] = array( $planner => $callback );
$callback->actions[0]['input']['derivative_artifact'] = array_reverse( $callback->actions[0]['input']['derivative_artifact'], true );
maa_replacement_assert( true === $recheck->invoke( $controller, $proposal ), 'Equivalent reviewed evidence can execute regardless of object field ordering.' );
$callback->actions[0]['input']['expected_content_reference_replacement_count'] = 3;
maa_replacement_assert( 409 === $recheck->invoke( $controller, $proposal )->data['status'], 'Drifted post-reference count fails closed.' );
$proposal['input']['write_actions'][0]['input']['derivative_artifact']['expires_at'] = gmdate( 'c', time() - 60 );
maa_replacement_assert( 409 === $recheck->invoke( $controller, $proposal )->data['status'] && 2 === $callback->calls, 'Expired artifact fails before the planner is called.' );

$records = new \Npcink\OpenClawAdapter\Rest\Execution_Records();
$result  = array(
	'target_ability_id' => $adopt,
	'result'             => array(
		'attachment_id'  => 9,
		'replacement_id' => 'cloud_media_replace_20261214_000000_deadbeef',
		'replaced'       => true,
		'verification'   => array( 'backup_available' => true ),
	),
);
$summary = $records->compact_verification( array( 'results' => array( $result ) ) );
maa_replacement_assert( $result['result']['replacement_id'] === $summary['items'][0]['recovery_pointer']['backup_id'], 'Persisted receipt carries the verified backup id.' );
$result['result']['replaced'] = false;
$summary = $records->compact_verification( array( 'results' => array( $result ) ) );
maa_replacement_assert( ! isset( $summary['items'][0]['recovery_pointer'] ), 'Uncommitted result must not appear recoverable.' );

echo 'media replacement review and receipt behavior: ok' . PHP_EOL;
