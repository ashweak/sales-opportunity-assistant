<?php

// Capability matrix (plan §11). "support" is a time-limited, owner-granted, read-only role.
return [
    'roles' => ['owner', 'manager', 'staff'],

    'capabilities' => [
        'view'           => ['owner', 'manager', 'staff', 'support'],
        'settings'       => ['owner'],               // business settings, users, billing, closure
        'team'           => ['owner'],
        'view_costs'     => ['owner', 'manager'],    // costs & contribution reports
        'catalog'        => ['owner', 'manager'],    // catalog, stock receipts, draft offers
        'draft_offers'   => ['owner', 'manager'],
        'publish'        => ['owner'],               // publish offers
        'margin_policy'  => ['owner'],
        'confirm_orders' => ['owner', 'manager'],    // confirm orders, verify payments
        'fulfil'         => ['owner', 'manager', 'staff'],
        'stock_correct'  => ['owner', 'manager'],    // corrections & returns (manager with reason)
        'export'         => ['owner'],
        'use_ai'         => ['owner', 'manager'],
    ],
];
