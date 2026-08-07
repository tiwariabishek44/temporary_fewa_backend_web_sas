<?php

return [
    '403' => [
        'title' => 'Permission denied',
        'description' => 'You do not have access to this area.',
        'cta' => 'Back to dashboard',
    ],
    // Emitted by CheckModuleEnabled when a tenant does not have the module.
    // Deliberately free of internal vocabulary ("not installed", module keys):
    // this string reaches end users in the mobile app, so it explains the
    // situation and who to ask, rather than naming a database state.
    'module_unavailable' => 'This feature is not available for your organization. Please contact your administrator if you think it should be.',
    'request_id' => 'Request ID: :id',
];
