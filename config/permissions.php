<?php
/*
 * Who may do what on the admin door (CakeDC/Auth RBAC). Rules are checked in order; the first
 * that matches decides. The public door doesn't run this at all.
 *
 * Roles: editor (drafts), publisher (also publishes and reverts), admin (also people, bots,
 * settings). Bots (agent API) are handled separately in phase 4.
 */

return [
    'CakeDC/Auth.permissions' => [
        // Logging in, out and the TOTP step: everyone.
        [
            'prefix' => false,
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => ['login', 'logout', 'verify'],
            'bypassAuth' => true,
        ],
        // Password reset by email (routes exist only when mail is configured). changePassword
        // is where the emailed link leads: signed out, it only works for the account whose
        // link was just validated in this session; signed in, only for one's own password.
        [
            'prefix' => false,
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => ['requestResetPassword', 'resetPassword', 'changePassword'],
            'bypassAuth' => true,
        ],
        // First-admin setup link (works only while there are no users).
        [
            'prefix' => 'Admin',
            'plugin' => false,
            'controller' => 'Setup',
            'action' => '*',
            'bypassAuth' => true,
        ],
        // The health check.
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Health',
            'action' => '*',
            'bypassAuth' => true,
        ],
        // The live site, as seen from the admin door.
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => ['Site', 'Media', 'SiteIcon', 'Contact', 'Payments'],
            'action' => '*',
            'bypassAuth' => true,
        ],
        // Own profile and password: every signed-in person.
        [
            'role' => ['editor', 'publisher', 'admin'],
            'prefix' => false,
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => ['profile', 'changePassword'],
        ],
        // Publishing and reverting: publishers and admins.
        [
            'role' => ['publisher', 'admin'],
            'prefix' => 'Admin',
            'controller' => 'Changesets',
            'action' => ['publish', 'revert'],
        ],
        [
            'role' => '*',
            'prefix' => 'Admin',
            'controller' => 'Changesets',
            'action' => ['publish', 'revert'],
            'allowed' => false,
        ],
        // Deleting the files of old media versions, and media nothing uses: admins.
        [
            'role' => 'admin',
            'prefix' => 'Admin',
            'controller' => 'Library',
            'action' => ['purge', 'delete'],
        ],
        [
            'role' => '*',
            'prefix' => 'Admin',
            'controller' => 'Library',
            'action' => ['purge', 'delete'],
            'allowed' => false,
        ],
        // Bots, settings, system information, payments, imports, people, the audit log and contact
        // form messages: admins.
        [
            'role' => 'admin',
            'prefix' => 'Admin',
            'controller' => ['Bots', 'Settings', 'System', 'Payments', 'Import', 'People', 'Audit', 'Messages'],
            'action' => '*',
        ],
        [
            'role' => '*',
            'prefix' => 'Admin',
            'controller' => ['Bots', 'Settings', 'System', 'Payments', 'Import', 'People', 'Audit', 'Messages'],
            'action' => '*',
            'allowed' => false,
        ],
        // Everything else in the admin: every signed-in person.
        [
            'role' => ['editor', 'publisher', 'admin'],
            'prefix' => 'Admin',
            'controller' => '*',
            'action' => '*',
        ],
    ],
];
