<?php
/** Offline REST transport probe: no WordPress or external requests. */
use Npcink\OpenClawAdapter\Rest\Controller;
use Npcink\OpenClawAdapter\Rest\Signing_Auth;
use Npcink\OpenClawAdapter\Rest\Supported_Plan_Abilities;
use Npcink\OpenClawAdapter\Rest\Upstream_Dispatch;

define( 'ABSPATH', __DIR__ );
putenv( 'NPCINK_OPENCLAW_ADAPTER_CORE_APP_TOKEN' );
foreach ( array( 'Signing_Auth', 'Upstream_Dispatch', 'Supported_Plan_Abilities', 'Controller' ) as $class ) {
	require __DIR__ . '/../includes/Rest/' . $class . '.php';
}
function sanitize_key( $value ) { return $value; }
function sanitize_text_field( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function get_current_user_id() { return 7; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
class WP_Error {
	private $code, $data;
	function __construct( $code, $message, $data ) { $this->code = $code; $this->data = $data; }
	function get_error_code() { return $this->code; }
	function get_error_data() { return $this->data; }
}
class WP_REST_Request {
	public $method, $route, $params = array();
	function __construct( $method, $route ) { $this->method = $method; $this->route = $route; }
	function set_param( $key, $value ) { $this->params[ $key ] = $value; }
}
class WP_REST_Response {
	private $data, $status;
	function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = $status; }
	function get_status() { return $this->status; }
	function get_data() { return $this->data; }
}
function rest_do_request( $request ) {
	global $calls, $responses;
	if ( '/npcink-governance-core/v1/proposals/p1/record-execution' !== $request->route || ( 'GET' === $request->method && $request->params ) ) {
		throw new RuntimeException( 'Unexpected dispatch.' );
	}
	$calls[] = $request->method;
	return array_shift( $responses );
}
if ( ! Supported_Plan_Abilities::contains( 'npcink-abilities-toolkit/build-image-candidate-adoption-plan' ) || Supported_Plan_Abilities::contains( 'npcink-toolbox/build-image-candidate-adoption-plan' ) ) {
	throw new RuntimeException( 'Incorrect adoption planner identity.' );
}
$noop = static function () {};
$auth = new Signing_Auth( $noop );
$ref = new ReflectionClass( Controller::class );
$controller = $ref->newInstanceWithoutConstructor();
foreach ( array( 'signing_auth' => $auth, 'upstream_dispatch' => new Upstream_Dispatch( $auth, $noop, $noop, $noop ) ) as $key => $value ) {
	$property = $ref->getProperty( $key );
	$property->setAccessible( true );
	$property->setValue( $controller, $value );
}
$method = $ref->getMethod( 'record_core_execution_result' );
$method->setAccessible( true );
$binding = array( 'correlation_id' => 'c1', 'adapter_request_id' => 'r1', 'approved_input_hash' => 'h1' );
$ability = 'npcink-abilities-toolkit/set-site-setting';
foreach ( array( 'succeeded' => 'executed', 'failed' => 'execution_failed' ) as $local => $core ) {
	$record = $binding + array( 'status' => $local, 'proposal_ability_id' => $ability );
	$ok = array( 'status' => $core, 'ability_id' => $ability, 'proposal_id' => 'p1' );
	$receipt = $ok + $binding + array( 'recorded' => true, 'observation' => 'recorded' );
	$lost = new WP_REST_Response( array(), 503 );
	$cases = array(
		array( array( new WP_REST_Response( $ok ) ), true, '' ),
		array( array( new WP_REST_Response( array(), 403 ) ), false, '' ),
		array( array( $lost, new WP_REST_Response( $receipt ) ), true, 'recorded' ),
		array( array( new WP_REST_Response( array() ), $lost ), false, 'query_failed' ),
		array( array( $lost, new WP_REST_Response( array( 'status' => 'approved', 'recorded' => false, 'observation' => 'missing_late' ) + $ok ) ), false, 'missing_late' ),
	);
	foreach ( array_keys( $binding + $ok ) as $key ) {
		$cases[] = array( array( $lost, new WP_REST_Response( array( $key => 'other' ) + $receipt ) ), false, in_array( $key, array( 'ability_id', 'proposal_id' ), true ) ? 'query_failed' : 'inconsistent' );
	}
	foreach ( $cases as list( $responses, $confirmed, $observation ) ) {
		$calls = array();
		$expected = 1 === count( $responses ) ? array( 'POST' ) : array( 'POST', 'GET' );
		$result = $method->invoke( $controller, 'p1', $record );
		if ( $expected !== $calls || $confirmed !== $result['recorded'] || $observation !== ( $result['observation'] ?? '' ) ) {
			throw new RuntimeException( 'Unsafe receipt recovery.' );
		}
	}
}
echo "Receipt recovery: ok\n";

// A later detail read must reflect new evidence without changing stored history.
require __DIR__ . '/../includes/Rest/Execution_Records.php';
require __DIR__ . '/../includes/Rest/Preflight_Handoffs.php';
function get_option( $key, $default ) {
	return Controller::EXECUTION_RECORDS_OPTION === $key ? $GLOBALS['stored'] : $default;
}
$records = new Npcink\OpenClawAdapter\Rest\Execution_Records();
$handoffs = new Npcink\OpenClawAdapter\Rest\Preflight_Handoffs( $records, $auth, $noop );
foreach ( array( 'execution_records' => $records, 'preflight_handoffs' => $handoffs ) as $key => $value ) {
	$property = $ref->getProperty( $key );
	$property->setAccessible( true );
	$property->setValue( $controller, $value );
}
$detail = $ref->getMethod( 'proposal_derived_execution_status' );
$detail->setAccessible( true );
$stored = array( $records->record_key( 'p1' ) => $binding + array(
	'proposal_id' => 'p1', 'status' => 'succeeded', 'proposal_ability_id' => $ability,
	'execution_handoff_posture' => array(), 'core_execution_record' => array( 'recorded' => false ),
) );
$success = array( 'status' => 'executed', 'recorded' => true, 'observation' => 'recorded', 'proposal_id' => 'p1', 'ability_id' => $ability ) + $binding;
foreach ( array( 'execution_unknown' => $lost, 'executed' => new WP_REST_Response( $success ) ) as $expected => $response ) {
	$calls = array();
	$responses = array( $response );
	$result = $detail->invoke( $controller, 'p1', array( 'status' => 'executed', 'ability_id' => $ability ), null );
	if ( array( 'GET' ) !== $calls || $expected !== $result['effective_status'] || $result['executable'] || $stored[ $records->record_key( 'p1' ) ]['core_execution_record']['recorded'] ) {
		throw new RuntimeException( 'Unsafe detail reconciliation.' );
	}
}
echo "Late receipt projection: ok\n";

$approved = array( 'status' => 'approved', 'proposal_id' => 'p1', 'ability_id' => $ability );
$pending  = $approved + array( 'recorded' => false, 'observation' => 'awaiting_receipt' );
foreach ( array( null, array( 'recorded' => true, 'status' => '', 'ability_id' => '' ), $success ) as $cached ) {
	$stored[ $records->record_key( 'p1' ) ]['core_execution_record'] = $cached;
	$calls = array();
	$responses = array( new WP_REST_Response( $pending ) );
	$result = $detail->invoke( $controller, 'p1', $approved, null );
	if ( array( 'GET' ) !== $calls || 'execution_unknown' !== $result['effective_status'] || $result['executable'] || false !== $result['execution_record']['core_execution_record']['recorded'] ) {
		throw new RuntimeException( 'Invalid cached receipt promoted to confirmed.' );
	}
}
$calls = array();
$result = $detail->invoke( $controller, 'p1', $success, null );
if ( $calls || 'executed' !== $result['effective_status'] ) {
	throw new RuntimeException( 'Consistent receipt caused a redundant query.' );
}
