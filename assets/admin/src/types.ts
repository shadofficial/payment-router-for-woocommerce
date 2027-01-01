/**
 * Shapes returned by the prwc/v1 REST API.
 *
 * Hand-written rather than generated, and deliberately kept narrow: these
 * mirror the presenters in src/Rest, which are the contract. If a field
 * appears here that no presenter emits, the admin is reading something that
 * does not exist.
 *
 * Note what is absent: there is no `secrets` field anywhere. Credentials are
 * write-only over the API, so the admin can report whether an account is
 * configured and can replace its keys, but has no type in which to hold one.
 */

export type MatchType = 'all' | 'any';

export interface CredentialField {
	label: string;
	secret: boolean;
	required: boolean;
	help: string;
}

export interface Provider {
	id: string;
	label: string;
	credential_fields: Record< string, CredentialField >;
	supports_refunds: boolean;
	supports_webhooks: boolean;
	/** Whether the provider can say whose account a set of keys opens. */
	identifies_accounts: boolean;
	/** Whether each key set can use its own set of payment methods. */
	chooses_payment_methods?: boolean;
}

/** One set of payment methods the provider keeps for an account. */
export interface PaymentMethodChoice {
	id: string;
	name: string;
	/** The account's default set. */
	default: boolean;
	/** Method ids turned on in the set, such as card or klarna. */
	methods: string[];
}

/** The sets one key set can use, or why they cannot be listed. */
export type PaymentMethodOptions =
	| {
			available: true;
			choices: PaymentMethodChoice[];
			/** The chosen set's id; empty for the account's default. */
			selected: string;
	  }
	| {
			available: false;
			reason: 'unsupported' | 'no_keys' | 'unavailable';
	  };

/**
 * Whose provider account a set of keys opens, as the provider itself said.
 *
 * Read from the provider when the keys are saved, never typed in, so it can be
 * trusted further than the label. Holds no contact details: a business name,
 * an account id and two codes.
 */
export type AccountIdentityRecord =
	| {
			status: 'found';
			account_id: string;
			display_name: string;
			country: string | null;
			default_currency: string | null;
	  }
	| {
			/** Keys are stored but the provider did not say, e.g. a restricted key. */
			status: 'unavailable';
	  };

export interface Connection {
	uuid: string;
	provider_id: string;
	label: string;
	enabled: boolean;
	is_default: boolean;
	supported_currencies: string[];
	supported_countries: string[];
	has_credentials: boolean;
	/** Which key set takes payments: 'test' or 'live'. */
	mode: 'test' | 'live';
	/** Modes that have credentials stored. */
	stored_modes: Array< 'test' | 'live' >;
	public_config: Record< string, unknown >;
	/** Per mode; a mode without stored keys has no entry. */
	account_identities: Partial<
		Record< 'test' | 'live', AccountIdentityRecord >
	>;
	webhook_url: string;
}

export interface ConditionAssignment {
	condition_id: string;
	value: unknown;
}

export interface Rule {
	uuid: string;
	label: string;
	position: number;
	enabled: boolean;
	connection_uuid: string;
	match_type: MatchType;
	conditions: ConditionAssignment[];
}

/**
 * One field in a condition's value schema.
 *
 * The builder renders from this without knowing what the condition means,
 * which is what lets an add-on's condition appear with no UI code shipped
 * for it.
 */
export interface SchemaField {
	type: 'string' | 'array' | 'integer' | 'object';
	label?: string;
	help?: string;
	required?: boolean;
	enum?: string[];
	default?: string;
	format?: string;
	items?: { type: string; format?: string };
	appliesTo?: Record< string, string >;
}

export interface ConditionSchema {
	type: 'object';
	fields: Record< string, SchemaField >;
}

export interface ConditionDefinition {
	id: string;
	label: string;
	schema: ConditionSchema;
}

export type TraceOutcome =
	| 'matched'
	| 'not_matched'
	| 'disabled'
	| 'connection_unusable'
	| 'unevaluatable';

