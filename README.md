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

    B -->|New user| C{"Role mapping<br>resolved?"}
    B -->|Existing user| D{"Role mapping<br>bypass set for<br>this user?"}

    D -->|Yes| E["Keep current<br>WP role(s)"]
    D -->|No| F{"Role mapping<br>resolved?"}

    C -->|No mapping found| G["Deny — creation blocked<br>(no matching mapping)"]
    C -->|Mapped to 'None'| H["Deny — access denied<br>(mapped to None)"]
    C -->|Valid role| I["Create WP user<br>with mapped role"]

    F -->|No mapping found| M["Strip all WP roles"] --> N["Deny — no matching mapping<br>(roles cleared)"]
    F -->|Mapped to 'None'| K["Deny — access denied<br>(mapped to None,<br>roles unchanged)"]
    F -->|Valid role| O["Apply mapped role(s)"] --> P["Logged in"]

    I --> P
    E --> P

    G --> Q["Login error"] --> A
    H --> Q
    K --> Q
    N --> Q
```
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
WordPress.org Plugin Check, the upstream fork invariants (`tools/upstream/upstream.sh doctor`
and `verify`) and a weekly check for new upstream releases. Pushing a tag `v<version>`
builds the zip, runs everything again, publishes a GitHub Release and (once enabled)
deploys to WordPress.org. Setup and details: [UPGRADING.md](UPGRADING.md#ci-github-actions).

Locally, with a dev `composer install`:
```bash
composer phpunit
composer phpstan
bash tools/upstream/upstream.sh doctor && bash tools/upstream/upstream.sh verify
```
`vendor/` is committed with the runtime dependencies only: run
`composer install --no-dev --optimize-autoloader` (or `git checkout -- vendor`) before committing.
