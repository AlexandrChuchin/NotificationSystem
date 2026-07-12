<?php

return [
    'max_attempts' => (int) env('REPORT_MAX_ATTEMPTS', 3),

    'simulate_failure' => (bool) env('REPORT_SIMULATE_FAILURE', false),
];
