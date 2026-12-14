/**
 * Ask where a cart would route, without placing an order.
 */

import { useState } from 'react';
import type { Connection, SimulationResult } from '@/types';
import { SimulatorForm } from '../components/SimulatorForm';
import { DecisionView } from '../components/DecisionView';

interface Props {
	connections: Connection[];
	storeCurrency: string;
	storeCountry: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	categories: Record< string, string >;
	onSimulate: (
		payload: Record< string, unknown >
	) => Promise< SimulationResult >;
}

export function SimulatorPage( {
	connections,
	storeCurrency,
	storeCountry,
	countries,
	currencies,
	categories,
	onSimulate,
}: Props ) {
	const [ result, setResult ] = useState< SimulationResult | null >( null );

	return (
		<div>
			{ /* No visible heading: the tab above already says Simulator. */ }
			<h2 className="sr-only">Simulator</h2>
			<p className="m-0 max-w-2xl text-sm leading-relaxed text-ink-500">
				Runs your real rules against a cart you describe, using the same
				engine checkout uses.
			</p>

			<div className="mt-4">
				<SimulatorForm
					storeCurrency={ storeCurrency }
					storeCountry={ storeCountry }
					countries={ countries }
					currencies={ currencies }
					categories={ categories }
					onSimulate={ async ( payload ) => {
						setResult( await onSimulate( payload ) );
					} }
				/>
			</div>

			{ result ? (
				<DecisionView result={ result } connections={ connections } />
			) : null }
		</div>
	);
}
