<?php

return [
    'version' => '0.2.1',
    'directory' => env('SLEEVE_DOWNLOAD_DIRECTORY', storage_path('app/downloads')),
    'packages' => [
        'android' => ['name' => 'Android', 'suffix' => 'android.apk', 'mime' => 'application/vnd.android.package-archive'],
        'linux' => ['name' => 'Linux', 'suffix' => 'linux-x64.AppImage', 'mime' => 'application/vnd.appimage'],
        'windows' => ['name' => 'Windows', 'suffix' => 'windows-x64-setup.exe', 'mime' => 'application/vnd.microsoft.portable-executable'],
        'linux-deb' => ['name' => 'Linux DEB', 'suffix' => 'linux-x64.deb', 'mime' => 'application/vnd.debian.binary-package'],
        'linux-rpm' => ['name' => 'Linux RPM', 'suffix' => 'linux-x64.rpm', 'mime' => 'application/x-rpm'],
    ],
];
