<?php

/* Letterhead on documents sent outside the company (RFQs), and who RFQ emails come from. */
return [
    'name' => 'Apollo Solar Ventures Inc.',
    'address' => '1864 District 4A, Brgy. Marauoy, Lipa City, Batangas 4217',
    'phones' => '0905 339 9288 | (043) 223 1359',
    'email' => 'admin@apollosolarventures.com',

    /* The Gmail account that was connected with: php artisan asvi:google-login --gmail */
    'rfq_from' => env('RFQ_FROM_ADDRESS', 'admin@apollosolarventures.com'),

    /* While trying things out: every RFQ email goes to this address instead of the supplier. */
    'rfq_test_recipient' => env('RFQ_TEST_RECIPIENT'),
];
