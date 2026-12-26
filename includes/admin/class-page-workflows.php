<?php
/**
 * Workflows page: list, create, edit, delete, toggle.
 *
 * @package PulseCart
 */

namespace PulseCart;

defined( 'ABSPATH' ) || exit;

class Page_Workflows {

	public static function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing which screen to show changes nothing.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'new' === $action || 'edit' === $action ) {
			Admin::render_shell( __( 'Workflow', 'pulsecart-marketing-automator' ), function () use ( $id ) {
				self::render_form( $id );
			} );
			return;
		}

		Admin::render_shell( __( 'Workflows', 'pulsecart-marketing-automator' ), [ self::class, 'render_list' ] );
	}

	public static function render_list(): void {
		Admin::render_flash();

		$workflows = Workflow::all( 500 );
		$active    = Workflow::active_count();
		?>
		<div class="pulsecart-card">
			<div class="pulsecart-card-head">
				<div>
					<h2><?php esc_html_e( 'All workflows', 'pulsecart-marketing-automator' ); ?></h2>
					<p class="pulsecart-muted">
						<?php
						printf(
							/* translators: %d: number of active workflows */
							esc_html( _n( '%d active.', '%d active.', $active, 'pulsecart-marketing-automator' ) ),
							(int) $active
						);
						?>
					</p>
				</div>
				<a class="pulsecart-btn pulsecart-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pulsecart-marketing-automator-workflows&action=new' ) ); ?>">
					<?php esc_html_e( '+ New workflow', 'pulsecart-marketing-automator' ); ?>
				</a>
			</div>

			<?php if ( empty( $workflows ) ) : ?>
				<div class="pulsecart-empty">
					<p><?php esc_html_e( 'No workflows yet. Create your first one to start automating.', 'pulsecart-marketing-automator' ); ?></p>
				</div>
			<?php else : ?>
				<table class="pulsecart-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'pulsecart-marketing-automator' ); ?></th>
							<th><?php esc_html_e( 'Trigger', 'pulsecart-marketing-automator' ); ?></th>
							<th><?php esc_html_e( 'Action', 'pulsecart-marketing-automator' ); ?></th>
							<th><?php esc_html_e( 'Delay', 'pulsecart-marketing-automator' ); ?></th>
							<th><?php esc_html_e( 'Status', 'pulsecart-marketing-automator' ); ?></th>
							<th class="pulsecart-col-actions"><?php esc_html_e( 'Actions', 'pulsecart-marketing-automator' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$triggers = Workflow_Engine::instance()->triggers();
						$actions  = Workflow_Engine::instance()->actions();
						foreach ( $workflows as $wf ) :
							$trigger_label = isset( $triggers[ $wf->trigger_key ] ) ? $triggers[ $wf->trigger_key ]->label() : $wf->trigger_key;
							$action_label  = isset( $actions[ $wf->action_key ] ) ? $actions[ $wf->action_key ]->label() : $wf->action_key;
							$can_run       = $wf->can_run();
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $wf->name ); ?></strong>
									<?php if ( ! $can_run ) : ?>
										<p class="pulsecart-help"><?php esc_html_e( 'This workflow does not run: its trigger is not registered on this site.', 'pulsecart-marketing-automator' ); ?></p>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $trigger_label ); ?></td>
								<td><?php echo esc_html( $action_label ); ?></td>
								<td class="pulsecart-num"><?php echo esc_html( sprintf( /* translators: %d: minutes */ _n( '%d min', '%d min', $wf->delay_minutes, 'pulsecart-marketing-automator' ), $wf->delay_minutes ) ); ?></td>
								<td><span class="pulsecart-pill pulsecart-pill-<?php echo esc_attr( 'active' === $wf->status && $can_run ? 'success' : 'muted' ); ?>"><?php echo esc_html( Workflow::status_label( $wf->status ) ); ?></span></td>
								<td class="pulsecart-col-actions">
									<?php if ( $can_run ) : ?>
										<a class="pulsecart-btn pulsecart-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=pulsecart-marketing-automator-workflows&action=edit&id=' . $wf->id ) ); ?>"><?php esc_html_e( 'Edit', 'pulsecart-marketing-automator' ); ?></a>
									<?php endif; ?>
									<?php if ( $can_run || 'active' === $wf->status ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pulsecart-row-form">
											<?php wp_nonce_field( 'pulsecart_toggle_workflow_' . $wf->id ); ?>
											<input type="hidden" name="action" value="pulsecart_toggle_workflow">
											<input type="hidden" name="id" value="<?php echo esc_attr( (string) $wf->id ); ?>">
											<button type="submit" class="pulsecart-btn pulsecart-btn-sm"><?php echo esc_html( 'active' === $wf->status ? __( 'Pause', 'pulsecart-marketing-automator' ) : __( 'Activate', 'pulsecart-marketing-automator' ) ); ?></button>
										</form>
									<?php endif; ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pulsecart-row-form" data-pulsecart-confirm="<?php echo esc_attr__( 'Delete this workflow? This cannot be undone.', 'pulsecart-marketing-automator' ); ?>">
										<?php wp_nonce_field( 'pulsecart_delete_workflow_' . $wf->id ); ?>
										<input type="hidden" name="action" value="pulsecart_delete_workflow">
										<input type="hidden" name="id" value="<?php echo esc_attr( (string) $wf->id ); ?>">
										<button type="submit" class="pulsecart-btn pulsecart-btn-sm pulsecart-btn-danger"><?php esc_html_e( 'Delete', 'pulsecart-marketing-automator' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function render_form( int $id ): void {
		$wf       = $id > 0 ? Workflow::find( $id ) : null;
		$is_edit  = (bool) $wf;
		$triggers = Workflow_Engine::instance()->triggers();
		$actions  = Workflow_Engine::instance()->actions();
		$config   = $wf ? $wf->config : [];
		?>
		<div class="pulsecart-card">
			<h2><?php echo esc_html( $is_edit ? __( 'Edit workflow', 'pulsecart-marketing-automator' ) : __( 'New workflow', 'pulsecart-marketing-automator' ) ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pulsecart-form">
				<?php wp_nonce_field( 'pulsecart_save_workflow' ); ?>
				<input type="hidden" name="action" value="pulsecart_save_workflow">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) ( $wf ? $wf->id : 0 ) ); ?>">

				<div class="pulsecart-field">
					<label for="pulsecart-name"><?php esc_html_e( 'Name', 'pulsecart-marketing-automator' ); ?></label>
					<input type="text" id="pulsecart-name" name="name" required maxlength="191" value="<?php echo esc_attr( $wf ? $wf->name : '' ); ?>">
				</div>

				<div class="pulsecart-field-row">
					<?php
					// One choice needs no dropdown: it is shown as text and sent as a hidden field.
					self::choice( 'trigger', 'trigger_key', __( 'Trigger', 'pulsecart-marketing-automator' ), $triggers, $wf ? $wf->trigger_key : '' );
					self::choice( 'action', 'action_key', __( 'Action', 'pulsecart-marketing-automator' ), $actions, $wf ? $wf->action_key : '' );
					?>
					<div class="pulsecart-field">
						<label for="pulsecart-delay"><?php esc_html_e( 'Delay (minutes)', 'pulsecart-marketing-automator' ); ?></label>
						<input type="number" id="pulsecart-delay" name="delay_minutes" min="0" max="525600" value="<?php echo esc_attr( (string) ( $wf ? $wf->delay_minutes : 60 ) ); ?>">
					</div>
				</div>

				<?php
				// Each trigger prints its own settings. admin.js shows only those of the chosen trigger.
				foreach ( $triggers as $key => $t ) {
					printf( '<div data-pulsecart-trigger-fields="%s">', esc_attr( $key ) );
					$t->render_fields( $wf && $wf->trigger_key === $key ? $wf : null );
					echo '</div>';
				}
				?>

				<div class="pulsecart-field">
					<label for="pulsecart-subject"><?php esc_html_e( 'Email subject', 'pulsecart-marketing-automator' ); ?></label>
					<input type="text" id="pulsecart-subject" name="config[email_subject]" value="<?php echo esc_attr( (string) ( $config['email_subject'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Leave empty for a subject that suits the trigger', 'pulsecart-marketing-automator' ); ?>">
					<p class="pulsecart-help"><?php esc_html_e( 'Leave the subject or body empty and PulseCart uses a default written for the trigger.', 'pulsecart-marketing-automator' ); ?></p>
				</div>

				<div class="pulsecart-field">
					<label for="pulsecart-body"><?php esc_html_e( 'Email body', 'pulsecart-marketing-automator' ); ?></label>
					<textarea id="pulsecart-body" name="config[email_body]" rows="8"><?php echo esc_textarea( (string) ( $config['email_body'] ?? '' ) ); ?></textarea>
					<p class="pulsecart-help">
						<?php esc_html_e( 'Merge tags:', 'pulsecart-marketing-automator' ); ?>
						<?php
						foreach ( [ '{site_name}', '{site_url}', '{first_name}', '{customer_email}', '{cart_url}', '{shop_url}', '{unsubscribe_url}' ] as $tag ) {
							echo '<code>' . esc_html( $tag ) . '</code> ';
						}
						?>
					</p>
					<p class="pulsecart-help"><?php esc_html_e( 'In cart reminders, {cart_url} brings back the shopper\'s saved cart on any device. Every email ends with an unsubscribe link, and unsubscribed addresses are never emailed again.', 'pulsecart-marketing-automator' ); ?></p>
				</div>

				<div class="pulsecart-field">
					<label class="pulsecart-checkbox">
						<input type="checkbox" name="status" value="active" <?php checked( $wf && 'active' === $wf->status ); ?>>
						<span><?php esc_html_e( 'Active', 'pulsecart-marketing-automator' ); ?></span>
					</label>
				</div>

				<div class="pulsecart-form-actions">
					<button type="submit" class="pulsecart-btn pulsecart-btn-primary"><?php esc_html_e( 'Save workflow', 'pulsecart-marketing-automator' ); ?></button>
					<a class="pulsecart-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=pulsecart-marketing-automator-workflows' ) ); ?>"><?php esc_html_e( 'Cancel', 'pulsecart-marketing-automator' ); ?></a>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * A trigger or an action: a dropdown when there are several, plain text when there is one.
	 *
	 * @param array<string, Abstract_Trigger|Abstract_Action> $items
	 */
	private static function choice( string $id, string $name, string $label, array $items, string $current ): void {
		?>
		<div class="pulsecart-field">
			<label for="pulsecart-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( 1 === count( $items ) ) : ?>
				<input type="hidden" id="pulsecart-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) array_key_first( $items ) ); ?>">
				<p class="pulsecart-static"><?php echo esc_html( reset( $items )->label() ); ?></p>
			<?php else : ?>
				<select id="pulsecart-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" required>
					<option value=""><?php esc_html_e( '— select —', 'pulsecart-marketing-automator' ); ?></option>
					<?php foreach ( $items as $key => $item ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current, $key ); ?>><?php echo esc_html( $item->label() ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'pulsecart-marketing-automator' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'pulsecart_save_workflow' );

		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$data = [
			'name'          => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'status'        => isset( $_POST['status'] ) ? 'active' : 'inactive',
			'trigger_key'   => isset( $_POST['trigger_key'] ) ? sanitize_key( wp_unslash( $_POST['trigger_key'] ) ) : '',
			'action_key'    => isset( $_POST['action_key'] ) ? sanitize_key( wp_unslash( $_POST['action_key'] ) ) : '',
			'delay_minutes' => isset( $_POST['delay_minutes'] ) ? absint( wp_unslash( $_POST['delay_minutes'] ) ) : 0,
			'config'        => [],
		];
		// Only the fields the form has are read, each one by its name. The chosen trigger says which
		// settings are its own; the email text may hold links, so it has its own cleaner.
		$trigger = Workflow_Engine::instance()->trigger( $data['trigger_key'] );
		$own     = [];
		foreach ( $trigger ? $trigger->config_fields() : [] as $field ) {
			$field = sanitize_key( $field );
			if ( isset( $_POST['config'][ $field ] ) && is_scalar( $_POST['config'][ $field ] ) ) {
				$own[ $field ] = sanitize_text_field( wp_unslash( $_POST['config'][ $field ] ) );
			}
		}
		$data['config']                  = $trigger ? $trigger->sanitize_config( $own ) : [];
		$data['config']['email_subject'] = isset( $_POST['config']['email_subject'] ) && is_scalar( $_POST['config']['email_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['config']['email_subject'] ) ) : '';
		$data['config']['email_body']    = isset( $_POST['config']['email_body'] ) && is_string( $_POST['config']['email_body'] ) ? wp_kses_post( wp_unslash( $_POST['config']['email_body'] ) ) : '';

		$result = Workflow::save( $data, $id );
		if ( is_wp_error( $result ) ) {
			Admin::flash( $result->get_error_message(), 'error' );
		} else {
			Admin::flash( __( 'Workflow saved.', 'pulsecart-marketing-automator' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=pulsecart-marketing-automator-workflows' ) );
		exit;
	}

	public static function handle_delete(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'pulsecart-marketing-automator' ), '', [ 'response' => 403 ] );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked on the next line; its name needs the id.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		check_admin_referer( 'pulsecart_delete_workflow_' . $id );
		$deleted = Workflow::delete( $id );
		Admin::flash(
			$deleted
				? __( 'Workflow deleted.', 'pulsecart-marketing-automator' )
				: __( 'That workflow could not be deleted.', 'pulsecart-marketing-automator' ),
			$deleted ? 'success' : 'error'
		);
		wp_safe_redirect( admin_url( 'admin.php?page=pulsecart-marketing-automator-workflows' ) );
		exit;
	}

	public static function handle_toggle(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'pulsecart-marketing-automator' ), '', [ 'response' => 403 ] );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked on the next line; its name needs the id.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		check_admin_referer( 'pulsecart_toggle_workflow_' . $id );
		if ( ! Workflow::toggle( $id ) ) {
			Admin::flash( __( 'Could not change that workflow.', 'pulsecart-marketing-automator' ), 'error' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=pulsecart-marketing-automator-workflows' ) );
		exit;
	}
}
