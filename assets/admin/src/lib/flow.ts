/**
 * The three columns every step of the rules flow shares: the step, the
 * arrow, and where it sends the payment. Stacked on narrow screens, where the
 * arrow gives way to the destination sitting under its rule.
 *
 * Shared by the Rules page and its loading skeleton, so the bones sit exactly
 * where the rules will and nothing moves when they arrive.
 */
export const FLOW_ROW =
	'grid grid-cols-1 gap-2 lg:grid-cols-[minmax(0,1fr)_3.5rem_minmax(0,18rem)] lg:items-center lg:gap-0';
