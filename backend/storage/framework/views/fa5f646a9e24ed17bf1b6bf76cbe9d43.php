<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
<meta name="referrer" content="no-referrer">
<title>Sleeve Studio</title>
<?php echo app('Illuminate\Foundation\Vite')('src/inertia.ts'); ?>
</head>
<body><?php $__inertiaSsrResponse = app(\Inertia\Ssr\SsrState::class)->setPage($page)->dispatch();  if ($__inertiaSsrResponse) { echo $__inertiaSsrResponse->body; } else { ?><script data-page="app" type="application/json"><?php echo json_encode($page, JSON_HEX_TAG); ?></script><div id="app"></div><?php } ?></body>
</html>
<?php /**PATH /home/flarf/Documents/GitHub/sleeve/backend/resources/views/app.blade.php ENDPATH**/ ?>