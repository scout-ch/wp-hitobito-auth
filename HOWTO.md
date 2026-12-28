# OpenID Connect Generic Client

License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

A simple client that provides SSO or opt-in authentication against a generic OAuth2 Server implementation.

## Description

This plugin allows to authenticate users against OpenID Connect OAuth2 API with Authorization Code Flow.
Once installed, it can be configured to automatically authenticate users (SSO), or provide a "Login with OpenID Connect"
button on the login form. After consent has been obtained, an existing user is automatically logged into WordPress, while 
new users are created in WordPress database.

Much of the documentation can be found on the Settings > OpenID Connect Generic dashboard page.

## Table of Contents

- [Installation](#installation)
    - [Composer](#composer)
- [Frequently Asked Questions](#frequently-asked-questions)
    - [What is the client's Redirect URI?](#what-is-the-clients-redirect-uri)
    - [Can I change the client's Redirect URI?](#can-i-change-the-clients-redirect-uri)
- [Configuration Environment Variables/Constants](#configuration-environment-variables-constants)
- [Hooks](#hooks)
    - [Filters](#filters)
        - [authflowsync-alter-request](#authflowsync-alter-request)
        - [authflowsync-login-button-text](#authflowsync-login-button-text)
        - [authflowsync-auth-url](#authflowsync-auth-url)
        - [authflowsync-user-login-test](#authflowsync-user-login-test)
        - [authflowsync-user-creation-test](#authflowsync-user-creation-test)
        - <del>[authflowsync-alter-user-claim](#authflowsync-alter-user-claim)</del>
        - [authflowsync-alter-user-data](#authflowsync-alter-user-data)
        - [authflowsync-settings-fields](#authflowsync-settings-fields)
    - [Actions](#actions)
        - [authflowsync-user-create](#authflowsync-user-create)
        - [authflowsync-user-update](#authflowsync-user-update)
        - [authflowsync-update-user-using-current-claim](#authflowsync-update-user-using-current-claim)
        - [authflowsync-redirect-user-back](#authflowsync-redirect-user-back)


## Installation

1. Upload to the `/wp-content/plugins/` directory
1. Activate the plugin
1. Visit Settings > OpenID Connect and configure to meet your needs

### Composer

[OpenID Connect Generic on packagist](https://packagist.org/packages/daggerhart/openid-connect-generic)

Installation:

`composer require daggerhart/openid-connect-generic`


## Frequently Asked Questions

### What is the client's Redirect URI?

Most OAuth2 servers should require a whitelist of redirect URIs for security purposes. The Redirect URI provided
by this client is like so:  `https://example.com/wp-admin/admin-ajax.php?action=authflowsync-authorize`

Replace `example.com` with your domain name and path to WordPress.

### Can I change the client's Redirect URI?

Some OAuth2 servers do not allow for a client redirect URI to contain a query string. The default URI provided by 
this module leverages WordPress's `admin-ajax.php` endpoint as an easy way to provide a route that does not include
HTML, but this will naturally involve a query string. Fortunately, this plugin provides a setting that will make use of 
an alternate redirect URI that does not include a query string.

On the settings page for this plugin (Dashboard > Settings > OpenID Connect Generic) there is a checkbox for 
**Alternate Redirect URI**. When checked, the plugin will use the Redirect URI 
`https://example.com/authflowsync-authorize`.

## Configuration Environment Variables/Constants

- Client ID: `AUTHFLOWSYNC_CLIENT_ID`
- Client Secret Key: `AUTHFLOWSYNC_CLIENT_SECRET`
- Login Endpoint URL: `AUTHFLOWSYNC_ENDPOINT_LOGIN_URL`
- Userinfo Endpoint URL: `AUTHFLOWSYNC_ENDPOINT_USERINFO_URL`
- Token Validation Endpoint URL: `AUTHFLOWSYNC_ENDPOINT_TOKEN_URL`
- End Session Endpoint URL: `AUTHFLOWSYNC_ENDPOINT_LOGOUT_URL`
- JWKS URI: `AUTHFLOWSYNC_ENDPOINT_JWKS_URL`
- Issuer: `AUTHFLOWSYNC_ISSUER`
- ACR Values: `AUTHFLOWSYNC_ACR_VALUES`
- OpenID scope: `AUTHFLOWSYNC_CLIENT_SCOPE` (space separated)
- OpenID login type: `AUTHFLOWSYNC_LOGIN_TYPE` ('button' or 'auto')
- WooCommerce login: `AUTHFLOWSYNC_WOOCOMMERCE_LOGIN` ('' to not add the button, 'start', 'end' or 'auto')
- Enforce privacy: `AUTHFLOWSYNC_ENFORCE_PRIVACY` (boolean)
- Create user if they do not exist: `AUTHFLOWSYNC_CREATE_IF_DOES_NOT_EXIST` (boolean)
- Link existing user: `AUTHFLOWSYNC_LINK_EXISTING_USERS` (boolean)
- Redirect user back to origin page: `AUTHFLOWSYNC_REDIRECT_USER_BACK` (boolean)
- Back-channel logout: `AUTHFLOWSYNC_BACKCHANNEL_LOGOUT` (boolean)
- Password login: `AUTHFLOWSYNC_PASSWORD_LOGIN` ('' for allowed for everyone, 'linked' or 'roles')
- Roles allowed to use a password: `AUTHFLOWSYNC_PASSWORD_LOGIN_ROLES` (array of role names, for example `array( 'subscriber', 'customer' )`, plus `'_no_role'` to allow users with no role)
- Login button text: `AUTHFLOWSYNC_LOGIN_BUTTON_TEXT` ('' for the default text)
- Login button icon: `AUTHFLOWSYNC_LOGIN_BUTTON_ICON` (URL of a PNG or SVG, or '' for no icon)
- Alternate redirect URI: `AUTHFLOWSYNC_ALTERNATE_REDIRECT_URI` (boolean; flush rewrite rules after changing it, by saving the Permalinks settings page)
- Username key: `AUTHFLOWSYNC_IDENTITY_KEY` (for example 'preferred_username', 'sub' or, for Microsoft Entra ID v1, 'unique_name')
- Identify with user name: `AUTHFLOWSYNC_IDENTIFY_WITH_USERNAME` (boolean)
- Email formatting: `AUTHFLOWSYNC_EMAIL_FORMAT` (for example '{email}')
- Nickname key: `AUTHFLOWSYNC_NICKNAME_KEY` (for example 'preferred_username' or 'name')
- Display name formatting: `AUTHFLOWSYNC_DISPLAYNAME_FORMAT` (for example '{given_name} {family_name}', or '' to use the nickname)
- JWKS cache time: `AUTHFLOWSYNC_JWKS_CACHE_TTL` (seconds, default 3600)
- HTTP request timeout: `AUTHFLOWSYNC_HTTP_REQUEST_TIMEOUT` (seconds, default 5)
- State time limit: `AUTHFLOWSYNC_STATE_TIME_LIMIT` (seconds, default 180)
- Refresh tokens: `AUTHFLOWSYNC_ENABLE_REFRESH_TOKEN` (boolean)

A setting set by one of these constants can't be changed on the settings page.

The settings page lists every constant, the values it takes, and which are set on your site, under **Help > Constants**
at the top right of the page.

To hide the "Import from Discovery Document" option on the settings page, for example when the endpoints are set by
constants, define `AUTHFLOWSYNC_HIDE_DISCOVERY_IMPORT` as `true`, or return `false` from the
`authflowsync-show-discovery-import` filter.

## Hooks

This plugin provides a number of hooks to allow for a significant amount of customization of the plugin operations from 
elsewhere in the WordPress system.

### Filters

Filters are WordPress hooks that are used to modify data. The first argument in a filter hook is always expected to be
returned at the end of the hook.

WordPress filters API - [`add_filter()`](https://developer.wordpress.org/reference/functions/add_filter/) and 
[`apply_filters()`](https://developer.wordpress.org/reference/functions/apply_filters/).

Most often you'll only need to use `add_filter()` to hook into this plugin's code.

#### `authflowsync-alter-request`

Hooks directly into client before requests are sent to the OpenID Server.

Provides 2 arguments: the request array being sent to the server, and the operation currently being executed by this 
plugin.

Possible operations:

- get-authentication-token
- refresh-token
- get-userinfo

```
add_filter('authflowsync-alter-request', function( $request, $operation ) {
    if ( $operation == 'get-authentication-token' ) {
        $request['some_key'] = 'modified value';
    }
    
    return $request;
}, 10, 2);
```

#### `authflowsync-login-button-text`

Modify the login button text. Default value is `__( 'Login with OpenID Connect' )`.

Provides 1 argument: the current login button text.

```
add_filter('authflowsync-login-button-text', function( $text ) {
    $text = __('Login to my super cool IDP server');
    
    return $text;
});
```

#### `authflowsync-auth-url`

Modify the authentication URL before presented to the user. This is the URL that will send the user to the IDP server 
for login.

Provides 1 argument: the plugin generated URL.

```
add_filter('authflowsync-auth-url', function( $url ) {
    // Add some custom data to the url.
    $url.= '&my_custom_data=123abc';
    return $url;
}); 
```

#### `authflowsync-user-login-test`

Determine whether or not the user should be logged into WordPress.

Provides 2 arguments: the boolean result of the test (default `TRUE`), and the `$user_claim` array from the server.

```
add_filter('authflowsync-user-login-test', function( $result, $user_claim ) {
    // Don't let Terry login.
    if ( $user_claim['email'] == 'terry@example.com' ) {
        $result = FALSE;
    }
    
    return $result;
}, 10, 2);
```

#### `authflowsync-user-creation-test`

Determine whether or not the user should be created. This filter is called when a new user is trying to login and they
do not currently exist within WordPress.

Provides 2 arguments: the boolean result of the test (default `TRUE`), and the `$user_claim` array from the server.

```
add_filter('authflowsync-user-creation-test', function( $result, $user_claim ) {
    // Don't let anyone from example.com create an account.
    $email_array = explode( '@', $user_claim['email'] );
    if ( $email_array[1] == 'example.com' ) {
        $result = FALSE;
    }
    
    return $result;
}, 10, 2) 
```

#### <del>`authflowsync-alter-user-claim`</del>

Modify the `$user_claim` before the plugin builds the `$user_data` array for new user created.

**Deprecated** - This filter is not very useful due to some changes that were added later. Recommend not using this 
filter, and using the `authflowsync-alter-user-data` filter instead. Practically, you can only change the 
user's `first_name` and `last_name` values with this filter, but you could easily do that in 
`authflowsync-alter-user-data` as well. 

Provides 1 argument: the `$user_claim` from the server.

```
// Not a great example because the hook isn't very useful.
add_filter('authflowsync-alter-user-claim', function( $user_claim ) {
    // Use the beginning of the user's email address as the user's first name. 
    if ( empty( $user_claim['given_name'] ) ) {
        $email_array = explode( '@', $user_claim['email'] );
        $user_claim['given_name'] = $email_array[0];
    }
    
    return $user_claim;
});
```

#### `authflowsync-alter-user-data`

Modify a new user's data immediately before the user is created.

Provides 2 arguments: the `$user_data` array that will be sent to `wp_insert_user()`, and the `$user_claim` from the 
server.

```
add_filter('authflowsync-alter-user-data', function( $user_data, $user_claim ) {
    // Don't register any user with their real email address. Create a fake internal address.
    if ( !empty( $user_data['user_email'] ) ) {
        $email_array = explode( '@', $user_data['user_email'] );
        $email_array[1] = 'my-fake-domain.co';
        $user_data['user_email'] = implode( '@', $email_array );
    }
    
    return $user_data;
}, 10, 2);
```

#### `authflowsync-settings-fields`

For extending the plugin with a new setting field (found on Dashboard > Settings > OpenID Connect Generic) that the site 
administrator can modify. Also useful to alter the existing settings fields.

See `/includes/authflowsync-settings-page.php` for how fields are constructed.

New settings fields will be automatically saved into the wp_option for this plugin's settings, and will be available in 
the `\AuthFlowSync_Oidc_Option_Settings` object this plugin uses. 

**Note:** It can be difficult to get a copy of the settings from within other hooks. The easiest way to make use of 
settings in your custom hooks is to call 
`$settings = get_option('authflowsync_settings', array());`.

Provides 1 argument: the existing fields array.

```
add_filter('authflowsync-settings-fields', function( $fields ) {

    // Modify an existing field's title.
    $fields['endpoint_userinfo']['title'] = __('User information endpoint url');
    
    // Add a new field that is a simple checkbox.
    $fields['block_terry'] = array(
        'title' => __('Block Terry'),
        'description' => __('Prevent Terry from logging in'),
        'type' => 'checkbox',
        'section' => 'authorization_settings',
    );
    
    // A select field that provides options.
    
    $fields['deal_with_terry'] = array(
        'title' => __('Manage Terry'),
        'description' => __('How to deal with Terry when he tries to log in.'),
        'type' => 'select',
        'options' => array(
            'allow' => __('Allow login'),
            'block' => __('Block'),
            'redirect' => __('Redirect'),
        ),
        'section' => 'authorization_settings',
    );
    
    return $fields;
});
```
"Sections" are where your setting appears on the admin settings page. Keys for settings sections:

- client_settings
- user_settings
- authorization_settings
- log_settings

Field types:

- text
- checkbox
- select (requires an array of "options")

### Actions

WordPress actions are generic events that other plugins can react to.

Actions API: [`add_action`](https://developer.wordpress.org/reference/functions/add_action/) and [`do_actions`](https://developer.wordpress.org/reference/functions/do_action/)

You'll probably only ever want to use `add_action` when hooking into this plugin.

#### `authflowsync-user-create`

React to a new user being created by this plugin.

Provides 2 arguments: the `\WP_User` object that was created, and the `$user_claim` from the IDP server.

``` 
add_action('authflowsync-user-create', function( $user, $user_claim ) {
    // Send the user an email when their account is first created.
    wp_mail( 
        $user->user_email,
        __('Welcome to my web zone'),
        "Hi {$user->first_name},\n\nYour account has been created at my cool website.\n\n Enjoy!"
    ); 
}, 10, 2);
``` 

#### `authflowsync-user-update`

React to the user being updated after login. This is the event that happens when a user logins and they already exist as 
a user in WordPress, as opposed to a new WordPress user being created.

Provides 1 argument: the user's WordPress user ID.

``` 
add_action('authflowsync-user-update', function( $uid ) {
    // Keep track of the number of times the user has logged into the site.
    $login_count = get_user_meta( $uid, 'my-user-login-count', TRUE);
    $login_count += 1;
    add_user_meta( $uid, 'my-user-login-count', $login_count, TRUE);
});
```

#### `authflowsync-update-user-using-current-claim`

React to an existing user logging in (after authentication and authorization).

Provides 2 arguments: the `WP_User` object, and the `$user_claim` provided by the IDP server.

```
add_action('authflowsync-update-user-using-current-claim', function( $user, $user_claim) {
    // Based on some data in the user_claim, modify the user.
    if ( !empty( $user_claim['wp_user_role'] ) ) {
        if ( $user_claim['wp_user_role'] == 'should-be-editor' ) {
            $user->set_role( 'editor' );
        }
    }
}, 10, 2); 
```

#### `authflowsync-redirect-user-back`

React to a user being redirected after a successful login. This hook is the last hook that will fire when a user logs 
in. It will only fire if the plugin setting "Redirect Back to Origin Page" is enabled at Dashboard > Settings > 
OpenID Connect Generic. It will fire for both new and existing users.

Provides 2 arguments: the url where the user will be redirected, and the `WP_User` object.

```
add_action('authflowsync-redirect-user-back', function( $redirect_url, $user ) {
    // Take over the redirection complete. Send users somewhere special based on their capabilities.
    if ( $user->has_cap( 'edit_users' ) ) {
        wp_redirect( admin_url( 'users.php' ) );
        exit();
    }
}, 10, 2); 
```

### User Meta Data

This plugin stores meta data about the user for both practical and debugging purposes.

Since v3.10.4 the meta is prefixed with the blog database prefix, for example `wp_2_authflowsync-subject-identity`.

* `[[BLOG_DB_PREFIX]]authflowsync-subject-identity` - The identity of the user provided by the IDP server.
* `[[BLOG_DB_PREFIX]]authflowsync-last-id-token-claim` - The user's most recent `id_token` claim, decoded and stored as an array.
* `[[BLOG_DB_PREFIX]]authflowsync-last-user-claim` - The user's most recent `user_claim`, stored as an array.
* `[[BLOG_DB_PREFIX]]authflowsync-last-token-response` - The user's most recent `token_response`, stored as an array.
