<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Routing;

use WC_Order;
use PRWC\Contracts\ConnectionDirectoryInterface;
use PRWC\Contracts\Hooks;
use PRWC\Domain\RoutingContext;
use PRWC\Domain\RoutingDecision;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\RuleRepository;
use PRWC\Routing\RoutingEngine;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Runs the engine for WooCommerce, and fires the extension points around it.
 *
 * @internal
 *
 * The engine itself knows nothing about filters, which is what keeps it
 * deterministic and testable. This is where add-ons get their say, and where
 * what they hand back is checked before it is trusted: a filter that returns
 * the wrong type is ignored with a log line rather than fataling in the middle
 * of a checkout.
 *
 * Deliberately does NOT cache decisions. An earlier version memoised them by
 * context hash, which was wrong in a way worth recording: the hash describes
 * the cart, not the rules and connections the decision was computed from, so a
 * cached answer survived the configuration that produced it. An integration
 * run caught it -- two orders with identical totals, and the second was routed
 * to an account the first test had since deleted.
 *
 * Re-running is cheap and safe. The repositories already memoise their
 * queries, so the database is hit once either way, and the engine itself is a
 * pure function over a handful of rules. Determinism is what makes repeated
 * calls agree; a cache was never what guaranteed it.
 */
final class RoutingService {

	public function __construct(
		private readonly RoutingEngine $engine,
		private readonly RuleRepository $rules,
		private readonly ConnectionRepository $connections,
		private readonly ContextFactory $contexts,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Provisional decision for the live cart.
	 *
	 * @return RoutingDecision|null Null when there is no cart to decide about.
	 */
	public function decideForCart(): ?RoutingDecision {
		$context = $this->contexts->fromCart();

		return null === $context ? null : $this->decide( $context );
	}

	/**
	 * Authoritative decision for a real order.
	 *
	 * @return RoutingDecision|null Null when the order cannot be read.
	 */
	public function decideForOrder( WC_Order $order ): ?RoutingDecision {
		$context = $this->contexts->fromOrder( $order );

		return null === $context ? null : $this->decide( $context );
	}

	/**
	 * The context as rules see it, after add-ons have added their data.
	 *
	 * For anything that evaluates conditions outside account routing, such
	 * as the payment method rules, so an add-on's condition finds the same
	 * data there as it does here.
	 */
	public function prepare( RoutingContext $context ): RoutingContext {
		return $this->filterContext( $context );
	}

	public function decide( RoutingContext $context ): RoutingDecision {
		$context = $this->filterContext( $context );

		$decision = $this->engine->decide(
			$context,
			$this->rules->all(),
			$this->connections->all()
		);

		$decision = $this->filterDecision( $decision, $context );

		/**
		 * Fires once a routing decision has been made.
		 *
		 * @since 0.1.0
		 *
		 * @param RoutingDecision $decision The decision.
		 * @param RoutingContext  $context  What it was decided from.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
		do_action( Hooks::ROUTING_DECIDED, $decision, $context );

		return $decision;
	}

	/**
	 * Let add-ons add data their own conditions depend on.
	 *
	 * A filter returning something other than a RoutingContext is discarded.
	 * Trusting it would mean a type error inside the engine, during checkout,
	 * caused by a third-party plugin.
	 */
	private function filterContext( RoutingContext $context ): RoutingContext {
		/**
		 * Filters the routing context immediately before rules are evaluated.
		 *
		 * @since 0.1.0
		 *
		 * @param RoutingContext $context The context.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
		$filtered = apply_filters( Hooks::FILTER_ROUTING_CONTEXT, $context );

		if ( $filtered instanceof RoutingContext ) {
			return $filtered;
		}

		$this->logger->warning(
			'A filter returned something other than a routing context; the original was kept.',
			[ 'filter' => Hooks::FILTER_ROUTING_CONTEXT ]
		);

		return $context;
	}

	private function filterDecision( RoutingDecision $decision, RoutingContext $context ): RoutingDecision {
		/**
		 * Filters the routing decision after the engine has produced it.
		 *
		 * The connection directory is passed so that an add-on overriding the
		 * decision can see which accounts exist without reaching into the
		 * repository, which is internal.
		 *
		 * @since 0.1.0
		 *
		 * @param RoutingDecision              $decision    The decision.
		 * @param RoutingContext               $context     What it was decided from.
		 * @param ConnectionDirectoryInterface $connections Every configured account, read-only.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
		$filtered = apply_filters( Hooks::FILTER_ROUTING_DECISION, $decision, $context, $this->connections );

		if ( $filtered instanceof RoutingDecision ) {
			return $filtered;
		}

		$this->logger->warning(
			'A filter returned something other than a routing decision; the original was kept.',
			[ 'filter' => Hooks::FILTER_ROUTING_DECISION ]
		);

		return $decision;
	}
}
