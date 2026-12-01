<?php

return [
    // An Excel export is built in memory, so a file with more rows than this is refused ("narrow the filters").
    // Measured (remote database): 3,000 rows take about 7 s and 92 MB; 20,000 rows about 28 s and 270 MB, which is
    // too close to the 30 s / 384 MB PHP limits. About 1,500 participants are expected, so 10,000 is generous.
    'max_export_rows' => 10000,
];
