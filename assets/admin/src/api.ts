/**
 * Thin REST client for prwc/v1.
 *
 * Uses fetch directly rather than @wordpress/api-fetch to keep the admin
 * bundle's externals to react alone. The only thing api-fetch would add here
 * is the nonce middleware, which is three lines.
 *
 * Every request sends the REST nonce and same-origin credentials. Without
 * both, WordPress sees an unauthenticated request and the capability check in
 * src/Rest/Permissions.php refuses it -- correctly, which is why failures here
 * surface rather than retrying.
 */

import type {
	AdminSettings,
	Connection,
	ConditionDefinition,
	GatewayRule,
	GatewayRulesResponse,
	PaymentMethodOptions,
	Provider,
	ReviewAnswer,
	Rule,
	SimulationResult,
} from './types';

export class ApiError extends Error {
	public readonly code: string;

	public readonly status: number;

	constructor( code: string, message: string, status: number ) {
		super( message );
		this.name = 'ApiError';
		this.code = code;
		this.status = status;
	}
}

interface WordPressError {
	code?: string;
	message?: string;
	data?: { status?: number };
}

export class Api {
	private readonly settings: AdminSettings;

	constructor( settings: AdminSettings ) {
		this.settings = settings;
	}

	private async request< T >(
		path: string,
		method: string = 'GET',
		body?: unknown
	): Promise< T > {
		const response = await fetch( `${ this.settings.restUrl }${ path }`, {
			method,
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': this.settings.nonce,
			},
			...( body === undefined ? {} : { body: JSON.stringify( body ) } ),
		} );

		const text = await response.text();
		const payload: unknown = text === '' ? null : JSON.parse( text );

		if ( ! response.ok ) {
			const error = ( payload ?? {} ) as WordPressError;

			throw new ApiError(
				error.code ?? 'prwc_request_failed',
				error.message ?? 'The request failed.',
				response.status
			);
		}

		return payload as T;
	}

	listConnections(): Promise< Connection[] > {
		return this.request< Connection[] >( '/connections' );
	}

	createConnection( body: Partial< Connection > ): Promise< Connection > {
		return this.request< Connection >( '/connections', 'POST', body );
	}

	updateConnection(
		uuid: string,
		body: Partial< Connection >
	): Promise< Connection > {
		return this.request< Connection >(
			`/connections/${ uuid }`,
			'PUT',
			body
		);
	}

	deleteConnection( uuid: string ): Promise< { deleted: boolean } > {
		return this.request< { deleted: boolean } >(
			`/connections/${ uuid }`,
			'DELETE'
		);
	}

	/**
	 * Replace stored credentials.
	 *
	 * Write-only: the response reports which field names landed, never their
	 * values, so there is nothing here to read a key back with.
	 * @param uuid
	 * @param secrets
	 * @param publicConfig
	 * @param mode
	 */
	storeCredentials(
		uuid: string,
		secrets: Record< string, string >,
		publicConfig?: Record< string, string >,
		mode: 'test' | 'live' = 'test'
	): Promise< { updated: boolean; fields: string[] } > {
		return this.request< { updated: boolean; fields: string[] } >(
			`/connections/${ uuid }/credentials`,
			'PUT',
			{ secrets, public_config: publicConfig ?? {}, mode }
		);
	}

	/**
	 * Ask the provider again whose account the stored keys open.
	 *
	 * The keys never leave the server: it makes the call and returns the
	 * account as it now stands.
	 * @param uuid
	 */
	refreshIdentity( uuid: string ): Promise< Connection > {
		return this.request< Connection >(
			`/connections/${ uuid }/identity`,
			'POST'
		);
	}

	/**
	 * The sets of payment methods one key set can use, as the provider lists
	 * them now. The server asks the provider; no key reaches the browser.
	 * @param uuid
	 * @param mode
	 */
	paymentMethods(
		uuid: string,
		mode: 'test' | 'live'
	): Promise< PaymentMethodOptions > {
		return this.request< PaymentMethodOptions >(
			`/connections/${ uuid }/payment-methods?mode=${ mode }`
		);
	}

	/**
	 * Use one set of payment methods for a key set; empty for the default.
	 * @param uuid
	 * @param mode
	 * @param choice
	 */
	choosePaymentMethods(
		uuid: string,
		mode: 'test' | 'live',
		choice: string
	): Promise< { selected: string } > {
		return this.request< { selected: string } >(
			`/connections/${ uuid }/payment-methods`,
			'PUT',
			{ mode, choice }
		);
	}

	forgetCredentials( uuid: string ): Promise< { updated: boolean } > {
		return this.request< { updated: boolean } >(
			`/connections/${ uuid }/credentials`,
			'DELETE'
		);
	}

	/**
	 * The payment method rules, and the methods installed on the store.
	 */
	listGatewayRules(): Promise< GatewayRulesResponse > {
		return this.request< GatewayRulesResponse >( '/gateway-rules' );
	}

	/**
	 * Replace every payment method rule with these, in this order.
	 * @param rules
	 */
	saveGatewayRules( rules: GatewayRule[] ): Promise< GatewayRulesResponse > {
		return this.request< GatewayRulesResponse >( '/gateway-rules', 'PUT', {
			rules,
		} );
	}

	answerReviewPrompt( answer: ReviewAnswer ): Promise< { show: boolean } > {
		return this.request< { show: boolean } >( '/review-prompt', 'POST', {
			answer,
		} );
	}

	listRules(): Promise< Rule[] > {
		return this.request< Rule[] >( '/rules' );
	}

	createRule( body: Partial< Rule > ): Promise< Rule > {
		return this.request< Rule >( '/rules', 'POST', body );
	}

	updateRule( uuid: string, body: Partial< Rule > ): Promise< Rule > {
		return this.request< Rule >( `/rules/${ uuid }`, 'PUT', body );
	}

	deleteRule( uuid: string ): Promise< { deleted: boolean } > {
		return this.request< { deleted: boolean } >(
			`/rules/${ uuid }`,
			'DELETE'
		);
	}

	/**
	 * Send the whole ordering at once.
	 *
	 * A reorder applied as a sequence of individual moves is a sequence of
	 * states the engine could be asked to route against halfway through.
	 * @param order
	 */
	reorderRules( order: string[] ): Promise< Rule[] > {
		return this.request< Rule[] >( '/rules/reorder', 'POST', { order } );
	}

	listProviders(): Promise< Provider[] > {
		return this.request< Provider[] >( '/providers' );
	}

	listConditions(): Promise< ConditionDefinition[] > {
		return this.request< ConditionDefinition[] >( '/conditions' );
	}

	simulate(
		payload: Record< string, unknown >
	): Promise< SimulationResult > {
		return this.request< SimulationResult >( '/simulate', 'POST', payload );
	}
}
