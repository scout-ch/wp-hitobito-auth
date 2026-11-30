<?php
/**
 * Hitobito levelled logger.
 *
 * @package   AuthFlow Sync for Hitobito
 * @category  Logging
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AuthFlowSync_Option_Logger class.
 *
 * Extends the upstream logger with three log levels:
 *
 *   LEVEL_OFF (0)     — nothing written.
 *   LEVEL_BASIC (1)   — 'hitobito-*' login events only (new-user, login,
 *                       login-denied, fields-updated); upstream entries
 *                       suppressed.
 *   LEVEL_VERBOSE (2) — everything, including full request/response strings.
 */
class AuthFlowSync_Option_Logger extends AuthFlowSync_Oidc_Option_Logger {

	const LEVEL_OFF     = 0;
	const LEVEL_BASIC   = 1;
	const LEVEL_VERBOSE = 2;

	/**
	 * Active log level (0/1/2).
	 *
	 * @var int
	 */
	private $log_level;

	/**
	 * Constructor.
	 *
	 * @param int      $log_level Active log level (use LEVEL_* constants).
	 * @param int|null $log_limit Maximum number of entries to keep.
	 */
	public function __construct( $log_level = self::LEVEL_OFF, $log_limit = null ) {
		$this->log_level = intval( $log_level );

		// Enable the parent writer only when log_level > 0.
		// The parent stores this as $logging_enabled which guards its own writes.
		parent::__construct( 'error', $this->log_level > 0, $log_limit );
	}

	/**
	 * Return the active log level.
	 *
	 * @return int
	 */
	public function get_log_level() {
		return $this->log_level;
	}

	/**
	 * Save a log entry: level 0 suppresses, 1 keeps only 'hitobito-*', 2 all.
	 *
	 * @param string|array<string, string>|WP_Error $data            The log message data.
	 * @param string|null                           $type            The log message type.
	 * @param float|null                            $processing_time Optional event processing time.
	 * @param int|null                              $time            The log message timestamp.
	 * @param int|null                              $user_ID         The current WordPress user ID.
	 * @param string|null                           $request_uri     The related HTTP request URI.
	 *
	 * @return bool
	 */
	public function log( $data, $type = null, $processing_time = null, $time = null, $user_ID = null, $request_uri = null ) {
		if ( self::LEVEL_OFF === $this->log_level ) {
			return false;
		}

		if ( self::LEVEL_BASIC === $this->log_level && ! $this->is_basic_type( $type ) ) {
			return false;
		}

		return parent::log( $data, $type, $processing_time, $time, $user_ID, $request_uri );
	}

	/**
	 * True when $type begins with 'hitobito-', so qualifies for basic logging.
	 *
	 * @param mixed $type Log type value.
	 *
	 * @return bool
	 */
	private function is_basic_type( $type ) {
		return is_string( $type ) && strncmp( $type, 'hitobito-', 9 ) === 0;
	}

	/**
	 * Surface the real reason behind a wrapped 'failed-user-creation' error.
	 *
	 * Upstream's create_new_user() wraps the real WP_Error inside a generic
	 * 'failed-user-creation' one, and upstream's make_message() only reads the
	 * outer code - so every failure logged identically. Unwrapped here first.
	 *
	 * @param string|array<string, string>|WP_Error $data            The log message data.
	 * @param string|null                           $type            The log message type.
	 * @param float|null                            $processing_time Optional event processing time.
	 * @param int|null                              $time            The log message timestamp.
	 * @param int|null                              $user_ID         The current WordPress user ID.
	 * @param string|null                           $request_uri     The related HTTP request URI.
	 *
	 * @return array<string, mixed>
	 */
	protected function make_message( $data, $type, $processing_time, $time, $user_ID, $request_uri ) {
		if ( is_wp_error( $data ) && 'failed-user-creation' === $data->get_error_code() ) {
			$inner = $data->get_error_data( 'failed-user-creation' );

			if ( is_wp_error( $inner ) ) {
				$data = new WP_Error(
					'failed-user-creation',
					sprintf(
						/* translators: %1$s: inner WP_Error code (e.g. existing_user_email), %2$s: inner WP_Error message. */
						__( 'Failed user creation: %1$s — %2$s', 'authflowsync-hitobito' ),
						$inner->get_error_code(),
						$inner->get_error_message()
					)
				);
			}
		}

		return parent::make_message( $data, $type, $processing_time, $time, $user_ID, $request_uri );
	}

	// ── Formatted log table ───────────────────────────────────────────────────

