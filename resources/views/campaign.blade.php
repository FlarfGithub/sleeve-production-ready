<!doctype html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>{{ $link->name }} | Sleeve</title>
@include('theme')
<style>
*{box-sizing:border-box}body{background:var(--background);color:var(--foreground);font:16px/1.55 system-ui;margin:0}main{max-width:44rem;margin:auto;padding:2rem 1.2rem;overflow-wrap:anywhere}header{display:flex;justify-content:space-between;gap:1rem;align-items:center;color:var(--success)}h1{font-size:2.5rem;line-height:1.1;margin:2rem 0 0}h2{font-size:1.4rem;margin:2rem 0 0}p{color:var(--hint);margin:.6rem 0 1.5rem}section{display:flex;justify-content:space-between;flex-wrap:wrap;align-items:center;gap:.7rem;padding:1rem 0;border-top:1px solid var(--border)}button{font:inherit;font-weight:650;padding:.65rem 1rem;border:none;background:#c2f68b;color:#141617;border-radius:6px;cursor:pointer}button:disabled{opacity:.55;cursor:default}output{color:var(--warning);display:block;margin-top:1rem}
</style></head>
<body><main>
<header><strong>sleeve</strong><span>{{ $link->name }}</span></header>
<h1>{{ match($link->destination_type) { 'artist_site' => $link->name, 'ticket_page' => $event?->title ?? 'Bilete', default => $link->title } }}</h1>
@if($link->destination_type === 'artist_site')<p>{{ $link->bio }}</p>@endif
@if($link->destination_type !== 'release_hub')<p>{{ $link->title }}</p>@endif
@if($event && $event->status !== 'cancelled')
<h2>{{ $event->venue_name }} · {{ $event->city }}</h2>
<p>{{ date('d.m.Y', strtotime($event->event_date)) }} · Rezervări demo, fără plată</p>
@foreach($tiers as $tier)
<section><strong>{{ $tier->name }} · {{ $tier->price_eur }} €</strong>
@if($tier->sold_count < $tier->total_capacity)
<button type="button" data-tier="{{ $tier->id }}" aria-label="Rezervă {{ $tier->name }}">Rezervă</button>
@else<span>Epuizat</span>@endif</section>
@endforeach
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
            body: JSON.stringify({tierId: Number(button.dataset.tier), campaignId: @json($link->opaque_id)})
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
@else<p>Momentan nu sunt bilete disponibile.</p>@endif
</main></body></html>
