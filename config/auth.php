<?php

/*
| Z35 (P8, penetration test): days a «Να με θυμάσαι» sign-in lasts. Laravel's default was 400 days, so one tick brought
| back for over a year what Z17a's session expiry ended (a browser left signed in on a shared office PC, a copied
| cookie). 30 (default): a school office's own PC; 0: no «Να με θυμάσαι» at all (the box is hidden). The owner's to change.
*/
$rememberDays = is_numeric(env('AUTH_REMEMBER_DAYS')) ? max(0, (int) env('AUTH_REMEMBER_DAYS')) : 30;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option controls the default authentication "guard" and password
    | reset options for your application. You may change these defaults
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | here which uses session storage and the Eloquent user provider.
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | Supported: "session", "token"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
            'remember' => max(1, $rememberDays) * 24 * 60,   // minutes (SessionGuard::setRememberDuration); Z35 (P8)
        ],

        'api' => [
            'driver' => 'token',
            'provider' => 'users',
            'hash' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | If you have multiple user tables or models you may configure multiple
    | sources which represent each model / table. These sources may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'remember-limited',   // Z36: Eloquent, and a «Να με θυμάσαι» token older than remember_days is refused
            'model' => App\Models\User::class,
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | You may specify multiple password reset configurations if you have more
    | than one user table or model in the application and you want to have
    | separate password reset settings based on the specific user types.
    |
    | The expire time is the number of minutes that the reset token should be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    */

    /*
    | Z17a (second security review): wrong passwords are also counted per user name (from any address) and per address
    | (for any user name) over `minutes`, besides the 5 a minute per user name + address (LoginController::MAX_ATTEMPTS). 0 turns one off.
    */
    'remember_days' => $rememberDays,   // Z35 (P8): 0 = no «Να με θυμάσαι» (LoginController, welcome.blade.php)

    'login_limits' => [
        // a number in .env, else the default (an empty «LOGIN_MAX_PER_USER=» must not read as 0, which is «off»)
        'per_user' => is_numeric(env('LOGIN_MAX_PER_USER')) ? (int) env('LOGIN_MAX_PER_USER') : 20,
        'per_ip' => is_numeric(env('LOGIN_MAX_PER_IP')) ? (int) env('LOGIN_MAX_PER_IP') : 50,
        'minutes' => is_numeric(env('LOGIN_LIMIT_MINUTES')) ? (int) env('LOGIN_LIMIT_MINUTES') : 15,
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_resets',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the amount of seconds before a password confirmation
    | times out and the user is prompted to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => 10800,

];
