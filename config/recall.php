<?php

return [
    'audience_scopes' => [
        'registered'   => 'registered',
        'members_only' => 'members_only',
    ],
    'item_soft_max' => 25,
    'push_payload_types' => [
        'published' => 'recall',
        'withdrawn' => 'recall_withdrawn',
    ],
];
