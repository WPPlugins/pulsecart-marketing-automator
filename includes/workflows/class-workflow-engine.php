<?php
/**
 * Workflow engine: registry of triggers and actions, dispatch, queue handoff.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Workflow_Engine {

	private static ?Workflow_Engine $instance = null;

	/** @var array<string, Abstract_Trigger> */
	private array $triggers = [];

	/** @var array<string, Abstract_Action> */
	private array $actions = [];

	public static function instance(): Workflow_Engine {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register(): void {
		$this->register_trigger( new Trigger_Cart_Abandoned() );
		$this->register_action( new Action_Send_Email() );
	}

	/**
	 * Add a trigger and wire its hooks.
	 */
	public function register_trigger( Abstract_Trigger $trigger ): void {
		$this->triggers[ $trigger->key() ] = $trigger;
		$trigger->register();
	}

	public function register_action( Abstract_Action $action ): void {
		$this->actions[ $action->key() ] = $action;
	}

	public function trigger_exists( string $key ): bool {
		return isset( $this->triggers[ $key ] );
	}

	public function action_exists( string $key ): bool {
		return isset( $this->actions[ $key ] );
	}

	public function trigger( string $key ): ?Abstract_Trigger {
		return $this->triggers[ $key ] ?? null;
	}

	/**
	 * @return array<string, Abstract_Trigger>
	 */
	public function triggers(): array {
		return $this->triggers;
	}

	/**
	 * @return array<string, Abstract_Action>
	 */
	public function actions(): array {
		return $this->actions;
	}

	public function dispatch( string $trigger_key, int $object_id, array $payload ): void {
		$workflows = Workflow::active_by_trigger( $trigger_key );
		if ( empty( $workflows ) ) {
			return;
		}
		$trigger = $this->triggers[ $trigger_key ] ?? null;

		foreach ( $workflows as $workflow ) {
			if ( ! $trigger || ! $trigger->matches( $workflow, $payload ) ) {
				continue;
			}
			$delay = max( 0, $workflow->delay_minutes ) * MINUTE_IN_SECONDS;
			Queue::instance()->enqueue( $workflow->id, $object_id, $payload, $delay );
			Log::info( 'engine.dispatch', sprintf(
				/* translators: 1: workflow name, 2: trigger key */
				__( 'Queued workflow "%1$s" for trigger "%2$s".', 'pulsecart-marketing-automator' ),
				$workflow->name,
				$trigger_key
			), [ 'workflow_id' => $workflow->id, 'object_id' => $object_id ] );
		}
	}

	public function execute_action( Workflow $workflow, int $object_id, array $payload ): bool|\WP_Error {
		// Permanent failures: the workflow names a trigger or an action that is not registered.
		// Retrying cannot fix that.
		if ( ! isset( $this->triggers[ $workflow->trigger_key ] ) ) {
			return new \WP_Error( 'pulsecart_unknown_trigger', sprintf(
				/* translators: %s: trigger key */
				__( 'Unknown trigger "%s".', 'pulsecart-marketing-automator' ),
				$workflow->trigger_key
			) );
		}
		$action = $this->actions[ $workflow->action_key ] ?? null;
		if ( ! $action ) {
			return new \WP_Error( 'pulsecart_unknown_action', sprintf(
				/* translators: %s: action key */
				__( 'Unknown action "%s".', 'pulsecart-marketing-automator' ),
				$workflow->action_key
			) );
		}
		try {
			return $action->execute( $workflow, $object_id, $payload );
		} catch ( \Throwable $e ) {
			Log::error( 'engine.execute', $e->getMessage(), [ 'workflow_id' => $workflow->id ] );
			return false;
		}
	}
}
