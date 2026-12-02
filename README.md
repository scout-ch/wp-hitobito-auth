# Wordpress Hitobito Login

> **About this repository:** this is the
> [Codeberg version](https://codeberg.org/pfadilaupen/wordpress-hitobito-login) of the
> plugin with its CI/CD ported from Forgejo Actions to GitHub Actions (see [Checks, CI and releases](#checks-ci-and-releases)), plus
> the login button styling (colours, hover colours, icon, live preview) and the Hitobito
> instance preselection from [wp-hitobito-auth](https://github.com/scout-ch/wp-hitobito-auth).

This plugin allows to authenticate users against Hitobito.
This plugin is based on [OpenID Connect Generic Plugin for Wordpress](https://github.com/oidc-wp/openid-connect-generic).

## Login & Role Mapping Flow

```mermaid
flowchart TD
    A["Login button"] --> B["Login via OpenID<br>(generic OpenID Connect flow —<br>authenticate, look up or create WP user)"]

    B --> R["Clean up the rules:<br>ignore rules to roles with<br>admin rights or to unknown roles"]

    R -->|New user| C{"Role mapping<br>resolved?"}
    R -->|Existing user| F{"Role mapping<br>resolved?"}

    C -->|No mapping found| G["Deny — creation blocked<br>(no matching mapping)"]
    C -->|Mapped to 'Decline login'| H["Deny — access denied<br>(no account created)"]
    C -->|Mapped to a role<br>or 'No role'| I["Create WP user with the<br>mapped role(s) — none for 'No role'"]

    F -->|No mapping found| M["Strip all WP roles<br>except roles with admin rights"] --> X1{"User keeps a role<br>with admin rights?"}
    X1 -->|No| N["Deny — no matching mapping<br>(roles cleared)"]
    X1 -->|Yes| P

    F -->|Mapped to 'Decline login'| X2{"User has a role<br>with admin rights?"}
    X2 -->|No| K["Deny — access denied<br>(roles unchanged)"]
    X2 -->|Yes| E["Keep current<br>WP role(s)"]

    F -->|Mapped to a role<br>or 'No role'| O["Apply mapped role(s) — none for 'No role' —<br>keep roles with admin rights"] --> P["Logged in"]

    I --> P
    E --> P

    G --> Q["Login error"] --> A
    H --> Q
    K --> Q
    N --> Q
```

Rule targets besides WordPress roles: **No role** gives an account without any role (the
person can log in but has no rights); **Decline login** refuses the login and never
creates an account. If several rules match, Decline login wins, and a real role wins
over No role. Fresh installs start with one rule, `*` / `*` → No role.
After logging in, someone without access to the dashboard (no `read` capability, e.g. No
role) is sent back to the page they came from, or the home page, instead of to wp-admin.

A role has **admin rights** when it holds one of the capabilities in
`AuthFlowSync_Role_Guard::PRIVILEGED_CAPABILITIES` (`includes/hitobito-role-guard.php`):
`manage_options`, `promote_users`, `edit_users`, `create_users`, `delete_users`,
`install_plugins`, `activate_plugins`, `edit_plugins`, `update_plugins`, `delete_plugins`,
`install_themes`, `edit_themes`, `update_core`, `edit_files`, `unfiltered_upload`.
The role mapping never assigns such a role and never removes one; the settings page shows
them greyed out and refuses to save a rule to one. On multisite, super admins are not
touched at all.
# Devcontainer
For the first use you have to setup the container. This may take a while.
```bash
docker compose up -d
docker compose exec app /bin/sh
# Enter this in the docker shell:
bash .devcontainer/setup.sh
```

If the container is running you can access the Wordpress instance here: [http://localhost:8080/](http://localhost:8080/wp-login.php)  
Use the following credentials to login:  
User: _admin_  
Password: _password_

# Checks, CI and releases
CI runs on GitHub Actions (`.github/workflows/ci-*.yml`): PHPUnit, PHPStan,
phpcs (WordPress Coding Standards), WordPress.org Plugin Check, the upstream fork invariants (`tools/upstream/upstream.sh doctor`
and `verify`) and a weekly check for new upstream releases. Pushing a tag `v<version>`
builds the zip, runs everything again, publishes a GitHub Release and (once enabled)
deploys to WordPress.org. Setup and details: [UPGRADING.md](UPGRADING.md#ci-github-actions).

Locally, with a dev `composer install`:
```bash
composer phpunit
composer phpstan
composer lint        # phpcs; `composer lint-fix` runs phpcbf
bash tools/upstream/upstream.sh doctor && bash tools/upstream/upstream.sh verify
```
`vendor/` is committed with the runtime dependencies only: run
`composer install --no-dev --optimize-autoloader` (or `git checkout -- vendor`) before committing.
