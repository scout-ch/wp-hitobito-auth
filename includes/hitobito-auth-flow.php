<?php
/**
 * Hitobito specific authentication flow helpers.
 *
 * @package   AuthFlow Sync for Hitobito
 * @category  Authentication
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Value object describing the decision taken by the Hitobito auth flow.
 */
class AuthFlowSync_Auth_Flow_Result {

	/** @var string allow|deny */
	public $status = 'deny';

	/** @var string|null */
	public $error_code = null;

	/** @var string */
	public $error_message = '';

	/** @var bool */
	public $is_new_user = false;

	/** @var bool */
	public $should_create_user = false;

	/** @var bool */
	public $should_update_role = false;

	/** @var string[] */
	public $target_roles = array();

	/** @var array|null */
	public $applied_mapping = null;

	/** @var WP_User|null */
	public $existing_user = null;

	/** @var string|null */
	public $hitobito_id = null;

	/** @var array */
	public $context = array();

	/**
	 * @return bool
	 */
	public function is_allowed() {
		return 'allow' === $this->status;
	}

	/**
	 * Mark the flow as denied.
	 *
	 * @param string $code    Short error code.
	 * @param string $message Human readable reason.
	 *
	 * @return $this
	 */
	public function deny( $code, $message ) {
		$this->status = 'deny';
		$this->error_code = $code;
		$this->error_message = $message;
		return $this;
	}

	/**
	 * Mark the flow as allowed.
	 *
	 * @return $this
	 */
	public function allow() {
		$this->status = 'allow';
		$this->error_code = null;
		$this->error_message = '';
		return $this;
	}

	/**
	 * Helper used by the flow to request user creation.
	 *
	 * @return void
	 */
	public function mark_new_user() {
		$this->is_new_user = true;
		$this->should_create_user = true;
	}

	/**
	 * @param string|string[] $roles Target role(s) that should be applied.
	 * @param bool            $should_update Whether the WP user should be updated with these roles.
	 *
	 * @return void
	 */
	public function set_target_roles( $roles, $should_update = true ) {
		if ( empty( $roles ) ) {
			$this->target_roles = array();
		} else {
			$this->target_roles = (array) $roles;
		}
		$this->should_update_role = (bool) $should_update;
	}
}

/**
 * AuthFlowSync_Auth_Flow class.
 *
 * Implements the flow described in the specification: identify existing
 * users, decide whether a new user can be created, determine role mappings,
 * and finally decide whether the login can proceed.
 */
class AuthFlowSync_Auth_Flow {

	/**
	 * Meta key for the Hitobito subject id. Same key as upstream, so there is
	 * one meta row per user rather than two holding the same value.
	 */
	const META_HITOBITO_ID = 'authflowsync-subject-identity';

	/**
	 * Rule target "Decline login": no account is created, an existing user's
	 * login is refused and their roles stay as they are. Stored as 'none'
	 * (its value before "No role" existed), so saved rules keep their meaning.
	 */
	const ROLE_DECLINE = 'none';

	/**
	 * Old name of ROLE_DECLINE.
	 *
	 * @deprecated Use ROLE_DECLINE.
	 */
	const ROLE_NONE = self::ROLE_DECLINE;

	/**
	 * Rule target "No role": the person gets an account (or keeps theirs)
	 * without any WordPress role, so they can log in but have no rights.
	 */
	const ROLE_NO_ROLE = 'no_role';

	/**
	 * @var AuthFlowSync_Oidc_Option_Settings
	 */
	protected $settings;

	/**
	 * @var AuthFlowSync_Oidc_Option_Logger
	 */
	protected $logger;

	/**
	 * Cached, sanitized role mappings.
	 *
	 * @var array<int,array>|null
	 */
	protected $role_mappings = null;

