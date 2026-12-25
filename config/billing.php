<?php

/*
 * Payments stay switched off, and everything is free to use, until the keys of Stripe or Razorpay are set.
 * The limits below are a first proposal: change them here. The prices are only text for our pages; what is
 * charged is the price made in Stripe and the plan made in Razorpay.
 */
return [
    'trial_months' => 3,

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'base' => env('STRIPE_BASE', 'https://api.stripe.com/v1'),
    ],
    'razorpay' => [
        'key' => env('RAZORPAY_KEY'),
        'secret' => env('RAZORPAY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'base' => env('RAZORPAY_BASE', 'https://api.razorpay.com/v1'),
    ],

    // pages: texts the AI may write in a calendar month. Shown prices are per month.
    'plans' => [
        'starter' => ['name' => 'Starter', 'pages' => 100, 'members' => 3, 'sites' => 1,
            'usd' => env('PLAN_STARTER_USD'), 'inr' => env('PLAN_STARTER_INR'), 'stripe' => env('PLAN_STARTER_STRIPE'), 'razorpay' => env('PLAN_STARTER_RAZORPAY')],
        'growth' => ['name' => 'Growth', 'pages' => 1000, 'members' => 10, 'sites' => 3,
            'usd' => env('PLAN_GROWTH_USD'), 'inr' => env('PLAN_GROWTH_INR'), 'stripe' => env('PLAN_GROWTH_STRIPE'), 'razorpay' => env('PLAN_GROWTH_RAZORPAY')],
        'scale' => ['name' => 'Scale', 'pages' => 10000, 'members' => 50, 'sites' => 20,
            'usd' => env('PLAN_SCALE_USD'), 'inr' => env('PLAN_SCALE_INR'), 'stripe' => env('PLAN_SCALE_STRIPE'), 'razorpay' => env('PLAN_SCALE_RAZORPAY')],
    ],
];
