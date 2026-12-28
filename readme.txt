=== AuthFlow Sync for Hitobito ===
Contributors: pfadilaupen
Tags: hitobito, sso, openidconnect, login, roles
Requires at least: 6.8
Tested up to: 7.1
Stable tag: 0.3.0-beta.1
Requires PHP: 8.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Log in to WordPress with a Hitobito account (MiData, jubla.db, …) and map Hitobito groups and roles onto WordPress roles.

== Description ==

AuthFlow Sync for Hitobito connects a WordPress site to a [Hitobito](https://hitobito.com) instance
using OpenID Connect, so members sign in with the account they already have. It goes
beyond plain single sign-on: a rule set decides which WordPress role somebody gets from
the Hitobito groups and role classes they hold, and that role is re-evaluated on every
login.

= What it does =

* **Login with Hitobito** — a button on the WordPress login form, or fully automatic SSO.
* **Role mapping** — match Hitobito group IDs and role classes (for example
  `Group::Pfadi::Einheitsleitung`) to WordPress roles. Comma-separated lists and `*`
  wildcards are supported. Every matching rule grants its role; the topmost matching
  rule sets the primary role. A rule mapped to "None" rejects the login.
* **Roles stay current** — a member who loses a function in Hitobito loses the matching
  WordPress role at their next login. If no rule matches any more, all WordPress roles
  are removed from the account and the login is refused.
* **Automatic configuration** — enter your Hitobito URL and the endpoints are discovered
  through `/.well-known/openid-configuration`. No hardcoded URLs, so it works with any
  instance, production or test.
* **Profile fields from Hitobito** — username, name, nickname, display name and email are
  filled from configurable format strings such as `{first_name} {last_name}`, and can be
  refreshed on every login or set only at account creation. Format strings also support
  fallbacks, so you can use another field if the first one is empty,
  e.g. {nickname}|{first_name} {last_name}.
* **Admin protection** — roles with admin rights are never assigned or removed by the role
  mapping, and users who hold one are never refused. The settings page shows such roles
  greyed out and refuses to save a rule to one.
* **Levelled logging** — off, one structured entry per login, or verbose for debugging
  OAuth traffic.

= Not affiliated with Hitobito =

AuthFlow Sync for Hitobito is an independent plugin by Pfadibewegung Schweiz. It is not made,
endorsed or supported by the Hitobito project, Puzzle ITC, or the organisations that
run Hitobito instances. "Hitobito" is used only to say which software it connects to.

= Relationship to OpenID Connect Generic =

This plugin is a fork of
[OpenID Connect Generic](https://github.com/oidc-wp/openid-connect-generic) by daggerhart
and contributors, and **this release is built on upstream version 3.13.0**.

= Status =

Version 0.x is a pre-release. It works, but the version number is deliberately below
1.0.0 while configuration, defaults and the settings UI are still being finished. Expect
settings to move before 1.0.0. Pin a specific version if you deploy it to production.

== External services ==

This plugin talks to Hitobito instances only. Nothing is sent anywhere until an
administrator configures it, and it never contacts the plugin authors.

= Your Hitobito instance (required) =

Hitobito is membership software that associations run on their own servers. The plugin
connects to the one instance whose URL the site administrator enters, for example MiData
(db.scout.ch, run by Pfadibewegung Schweiz) or jubla.db (db.jubla.ch, run by Jungwacht
Blauring Schweiz). Their test instances (pbs.puzzle.ch, jubla.puzzle.ch) are run by
Puzzle ITC. It is used to sign people in with their Hitobito account and to read the
groups and roles that decide their WordPress role.

What is sent, and when:

* **Auto-configure** (an administrator clicks it on the settings page): the site requests
  the instance's public `/.well-known/openid-configuration` document. No user data is sent.
* **Test Connection** (an administrator clicks it): the client ID, client secret and
  redirect URI are sent to the instance's authorization and token endpoints.
* **Each Hitobito login**: the visitor's browser is sent to the instance's login page with
  the client ID, requested scopes, redirect URI and a random state value. The site then
  sends the returned authorization code, the client ID and client secret to the token
  endpoint, and the access token to the userinfo endpoint. In return it receives the
  person's Hitobito ID, name, nickname, email address, groups and roles, which are stored
  in the WordPress user account.
* **Token verification**: the instance's public signing keys (JWKS) are downloaded and
  cached. No user data is sent.

Terms and privacy are those of the organisation running your instance, for example:

* MiData (Pfadibewegung Schweiz): [privacy policy](https://pfadi.swiss/de/verband/datenschutz/),
  [MiData data use](https://pfadi.swiss/media/files/36/datennutzung-midata-pbs_v10_de.pdf)
* jubla.db (Jungwacht Blauring Schweiz): [privacy policy](https://www.jubla.ch/footer/datenschutz)
* Test instances (Puzzle ITC): [privacy policy](https://www.puzzle.ch/datenschutz)
* Hitobito software: [hitobito.com privacy policy](https://hitobito.com/de/datenschutz)

= Hitobito instances (optional, Group Explorer) =

The Group Explorer on the Users tab shows which groups and role classes a Hitobito
instance offers, to help write role mappings. It only runs when an administrator clicks
"Explore Groups". The administrator's browser then requests the instance's public, read-only
`/api/group_types` endpoint (for the configured instance, or another one the administrator
picks in the explorer), without cookies or credentials. No site, user or Hitobito account
data is sent; the instance sees the request like any page the browser loads (IP address,
browser type). If the instance does not allow the request, the explorer shows the snapshot of
the structure bundled with the plugin instead, and nothing more is requested. The terms and
privacy policies are those of the organisation running the instance (see above).

== Frequently Asked Questions ==

= Which Hitobito instances are supported? =

Any of them. Endpoints are discovered from the instance you point the plugin at, so
MiData, jubla.db, a Puzzle test instance or a self-hosted deployment all work the same
way.

= Do I have to click "Auto-configure"? =

No. Choosing an instance and saving reads its endpoints. If the instance can't be reached
then, or the endpoints were never configured, Hitobito's standard endpoints of the selected
instance are used, so a fresh install only needs the Client ID and Client Secret. Endpoints
you configured yourself (advanced settings) are never replaced, except when you choose
another instance.

The instance can also be set in `wp-config.php`, with a key (`pbs_prod`, `pbs_test`,
`jubla_prod`, `jubla_test`) or a URL:

`define( 'AUTHFLOWSYNC_ENDPOINT_URL', 'pbs_prod' );`

More instances can be added with the `authflowsync_endpoint_url_base_map` and
`authflowsync_endpoint_url_field_choices` filters.

= Which redirect URI do I register with Hitobito? =

You do not have to work it out by hand: the exact URL for your site is shown at the
bottom of **Settings > AuthFlow Sync for Hitobito**, under "Redirect URI". Copy it from there, since
it already accounts for your settings.

It normally looks like this:

`https://example.com/wp-admin/admin-ajax.php?action=authflowsync-authorize`

Your Hitobito administrator needs this URL in advance, because it has to be registered
with the OAuth application that issues your Client ID and Client Secret.

= What happens to a user whose Hitobito roles change? =

Their WordPress roles are recalculated at their next login. Losing a role in Hitobito
removes the mapped WordPress role. If none of their Hitobito roles matches a rule any
more, all of their WordPress roles are removed and the login is refused. Roles with admin
rights (such as Administrator) are the exception: they are never removed, and a user who
holds one can always log in; only their other roles follow Hitobito.

= Can existing WordPress users be linked to Hitobito accounts? =

Yes. Enter the person's Hitobito ID on the **Users** tab and they will be recognised as
that WordPress account at their next login.

= What happens if multiple role mappings apply? =

The user gets all of the resulting roles; the topmost matching mapping sets the primary
role. If your mappings can give someone more than one role, we recommend also installing
the [Multiple Roles](https://wordpress.org/plugins/multiple-roles/) plugin by Christian
Neumann. WordPress itself only handles one role per user in its admin screens:

* The user list and profile page show only one of the roles, so you can't see what the
  person actually has.
* Saving the profile page sets the single role selected there and **removes all other
  roles**. This happens even if you only changed something unrelated, such as the email
  address.

The removed roles come back at the person's next Hitobito login, because roles are
re-evaluated every time. Until then they are missing, and that can lock someone out of
what they need. Multiple Roles shows all roles as checkboxes and keeps them when a profile
is saved.

If any one of the matching mappings resolves to the "None" role, the login is rejected,
even when other mappings would have granted a role.

= Does it send data anywhere else? =

The plugin communicates with the Hitobito instance you configure and with your own site.
If you use the integrated Group Explorer by selecting "Explore Groups", the administrator's
browser also reads the public group and role structure of a Hitobito instance. No other
service is contacted. See "External services" for what is sent and when.

== Screenshots ==

1. Configure the connection to your Hitobito instance.
2. It is possible to use the plugin with a custom Hitobito URL.
3. Map Hitobito groups and roles to WordPress roles and configure user field mappings.
4. Use the integrated Group Explorer to browse available groups and roles of your Hitobito
   instance.

== Changelog ==

= 0.3.0 =
* Author is now Pfadibewegung Schweiz, with a new plugin description. The Plugins screen has a **Settings** link to the plugin's settings page.
* **Rule targets "No role" and "Decline login".** "No role" gives the person an account without any WordPress role: they can log in but have no rights. "Decline login" (formerly "None", saved rules keep working) refuses the login and never creates an account. The dropdown groups its choices into Login, WordPress role and Not assignable (admin rights). Fresh installs start with one catch-all rule `*` / `*` → No role.
* Removing every role mapping and saving now really removes them; before, the stored rules were kept.
* People who cannot use the dashboard (no `read` capability, e.g. "No role") are no longer sent to wp-admin after logging in, where WordPress only says "Sorry, you are not allowed to access this page". They go back to the page they came from, or to the home page; whether or not "Redirect Back to Origin Page" is on.
* **Tiered role mapping warnings.** The warning above the settings now rates each rule by how many people it reaches (its `*` wildcards) and what the target role can do: danger (red), warning (yellow) or info (blue), worst first, with the fields coloured to match. Rules to "No role" or "Decline login" never warn; a specific rule to Editor does not either.
* **Admin protection replaces the role mapping bypass.** Roles with admin rights (any of `manage_options`, `promote_users`, `edit_users`, `create_users`, `delete_users`, `install_plugins`, `activate_plugins`, `edit_plugins`, `update_plugins`, `delete_plugins`, `install_themes`, `edit_themes`, `update_core`, `edit_files`, `unfiltered_upload`) are never assigned or removed by the role mapping, and users holding one are never refused; their other roles still follow Hitobito. The rule dropdown shows these roles greyed out, saving refuses rules to them, and such rules saved earlier are ignored at login. The **Role Mapping Bypass** list is removed: accounts on it are managed by the role mapping again after the update.
* **Security fix:** with "Create user if does not exist" on, people without a matching role mapping, or with a mapping to "None", were still created as subscribers and logged in. They are now refused, as the login flow describes; the reason is in the log.
* **Requires PHP 8.2**, like OpenID Connect Generic since 3.12.0.
* Security: an existing WordPress account is only linked when its email address or user name is exactly the one Hitobito sends, and an account that is already linked is never linked to another person (OpenID Connect Generic 3.11.6 and 3.11.7). Only affects sites with `AUTHFLOWSYNC_LINK_EXISTING_USERS` on.
* Fix: access tokens are refreshed again when they expire; the check never ran.
* Fix: logins keep working when the Hitobito instance's signing keys cannot be fetched for a moment.
* With the alternate redirect URI and WordPress in a subdirectory, the redirect URI now uses the site address instead of the WordPress address. The settings page shows the URI to register.
* Based on OpenID Connect Generic 3.13.0 (was 3.11.3). Security: the login state is bound to the browser that started the login and can be used once; authorization requests carry a nonce that is checked against the ID token; PKCE (S256) is sent with every login (new "Use PKCE" setting under advanced Connection settings, on by default).
* Logins started from a page rendered after headers were sent now go through the login page once, to set the browser cookie.
* From OpenID Connect Generic 3.13: new **Password Login** setting (Authorization tab) to require Hitobito for linked users or for chosen roles; new **WooCommerce Login** setting (Login button tab, shown when WooCommerce is active); logs are kept in their own database table; an expired Hitobito session says so on the login page instead of showing an error.
* `[authflowsync_login_button]` now shows the button only to visitors who are not logged in. Add `show_to="everyone"` to show it to everyone.
* New **Login button** settings tab (from wp-hitobito-auth): text, normal and hover colours (text, background, border, icon) and an optional icon from the media library, with a live preview. Default text is now "Login with Hitobito". The button also carries the `wp-element-button` class, so block themes such as Twenty Twenty-Five style it like their own buttons.
* Choosing a Hitobito instance now configures it on save, without "Auto-configure", and a selected instance without configured endpoints uses Hitobito's standard endpoints (ported from wp-hitobito-auth). New constant `AUTHFLOWSYNC_ENDPOINT_URL` preselects the instance.
* `[authflowsync_login_button]` and `[authflowsync_auth_url]` ignore the `endpoint_login`, `client_id`, `redirect_uri` and `scope` attributes: anyone allowed to write shortcodes could otherwise publish a login link to another identity provider. `button_text`, `redirect_to` and `acr_values` still work.
* Group Explorer updated to 1.1.0: it reads groups, roles, labels and permissions from the Hitobito instance's public `/api/group_types` and falls back to a bundled snapshot; it no longer contacts GitHub.
* Linking existing WordPress users by email (only possible with the `AUTHFLOWSYNC_LINK_EXISTING_USERS` constant) now requires a verified email, which Hitobito does not confirm: such logins are refused. Link accounts by Hitobito ID on the Users tab instead.
* Renamed to **AuthFlow Sync for Hitobito** (slug and text domain `authflowsync-hitobito`), as requested by the WordPress.org plugin review. The plugin is not affiliated with the Hitobito project.
* All internal names now use the `authflowsync` prefix: hooks (`authflowsync-…`), options, user meta, `AUTHFLOWSYNC_*` constants, AJAX actions and the shortcodes `[authflowsync_login_button]` and `[authflowsync_auth_url]`. Settings and user links from 0.2.x are not migrated.
* **Redirect URI changed** to `…/admin-ajax.php?action=authflowsync-authorize` (or `/authflowsync-authorize`). Register the new URL in your Hitobito OAuth application.
* "Requires at least" now names the major WordPress version (6.8).
* Every PHP file now refuses direct access.
* Admin scripts and styles are enqueued instead of printed inline.
* Admin notices only appear on the Plugins screen and the plugin's own settings page.
* Bundled firebase/php-jwt updated to 7.3.1.
* readme: new "External services" section (Hitobito instance, GitHub for the Group Explorer) and a note that the plugin is not affiliated with Hitobito.
* Group Explorer updated to 1.0.3 (now GPL-2.0-or-later).
* Role mappings: the settings page now says correctly that every matching row grants its role, and recommends the Multiple Roles plugin when users can get several roles.
* Shortcode output (`[authflowsync_auth_url]`, `[authflowsync_login_button]`) is escaped with `esc_url()`.

= 0.2.3 =
* Text domain changed to `hitobito-auth` and heredoc removed so the plugin passes the WordPress.org upload check.

= 0.2.2 =
* Set a separate Author URI so the plugin passes the WordPress.org upload check.

= 0.2.1 =
* **Redirect URI changed** to `…/admin-ajax.php?action=hitobito-auth-authorize` (or
  `/hitobito-auth-authorize` with the alternate redirect URI). Register the new URL in your
  Hitobito OAuth application before updating. The exact URL is shown at the bottom of
  **Settings > Hitobito Auth**.
* Shortcodes renamed to `[hitobito_login_button]` and `[hitobito_auth_url]`.
* Settings from 0.2.0 are not carried over; configure the plugin again after updating.

= 0.2.0 =
* First pre-release.
* Built on upstream OpenID Connect Generic 3.11.3.
* Login with Hitobito, as a login-form button or fully automatic SSO.
* Hitobito group and role-class mapping to WordPress roles, re-evaluated on every login.
* Multiple matching mappings grant every resulting role; a mapping to "Decline login"
  rejects the login, a mapping to "No role" gives an account without rights.
* Automatic configuration through `/.well-known/openid-configuration`.
* Tabbed settings (Connection, Users, Authorization, Logging) with a simple/advanced mode.
* Configurable profile field formats with pipe-separated fallbacks, and per-field control
  over whether they update on login.
* Admin protection: roles with admin rights are never assigned or removed by the mapping.
* Levelled logging: off, basic, verbose.
* Cryptographic ID token verification via the provider's JWKS endpoint.
* Integrated Group Explorer for browsing a Hitobito instance's groups and roles.
