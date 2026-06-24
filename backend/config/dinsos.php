<?php

return [

    /*
    |--------------------------------------------------------------------------
    | PII Pepper
    |--------------------------------------------------------------------------
    |
    | Secret string mixed into the deterministic HMAC-SHA256 used to build
    | the nik_hash lookup column. Must stay stable for the lifetime of the
    | data; rotating it invalidates every existing nik_hash.
    |
    */

    'pii_pepper' => env('DINSOS_PII_PEPPER'),

];
