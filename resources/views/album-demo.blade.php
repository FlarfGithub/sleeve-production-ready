<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Album Engine | Sleeve</title>
@include('theme')
<style>
* { box-sizing:border-box }
[hidden] { display:none !important }
body { margin:0; background:var(--background); color:var(--foreground); font:15px/1.45 'Manrope Variable','Helvetica Neue',Arial,sans-serif }
header { background:var(--card); border-bottom:1px solid var(--border) }
main,header>div { width:min(1060px,92%); margin:auto; padding:18px 0 }
.row { display:flex; flex-wrap:wrap; align-items:center; gap:10px }
.split { justify-content:space-between }
.brand { font-size:26px; font-weight:900 }
.brand:before { content:''; display:inline-block; width:26px; height:24px; margin-right:10px; background:repeating-linear-gradient(90deg,#ff5028 0 6px,transparent 6px 9px); transform:skew(-16deg) }
h1,h2,p { margin:0 }
h1 { font-size:32px }
h2 { font-size:21px }
small,p { color:var(--hint); font-size:14px }
button,input,select { max-width:100%; min-width:0; min-height:44px; padding:10px 13px; border:1px solid var(--border); border-radius:8px; background:var(--card); font:inherit; color:inherit }
button { cursor:pointer; font-weight:700 }
button:hover { background:var(--muted) }
button:disabled { opacity:.46; cursor:default }
:focus-visible { outline:3px solid #be3c18; outline-offset:2px }
.primary { background:#1b1b19; color:white; border:0 }
.primary:hover { background:#41413c }
.danger,#error { color:var(--danger) }
#library { max-width:min(100%,320px) }
#message,#error { margin:10px 0; overflow-wrap:anywhere }
.layout { display:grid; grid-template-columns:minmax(240px,1fr) minmax(0,2fr); gap:36px; border-top:1px solid var(--border); margin:18px 0; padding-top:24px }
section,form { min-width:0 }
form { display:grid; gap:12px; align-content:start }
form input { display:block; width:100%; margin-top:4px }
form select { display:block; width:100%; margin-top:4px }
#art { width:100%; max-width:230px; aspect-ratio:1; display:grid; place-items:center; border:1px dashed #a5a59e; border-radius:8px; overflow:hidden; background:var(--muted) }
img { width:100%; display:block }
#tracks { padding:0; list-style:none; margin:16px 0 }
li { border-top:1px solid var(--border); padding:10px 0 }
li button { min-width:44px }
.play { border:none; color:#161616; background:#ff704b; border-radius:50% }
.name { flex:1; min-width:110px; overflow-wrap:anywhere }
#summary { overflow-wrap:anywhere; margin:12px 0 }
#player { width:100%; margin-bottom:10px }
#review { margin-top:22px; border-top:1px solid var(--border); padding:16px 0; display:grid; gap:12px }
#consent { min-height:auto; width:18px; height:18px }
#issues { white-space:pre-line }
#review button { justify-self:start }
#state { color:var(--success); font-weight:700 }
@media(max-width:760px) {
.layout { grid-template-columns:minmax(0,1fr); gap:24px }
h1 { font-size:26px }
li .name { flex-basis:60% }
#art { max-width:170px }
}
</style>
</head>
<body>
<header><div class="row split">
    <strong class="brand">Sleeve</strong>
    <div class="row"><span id="mode">Local · this browser only</span><button type="button" data-theme-toggle>Theme</button><button id="switch">Connect API</button></div>
</div></header>
<main>
    <div class="row split">
        <h1>Album Engine</h1>
        <div class="row"><select id="library" aria-label="Albums"></select><button id="new">+ New album</button></div>
    </div>
    <p id="message" role="status"></p><p id="error" role="alert"></p>
    <div class="layout">
        <form id="details">
            <h2>Album details</h2>
            <label>Title<input id="title" required maxlength="160" placeholder="Album title"></label>
            <label>Artist<input id="artist" required maxlength="160" placeholder="Artist or band"></label>
            <label>Release type<select id="releaseType"><option value="single">Single · 1 track</option><option value="ep">EP · 2–6 tracks</option><option value="album" selected>Album · 2–50 tracks</option></select></label>
            <label>Release date<input id="date" type="date" max="9999-12-31"></label>
            <button class="primary" id="save">Create album</button>
            <button id="delete" type="button" class="danger" hidden>Delete album</button>
        </form>
        <section>
            <div class="row split"><h2>Tracklist</h2><span id="state">New album</span></div>
            <p id="summary">Create an album to add artwork and tracks.</p>
            <div class="row">
                <div id="art"><span id="empty">No cover</span><img hidden id="cover" alt="Album cover"></div>
                <div><button id="chooseCover" disabled>Choose cover</button>
                    <p>Square JPG or PNG<br>300 to 5000 px · 10 MiB max</p></div>
            </div>
            <input id="picture" type="file" accept="image/jpeg,image/png" hidden>
            <ol id="tracks"></ol>
            <p id="playing"></p><audio id="player" controls hidden></audio>
            <div class="row"><button id="chooseTracks" disabled>+ Add tracks</button><small id="trackHint">MP3, WAV or FLAC · up to 200 MiB each</small></div>
            <input id="files" type="file" accept=".mp3,.wav,.flac" multiple hidden>
            <div id="review" hidden>
                <div class="row split"><h2>Release preview</h2><button id="preview">Refresh preview</button></div>
                <p id="issues"></p>
                <label class="row"><input type="checkbox" id="consent">I have the rights to this music and artwork.</label>
                <button id="ready" class="primary" disabled>Mark ready to publish</button>
                <small>Private preview only. No distribution.</small>
            </div>
        </section>
    </div>
</main>
<script>
'use strict';
const el = id => document.getElementById(id);
function newId() {
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
}
const root = '/api/v1/albums';
const formats = {
    single: {name:'Single',min:1,max:1},
    ep: {name:'EP',min:2,max:6},
    album: {name:'Album',min:2,max:50}
};
let album = null, token = null, db, artwork, sound, busy = false;
const live = () => token !== null;
const currentToken = () => sessionStorage.getItem('auth_token') ?? localStorage.getItem('auth_token');
const duration = ms => `${Math.floor(ms / 60000)}:${String(Math.floor(ms / 1000) % 60).padStart(2,'0')}`;
const name = text => {
    if (!text.trim() || text.trim().length > 160) throw Error('Enter a name of 1 to 160 characters.');
    return text.trim();
};

async function api(path, method = 'GET', data, binary = false, extraHeaders = {}) {
    if (!token || token !== currentToken()) throw Error('Session changed. Reconnect to the API.');
    const headers = {Accept:'application/json', ...extraHeaders, Authorization:`Bearer ${token}`};
    const raw = data instanceof FormData || data instanceof Blob;
    if (data instanceof Blob) headers['Content-Type'] = 'application/octet-stream';
    else if (data && !raw) headers['Content-Type'] = 'application/json';
    const response = await fetch(root + path, {method, headers, credentials:'omit', redirect:'error', cache:'no-store',
        body:data == null ? undefined : raw ? data : JSON.stringify(data)});
    if (!response.ok) {
        const issue = await response.json().catch(() => ({}));
        throw Error(issue.errors ? Object.values(issue.errors).flat().join(' ') : issue.message || `Request failed (${response.status})`);
    }
    if (response.status === 204) return;
    return binary ? response.blob() : response.json();
}

// Store files alongside their album. Nothing from the API is written to IndexedDB.
async function local(method, value) {
    if (!db) db = await new Promise((resolve,reject) => {
        const req = indexedDB.open('sleeve-local-albums',1);
        req.onupgradeneeded = () => req.result.createObjectStore('albums',{keyPath:'id'});
        req.onerror = () => reject(req.error);
        req.onsuccess = () => resolve(req.result);
    });
    return new Promise((resolve,reject) => {
        const tx = db.transaction('albums', ['put','delete'].includes(method) ? 'readwrite' : 'readonly');
        const store = tx.objectStore('albums');
        const req = value === undefined ? store[method]() : store[method](value);
        tx.oncomplete = () => resolve(req.result);
        tx.onabort = () => reject(tx.error || Error('Browser storage unavailable.'));
    });
}

function inspect(a) {
    if (!formats[a.release_type]) a.release_type = 'album';
    a.issues = {};
    if (!a.release_date) a.issues.date = 'Choose a release date.';
    if (!a.cover) a.issues.cover = 'Add a square cover.';
    const format = formats[a.release_type];
    if (a.tracks.length < format.min) {
        a.issues[a.release_type === 'single' ? 'single_track' : 'tracks'] = a.release_type === 'single' ?
            'Add one track for this single.' : 'Add at least two tracks.';
    }
    if (a.tracks.length > format.max) a.issues.track_limit = `${format.name} supports up to ${format.max} tracks.`;
    a.duration_ms = a.tracks.reduce((total,t) => total + t.duration_ms,0);
    a.has_cover = !!a.cover;
    return a;
}

async function saveLocal(a, ready = false) {
    inspect(a);
    if (ready && (!el('consent').checked || Object.keys(a.issues).length)) throw Error('Complete the release checks.');
    a.status = ready ? 'ready' : 'draft';
    await local('put',a);
    return a;
}

async function library(id) {
    const list = live() ? (await api('')).data : (await local('getAll')).map(a => ({...a, release_type:a.release_type || 'album'}));
    el('library').replaceChildren(new Option('New album',''),...list.map(a => new Option(`${a.title} · ${formats[a.release_type || 'album'].name} · ${a.artist}`,a.id)));
    await openAlbum(id ?? list[0]?.id);
}

async function openAlbum(id) {
    const a = id ? (live() ? await api('/'+id) : await local('get',id)) : null;
    if (a) {
        a.release_type ||= 'album';
        if (!live()) inspect(a);
    }
    el('library').value = a?.id ?? '';
    el('title').value = a?.title ?? '';
    el('artist').value = a?.artist ?? '';
    el('releaseType').value = a?.release_type ?? 'album';
    el('date').value = a?.release_date ?? '';
    await render(a,true);
}

function button(text, title, action, disabled = false) {
    const btn = document.createElement('button');
    btn.textContent = text;
    btn.title = title;
    btn.setAttribute('aria-label',title);
    btn.disabled = disabled;
    btn.onclick = () => task(action);
    return btn;
}

async function render(a, refreshCover = false) {
    album = a;
    const releaseType = a?.release_type ?? el('releaseType').value ?? 'album';
    const format = formats[releaseType] || formats.album;
    el('player').pause();
    el('player').removeAttribute('src');
    el('player').hidden = true;
    el('playing').textContent = '';
    if (sound) URL.revokeObjectURL(sound);
    el('save').textContent = a ? 'Save details' : 'Create album';
    el('delete').hidden = el('review').hidden = !a;
    el('chooseTracks').disabled = !a || a.tracks.length >= format.max || el('releaseType').value !== releaseType;
    el('files').multiple = format.max > 1;
    const trackRange = format.min === format.max ? `${format.max} track` : `${format.min}–${format.max} tracks`;
    el('trackHint').textContent = `${format.name} · ${trackRange} · MP3, WAV or FLAC · up to 200 MiB each`;
    [...el('releaseType').options].forEach(option => {
        option.disabled = !!a && a.tracks.length > formats[option.value].max;
    });
    el('chooseCover').disabled = !a;
    el('state').textContent = !a ? 'New album' : a.status === 'ready' ? 'Ready to publish' : 'Draft';
    el('summary').textContent = !a ? 'Create an album to add artwork and tracks.' :
        `${format.name} · ${a.title} · ${a.artist} · ${a.release_date || 'Undated'} · ${a.tracks.length}/${format.max} tracks · ${duration(a.duration_ms)}`;
    el('tracks').replaceChildren();
    el('consent').checked = false;
    el('ready').disabled = true;
    if (a) {
        const issues = Object.values(a.issues);
        el('issues').textContent = issues.join('\n') || 'Release checks passed.';
        el('consent').disabled = issues.length > 0 || a.status === 'ready';
        a.tracks.forEach((t,i) => {
            const row = document.createElement('li');
            row.className = 'row';
            const label = document.createElement('span');
            label.className = 'name';
            label.textContent = `${i+1}. ${t.title} · ${duration(t.duration_ms)}`;
            const play = button('▶','Play '+t.title,() => listen(i));
            play.className = 'play';
            row.append(play,label,button('↑','Move up',() => move(i,-1),i===0),
                button('↓','Move down',() => move(i,1),i===a.tracks.length-1),
                button('Rename','Rename track',() => rename(t)),button('×','Remove track',() => removeTrack(t)));
            el('tracks').append(row);
        });
    }
    if (refreshCover || !a?.has_cover) {
        if (artwork) URL.revokeObjectURL(artwork);
        el('cover').hidden = true;
        el('cover').removeAttribute('src');
        el('empty').hidden = false;
        if (a?.has_cover) {
            const blob = live() ? await api(`/${a.id}/cover`,'GET',null,true) : a.cover;
            el('cover').src = artwork = URL.createObjectURL(blob);
            el('cover').hidden = false;
            el('empty').hidden = true;
        }
    }
}

async function listen(i) {
    const track = album.tracks[i];
    const blob = live() ? await api(`/${album.id}/tracks/${track.id}/audio`,'GET',null,true) : track.audio;
    if (sound) URL.revokeObjectURL(sound);
    const player = el('player');
    player.src = sound = URL.createObjectURL(blob);
    player.hidden = false;
    el('playing').textContent = track.title;
    player.onended = () => { if (album.tracks[i+1]) task(() => listen(i+1)); };
    await player.play();
}

async function move(i,by) {
    const tracks = album.tracks.slice();
    tracks.splice(i+by,0,tracks.splice(i,1)[0]);
    await render(live() ? await api(`/${album.id}/tracks/order`,'PUT',{track_ids:tracks.map(t => t.id)}) :
        await saveLocal({...album,tracks}));
}
async function rename(t) {
    const answer = prompt('Track title',t.title);
    if (answer === null) return;
    const title = name(answer);
    await render(live() ? await api(`/${album.id}/tracks/${t.id}`,'PATCH',{title}) :
        await saveLocal({...album,tracks:album.tracks.map(item => item === t ? {...t,title} : item)}));
}
async function removeTrack(t) {
    if (!confirm(`Remove ${t.title}?`)) return;
    await render(live() ? await api(`/${album.id}/tracks/${t.id}`,'DELETE') :
        await saveLocal({...album,tracks:album.tracks.filter(item => item !== t)}));
}
async function trackDuration(file) {
    const url = URL.createObjectURL(file);
    try {
        const audio = new Audio();
        audio.preload = 'metadata';
        await new Promise((resolve,reject) => {
            audio.onloadedmetadata = resolve;
            audio.onerror = () => reject(Error('Unreadable audio: '+file.name));
            audio.src = url;
        });
        if (!(audio.duration > 0 && audio.duration <= 3600)) throw Error('Invalid duration or longer than one hour.');
        return Math.round(audio.duration*1000);
    } finally { URL.revokeObjectURL(url); }
}

async function task(action) {
    if (busy) return;
    busy = true;
    el('error').textContent = '';
    el('message').textContent = 'Working…';
    document.querySelector('main').inert = true;
    try { await action(); }
    catch (err) {
        el('error').textContent = err.message;
        el('library').value = album?.id ?? '';
    } finally {
        el('message').textContent = '';
        document.querySelector('main').inert = false;
        busy = false;
    }
}

el('switch').onclick = () => task(async () => {
    let next = null;
    if (!live()) {
        next = currentToken();
        if (!next) throw Error('Sign in to Sleeve in this browser first. Local mode is unchanged.');
    }
    token = next;
    el('mode').textContent = live() ? 'Live · private API' : 'Local · this browser only';
    el('switch').textContent = live() ? 'Use local demo' : 'Connect API';
    el('library').replaceChildren();
    await openAlbum(null);
    await library();
});
el('new').onclick = () => task(() => openAlbum(null));
el('library').onchange = () => task(() => openAlbum(el('library').value));
el('details').onsubmit = event => {
    event.preventDefault();
    task(async () => {
        const meta = {title:name(el('title').value),artist:name(el('artist').value),release_type:el('releaseType').value,release_date:el('date').value || null};
        const a = live() ? await api(album ? '/'+album.id : '',album ? 'PATCH' : 'POST',meta) :
            await saveLocal({...(album || {id:newId(),tracks:[]}),...meta});
        await library(a.id);
    });
};
el('delete').onclick = () => task(async () => {
    if (!confirm(`Delete ${album.title} and all its files?`)) return;
    if (live()) await api('/'+album.id,'DELETE'); else await local('delete',album.id);
    await library();
});
el('releaseType').onchange = () => {
    if (!album) return;
    const format = formats[el('releaseType').value];
    el('chooseTracks').disabled = album.tracks.length >= format.max || el('releaseType').value !== album.release_type;
    el('files').multiple = format.max > 1;
    const trackRange = format.min === format.max ? `${format.max} track` : `${format.min}–${format.max} tracks`;
    el('trackHint').textContent = `${format.name} · ${trackRange} · Save details before adding tracks.`;
};
el('chooseCover').onclick = () => el('picture').click();
el('picture').onchange = () => task(async () => {
    const file = el('picture').files[0];
    el('picture').value = '';
    if (!file) return;
    if (!['image/jpeg','image/png'].includes(file.type) || file.size > 10*1024**2) throw Error('Use a JPG or PNG up to 10 MiB.');
    const image = await createImageBitmap(file);
    const {width,height} = image;
    image.close();
    if (width !== height || width < 300 || width > 5000) throw Error('Use a square cover, 300 to 5000 px.');
    const data = new FormData();
    data.append('cover',file);
    await render(live() ? await api(`/${album.id}/cover`,'POST',data) : await saveLocal({...album,cover:file}),true);
});
el('chooseTracks').onclick = () => el('files').click();
el('files').onchange = () => task(async () => {
    const files = [...el('files').files];
    el('files').value = '';
    const format = formats[album.release_type || 'album'];
    if (album.tracks.length + files.length > format.max) throw Error(`${format.name} supports up to ${format.max} tracks.`);
    for (const [i,file] of files.entries()) {
        el('message').textContent = `Adding ${i+1} of ${files.length}: ${file.name}`;
        if (!/\.(mp3|wav|flac)$/i.test(file.name) || file.size > 200*1024**2) throw Error('Choose MP3, WAV or FLAC up to 200 MiB.');
        const title = name(file.name.replace(/\.[^.]+$/,''));
        if (live()) {
            await render(await api(`/${album.id}/tracks`,'PUT',file,false,{
                'X-Upload-Id':newId(),
                'X-Track-Title':encodeURIComponent(title)
            }));
        } else {
            const track = {title,audio:file,id:newId(),duration_ms:await trackDuration(file)};
            await render(await saveLocal({...album,tracks:[...album.tracks,track]}));
        }
    }
});
el('preview').onclick = () => task(() => live() ? api(`/${album.id}/preview`).then(a => render(a,true)) : openAlbum(album.id));
el('consent').onchange = () => { el('ready').disabled = !el('consent').checked; };
el('ready').onclick = () => task(async () => {
    if (!el('consent').checked) return;
    await render(live() ? await api(`/${album.id}/ready`,'POST',{rights_consent:true}) : await saveLocal({...album},true));
});
task(() => library());
</script>
</body>
</html>
