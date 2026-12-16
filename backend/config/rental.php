<?php

return [
    'hold_minutes' => max(1, (int) env('RENTAL_HOLD_MINUTES', 15)),
    'unpaid_per_vehicle_hour' => 3,
];
