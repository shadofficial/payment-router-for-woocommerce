<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Support\Logging;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use PRWC\Support\Clock\FrozenClock;
use PRWC\Support\Logging\CollectingHandler;
use PRWC\Support\Logging\LogHandlerInterface;
use PRWC\Support\Logging\LogLevel;
use PRWC\Support\Logging\Logger;
use PRWC\Support\Logging\LogRecord;
use PRWC\Support\Logging\Redactor;

/**
 * @covers \PRWC\Support\Logging\Logger
 * @covers \PRWC\Support\Logging\LogLevel
 * @covers \PRWC\Support\Logging\LogRecord
 */
final class LoggerTest extends TestCase {

	private CollectingHandler $handler;

	private Logger $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->handler = new CollectingHandler();
		$this->logger  = new Logger(
			$this->handler,
			new Redactor(),
			new FrozenClock(),
			LogLevel::Debug
		);
	}

	public function test_records_are_emitted(): void {
		$this->logger->info( 'Routing decided.', [ 'rule_id' => 7 ] );

		$records = $this->handler->records();

		$this->assertCount( 1, $records );
		$this->assertSame( 'Routing decided.', $records[0]->message );
		$this->assertSame( LogLevel::Info, $records[0]->level );
		$this->assertSame( 7, $records[0]->context['rule_id'] );
	}

	public function test_context_is_redacted_without_the_caller_asking(): void {
		$this->logger->error( 'Provider rejected the request.', [ 'api_key' => 'sk_live_secret' ] );

		$this->assertSame(
			Redactor::PLACEHOLDER,
			$this->handler->records()[0]->context['api_key']
		);
	}

	public function test_secrets_in_the_message_itself_are_redacted(): void {
		$this->logger->error( 'Call failed using sk_live_51AbcDEFghiJKLmno' );

		$this->assertStringNotContainsString( 'sk_live_51Abc', $this->handler->records()[0]->message );
	}

	public function test_threshold_suppresses_lower_levels(): void {
		$logger = new Logger( $this->handler, new Redactor(), new FrozenClock(), LogLevel::Warning );

		$logger->debug( 'noise' );
		$logger->info( 'noise' );
		$logger->warning( 'kept' );
		$logger->error( 'kept' );

		$this->assertCount( 2, $this->handler->records() );
	}

	public function test_correlation_id_is_stamped_on_derived_loggers(): void {
		$this->logger->withCorrelationId( 'PRWC-20261017-4821-1' )->info( 'Payment created.' );

		$this->assertSame( 'PRWC-20261017-4821-1', $this->handler->records()[0]->correlationId );
	}

	public function test_deriving_a_logger_does_not_mutate_the_original(): void {
		$this->logger->withCorrelationId( 'X' );
		$this->logger->info( 'plain' );

		$this->assertNull( $this->handler->records()[0]->correlationId );
	}

	public function test_channel_can_be_derived(): void {
		$this->logger->withChannel( 'prwc-webhooks' )->info( 'Event received.' );

		$this->assertSame( 'prwc-webhooks', $this->handler->records()[0]->channel );
	}

	public function test_a_failing_handler_never_propagates(): void {
		// Logging must not be able to take down a checkout.
		$exploding = new class() implements LogHandlerInterface {
			public function handle( LogRecord $record ): void {
				throw new RuntimeException( 'log sink is on fire' );
			}
		};

		$logger = new Logger( $exploding, new Redactor(), new FrozenClock(), LogLevel::Debug );

		$logger->critical( 'something went wrong' );

		$this->addToAssertionCount( 1 );
	}

	public function test_record_serialises_to_an_open_format(): void {
		$this->logger->withCorrelationId( 'C-1' )->notice( 'Fallback used.', [ 'connection_id' => 3 ] );

		$array = $this->handler->records()[0]->toArray();

		$this->assertSame( 'notice', $array['level'] );
		$this->assertSame( 'Fallback used.', $array['message'] );
		$this->assertSame( 'C-1', $array['correlation_id'] );
		$this->assertSame( [ 'connection_id' => 3 ], $array['context'] );
		$this->assertArrayHasKey( 'timestamp', $array );
	}

	public function test_empty_context_is_omitted_from_output(): void {
		$this->logger->info( 'No context.' );

		$this->assertArrayNotHasKey( 'context', $this->handler->records()[0]->toArray() );
	}

	/**
	 * @dataProvider levelOrdering
	 */
	public function test_level_ordering( LogLevel $level, LogLevel $threshold, bool $passes ): void {
		$this->assertSame( $passes, $level->passes( $threshold ) );
	}

	/**
	 * @return array<string, array{LogLevel, LogLevel, bool}>
	 */
	public static function levelOrdering(): array {
		return [
			'debug under info'     => [ LogLevel::Debug, LogLevel::Info, false ],
			'info at info'         => [ LogLevel::Info, LogLevel::Info, true ],
			'error over warning'   => [ LogLevel::Error, LogLevel::Warning, true ],
			'critical over error'  => [ LogLevel::Critical, LogLevel::Error, true ],
			'notice under warning' => [ LogLevel::Notice, LogLevel::Warning, false ],
		];
	}
}
