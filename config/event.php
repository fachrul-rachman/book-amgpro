<?php

// Owner-supplied event text, hardcoded on purpose (no admin screen): shown on the confirmation page
// and in ticket emails. Leave a value null to hide it. Changing it needs a deploy.
return [
    // Business time zone: admins type phase schedules in it; storage stays UTC.
    'timezone' => 'Asia/Jakarta',

    'date' => 'Sabtu, 23 Januari 2027', // e.g. 'Sabtu, 20 Desember 2026, 09.00 WIB'
    'location' => 'Convention Hall SMESCO', // e.g. 'Hotel Contoh, Jakarta'
    'help_contact' => 'Customer Service 081230005673', // e.g. 'Hubungi panitia: 0812-0000-0000'
];
