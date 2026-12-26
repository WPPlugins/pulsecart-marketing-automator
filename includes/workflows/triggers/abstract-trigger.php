<?php
/**
 * Base class for triggers. Triggers fire when something happens in the store
 * and ask the engine to evaluate matching workflows.
 *
 * A trigger also brings what only it knows: the email a workflow sends when its subject or body
 * is left empty, extra merge-tag values, and its own settings in the workflow form.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

abstract class Abstract_Trigger {

	abstract public function key(): string;

	abstract public function label(): string;

	/**
	 * Wire the WP/WC hooks that should call $this->fire().
	 */
	abstract public function register(): void;

	/**
	 * Subject used when the workflow's own subject is empty.
	 */
	abstract public function default_subject(): string;

	/**
	 * Body used when the workflow's own body is empty.
	 */
	abstract public function default_body(): string;

	/**
	 * Should this workflow run for this particular firing? The trigger fires once per store
	 * event; a workflow's own settings may narrow it down.
	 */
	abstract public function matches( Workflow $workflow, array $payload ): bool;

	/**
	 * Fill in or change merge-tag values from what this trigger knows about its object.
	 *
	 * @param array<string, string> $tags
	 * @return array<string, string>
	 */
	abstract public function merge_tags( array $tags, int $object_id, array $payload ): array;

	/**
	 * Print this trigger's own settings in the workflow form. Field names go under config[...].
	 */
	abstract public function render_fields( ?Workflow $workflow ): void;

	/**
	 * The names of this trigger's own settings, as they appear under config[...] in the workflow
	 * form. Only these are read from a submitted form.
	 *
	 * @return string[]
	 */
	abstract public function config_fields(): array;

	/**
	 * Check this trigger's own settings and give them their type.
	 *
	 * @param array<string, string> $raw The submitted config_fields() values, as plain text.
	 * @return array<string, mixed>
	 */
	abstract public function sanitize_config( array $raw ): array;

	/**
	 * Subclasses call this to fire the trigger. The engine looks up active
	 * workflows for this trigger key and runs each one.
	 */
	protected function fire( int $object_id, array $payload = [] ): void {
		Workflow_Engine::instance()->dispatch( $this->key(), $object_id, $payload );
	}
}
