<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use PRWC\Admin\ReviewPrompt;

/**
 * Stores the current admin's answer to the review request.
 *
 * @internal
 */
final class ReviewPromptController {

	public function __construct( private readonly ReviewPrompt $prompt ) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/review-prompt',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'answer' ],
				'permission_callback' => [ Permissions::class, 'manageRouting' ],
				'args'                => [
					'answer' => [
						'type'     => 'string',
						'enum'     => ReviewPrompt::ANSWERS,
						'required' => true,
					],
				],
			]
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function answer( WP_REST_Request $request ) {
		$answer = $request->get_param( 'answer' );

		if ( ! is_string( $answer ) || ! $this->prompt->answer( get_current_user_id(), $answer ) ) {
			return new WP_Error(
				'prwc_storage_error',
				__( 'The change could not be saved.', 'payment-router-for-woocommerce' ),
				[ 'status' => 500 ]
			);
		}

		return new WP_REST_Response( [ 'show' => false ], 200 );
	}
}
