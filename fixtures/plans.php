<?php
// fixtures/plans.php: Simplified 2-tier model: General (automatic Basic access on signup) + Premium (scheduled/recurring contracts).
return [
    'general' => [
        'name' => 'General (Included)', 'price' => 'Automatic on signup · pay per job', 'tag' => 'No plan to select — included for every account', 'icon' => 'lightning-charge-fill',
        'points' => [
            'Automatically enabled when you sign up (no Basic plan selection needed)',
            'Post individual jobs anytime across live services',
            'Receive competitive bids within 10–30 minutes based on job value',
            'Compare offers, check ratings, and pick your preferred provider',
            'Track progress, review before/after photos, and release payment securely',
        ],
        'freq' => ['On demand'],
    ],
    'premium' => [
        'name' => 'Premium', 'price' => 'Scheduled & recurring contracts', 'tag' => 'Hands-free seasonal & monthly care', 'icon' => 'arrow-repeat',
        'points' => [
            'Snow Removal: 2-month, 3-month, or Full Winter season contracts',
            'Business properties welcome under Premium (group homes, apartments, gas stations, strip malls, restaurants, motels & more)',
            'Mobile Mechanic: Once-a-month or twice-a-month scheduled vehicle maintenance',
            'Mobile Car Wash: Once-a-month or twice-a-month recurring car wash',
            'No need to re-post jobs every time it snows or maintenance is due',
        ],
        'freq' => ['2-month', '3-month', 'Full winter', 'Once / Twice monthly'],
    ],
];
