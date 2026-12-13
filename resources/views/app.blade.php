<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#151515">
<link rel="manifest" href="/sleeve.webmanifest">
<link rel="apple-touch-icon" href="/icons/sleeve-180.png">
<title>Sleeve Studio</title>
<style>@view-transition { navigation: auto; }</style>
@vite('resources/js/inertia.ts')
</head>
<body>@inertia</body>
</html>
