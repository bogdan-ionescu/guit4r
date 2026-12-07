<?php

return [
    'voting_minutes' => filter_var(
        env('BATTLE_VOTING_MINUTES', 10_080),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    ) ?: 10_080,
];
