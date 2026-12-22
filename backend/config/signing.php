<?php

return [
    'mode' => env('DOCUMENT_SIGNING_MODE', 'off'),
    'early_minutes' => max(0, min(120, (int) env('HANDOVER_EARLY_MINUTES', 30))),
];
