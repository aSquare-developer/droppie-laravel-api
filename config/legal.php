<?php

/*
|--------------------------------------------------------------------------
| Legal pages (Terms of Use, Privacy Policy)
|--------------------------------------------------------------------------
|
| The operator's details shown on /terms and /privacy. They come only from the
| environment and are never filled in by the code. In production both pages answer
| 404, and their links are hidden, until the required values (name, contact email,
| effective date) are set; see App\Support\LegalPages.
|
*/

return [

    // Required: the person or company that operates Droppie.
    'operator_name' => env('LEGAL_OPERATOR_NAME'),

    // Optional: the business registry code; the line is left out when empty.
    'registry_code' => env('LEGAL_REGISTRY_CODE'),

    // Optional: the postal address; the line is left out when empty.
    'address' => env('LEGAL_ADDRESS'),

    // Required: where users write about their account, their data and deletion.
    'contact_email' => env('LEGAL_CONTACT_EMAIL'),

    // Required: the date the current texts take effect, as YYYY-MM-DD.
    'effective_date' => env('LEGAL_EFFECTIVE_DATE'),

];
