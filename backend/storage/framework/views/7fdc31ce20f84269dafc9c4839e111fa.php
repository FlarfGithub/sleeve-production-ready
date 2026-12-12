<!doctype html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="no-referrer">
<title><?php echo e($link->name); ?> | Sleeve</title>
<style>
*{box-sizing:border-box}body{background:#101214;color:#f7f7f3;font:16px/1.55 system-ui;margin:0}main{max-width:44rem;margin:auto;padding:2rem 1.2rem;overflow-wrap:anywhere}header{display:flex;justify-content:space-between;gap:1rem;align-items:center;color:#c2f68b}h1{font-size:2.5rem;line-height:1.1;margin:2rem 0 0}h2{font-size:1.4rem;margin:2rem 0 0}p{color:#c4c6c8;margin:.6rem 0 1.5rem}section{display:flex;justify-content:space-between;flex-wrap:wrap;align-items:center;gap:.7rem;padding:1rem 0;border-top:1px solid #393c40}button{font:inherit;font-weight:650;padding:.65rem 1rem;border:none;background:#c2f68b;color:#141617;border-radius:6px;cursor:pointer}button:disabled{opacity:.55;cursor:default}output{color:#ffcf84;display:block;margin-top:1rem}
</style></head>
<body><main>
<header><strong>sleeve</strong><span><?php echo e($link->name); ?></span></header>
<h1><?php echo e(match($link->destination_type) { 'artist_site' => $link->name, 'ticket_page' => $event?->title ?? 'Bilete', default => $link->title }); ?></h1>
<?php if($link->destination_type === 'artist_site'): ?><p><?php echo e($link->bio); ?></p><?php endif; ?>
<?php if($link->destination_type !== 'release_hub'): ?><p><?php echo e($link->title); ?></p><?php endif; ?>
<?php if($event && $event->status !== 'cancelled'): ?>
<h2><?php echo e($event->venue_name); ?> · <?php echo e($event->city); ?></h2>
<p><?php echo e(date('d.m.Y', strtotime($event->event_date))); ?> · Rezervări demo, fără plată</p>
<?php $__currentLoopData = $tiers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<section><strong><?php echo e($tier->name); ?> · <?php echo e($tier->price_eur); ?> €</strong>
<?php if($tier->sold_count < $tier->total_capacity): ?>
<button type="button" data-tier="<?php echo e($tier->id); ?>" aria-label="Rezervă <?php echo e($tier->name); ?>">Rezervă</button>
<?php else: ?><span>Epuizat</span><?php endif; ?></section>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<output role="status" aria-live="polite"></output>
<script>
const buttons = document.querySelectorAll('button[data-tier]');
const statusLine = document.querySelector('output');
for (const button of buttons) button.addEventListener('click', async () => {
    buttons.forEach(b => b.disabled = true);
    statusLine.textContent = 'Se înregistrează rezervarea…';
    try {
        const response = await fetch('/api/demo/reservations', {
            method: 'POST', headers: {'Content-Type':'application/json', Accept:'application/json'},
            body: JSON.stringify({tierId: Number(button.dataset.tier), campaignId: <?php echo json_encode($link->opaque_id, 15, 512) ?>})
        });
        if (!response.ok) {
            statusLine.textContent = response.status === 409 ? 'Categoria nu mai este disponibilă.' : 'Rezervarea nu a fost acceptată.';
            buttons.forEach(b => b.disabled = false);
            if (response.status === 409) button.disabled = true;
            return;
        }
        button.textContent = 'Rezervat';
        statusLine.textContent = 'Rezervare înregistrată. Nu s-a efectuat nicio plată.';
    } catch {
        statusLine.textContent = 'Conexiune întreruptă. Nu am putut confirma rezervarea.';
    }
});
</script>
<?php else: ?><p>Momentan nu sunt bilete disponibile.</p><?php endif; ?>
</main></body></html>
<?php /**PATH /home/flarf/Documents/GitHub/sleeve/backend/resources/views/campaign.blade.php ENDPATH**/ ?>