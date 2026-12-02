<?php
/**
 * Result of the Hitobito authentication flow.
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

	/**
	 * Decision: 'allow' or 'deny'.
	 *
	 * @var string
	 */
	public $status = 'deny';

	/**
	 * Short error code of a denial.
	 *
	 * @var string|null
	 */
	public $error_code = null;

	/**
	 * Human readable reason of a denial.
	 *
	 * @var string
	 */
	public $error_message = '';

	/**
	 * Whether the flow is about a user that does not exist yet.
	 *
	 * @var bool
	 */
	public $is_new_user = false;

	/**
	 * Whether a new WordPress user should be created.
	 *
	 * @var bool
	 */
	public $should_create_user = false;

	/**
	 * Whether the user's roles should be set to $target_roles.
	 *
	 * @var bool
	 */
	public $should_update_role = false;

	/**
	 * WordPress roles from the role mapping, primary role first.
	 *
	 * @var string[]
	 */
	public $target_roles = array();

	/**
	 * The highest-priority matching mapping, if any.
	 *
	 * @var array|null
	 */
	public $applied_mapping = null;

	/**
	 * The WordPress user the login is for, if they exist.
	 *
	 * @var WP_User|null
	 */
	public $existing_user = null;

	/**
	 * The person's Hitobito id.
	 *
	 * @var string|null
	 */
	public $hitobito_id = null;

	/**
	 * Extra details for the log.
	 *
	 * @var array
	 */
	public $context = array();

	/**
	 * Whether the login may proceed.
	 *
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
		$this->status        = 'deny';
		$this->error_code    = $code;
		$this->error_message = $message;
		return $this;
	}

	/**
	 * Mark the flow as allowed.
	 *
	 * @return $this
	 */
	public function allow() {
		$this->status        = 'allow';
		$this->error_code    = null;
		$this->error_message = '';
		return $this;
	}

	/**
	 * Helper used by the flow to request user creation.
	 *
	 * @return void
	 */
	public function mark_new_user() {
		$this->is_new_user        = true;
		$this->should_create_user = true;
	}

	/**
	 * Set the roles the user should end up with.
	 *
	 * @param string|string[] $roles         Target role(s) that should be applied.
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
