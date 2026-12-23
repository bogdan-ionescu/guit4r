<?php

return [
    'last_seen_interval_seconds' => filter_var(
        env('LAST_SEEN_UPDATE_INTERVAL_SECONDS', 1),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    ) ?: 1,
];
