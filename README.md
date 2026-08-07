# Wordpress Hitobito Login

This plugin allows to authenticate users against Hitobito.
This plugin is based on [OpenID Connect Generic Plugin for Wordpress](https://github.com/oidc-wp/openid-connect-generic).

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
