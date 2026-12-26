<?php
/**
 * Base class for actions.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

abstract class Abstract_Action {

	abstract public function key(): string;

	abstract public function label(): string;

	/**
	 * Execute the action for a given workflow + object.
	 *
	 * Three outcomes, because the queue has to tell "try again" from "never":
	 *   true      - done.
	 *   false     - transient failure; the queue retries with a back-off.
	 *   WP_Error  - permanent failure; nothing about a later run could change it,
	 *               so the queue gives up immediately instead of burning every
	 *               attempt and logging the same complaint three times.
	 *
	 * Returning bool from a subclass stays valid - it narrows this return type.
	 */
	abstract public function execute( Workflow $workflow, int $object_id, array $payload ): bool|\WP_Error;
}
