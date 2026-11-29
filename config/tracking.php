<?php

return [
    // Show a red alert on the dashboard if a document is not received within this many hours
    'receive_alert_hours' => (int) env('RECEIVE_ALERT_HOURS', 24),

    // Largest scan or report file accepted, in megabytes. PHP and the web server limits must allow it too.
    'max_upload_mb' => (int) env('MAX_UPLOAD_MB', 500),

    // Scans are uploaded in parts of this size (megabytes), so slow links and server limits do not break large files.
    'upload_chunk_mb' => (int) env('UPLOAD_CHUNK_MB', 8),

    // Path of the free "qpdf" program, used to add the QR code to PDF files (first page only).
    // Leave as "qpdf" when it is on the PATH; otherwise give the full path, e.g. C:\qpdf\bin\qpdf.exe
    'qpdf_path' => env('QPDF_PATH', 'qpdf'),
];
