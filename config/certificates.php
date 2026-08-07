<?php

return [
    'renderer' => [
        'driver' => env('CERTIFICATE_RENDERER_DRIVER', env('APP_ENV') === 'testing' ? 'fake' : 'snappy'),
        'snappy' => [
            'device_scale_factor' => (int) env('CERTIFICATE_RENDER_SCALE', 2),
        ],
    ],
];