export interface TraceEntry {
	rule_uuid: string | null;
	rule_label: string;
	outcome: TraceOutcome;
	detail: string;
}

export type Reason =
	| 'rule_matched'
	| 'default_connection'
	| 'no_rule_matched'
	| 'no_eligible_connection';

export interface Decision {
	routed: boolean;
	connection_uuid: string | null;
	rule_uuid: string | null;
	reason: Reason;
	context_hash: string;
	trace: TraceEntry[];
}

export interface SimulationResult {
	decision: Decision;
	context: Record< string, unknown >;
	/** Which payment methods this cart would be offered. */
	gateways?: GatewaySimulation;
}

/** What a payment method rule does when it matches. */
export type GatewayAction = 'hide' | 'only';

/** One rule about which payment methods customers see. */
export interface GatewayRule {
	/** Empty for a rule not saved yet; the server assigns one. */
	uuid: string;
	label: string;
	enabled: boolean;
	match_type: MatchType;
	conditions: ConditionAssignment[];
	action: GatewayAction;
	gateway_ids: string[];
}

/** A payment method installed on the store. */
export interface GatewayOption {
	id: string;
	/** The merchant's name for it, as customers see it. */
	title: string;
	/** WooCommerce's name for it, which says what it is. */
	method_title: string;
	/** Switched on in WooCommerce → Settings → Payments. */
	enabled: boolean;
}

export interface GatewayRulesResponse {
	rules: GatewayRule[];
	gateways: GatewayOption[];
}

export interface GatewayStep {
	rule_uuid: string;
	label: string;
	outcome: string;
	removed: string[];
	detail: string;
}

export interface GatewaySimulation {
	/** Methods switched on, before any rule. */
	enabled: string[];
	/** Methods left after the rules. */
	visible: string[];
	steps: GatewayStep[];
}

/**
 * One extension offered on the home screen.
 *
 * Validated server-side before it reaches here -- an entry missing an id,
 * title or usable URL is dropped rather than sent -- so this shape can be
 * trusted without re-checking every field at the point of render.
 */
export interface PromotedExtension {
	id: string;
	title: string;
	description: string;
	url: string;
	badge: string;
	active: boolean;
	/** 'provider' for a payment service, otherwise 'feature'. */
	kind: 'provider' | 'feature';
}

/**
 * Injected by the PHP side via wp_add_inline_script.
 */
/**
 * Where the key protecting stored credentials comes from.
 *
 * 'derived' means it is computed from the site's WordPress salts. That works,
 * and it means rotating those salts makes every stored credential unreadable
 * — which administrators are routinely advised to do, usually without knowing
 * a payment plugin depends on them.
 */
export interface CredentialKeyInfo {
	source: 'dedicated' | 'derived' | 'unavailable';
	/** The wp-config.php constant that sets a dedicated key. */
	constant: string;
}

export interface AdminSettings {
	restUrl: string;
	nonce: string;
	storeCurrency: string;
	/** The store's base country, e.g. IN. '' when unknown. */
	storeCountry: string;
	/** Promoted extensions, from the prwc_promoted_extensions filter. */
	extensions: PromotedExtension[];
	/** Current user's display name, or '' to omit the greeting. */
	userName: string;
	/** The WordPress.org review request: whether it is due, and where it links. */
	reviewPrompt: { show: boolean; url: string };
	docsUrl: string;
	/** Every country WooCommerce knows, as code => name. */
	countries: Record< string, string >;
	/** Every currency WooCommerce knows, as code => name. */
	currencies: Record< string, string >;
	/** Product categories, as id => "Parent → Child". */
	categories: Record< string, string >;
	credentialKey: CredentialKeyInfo;
	/** The payment method's switch in WooCommerce → Payments. */
	gateway: {
		enabled: boolean;
		settingsUrl: string;
	};
}

/** An admin's answer to the review request. */
export type ReviewAnswer = 'reviewed' | 'later' | 'never';
