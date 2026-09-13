=== Hitobito Auth ===
Contributors: pfadilaupen
Tags: hitobito, midata, sso, openidconnect, oauth2, authentication, login, roles
Requires at least: 6.8.3
Tested up to: 7.1
Stable tag: 0.1.6
Requires PHP: 7.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Log in to WordPress with a Hitobito account (MiData, jubla.db, …) and map Hitobito groups and roles onto WordPress roles.

== Description ==

Hitobito Auth connects a WordPress site to a [Hitobito](https://hitobito.com) instance
using OpenID Connect, so members sign in with the account they already have. It goes
beyond plain single sign-on: a rule set decides which WordPress role somebody gets from
the Hitobito groups and role classes they hold, and that role is re-evaluated on every
login.

= What it does =

* **Login with Hitobito** — a button on the WordPress login form, or fully automatic SSO.
* **Role mapping** — match Hitobito group IDs and role classes (for example
  `Group::Pfadi::Einheitsleitung`) to WordPress roles. Comma-separated lists and `*`
  wildcards are supported; the first matching rule wins.
* **Roles stay current** — a member who loses a function in Hitobito loses the matching
  WordPress role at their next login. If no rule matches, the account keeps working but
  without mapped roles.
* **Automatic configuration** — enter your Hitobito URL and the endpoints are discovered
  through `/.well-known/openid-configuration`. No hardcoded URLs, so it works with any
  instance, production or test.
* **Profile fields from Hitobito** — username, name, nickname, display name and email are
  filled from configurable format strings such as `{first_name} {last_name}`, and can be
  refreshed on every login or set only at account creation. Format strings also support
  fallbacks, so you can use another field if the first one is empty,
  e.g. {nickname}|{first_name} {last_name}.
* **Role mapping bypass** — nominate accounts (site admins, service users) that are never
  touched by automatic role mapping.
* **Levelled logging** — off, one structured entry per login, or verbose for debugging
  OAuth traffic.

= Security =

ID tokens are cryptographically verified against the identity provider's JWKS endpoint,
which auto-configuration fills in. Verification is what stops a forged token being
accepted, so leaving the JWKS endpoint empty is not recommended; the plugin warns in the
admin area when it is missing.

= Relationship to OpenID Connect Generic =

This plugin is a fork of
[OpenID Connect Generic](https://github.com/oidc-wp/openid-connect-generic) by daggerhart
and contributors, and **this release is built on upstream version 3.11.3**.

Upstream's files are kept in place and Hitobito behaviour is layered on top as
subclasses, so upstream releases can be merged in rather than re-implemented. Upstream's
own settings and filters remain available. The upstream version this release tracks is
recorded in `tools/upstream/UPSTREAM_VERSION`; see `UPGRADING.md` for how syncing works.

= Status =

Version 0.1.0 is a pre-release. It works, but the version number is deliberately below
1.0.0 while configuration, defaults and the settings UI are still being finished. Expect
settings to move before 1.0.0. Pin a specific version if you deploy it to production.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the release archive
   through **Plugins > Add New > Upload Plugin**.
2. Activate it through the **Plugins** menu.
3. Go to **Settings > OpenID Connect Generic**.
4. On the **Connection** tab, enter your Hitobito URL and press **Auto-configure** to
   discover the endpoints, then fill in the Client ID and Client Secret issued by your
   Hitobito administrator.
5. On the **Authorization** tab, define the role mappings.

Install the official release archive rather than a source checkout: the archive ships the
libraries needed to verify login tokens. If you do install from source, run
`composer install --no-dev --optimize-autoloader` in the plugin directory.

= Redirect URI =

Register this URL with your Hitobito application:

`https://example.com/wp-admin/admin-ajax.php?action=openid-connect-authorize`

== Frequently Asked Questions ==

= Which Hitobito instances are supported? =

Any of them. Endpoints are discovered from the instance you point the plugin at, so
MiData, jubla.db, a Puzzle test instance or a self-hosted deployment all work the same
way.

= What happens to a user whose Hitobito roles change? =

Their WordPress roles are recalculated at their next login. Losing a function in Hitobito
removes the mapped WordPress role. Accounts listed under **Role Mapping Bypass** are left
alone.

= Can existing WordPress users be linked to Hitobito accounts? =

Yes. Enter the person's Hitobito ID on the **Users** tab and they will be recognised as
that WordPress account at their next login.

= Does it send data anywhere else? =

The plugin communicates with the Hitobito instance you configure and with your own site.
If you use the integrated Role Explorer by selecting "Explore Groups", the plugin also
retrieves files from GitHub that are required for the Role Explorer. GitHub is only
contacted when this feature is used.

== Screenshots ==

1. Configure the connection to your Hitobito instance.
2. It is possible to use the plugin with a custom Hitobito URL.
3. Map Hitobito groups and roles to WordPress roles and configure user field mappings.
4. Use the integrated Group Explorer to browse available groups and roles of you Hitobito
   instance.

== Changelog ==

= 0.1.0 =
* First numbered pre-release of the Hitobito fork.
* Built on upstream OpenID Connect Generic 3.11.3.
* Hitobito group and role-class mapping to WordPress roles, re-evaluated on every login.
* OpenID Connect auto-configuration through `/.well-known/openid-configuration`.
* Tabbed settings (Connection, Users, Authorization, Logging) with a simple/advanced mode.
* Configurable user profile field formats, with per-field control over updating on login.
* Role mapping bypass for privileged accounts.
* Levelled logging: off, basic, verbose.
* Cryptographic ID token verification via the provider's JWKS endpoint.
