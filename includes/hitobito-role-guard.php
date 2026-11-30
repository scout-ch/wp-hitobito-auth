<?php
/**
 * Which WordPress roles the role mapping may assign and remove.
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
 * AuthFlowSync_Role_Guard class.
 *
 * A role is "privileged" when it carries any of PRIVILEGED_CAPABILITIES:
 * with those a user can manage the site, change users' roles (their own
 * included) or run code. The role mapping never assigns a privileged role,
 * never removes one, and never refuses the login of a user who holds one.
 * The settings page offers privileged roles greyed out and refuses to save
 * a rule that maps to one.
 *
 * The list is fixed on purpose and has no filter: a filter could only be
 * used to weaken it.
 */
final class AuthFlowSync_Role_Guard {

	/**
	 * Capabilities that make a role privileged.
	 *
	 * Not listed: unfiltered_html. Editors hold it on single sites, and
	 * Editor is the role most rules map to.
	 *
	 * @var array<int,string>
	 */
	const PRIVILEGED_CAPABILITIES = array(
		'manage_options',
		'promote_users',
		'edit_users',
		'create_users',
		'delete_users',
		'install_plugins',
		'activate_plugins',
		'edit_plugins',
		'update_plugins',
		'delete_plugins',
		'install_themes',
		'edit_themes',
		'update_core',
		'edit_files',
		'unfiltered_upload',
	);

	/**
	 * The privileged capability a role holds, or '' if it holds none (or does
	 * not exist).
	 *
	 * @param string $slug Role slug.
	 *
	 * @return string
	 */
	public static function privileged_capability_of_role( $slug ) {
		$role = is_string( $slug ) && '' !== $slug ? get_role( $slug ) : null;
		if ( ! $role ) {
			return '';
		}

		foreach ( self::PRIVILEGED_CAPABILITIES as $cap ) {
			if ( $role->has_cap( $cap ) ) {
				return $cap;
			}
		}

		return '';
	}

	/**
	 * What a rule to this target hands out, for the settings page warnings:
	 *
	 * - none:   "No role", "Decline login", unknown roles (ignored at login).
	 * - low:    can read, at most write drafts (Subscriber, Contributor).
	 * - medium: can publish their own content or upload files (Author).
	 * - high:   can edit or publish other people's content, or post
	 *           unfiltered HTML (Editor).
	 * - admin:  privileged, never assigned.
	 *
	 * @param string $slug Rule target.
	 *
	 * @return string
	 */
	public static function impact_of( $slug ) {
		if ( ! is_string( $slug ) || '' === $slug || self::is_special_target( $slug ) ) {
			return 'none';
		}
		if ( self::is_privileged_role( $slug ) ) {
			return 'admin';
		}

		$role = get_role( $slug );
		if ( ! $role ) {
			return 'none';
		}

		$levels = array(
			'high'   => array( 'unfiltered_html', 'edit_others_posts', 'edit_others_pages', 'publish_pages', 'delete_others_posts', 'moderate_comments', 'manage_categories' ),
			'medium' => array( 'publish_posts', 'upload_files', 'edit_published_posts' ),
		);
		foreach ( $levels as $level => $caps ) {
			foreach ( $caps as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					return $level;
				}
			}
		}

		return 'low';
	}

	/**
	 * Whether a role is privileged.
	 *
	 * @param string $slug Role slug.
	 *
	 * @return bool
	 */
	public static function is_privileged_role( $slug ) {
		return '' !== self::privileged_capability_of_role( $slug );
	}

	/**
	 * Whether a rule may map to this value: "Decline login", "No role", or
	 * an existing role that is not privileged.
	 *
	 * @param string $slug Role slug, AuthFlowSync_Auth_Flow::ROLE_DECLINE or ROLE_NO_ROLE.
	 *
	 * @return bool
	 */
	public static function is_assignable( $slug ) {
		if ( self::is_special_target( $slug ) ) {
			return true;
		}

		return is_string( $slug ) && '' !== $slug && null !== get_role( $slug ) && ! self::is_privileged_role( $slug );
	}

	/**
	 * Whether a rule target is one of the two special values ("Decline login",
	 * "No role") rather than a WordPress role.
	 *
	 * @param string $slug Rule target.
	 *
	 * @return bool
	 */
	public static function is_special_target( $slug ) {
		return in_array( $slug, array( AuthFlowSync_Auth_Flow::ROLE_DECLINE, AuthFlowSync_Auth_Flow::ROLE_NO_ROLE ), true );
	}

	/**
	 * Whether the role mapping must leave this user's privileged roles alone
	 * and never refuse their login: a multisite super admin, or a user holding a
	 * privileged role.
	 *
	 * @param WP_User $user The user.
	 *
	 * @return bool
	 */
	public static function is_privileged_user( WP_User $user ) {
		return ( is_multisite() && is_super_admin( $user->ID ) ) || ! empty( self::privileged_roles( $user->roles ) );
	}

	/**
	 * The privileged roles in a list, in order.
	 *
	 * @param array<int|string,string> $roles Role slugs.
	 *
	 * @return array<int,string>
	 */
	public static function privileged_roles( array $roles ) {
		return array_values( array_filter( $roles, array( self::class, 'is_privileged_role' ) ) );
	}

	/**
	 * The roles a user ends up with: the privileged roles they already have
	 * (kept first, so one stays the primary role), then the assignable target
	 * roles. Privileged target roles are dropped.
	 *
	 * @param array<int|string,string> $current_roles The user's roles now.
	 * @param array<int|string,string> $target_roles  Roles from the mapping.
	 *
	 * @return array<int,string>
	 */
	public static function merge_roles( array $current_roles, array $target_roles ) {
		$roles = self::privileged_roles( $current_roles );

		foreach ( $target_roles as $role ) {
			if ( ! self::is_special_target( $role ) && self::is_assignable( $role ) && ! in_array( $role, $roles, true ) ) {
				$roles[] = $role;
			}
		}

		return $roles;
	}
}