	/**
	 * AuthFlowSync_Auth_Flow constructor.
	 */
	public function __construct( AuthFlowSync_Oidc_Option_Settings $settings, AuthFlowSync_Oidc_Option_Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * Extracts the Hitobito subject id from the claim.
	 *
	 * @param array $user_claim Hitobito payload.
	 *
	 * @return string
	 */
	protected function extract_hitobito_id( array $user_claim ) {
		if ( isset( $user_claim['id'] ) ) {
			return (string) $user_claim['id'];
		}
		if ( isset( $user_claim['sub'] ) ) {
			return (string) $user_claim['sub'];
		}
		return ''; // Caller handles missing ID.
	}

	/**
	 * Locate a WordPress user that was previously linked with this Hitobito id.
	 *
	 * @param string $hitobito_id Hitobito identifier.
	 *
	 * @return WP_User|null
	 */
	protected function find_user_by_hitobito_id( $hitobito_id ) {
		if ( empty( $hitobito_id ) ) {
			return null;
		}

		$query = new WP_User_Query(
			array(
				'meta_query' => array(
					array(
						'key'   => self::META_HITOBITO_ID,
						'value' => $hitobito_id,
					),
				),
				'number'  => 1,
				'blog_id' => 0,
			)
		);

		$users = $query->get_results();
		if ( ! empty( $users ) && isset( $users[0] ) ) {
			return $users[0];
		}

		return null;
	}

	/**
	 * Resolve ALL group/role mappings that match the Hitobito payload.
	 *
	 * Returns every mapping whose group+role pattern matches at least one of the
	 * user's Hitobito roles, deduplicated by wp_role (highest-priority entry
	 * wins for each WP role) and sorted by priority descending.
	 *
	 * @param array $user_claim The Hitobito user payload.
	 *
	 * @return array<int,array>  All matching mapping entries (may be empty).
	 */
	protected function resolve_role_mappings( array $user_claim ) {
		$roles = isset( $user_claim['roles'] ) && is_array( $user_claim['roles'] ) ? $user_claim['roles'] : array();
		if ( empty( $roles ) ) {
			return array();
		}

		$mappings = $this->get_role_mappings();
		if ( empty( $mappings ) ) {
			return array();
		}

		// Collect all matches; deduplicate per wp_role keeping highest priority.
		$matched = array(); // keyed by wp_role

		foreach ( $roles as $hitobito_role ) {
			foreach ( $mappings as $mapping ) {
				if ( ! $this->does_mapping_match_role( $mapping, $hitobito_role ) ) {
					continue;
				}

				$wp_role  = isset( $mapping['wp_role'] ) ? $mapping['wp_role'] : '';
				$priority = isset( $mapping['priority'] ) ? intval( $mapping['priority'] ) : 0;
				$entry    = array_merge( $mapping, array( 'matched_role' => $hitobito_role ) );

				// ROLE_DECLINE uses a special key so it is never deduped away.
				$dedup_key = ( self::ROLE_DECLINE === $wp_role ) ? '__none__' . $priority : $wp_role;

				if ( ! isset( $matched[ $dedup_key ] ) || $priority > intval( $matched[ $dedup_key ]['priority'] ) ) {
					$matched[ $dedup_key ] = $entry;
				}
			}
		}

		if ( empty( $matched ) ) {
			return array();
		}

		// Sort by priority descending.
		$results = array_values( $matched );
		usort(
			$results,
			function ( $a, $b ) {
				return intval( $b['priority'] ) - intval( $a['priority'] );
			}
		);

		$results = apply_filters( 'authflowsync_flow_role_mappings', $results, $user_claim );

		return $results;
	}

	/**
	 * Extract the target WP roles from a set of resolved mappings.
	 *
	 * If any mapping resolves to ROLE_DECLINE the user is explicitly denied —
	 * returns a WP_Error.  Otherwise returns a deduplicated array of WP role
	 * slugs (primary role first, sorted by priority). ROLE_NO_ROLE adds no
	 * role, so mappings that all resolve to it give an empty array.
	 *
	 * @param array $mappings Result of resolve_role_mappings().
	 *
	 * @return string[]|WP_Error
	 */
	protected function target_roles_from_mappings( array $mappings ) {
		$roles = array();

		foreach ( $mappings as $mapping ) {
			$wp_role = isset( $mapping['wp_role'] ) ? $mapping['wp_role'] : '';

			if ( self::ROLE_DECLINE === $wp_role ) {
				return new WP_Error(
					'hitobito-mapping-decline',
					__( 'Role mapping resolved to "Decline login". Access denied.', 'authflowsync-hitobito' )
				);
			}

			if ( '' !== $wp_role && self::ROLE_NO_ROLE !== $wp_role && ! in_array( $wp_role, $roles, true ) ) {
				$roles[] = $wp_role;
			}
		}

		return $roles;
	}

	/**
	 * @deprecated Use resolve_role_mappings() instead.
	 * Returns the single highest-priority matching mapping, or null.
	 *
	 * @param array $user_claim The Hitobito user payload.
	 *
	 * @return array|null
	 */
	protected function resolve_role_mapping( array $user_claim ) {
		$all = $this->resolve_role_mappings( $user_claim );
		return ! empty( $all ) ? $all[0] : null;
	}

	/**
	 * Get sanitized role mappings from settings.
	 *
	 * @return array<int,array>
	 */
	protected function get_role_mappings() {
		if ( isset( $this->role_mappings ) ) {
			return $this->role_mappings;
		}

		$raw = isset( $this->settings->hitobito_role_mappings ) && is_array( $this->settings->hitobito_role_mappings )
			? $this->settings->hitobito_role_mappings
			: array();

		$sanitized = array();
		$priority   = count( $raw );

		foreach ( $raw as $mapping ) {
			if ( empty( $mapping['mapped_group'] ) && empty( $mapping['wp_role'] ) ) {
				continue;
			}

			// Rules to a privileged or unknown role (saved before the settings
			// page refused them, or written directly) are ignored, as if the
			// row did not exist.
			$wp_role = isset( $mapping['wp_role'] ) ? sanitize_key( $mapping['wp_role'] ) : '';
			if ( ! AuthFlowSync_Role_Guard::is_assignable( $wp_role ) ) {
				continue;
			}

			$sanitized[] = array(
				'group'    => isset( $mapping['group'] ) ? trim( (string) $mapping['group'] ) : '*',
				'role'     => isset( $mapping['role'] ) ? trim( (string) $mapping['role'] ) : '*',
				'wp_role'  => $wp_role,
				'priority' => isset( $mapping['priority'] ) ? intval( $mapping['priority'] ) : $priority--,
			);
		}

		$this->role_mappings = $sanitized;
		return $this->role_mappings;
	}

	/**
	 * Checks whether a mapping matches the provided Hitobito role entry.
	 *
	 * Both the group and role fields support comma-separated lists — the entry
	 * matches when the user's group_id is in the group list AND the user's
	 * role_class is in the role list.
	 *
	 * @param array $mapping Mapping definition.
	 * @param array $role    Role entry from Hitobito payload.
	 *
	 * @return bool
	 */
	protected function does_mapping_match_role( array $mapping, array $role ) {
		$group_id   = isset( $role['group_id'] ) ? (string) $role['group_id'] : '';
		$role_class = isset( $role['role_class'] ) ? (string) $role['role_class'] : '';

		$group_match = $this->matches_group_list( $mapping['group'], $group_id );
		$role_match  = $this->matches_role_pattern_list( $mapping['role'], $role_class );

		return $group_match && $role_match;
	}

	/**
	 * Determines if a group mapping matches the actual group id.
	 * Supports comma-separated group IDs — returns true if any token matches.
	 *
	 * @param string $pattern  Mapping group field (single ID, comma list, or *).
	 * @param string $group_id Actual group id from Hitobito.
	 *
	 * @return bool
	 */
	protected function matches_group_list( $pattern, $group_id ) {
		$tokens = array_map( 'trim', explode( ',', (string) $pattern ) );
		foreach ( $tokens as $token ) {
			if ( $this->matches_group( $token, $group_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Determines if a role-pattern mapping matches the actual role class.
	 * Supports comma-separated patterns — returns true if any token matches.
	 *
	 * @param string $pattern    Mapping role field (single pattern, comma list, or *).
	 * @param string $role_class Actual role class from Hitobito.
	 *
	 * @return bool
	 */
	protected function matches_role_pattern_list( $pattern, $role_class ) {
		$tokens = array_map( 'trim', explode( ',', (string) $pattern ) );
		foreach ( $tokens as $token ) {
			if ( $this->matches_role_pattern( $token, $role_class ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Determines if a group mapping matches the actual group id.
	 *
	 * @param string $pattern  Single group pattern or *.
	 * @param string $group_id Actual group id.
	 *
	 * @return bool
	 */
	protected function matches_group( $pattern, $group_id ) {
		if ( '*' === $pattern || '' === $pattern ) {
			return true;
		}

		return (string) $pattern === $group_id;
	}

	/**
	 * Determine whether the role pattern matches the role class, supporting a
	 * single wildcard (*).
	 *
	 * @param string $pattern   Mapping role pattern.
	 * @param string $role_class Current role class value.
	 *
	 * @return bool
	 */
	protected function matches_role_pattern( $pattern, $role_class ) {
		if ( '*' === $pattern || '' === $pattern ) {
			return true;
		}

		$normalized_pattern = trim( (string) $pattern );
		if ( '' === $normalized_pattern ) {
			return true;
		}

		// Patterns of only wildcard segments ("*::*::*") count as a full wildcard.
		if ( preg_match( '/^\*+(::\*+)*$/', $normalized_pattern ) ) {
			return true;
		}

		$regex = '/^' . str_replace( '\\*', '.*', preg_quote( $normalized_pattern, '/' ) ) . '$/i';
		return (bool) preg_match( $regex, $role_class );
	}

	// ── Hook callbacks, registered by AuthFlowSync_Client_Wrapper::register() ─────

	/**
	 * Filter callback: authflowsync-user-creation-test.
	 *
	 * Blocks new-user creation when no valid Hitobito mapping exists or the
	 * account is explicitly excluded (diagram: C → G and C → H).
	 *
	 * Refusals return false, never a WP_Error: upstream's create_new_user()
	 * only checks `! $create_user`, and a WP_Error object is truthy, so it
	 * would create the account anyway. The reason goes to the log instead.
	 *
	 * @param bool  $allowed    Whether creation is currently allowed.
	 * @param array $user_claim Hitobito user payload.
	 *
	 * @return bool
	 */
	public function filter_user_creation_test( $allowed, array $user_claim ) {
		if ( ! $allowed ) {
			return false;
		}

		$refusal  = null;
		$mappings = $this->resolve_role_mappings( $user_claim );

		if ( empty( $mappings ) ) {
			$refusal = new WP_Error(
				'hitobito-no-mapping',
				__( 'No matching Hitobito role mapping found.', 'authflowsync-hitobito' )
			);
		} else {
			$target_roles = $this->target_roles_from_mappings( $mappings );
			if ( is_wp_error( $target_roles ) ) {
				$refusal = $target_roles;
			}
			// An empty list is fine: every matching rule says "No role", so the
			// account is created without a role.
		}

		if ( null === $refusal ) {
			return true;
		}

		$this->logger->log(
			array(
				/* translators: %s: Hitobito person id */
				'username'    => sprintf( __( 'New user (Hitobito %s)', 'authflowsync-hitobito' ), $this->extract_hitobito_id( $user_claim ) ),
				'hitobito_id' => $this->extract_hitobito_id( $user_claim ),
				'error_code'  => $refusal->get_error_code(),
				'reason'      => $refusal->get_error_message(),
				'new_user'    => true,
			),
			'hitobito-login-denied'
		);

		return false;
	}

	/**
	 * Filter callback: authflowsync-alter-user-data.
	 *
	 * Only fires for NEW users inside create_new_user().
	 * Applies role + all user-field format strings to the data passed to wp_insert_user().
	 *
	 * @param array $user_data  Data array passed to wp_insert_user().
	 * @param array $user_claim Hitobito user payload (remote only).
	 *
	 * @return array
	 */
	public function filter_alter_user_data( array $user_data, array $user_claim ) {
		$user_claim = $this->normalize_claim( $user_claim );

		// Primary (highest-priority) role only; the rest are added by
		// on_user_create() once the row exists.
		$mappings     = $this->resolve_role_mappings( $user_claim );
		$target_roles = $this->target_roles_from_mappings( $mappings );
		if ( ! is_wp_error( $target_roles ) && ! empty( $target_roles ) ) {
			$user_data['role'] = $target_roles[0];
		} elseif ( ! is_wp_error( $target_roles ) && ! empty( $mappings ) ) {
			// Only "No role" rules matched: an account without a role, not
			// wp_insert_user()'s default role.
			$user_data['role'] = '';
		}

		// Same map as action_update_user_fields(), plus user_login - safe to set
		// on creation only.
		$format_map = array(
			'username_format'    => 'user_login',
			'firstname_format'   => 'first_name',
			'lastname_format'    => 'last_name',
			'nickname_format'    => 'nickname',
			'displayname_format' => 'display_name',
			'email_format'       => 'user_email',
		);

		foreach ( $format_map as $setting_key => $user_field ) {
			$format = isset( $this->settings->{$setting_key} ) ? trim( (string) $this->settings->{$setting_key} ) : '';
			if ( '' === $format ) {
				continue;
			}
			$value = $this->format_claim_string( $format, $user_claim );
			if ( '' !== $value ) {
				$user_data[ $user_field ] = $value;
			}
		}

		// Collision guard: base-2, base-3, ... Upstream's own loop ran before this
		// filter but appends a bare number (name2), so overwrite with the dashed
		// form for a clean stored value.
		if ( ! empty( $user_data['user_login'] ) ) {
			$base  = sanitize_user( $user_data['user_login'], true );
			$login = $base;
			$count = 1;
			while ( username_exists( $login ) ) {
				$count++;
				$login = $base . '-' . $count;
			}
			$user_data['user_login'] = $login;
		}

		return $user_data;
	}

	/**
	 * Normalize a Hitobito user claim so that both {id} and {sub} always
	 * resolve, regardless of whether the OAuth profile or OIDC userinfo
	 * endpoint was used.
	 *
	 * /oauth/profile returns "id" but no "sub"; /oauth/userinfo the reverse.
	 * Afterwards both keys are present and hold the same value.
	 *
	 * @param array $user_claim Raw claim from the IDP.
	 *
	 * @return array
	 */
	public function normalize_claim( array $user_claim ) {
		// Ensure 'id' exists (integer-style) from 'sub' if missing.
		if ( ! isset( $user_claim['id'] ) && isset( $user_claim['sub'] ) ) {
			$user_claim['id'] = $user_claim['sub'];
		}
		// Ensure 'sub' exists (string-style) from 'id' if missing.
		if ( ! isset( $user_claim['sub'] ) && isset( $user_claim['id'] ) ) {
			$user_claim['sub'] = (string) $user_claim['id'];
		}
		return $user_claim;
	}

	/**
	 * Ensure the configured nickname_key is always populated in the claim.
	 *
	 * A user with no nickname makes '{nickname}' resolve to empty, and upstream
	 * then blocks login with a WP_Error. Pre-populated from a fallback chain so
	 * there is always a non-empty value:
	 *   nickname_format -> displayname_format -> username_format -> sub
	 *
	 * Must run AFTER normalize_claim(), so {id} and {sub} are both set.
	 *
	 * @param array $user_claim Normalized Hitobito claim.
	 *
	 * @return array
	 */
	public function ensure_nickname_in_claim( array $user_claim ) {
		$s            = $this->settings;
		$nickname_key = ! empty( $s->nickname_key ) ? $s->nickname_key : 'nickname';

		// Already populated from the Hitobito claim — nothing to do.
		if ( ! empty( $user_claim[ $nickname_key ] ) ) {
			return $user_claim;
		}

		// Try configured format strings in preference order.
		$fallback_keys = array( 'nickname_format', 'displayname_format', 'username_format' );
		foreach ( $fallback_keys as $key ) {
			$fmt = isset( $s->{$key} ) ? trim( (string) $s->{$key} ) : '';
			if ( '' === $fmt ) {
				continue;
			}
			$computed = $this->format_claim_string( $fmt, $user_claim );
			if ( '' !== $computed ) {
				$user_claim[ $nickname_key ] = $computed;
				return $user_claim;
			}
		}

		// Absolute fallback: sub is guaranteed by the OIDC spec.
		if ( ! empty( $user_claim['sub'] ) ) {
			$user_claim[ $nickname_key ] = (string) $user_claim['sub'];
		}

		return $user_claim;
	}

	/**
	 * Action callback: authflowsync-update-user-using-current-claim.
	 *
	 * Fires on every login. Updates configured profile fields from the claim, so
	 * the profile always reflects Hitobito rather than local edits. user_login
	 * is excluded: changing it would break URL slugs and session tokens.
	 *
	 * @param WP_User $user       WordPress user.
	 * @param array   $user_claim Hitobito user payload (remote only).
	 *
	 * @return void
	 */
	public function action_update_user_fields( WP_User $user, array $user_claim ) {
		$user_claim = $this->normalize_claim( $user_claim );
		$user_claim = $this->ensure_nickname_in_claim( $user_claim );

		$format_map = array(
			'firstname_format'   => 'first_name',
			'lastname_format'    => 'last_name',
			'nickname_format'    => 'nickname',
			'displayname_format' => 'display_name',
			'email_format'       => 'user_email',
		);

		// Capture current values before the update (for change logging).
		$before      = array();
		$update_data = array( 'ID' => $user->ID );
		$has_updates = false;

		foreach ( $format_map as $setting_key => $wp_field ) {
			$before[ $wp_field ] = (string) $user->get( $wp_field );

			// Respect the admin's "Update on login" toggle.
			// Default true so existing installs without the setting behave as before.
			$update_key    = $setting_key . '_update';
			$should_update = isset( $this->settings->{$update_key} )
				? (bool) $this->settings->{$update_key}
				: true;
			if ( ! $should_update ) {
				continue;
			}

			$format = isset( $this->settings->{$setting_key} ) ? trim( (string) $this->settings->{$setting_key} ) : '';
			if ( '' === $format ) {
				continue;
			}
			$value = $this->format_claim_string( $format, $user_claim );
			if ( '' !== $value ) {
				$update_data[ $wp_field ] = $value;
				$has_updates = true;
			}
		}

		if ( $has_updates ) {
			// Build a change map for logging before the DB write.
			$changes = array();
			foreach ( $update_data as $field => $new_val ) {
				if ( 'ID' === $field ) {
					continue;
				}
				$old_val = $before[ $field ] ?? '';
				if ( $old_val !== (string) $new_val ) {
					$changes[ $field ] = array(
						'from' => $old_val,
						'to' => (string) $new_val,
					);
				}
			}

			wp_update_user( $update_data );

			// ── Basic log: fields that actually changed ───────────────────────
			if ( ! empty( $changes ) ) {
				$this->logger->log(
					array(
						'username' => $user->user_login,
						'changes'  => $changes,
					),
					'hitobito-fields-updated'
				);
			}
		}
	}

	/**
	 * Replace {key} placeholders in a format string with values from the claim.
	 *
	 * Pipe-separated fallbacks are supported: the first alternative resolving to
	 * a non-empty string wins, e.g. '{nickname}|{first_name} {last_name}'.
	 *
	 * @param string $format     Format string, optionally pipe-separated alternatives.
	 * @param array  $user_claim Hitobito user payload.
	 *
	 * @return string
	 */
	public function format_claim_string( $format, array $user_claim ) {
		$alternatives = explode( '|', (string) $format );

		foreach ( $alternatives as $alternative ) {
			$result = preg_replace_callback(
				'/\{([^}]+)\}/',
				function ( $matches ) use ( $user_claim ) {
					$key = $matches[1];
					return isset( $user_claim[ $key ] ) ? (string) $user_claim[ $key ] : '';
				},
				trim( $alternative )
			);

			// Trim the result — if it is non-empty, this alternative wins.
			if ( '' !== trim( $result ) ) {
				return $result;
			}
		}

		// All alternatives were empty — return empty string.
		return '';
	}

	/**
	 * Run the Hitobito auth-flow decision for a user that already exists in
	 * WordPress.  Called from AuthFlowSync_Client_Wrapper::login_user().
	 *
	 * New users are already handled by filter_user_creation_test() and
	 * filter_alter_user_data() earlier in the upstream pipeline.
	 *
	 * Privileged users (see AuthFlowSync_Role_Guard) go through the same
	 * flow, but are never refused, and their privileged roles are kept when
	 * the roles are applied (AuthFlowSync_Client_Wrapper::apply_flow_decisions()).
	 * A multisite super admin's roles are not touched at all.
	 *
	 * @param WP_User $user           Existing WordPress user.
	 * @param array   $user_claim     Hitobito user payload.
	 * @param array   $token_response Token response (used for scope decisions).
	 *
	 * @return AuthFlowSync_Auth_Flow_Result
	 */
	public function handle_existing_user_login( WP_User $user, array $user_claim, array $token_response = array() ) {
		$result                        = new AuthFlowSync_Auth_Flow_Result();
		$result->existing_user         = $user;
		$result->hitobito_id           = $this->extract_hitobito_id( $user_claim );
		$result->context['token_scope'] = isset( $token_response['scope'] ) ? $token_response['scope'] : '';

		if ( is_multisite() && is_super_admin( $user->ID ) ) {
			$result->set_target_roles( $user->roles, false );
			$result->context['privileged_user'] = true;
			return $result->allow();
		}

		$privileged              = AuthFlowSync_Role_Guard::is_privileged_user( $user );
		$result->context['privileged_user'] = $privileged;

		$mappings              = $this->resolve_role_mappings( $user_claim );
		$result->applied_mapping = ! empty( $mappings ) ? $mappings[0] : null;

		if ( empty( $mappings ) ) {
			// No mapping matched — strip all roles to reflect Hitobito state
			// (privileged roles are kept), then deny the login unless the user
			// keeps a privileged role.
			$result->set_target_roles( array() );
			if ( $privileged ) {
				return $result->allow();
			}
			return $result->deny( 'hitobito-no-mapping', __( 'No matching Hitobito role mapping found. All roles have been removed.', 'authflowsync-hitobito' ) );
		}

		$target_roles = $this->target_roles_from_mappings( $mappings );
		if ( is_wp_error( $target_roles ) ) {
			// Mapped to "None": roles stay as they are.
			$result->set_target_roles( $user->roles, false );
			if ( $privileged ) {
				return $result->allow();
			}
			return $result->deny( $target_roles->get_error_code(), $target_roles->get_error_message() );
		}

		$result->set_target_roles( $target_roles );

		return $result->allow();
	}

	/**
	 * Public accessor for get_hitobito_id() — used by the client wrapper
	 * to store the Hitobito subject ID as user meta after account creation.
	 *
	 * @param array $user_claim Hitobito payload.
	 *
	 * @return string
	 */
	public function get_hitobito_id( array $user_claim ) {
		return $this->extract_hitobito_id( $user_claim );
	}

	/**
	 * Public wrapper for resolve_role_mappings() — used by the client wrapper.
	 *
	 * @param array $user_claim Hitobito payload.
	 *
	 * @return array<int,array>
	 */
	public function resolve_role_mappings_public( array $user_claim ) {
		return $this->resolve_role_mappings( $user_claim );
	}

	/**
	 * Public wrapper for target_roles_from_mappings() — used by the client wrapper.
	 *
	 * @param array $mappings Result of resolve_role_mappings().
	 *
	 * @return string[]|WP_Error
	 */
	public function target_roles_from_mappings_public( array $mappings ) {
		return $this->target_roles_from_mappings( $mappings );
	}
}
