<?php
/*
 * CakeDC/Users settings for Imprimatur. Merged over the plugin's defaults
 * (vendor/cakedc/users/config/users.php).
 *
 * People only: an Admin creates accounts, every login needs a TOTP code, and nothing here is
 * reachable from the public port (the plugin's middleware runs on the admin door only, see
 * Application::middleware()). Bots authenticate separately, with tokens, on the agent API.
 */

use RobThree\Auth\Providers\Qr\EndroidQrCodeProvider;

return [
    'Users' => [
        'table' => 'CakeDC/Users.Users',
        'controller' => 'CakeDC/Users.Users',
        // No self-registration, no social login, no terms page, no "remember me" cookie.
        'Registration' => ['active' => false],
        'Social' => ['login' => false],
        'Tos' => ['required' => false],
        'RememberMe' => ['active' => false],
        // Accounts are created by an Admin, so addresses aren't validated by email. Passwords can
        // be reset by email when SMTP_URL is set (config/routes.php); an Admin can always reset.
        'Email' => ['required' => false, 'validate' => false],
        'passwordMeter' => ['enabled' => true, 'requiredScore' => 3, 'pswMinLength' => 12],
        'Superuser' => ['allowedToChangePasswords' => true],
        'Profile' => ['viewOthers' => false],
        'AllowedRedirectHosts' => array_values(array_filter([
            parse_url((string)getenv('ADMIN_URL'), PHP_URL_HOST) ?: null,
            'localhost',
        ])),
    ],
    // Every login needs a code from an authenticator app; the first login shows the QR code.
    'OneTimePasswordAuthenticator' => [
        'login' => true,
        'issuer' => 'Imprimatur',
        // Rendered locally (endroid/qr-code); the secret never goes to an outside QR service.
        'qrcodeprovider' => new EndroidQrCodeProvider(),
    ],
    'OneTimeLogin' => ['enabled' => false],
    'Webauthn2fa' => ['enabled' => false],
    'Auth' => [
        'AuthenticationComponent' => [
            'load' => true,
            'loginRedirect' => '/admin',
            'requireIdentity' => false,
        ],
        // Session and the login form only. The plugin's defaults also accept an api_key query
        // parameter, a cookie, social logins and one-time tokens; none of that is wanted.
        'Authenticators' => [
            'Session' => [
                'className' => 'Authentication.Session',
                'skipTwoFactorVerify' => true,
                'sessionKey' => 'Auth',
            ],
            'Form' => [
                'className' => 'CakeDC/Auth.Form',
                'loginUrl' => '/admin/login',
                // Six wrong passwords within 15 minutes lock the account for 30 minutes (an
                // Admin can unlock it sooner in People). The lockout is per account, so it
                // also slows down guessing from many addresses.
                'identifier' => [
                    'className' => 'CakeDC/Users.PasswordLockout',
                    'fields' => ['username' => ['username', 'email'], 'password' => 'password'],
                    'resolver' => ['className' => 'Authentication.Orm', 'finder' => 'active'],
                    'lockoutHandler' => [
                        'className' => 'CakeDC\\Users\\Identifier\\PasswordLockout\\LockoutHandler',
                        'timeWindowInSeconds' => 15 * 60,
                        'lockoutTimeInSeconds' => 30 * 60,
                        'numberOfAttemptsFail' => 6,
                    ],
                ],
            ],
        ],
        'AuthorizationMiddleware' => [
            'unauthorizedHandler' => [
                'className' => 'CakeDC/Users.DefaultRedirect',
            ],
        ],
    ],
];
