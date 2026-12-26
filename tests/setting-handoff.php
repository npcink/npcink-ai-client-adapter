<?php
/** Offline settings handoff checks. */
use Npcink\OpenClawAdapter\Admin\Setting_Handoff;
use Npcink\OpenClawAdapter\Rest\Supported_Plan_Abilities;

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/Admin/Setting_Handoff.php';
require __DIR__ . '/../includes/Rest/Supported_Plan_Abilities.php';
if ( Supported_Plan_Abilities::contains( 'npcink-toolbox/build-nightly-inspection-review-plan' ) ) {
	throw new RuntimeException( 'Retired planner still admitted.' );
}
foreach ( array( 'set-site-setting', 'set-site-timezone' ) as $name ) {
	$ability = 'npcink-abilities-toolkit/' . $name;
	$receipt = array( 'proposal_id' => 'p1', 'ability_id' => $ability, 'recorded' => true, 'status' => 'executed' );
	$record = array(
		'proposal_id' => 'p1', 'proposal_ability_id' => $ability, 'status' => 'succeeded',
		'executed_count' => 1, 'failed_count' => 0, 'blocked_count' => 0, 'partial_success' => false,
		'core_execution_record' => $receipt,
	);
	$ok = array( 'success' => true, 'proposal_id' => 'p1', 'execution_record' => $record );
	if ( ! Setting_Handoff::confirmed( $ok, 'p1', $ability ) ) {
		throw new RuntimeException( 'Matching receipt rejected.' );
	}
	foreach ( array( null, array(), array( 'recorded' => false ) + $receipt, array( 'status' => 'execution_failed' ) + $receipt, array( 'proposal_id' => 'p2' ) + $receipt, array( 'ability_id' => 'other' ) + $receipt ) as $bad ) {
		$case = $ok;
		$case['execution_record']['core_execution_record'] = $bad;
		if ( Setting_Handoff::confirmed( $case, 'p1', $ability ) ) {
			throw new RuntimeException( 'Unconfirmed receipt treated as success.' );
		}
	}
	$ok['execution_record']['partial_success'] = true;
	if ( Setting_Handoff::confirmed( $ok, 'p1', $ability ) || Setting_Handoff::confirmed( null, 'p1', $ability ) ) {
		throw new RuntimeException( 'Uncertain execution treated as success.' );
	}
}
echo "Setting handoff: ok\n";
