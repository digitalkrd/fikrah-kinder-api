<?php

return [
    // Minimum total mark required in every subject for promotion.
    'passing_mark' => 50,
    // Temporary fixed annual tuition; no department/class price lookup.
    'tuition_amount' => 2000000,
    'schools' => [
        4 => [
            'promotion_overrides' => [27 => 28, 89 => 19],
            'kindergarten_class_ids' => [87, 88, 89],
            'auto_promote_kindergarten' => true,
        ],
    ],
];
