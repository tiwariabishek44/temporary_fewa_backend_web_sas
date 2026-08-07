<?php

// The version floors USED to live here — a hand-maintained third copy alongside
// the app's `sdui_manifest.dart` and this repo's `resources/sdui/manifest.json`.
// Three copies across two languages is how the manifest drifted: someone improved
// the PHP copy with a `surface_type` field the Dart generator never emitted, and
// it could no longer be regenerated from its source.
//
// `SduiVersionGate` now reads them from the imported manifest. One artifact, one
// direction, two consumers (the superadmin picker, and the composer/gate).
//
// `sdui.widgets.*` / `sdui.nav.*` remain honoured as a TEST-ONLY override, so a
// test can simulate an old client without importing a doctored manifest. Do not
// set them in production config.
return [
    // Where a blocked app is sent to update. Null until the store listing is
    // configured; the app falls back to its own bundled store link.
    'store_url' => env('SDUI_STORE_URL'),
];
