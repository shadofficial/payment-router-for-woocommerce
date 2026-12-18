/**
 * Containment for a section this screen did not write.
 *
 * Every other component here is ours, so a crash in one is a bug we own and
 * will see. An add-on's section is different: it ships on its own schedule,
 * against its own backend, and the first time its render throws is on a
 * merchant's store. Without a boundary that throw unmounts the whole React
 * tree -- React's documented behaviour for an uncaught render error -- and
 * the merchant loses accounts, rules and the simulator because a tab they
 * were not looking at failed. The routing configuration has to stay reachable
 * even when an add-on is broken, not least so they can go and deactivate it.
 *
 * So the failure is kept to the panel it happened in, and named. "Payment
 * Router Pro could not render" sends someone to the right plugin; a blank
 * screen sends them to a support forum to describe a white page.
 *
 * A class, because an error boundary still has no hook equivalent.
 */

import { Component } from 'react';
import type { ErrorInfo, ReactNode } from 'react';

interface Props {
	/** The section's label, for the message. */
	label: string;
	children: ReactNode;
}

interface State {
	failed: boolean;
}

export class SectionBoundary extends Component< Props, State > {
	public override state: State = { failed: false };

	public static getDerivedStateFromError(): State {
		return { failed: true };
	}

	/**
	 * Re-render the section when the merchant navigates away and back.
	 *
	 * Without this the boundary latches: having failed once it keeps showing
	 * the message for the rest of the page's life, including after the tab
	 * is left and re-entered, which is the one thing everybody tries. The
	 * section stays mounted across a route change, so there is nothing else
	 * to reset the state.
	 *
	 * @param previous The previous props.
	 */
	public override componentDidUpdate( previous: Props ): void {
		if ( this.state.failed && previous.label !== this.props.label ) {
			this.setState( { failed: false } );
		}
	}

	/**
	 * @param error Whatever was thrown.
	 * @param info  React's component stack.
	 */
	public override componentDidCatch( error: Error, info: ErrorInfo ): void {
		// To the console, not the screen. The merchant gets a sentence they
		// can act on; the stack is for whoever they forward it to, and
		// printing internals into the page is how a settings screen leaks
		// paths and versions to anyone looking over a shoulder.
		// eslint-disable-next-line no-console
		console.error(
			`Payment Router: the "${ this.props.label }" section failed.`,
			error,
			info.componentStack
		);
	}

	public override render(): ReactNode {
		if ( ! this.state.failed ) {
			return this.props.children;
		}

		return (
			<div
				role="alert"
				className="rounded-xl border border-danger-500/30 bg-danger-50 px-4 py-3 text-[13px] text-danger-700"
			>
				<p className="m-0 font-medium">
					{ this.props.label } could not be displayed.
				</p>
				<p className="m-0 mt-1 text-danger-700/80">
					The add-on that provides this section ran into an error.
					Your accounts and rules are unaffected. If it keeps
					happening, check that the add-on is up to date.
				</p>
			</div>
		);
	}
}
