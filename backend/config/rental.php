<?php

return [
    'hold_minutes' => max(1, (int) env('RENTAL_HOLD_MINUTES', 15)),
    'unpaid_per_vehicle_hour' => 3,
    'no_show_minutes' => max(1, min(1440, (int) env('RENTAL_NO_SHOW_MINUTES', 30))),
    'no_show_percent' => max(0, min(100, (int) env('RENTAL_NO_SHOW_PERCENT', 50))),
];
