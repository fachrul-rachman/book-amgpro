<?php

// Limits for the free-registration eligibility import (owner-approved defaults, see docs/07-INTEGRATIONS.md).
return [
    // Largest accepted .xlsx upload, in kilobytes (10 MB).
    'max_upload_kb' => 10240,

    // Data rows per file (the header row is not counted).
    'max_rows' => 20000,

    // Guards against "zip bombs": a small .xlsx that inflates to something huge.
    'max_unzipped_bytes' => 100 * 1024 * 1024,
    'max_zip_entries' => 200,

    // Rows read from the sheet per step, to keep memory bounded.
    'chunk_rows' => 5000,
];
