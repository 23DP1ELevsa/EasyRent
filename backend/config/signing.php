<?php

return [
    'mode' => env('EASYRENT_DEMO_MODE', false) === true ? 'demo' : 'off',
    'early_minutes' => max(0, min(120, (int) env('HANDOVER_EARLY_MINUTES', 30))),
];
