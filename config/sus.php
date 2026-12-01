<?php

return [
    // The usability questionnaire at /sus. Set SUS_OPEN=false once the study has its answers.
    'open' => (bool) env('SUS_OPEN', true),

    // Shown in the notice. The last two are left out of it until they are set.
    'study' => env('SUS_STUDY', 'resiTrack: A Web- and Mobile-Based Resident Profiling System for Data-Driven Decision-Making and Equitable Distribution of Social Services Across Barangays'),
    'researchers' => env('SUS_RESEARCHERS'), // for example: BS Information Technology students of (school)
    'contact' => env('SUS_CONTACT_EMAIL'),
];
