<?php

// Laravel Cloud: enable the FFmpeg build add-on (on PATH), or vendor static
// binaries into bin/ during the build and point these variables at them.
return [
    'ffmpeg' => env('FFMPEG_BINARY', is_executable(base_path('bin/ffmpeg')) ? base_path('bin/ffmpeg') : 'ffmpeg'),
    'ffprobe' => env('FFPROBE_BINARY', is_executable(base_path('bin/ffprobe')) ? base_path('bin/ffprobe') : 'ffprobe'),
    // Disk for generated exports, merch files and uploads. Use the Cloud object storage bucket in production.
    'disk' => env('MEDIA_DISK', 'local'),
];
