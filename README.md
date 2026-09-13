# Wordpress Hitobito Login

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

    F -->|No mapping found| J{"'Update roles'<br>setting enabled?"}
    F -->|Mapped to 'None'| K["Deny — access denied<br>(mapped to None,<br>roles unchanged)"]
    F -->|Valid role| L{"'Update roles'<br>setting enabled?"}

    J -->|Yes| M["Strip all WP roles"] --> N["Deny — no matching mapping<br>(roles cleared)"]
    J -->|No| E

    L -->|Yes| O["Apply mapped role(s)"] --> P["Logged in"]
    L -->|No| E

    I --> P
    E --> P

    G --> Q["Login error"] --> A
    H --> Q
    K --> Q
    N --> Q
```

## Upgrade Notice ##

### 3.11.3 ###

SECURITY UPDATE: 3.11.x branch - Fixes authentication vulnerabilities including JWT signature bypass and SSRF protection. Update immediately and configure JWKS endpoint in settings.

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
