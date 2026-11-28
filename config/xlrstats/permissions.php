<?php
/**
 * Dashboard access control (replaces the CakePHP 2 ACL tables acos/aros/aros_acos).
 *
 * - The "Super Admin" group (id 1) may access every dashboard controller.
 * - Other groups listed below may access only the listed dashboard controllers, and (for the
 *   groups configured in globals.advanced.serverGroupAdmins) only for server groups they belong to.
 * - Every other group has no dashboard access.
 *
 * These are the same permissions that shipped in the original xlrstats.sql ACL seed data.
 */
return ['permissions' => [
    'superAdminGroupId' => 1,
    'dashboard' => [
        'Admin' => ['Servers', 'ServerOptions', 'AppUsers', 'Dashboard', 'Home'],
    ],
]];
