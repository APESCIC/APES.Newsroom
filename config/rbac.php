<?php

use App\Enums\Role;

return [

    /*
    |--------------------------------------------------------------------
    | Directory group to role mapping
    |--------------------------------------------------------------------
    |
    | Maps Cloudron directory group names (from the OIDC `groups` claim)
    | to application Role values. Keys match the claim values
    | case-insensitively. StaffReconciler also matches a CN RDN when a
    | full DN is present, so map keys can be bare CNs.
    |
    | Include the hyphenated test-directory CNs and the live Cloudron
    | dotted group names used on the directory.
    |
    */
    'directory_group_map' => [
        // Hyphenated CNs used by test directories and the test suite
        'newsroom-staff' => Role::Staff,
        'newsroom-admins' => Role::Admin,
        // Live Cloudron groups
        'newsroom.staff' => Role::Staff,
        'newsroom.admin' => Role::Admin,
    ],

    /*
    |--------------------------------------------------------------------
    | Staff / admin directory session lifetime
    |--------------------------------------------------------------------
    |
    | Maximum age of a Staff or Admin session after the last successful
    | OIDC groups check. After this, the next request signs them out so
    | they re-authenticate and their groups are checked again. Public
    | users are unaffected. Remember-me cannot extend past this limit.
    |
    */
    'staff_session_max_age_hours' => 24,

];
