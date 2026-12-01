<?php

return [
    // The usability questionnaire at /sus. Set SUS_OPEN=false once the study has its answers.
    'open' => (bool) env('SUS_OPEN', true),

    // Shown in the notice, so the address is public. Each can be changed on the host without a new version.
    'study' => env('SUS_STUDY', 'resiTrack: A Web- and Mobile-Based Resident Profiling System for Data-Driven Decision-Making and Equitable Distribution of Social Services Across Barangays'),
    'researchers' => env('SUS_RESEARCHERS', 'BS Information Technology students of the University of Science and Technology of Southern Philippines (USTP), Cagayan de Oro City'),
    'contact' => env('SUS_CONTACT_EMAIL', 'jovanandalan3@gmail.com'),
];
