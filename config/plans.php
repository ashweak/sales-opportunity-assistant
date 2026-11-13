<?php

// Test plans (plan §14). Hypotheses, not approved public prices. Limits block NEW usage only.
return [
    'starter' => ['label' => 'Starter', 'price' => 49900, 'products' => 200, 'users' => 2, 'active_offers' => 5, 'ai_drafts' => 50],
    'growth'  => ['label' => 'Growth', 'price' => 99900, 'products' => 1000, 'users' => 5, 'active_offers' => 20, 'ai_drafts' => 200],
    'pilot'   => ['label' => 'Pilot', 'price' => 0, 'products' => 200, 'users' => 3, 'active_offers' => 5, 'ai_drafts' => 50],
];
