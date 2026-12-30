/**
 * The setup guide's steps, worked out from what is already configured.
 *
 * Kept apart from the component, like setup-problems, so "is this step done?"
 * has one answer that does not depend on how it is drawn. Every step is
 * derived from saved state except trying the simulator, which leaves nothing
 * on the server and is remembered in this browser only.
 */

import type { Connection, Rule } from '@/types';

export type StepId = 'account' | 'keys' | 'route' | 'simulate' | 'checkout';

export interface SetupStep {
	id: StepId;
	done: boolean;
	/** Optional steps never hold the guide open. */
	optional: boolean;
}

const SIMULATED_KEY = 'prwc-simulated';

export function setupSteps(
	connections: Connection[],
	rules: Rule[],
	gatewayEnabled: boolean,
	simulated: boolean
): SetupStep[] {
	const usable = connections.filter(
		( connection ) => connection.enabled && connection.has_credentials
	);

	return [
		{ id: 'account', done: connections.length > 0, optional: false },
		{ id: 'keys', done: usable.length > 0, optional: false },
		{
			id: 'route',
			done:
				usable.some( ( connection ) => connection.is_default ) ||
				rules.some(
					( rule ) => rule.enabled && rule.conditions.length > 0
				),
			optional: false,
		},
		{ id: 'simulate', done: simulated, optional: true },
		{ id: 'checkout', done: gatewayEnabled, optional: false },
	];
}

/**
 * Whether every step that matters is done.
 *
 * @param steps The guide's steps.
 */
export function setupComplete( steps: SetupStep[] ): boolean {
	return steps.every( ( step ) => step.done || step.optional );
}

/**
 * Whether this browser has run the simulator before.
 *
 * Storage can be unavailable -- some private windows refuse it outright --
 * and then the step simply reads as not done yet, which costs nothing.
 */
export function hasSimulated(): boolean {
	try {
		return window.localStorage.getItem( SIMULATED_KEY ) === '1';
	} catch {
		return false;
	}
}

/**
 * Remember that the simulator has been tried, for the setup guide.
 *
 * Returns whether it was stored. When storage is unavailable the only effect
 * is that the guide keeps offering the step, so the caller need not act.
 */
export function markSimulated(): boolean {
	try {
		window.localStorage.setItem( SIMULATED_KEY, '1' );

		return true;
	} catch {
		return false;
	}
}
