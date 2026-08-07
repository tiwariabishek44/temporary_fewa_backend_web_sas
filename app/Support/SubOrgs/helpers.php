<?php

use App\Support\SubOrgs\SubOrgContext;

if (! function_exists('current_sub_org')) {
    function current_sub_org(): ?\App\Models\SubOrg
    {
        return SubOrgContext::get();
    }
}
