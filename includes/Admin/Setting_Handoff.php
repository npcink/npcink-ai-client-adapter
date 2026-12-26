<?php
/** Shared setting proposal transport and receipt check. @package Npcink_AI_Client_Adapter */

namespace Npcink\OpenClawAdapter\Admin;

use Npcink\OpenClawAdapter\Rest\Controller;

defined( 'ABSPATH' ) || exit;

final class Setting_Handoff {
	/** @param array<string,mixed>|null $response Existing approve-and-execute response. */
	public static function confirmed( ?array $response, string $id, string $ability ): bool {
		$record  = $response['execution_record'] ?? null;
		$receipt = $record['core_execution_record'] ?? null;
		return '' !== $id && true === ( $response['success'] ?? null )
			&& ( $response['proposal_id'] ?? null ) === $id
			&& ( $record['proposal_id'] ?? null ) === $id
			&& ( $record['proposal_ability_id'] ?? null ) === $ability
			&& 'succeeded' === ( $record['status'] ?? null )
			&& 1 === ( $record['executed_count'] ?? null )
			&& 0 === ( $record['failed_count'] ?? null )
			&& 0 === ( $record['blocked_count'] ?? null )
			&& false === ( $record['partial_success'] ?? null )
			&& true === ( $receipt['recorded'] ?? null )
			&& 'executed' === ( $receipt['status'] ?? null )
			&& ( $receipt['proposal_id'] ?? null ) === $id
			&& ( $receipt['ability_id'] ?? null ) === $ability;
	}

	/**
	 * @param array<string,mixed> $data Request body.
	 * @return array<string,mixed>|null Successful route result.
	 */
	public static function request( string $path, array $data ): ?array {
		$request = new \WP_REST_Request( 'POST', '/' . Controller::NAMESPACE . $path );
		$request->set_body_params( $data );
		$result = rest_do_request( $request );
		$body   = $result->get_data();
		return $result->get_status() < 300 && is_array( $body ) ? $body : null;
	}
}
