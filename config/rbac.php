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

];
