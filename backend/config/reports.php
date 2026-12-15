<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Attendance report page window
    |--------------------------------------------------------------------------
    |
    | Maximum number of rows the attendance report may merge into one page
    | request. Deep `?page=N` requests are clamped to this window so the
    | in-memory merge cannot materialise the whole tenant dataset. Exports are
    | not affected (they stream chunk-by-chunk).
    |
    */
    'attendance_max_page_rows' => (int) env('REPORTS_ATTENDANCE_MAX_PAGE_ROWS', 2000),
];