	/**
	 * Render hitobito-* entries as cards; verbose entries fall through to
	 * upstream's raw dump.
	 *
	 * @param array $logs Optional pre-loaded log rows.
	 *
	 * @return string
	 */
	public function get_logs_table( $logs = array() ) {
		if ( empty( $logs ) ) {
			$logs = $this->get_logs();
		}
		$logs = array_reverse( $logs );

		ob_start();
		?>
		<table id="logger-table" class="wp-list-table widefat fixed striped posts">
			<thead>
				<tr>
					<th class="col-details" style="width:220px;"><?php esc_html_e( 'Details', 'authflowsync-hitobito' ); ?></th>
					<th class="col-data"><?php esc_html_e( 'Event', 'authflowsync-hitobito' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $logs as $log ) :
				$type = isset( $log['type'] ) ? (string) $log['type'] : '';
				$data = isset( $log['data'] ) ? $log['data'] : '';
				$is_hitobito = $this->is_basic_type( $type );
				?>
				<tr>
					<td class="col-details" style="vertical-align:top;font-size:12px;color:#646970;line-height:1.8;">
						<div><strong style="color:#1d2327;"><?php echo esc_html( ! empty( $log['time'] ) ? gmdate( 'Y-m-d H:i:s', $log['time'] ) : '—' ); ?></strong></div>
						<?php if ( $is_hitobito ) : ?>
							<div><?php echo esc_html( $type ); ?></div>
						<?php else : ?>
							<div><?php echo esc_html( $type ); ?></div>
							<div>
								<?php
								$wp_user = ! empty( $log['user_ID'] ) ? get_userdata( $log['user_ID'] ) : false;
								echo esc_html( $wp_user ? $wp_user->user_login : 'guest' );
								?>
							</div>
							<?php if ( ! empty( $log['uri'] ) ) : ?>
								<div style="word-break:break-all;"><?php echo esc_html( $log['uri'] ); ?></div>
							<?php endif; ?>
						<?php endif; ?>
					</td>
					<td class="col-data" style="vertical-align:top;">
						<?php if ( $is_hitobito && is_array( $data ) ) : ?>
							<?php echo $this->render_hitobito_card( $type, $data ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php else : ?>
							<pre style="white-space:pre-wrap;word-break:break-all;margin:0;"><?php echo esc_html( print_r( $data, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- the admin log viewer's own fallback display for entry types with no dedicated card renderer, not leftover debug code; output is escaped. ?></pre>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render a formatted card for a hitobito-* log entry.
	 *
	 * @param string $type Event type.
	 * @param array  $data Structured event data.
	 *
	 * @return string Escaped HTML.
	 */
	private function render_hitobito_card( $type, array $data ) {
		switch ( $type ) {
			case 'hitobito-login':
				return $this->card_login( $data );
			case 'hitobito-new-user':
				return $this->card_new_user( $data );
			case 'hitobito-login-denied':
				return $this->card_denied( $data );
			case 'hitobito-fields-updated':
				return $this->card_fields_updated( $data );
			default:
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- see the identical case above; same fallback display, same escaping.
				return '<pre style="white-space:pre-wrap;margin:0;">' . esc_html( print_r( $data, true ) ) . '</pre>';
		}
	}

	/**
	 * Card: existing-user login.
	 *
	 * @param array $d Event data.
	 * @return string
	 */
	private function card_login( array $d ) {
		$username     = isset( $d['username'] ) ? esc_html( $d['username'] ) : '—';
		$hid          = isset( $d['hitobito_id'] ) ? esc_html( $d['hitobito_id'] ) : '';
		$roles_before = isset( $d['roles_before'] ) ? array_values( (array) $d['roles_before'] ) : array();
		$roles_after  = isset( $d['roles_after'] ) ? array_values( (array) $d['roles_after'] ) : array();
		$changed      = ! empty( $d['roles_changed'] );
		$all_removed  = $changed && empty( $roles_after );
		$privileged   = ! empty( $d['privileged_user'] );

		// Build a unified per-role diff: all roles that existed before OR after.
		$all_roles = array_values( array_unique( array_merge( $roles_before, $roles_after ) ) );
		$was_set   = array_flip( $roles_before );
		$is_set    = array_flip( $roles_after );

		ob_start();
		?>
		<div class="hitobito-log-card">
			<div class="hlc-headline">
				<span class="hlc-username"><?php echo $username; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?></span>
				<?php
				if ( $hid ) :
					?>
					<span class="hlc-id">(Hitobito #<?php echo $hid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?>)</span><?php endif; ?>
				<?php if ( $all_removed ) : ?>
					<span class="hlc-badge-warn">Login — all roles removed</span>
				<?php elseif ( $changed ) : ?>
					<span class="hlc-badge-ok">Login — roles updated</span>
				<?php else : ?>
					<span class="hlc-badge-ok">Login</span>
				<?php endif; ?>
				<?php if ( $privileged ) : ?>
					<span class="hlc-badge-warn"><?php esc_html_e( 'Privileged roles kept', 'authflowsync-hitobito' ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( empty( $all_roles ) ) : ?>
				<div class="hlc-no-roles">No roles assigned</div>
			<?php else : ?>
			<table class="hlc-roles-table">
				<thead>
					<tr>
						<td class="hlc-col-header">Before</td>
						<td class="hlc-col-header"></td>
						<td class="hlc-col-header">After</td>
					</tr>
				</thead>
				<tbody>
				<?php
				foreach ( $all_roles as $role ) :
					$had    = isset( $was_set[ $role ] );
					$has    = isset( $is_set[ $role ] );
					$status = ( $had && $has ) ? 'kept' : ( ( $had && ! $has ) ? 'removed' : 'added' );
					?>
					<tr>
						<td>
							<?php if ( $had ) : ?>
								<span class="hlc-role-pill">
									<?php echo esc_html( $role ); ?>
								</span>
							<?php else : ?>
								<span class="hlc-empty">—</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( 'kept' === $status ) : ?>
								no change
							<?php elseif ( 'removed' === $status ) : ?>
								<span style="color:#c5221f;">→ removed</span>
							<?php else : ?>
								<span style="color:#1e7e34;">→ added</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $has ) : ?>
								<span class="hlc-role-pill <?php echo 'added' === $status ? 'added' : ''; ?>">
									<?php echo esc_html( $role ); ?>
								</span>
							<?php elseif ( $all_removed ) : ?>
								<span class="hlc-no-roles">no roles</span>
							<?php else : ?>
								<span class="hlc-empty">—</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Card: new user created.
	 *
	 * @param array $d Event data.
	 * @return string
	 */
	private function card_new_user( array $d ) {
		$username = isset( $d['username'] ) ? esc_html( $d['username'] ) : '—';
		$hid      = isset( $d['hitobito_id'] ) ? esc_html( $d['hitobito_id'] ) : '';
		$roles    = isset( $d['roles'] ) ? (array) $d['roles'] : array();

		ob_start();
		?>
		<div class="hitobito-log-card">
			<div class="hlc-headline">
				<span class="hlc-username"><?php echo $username; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?></span>
				<?php
				if ( $hid ) :
					?>
					<span class="hlc-id">(Hitobito #<?php echo $hid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?>)</span><?php endif; ?>
				<span class="hlc-badge-new">New user</span>
			</div>
			<?php if ( ! empty( $roles ) ) : ?>
			<table>
				<tr>
					<td>Roles assigned</td>
					<td><?php foreach ( $roles as $r ) : ?>
						<span class="hlc-role-pill added"><?php echo esc_html( $r ); ?></span>
					<?php endforeach; ?></td>
				</tr>
			</table>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Card: login denied.
	 *
	 * @param array $d Event data.
	 * @return string
	 */
	private function card_denied( array $d ) {
		$username = isset( $d['username'] ) ? esc_html( $d['username'] ) : '—';
		$code     = isset( $d['error_code'] ) ? esc_html( $d['error_code'] ) : '';
		$reason   = isset( $d['reason'] ) ? esc_html( $d['reason'] ) : '';

		ob_start();
		?>
		<div class="hitobito-log-card">
			<div class="hlc-headline">
				<span class="hlc-username"><?php echo $username; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?></span>
				<span class="hlc-badge-denied">Login denied</span>
			</div>
			<table>
				<?php if ( $code ) : ?>
				<tr><td>Code</td><td><?php echo $code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?></td></tr>
				<?php endif; ?>
				<?php if ( $reason ) : ?>
				<tr><td>Reason</td><td><?php echo $reason; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?></td></tr>
				<?php endif; ?>
			</table>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Card: profile fields updated.
	 *
	 * @param array $d Event data.
	 * @return string
	 */
	private function card_fields_updated( array $d ) {
		$username = isset( $d['username'] ) ? esc_html( $d['username'] ) : '—';
		$changes  = isset( $d['changes'] ) && is_array( $d['changes'] ) ? $d['changes'] : array();

		ob_start();
		?>
		<div class="hitobito-log-card">
			<div class="hlc-headline">
				<span class="hlc-username"><?php echo $username; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?></span>
				<span class="hlc-badge-ok">Fields updated</span>
			</div>
			<?php if ( ! empty( $changes ) ) : ?>
			<table>
				<?php
				foreach ( $changes as $field => $change ) :
					$from = isset( $change['from'] ) ? esc_html( $change['from'] ) : '';
					$to   = isset( $change['to'] ) ? esc_html( $change['to'] ) : '';
					?>
				<tr class="hlc-field-change">
					<td><?php echo esc_html( $field ); ?></td>
					<td>
						<span class="hlc-from"><?php echo '' !== $from ? '"' . $from . '"' : '<em>empty</em>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?></span>
						<span class="hlc-arrow">→</span>
						<span class="hlc-to">"<?php echo $to; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_html()'d above. ?>"</span>
					</td>
				</tr>
				<?php endforeach; ?>
			</table>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}











