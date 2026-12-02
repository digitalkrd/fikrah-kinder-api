<?php

return [
    // Minimum total mark required in every subject for promotion.
    'passing_mark' => 50,
    // Default annual tuition for schools without a pricing override.
    'tuition_amount' => 2000000,
    'schools' => [
        11 => [
            'automatic_rollover' => true,
            'tuition_source' => 'department_school_class_prices',
            'progression' => 'next_higher_sort',
            // Each department's final stage, including both IT branches.
            'final_class_ids' => [58, 59, 57, 74, 69, 64, 75],
            // Stage 3 defaults to programming; each branch then stays in its own track.
            'promotion_overrides' => [62 => 63, 63 => 64, 76 => 75],
            'skip_inactive_students' => true,
            'exclude_retired_contexts' => true,
        ],
        4 => [
            'automatic_rollover' => true,
            'promotion_overrides' => [27 => 28, 89 => 19],
            'kindergarten_class_ids' => [87, 88, 89],
            'auto_promote_kindergarten' => true,
        ],
    ],
];
