<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Jackpot Engine - Demo</title>
    @include('theme')
<style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--background);
            color: var(--foreground);
            line-height: 1.6;
        }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        header {
            color: white;
            background: linear-gradient(135deg, #4158b4 0%, #764ba2 100%);
            padding: 40px 20px;
            text-align: center;
            border-radius: 12px;
            margin-bottom: 40px;
        }
        h1 { font-size: 2.5em; margin-bottom: 10px; }
        .subtitle { opacity: 0.9; font-size: 1.1em; }
        .section {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 30px;
        }
        h2 {
            font-size: 1.5em;
            margin-bottom: 20px;
            color: var(--link);
            border-bottom: 2px solid #4158b4;
            padding-bottom: 10px;
        }
        .form-group { margin-bottom: 20px; }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--hint);
        }
        input[type="file"],
        input[type="text"],
        input[type="number"],
        select {
            width: 100%;
            padding: 12px;
            background: var(--muted);
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--foreground);
            font-size: 14px;
        }
        input:focus, select:focus {
            outline: none;
            border-color: var(--link);
        }
        button {
            background: linear-gradient(135deg, #4158b4 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 500;
            transition: transform 0.2s;
        }
        button:hover { transform: translateY(-2px); }
        button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }
        .btn-secondary {
            color: var(--foreground);
            background: var(--muted);
            border: 1px solid var(--border);
        }
        .status {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
            border-left: 4px solid;
        }
        .status.success { background: var(--muted); border-color: #4caf50; }
        .status.error { background: var(--muted); border-color: #f44336; }
        .status.info { background: var(--muted); border-color: #2196f3; }
        .status.warning { background: var(--muted); border-color: #ff9800; }
        .hidden { display: none; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .card {
            background: var(--muted);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 20px;
        }
        .card h3 { margin-bottom: 10px; color: var(--link); }
        .progress {
            width: 100%;
            height: 8px;
            background: var(--muted);
            border-radius: 4px;
            overflow: hidden;
            margin: 10px 0;
        }
        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #4158b4 0%, #764ba2 100%);
            transition: width 0.3s;
        }
        .video-preview {
            width: 100%;
            max-width: 300px;
            border-radius: 8px;
            margin-top: 10px;
        }
        pre {
            background: var(--background);
            padding: 15px;
            border-radius: 6px;
            overflow-x: auto;
            font-size: 12px;
        }
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
            margin-right: 8px;
        }
        .badge { color: #071127; }
        .badge.queued { background: #2196f3; }
        .badge.running { background: #ff9800; }
        .badge.completed { background: #4caf50; }
        .badge.failed { background: #f44336; }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <button type="button" data-theme-toggle>Theme</button>
            <h1>🎬 Jackpot Engine Demo</h1>
            <p class="subtitle">Automatic A/B vertical video generation from music releases</p>
        </header>

        <!-- Instructions -->
        <div class="section">
            <h2>📋 Quick Start</h2>
            <ol style="line-height: 2; padding-left: 20px;">
                <li>Upload your <strong>master audio</strong> (MP3/WAV) and <strong>cover image</strong> (JPG/PNG)</li>
                <li>Optional: Add a music video</li>
                <li>Select a <strong>recipe type</strong> and configure timing</li>
                <li>Click <strong>Generate Jackpot</strong> to create A/B variants</li>
                <li>Monitor progress and download final MP4s</li>
            </ol>
        </div>

        <!-- Upload Assets -->
        <div class="section">
            <h2>1️⃣ Upload Assets</h2>
            
            <div class="form-group">
                <label>Release ID (from seeded data)</label>
                <input type="number" id="releaseId" value="{{ $release->id ?? 1 }}" min="1">
            </div>

            <div class="form-group">
                <label>Master Audio (required) *</label>
                <input type="file" id="masterFile" accept="audio/*">
            </div>

            <div class="form-group">
                <label>Cover Image (required) *</label>
                <input type="file" id="coverFile" accept="image/*">
            </div>

            <div class="form-group">
                <label>Music Video (optional)</label>
                <input type="file" id="videoFile" accept="video/*">
            </div>

            <label><input type="checkbox" id="rightsConsent" required> I have permission to use all selected files.</label>
            <button id="uploadButton" onclick="uploadAssets()">📤 Upload Assets</button>
            
            <div id="uploadStatus" class="hidden"></div>
            <div id="assetsList"></div>
        </div>

        <!-- Generate Jackpot -->
        <div class="section">
            <h2>2️⃣ Generate Jackpot Project</h2>

            <div class="form-group">
                <label>Recipe Type</label>
                <select id="recipeType">
                    <option value="moving_sleeve">Moving Sleeve - Cover and zoom openings</option>
                    <option value="music_video_ab">Music Video A/B - Different opening scenes</option>
                </select>
            </div>

            <div class="form-group">
                <label>Chorus Start Time (ms)</label>
                <input type="number" id="chorusStart" min="0" placeholder="Automatic" step="1">
                <small style="color: var(--hint);">Leave blank for 38 seconds when it fits, otherwise 0.</small>
            </div>

            <div class="form-group">
                <label>Master Asset ID</label>
                <input type="number" id="masterAssetId" value="" placeholder="From upload step">
            </div>

            <div class="form-group">
                <label>Cover Asset ID</label>
                <input type="number" id="coverAssetId" value="" placeholder="From upload step">
            </div>

            <div class="form-group">
                <label for="videoAssetId">Music Video Asset ID</label>
                <input type="number" id="videoAssetId" min="1" placeholder="Required for Music Video A/B">
            </div>
            <button id="generateButton" onclick="generateJackpot()">🎬 Generate Jackpot</button>
            
            <div id="generateStatus" class="hidden"></div>
            <div id="projectInfo"></div>
        </div>

        <!-- Status & Progress -->
        <div class="section">
            <h2>3️⃣ Rendering Status</h2>

            <div class="form-group">
                <label>Project ID</label>
                <input type="number" id="projectId" value="" placeholder="From generate step">
                <button onclick="checkStatus()" class="btn-secondary" style="margin-top: 10px;">🔄 Refresh Status</button>
            </div>

            <div id="statusDisplay"></div>
            <div id="jobsDisplay" class="grid"></div>
        </div>

        <!-- Results -->
        <div class="section">
            <h2>4️⃣ Results & Download</h2>
            <div id="resultsDisplay"></div>
        </div>

        <!-- Debug Console -->
        <div class="section">
            <h2>🐛 Debug Console</h2>
            <pre id="debugConsole" style="max-height: 300px; overflow-y: auto;"></pre>
            <button onclick="clearDebug()" class="btn-secondary">Clear Console</button>
        </div>
    </div>

    <script>
        const byId = id => document.getElementById(id);
        let timer;
        let uploadedAssets = {};

        async function request(path, options = {}) {
            const response = await fetch('/api/demo/v1' + path, {
                ...options,
                headers: { Accept: 'application/json', ...options.headers }
            });
            const data = await response.json().catch(() => null);
            if (!response.ok || !data) {
                throw new Error(data?.message || data?.error || `Unexpected response (HTTP ${response.status})`);
            }
            return data;
        }

        function log(message, type = 'info') {
            const console = document.getElementById('debugConsole');
            const timestamp = new Date().toLocaleTimeString();
            const prefix = type === 'error' ? '❌' : type === 'success' ? '✅' : '📝';
            console.textContent += `[${timestamp}] ${prefix} ${message}\n`;
            console.scrollTop = console.scrollHeight;
        }

        function showStatus(elementId, message, type = 'info') {
            const el = document.getElementById(elementId);
            el.className = `status ${type}`;
            el.textContent = message;
            el.classList.remove('hidden');
        }

        function clearDebug() {
            document.getElementById('debugConsole').textContent = '';
        }

        const roles = { master: 'master', cover: 'cover', music_video: 'video' };

        function resetAssets() {
            uploadedAssets = {};
            byId('assetsList').replaceChildren();
            byId('uploadStatus').textContent = '';
            for (const field of Object.values(roles)) byId(field + 'AssetId').value = '';
        }

        for (const id of ['releaseId', 'masterFile', 'coverFile', 'videoFile']) {
            byId(id).addEventListener('change', () => {
                resetAssets();
                byId('rightsConsent').checked = false;
            });
        }

        async function uploadAssets() {
            const releaseId = byId('releaseId').value;
            const files = Object.entries(roles).map(([role, field]) => [role, byId(field + 'File').files[0]]);
            if (!byId('rightsConsent').checked) {
                return showStatus('uploadStatus', 'Confirm permission before uploading.', 'error');
            }
            if (!files[0][1] || !files[1][1]) {
                return showStatus('uploadStatus', 'Select master audio and a cover.', 'error');
            }
            resetAssets();
            const controls = ['masterFile', 'coverFile', 'videoFile', 'releaseId', 'rightsConsent', 'uploadButton', 'generateButton'];
            controls.forEach(id => byId(id).disabled = true);
            try {
                for (const [role, file] of files) {
                    if (!file) continue;
                    showStatus('uploadStatus', `Uploading ${role}...`);
                    const body = new FormData();
                    body.append('file', file);
                    body.append('role', role);
                    body.append('rights_consent', '1');
                    const asset = await request(`/releases/${releaseId}/assets`, { method: 'POST', body });
                    if (!asset.asset_id) throw new Error(`Missing ${role} asset ID`);
                    uploadedAssets[role] = asset;
                }
                for (const [role, asset] of Object.entries(uploadedAssets)) {
                    byId(roles[role] + 'AssetId').value = asset.asset_id;
                }
                displayAssets();
                showStatus('uploadStatus', 'Assets uploaded.', 'success');
            } catch (error) {
                resetAssets();
                showStatus('uploadStatus', `Upload failed: ${error.message}`, 'error');
                log(error.message, 'error');
            } finally {
                controls.forEach(id => byId(id).disabled = false);
            }
        }

        function displayAssets() {
            const html = Object.entries(uploadedAssets).map(([role, asset]) => `
                <div class="card" style="margin-top: 15px;">
                    <h3>${role.toUpperCase()}</h3>
                    <p><strong>Asset ID:</strong> ${asset.asset_id}</p>
                    <p><strong>Duration:</strong> ${asset.metadata?.duration_ms ? `${asset.metadata.duration_ms}ms` : 'N/A'}</p>
                </div>
            `).join('');
            document.getElementById('assetsList').innerHTML = `<div class="grid" style="margin-top: 20px;">${html}</div>`;
        }

        async function generateJackpot() {
            const releaseId = byId('releaseId').value;
            const recipe = byId('recipeType').value;
            const cue = byId('chorusStart').value;
            const selections = {};
            for (const [role, field] of Object.entries(roles)) {
                const id = Number(byId(field + 'AssetId').value);
                if (id) selections[role] = { id };
            }
            if (!selections.master || !selections.cover || (recipe === 'music_video_ab' && !selections.music_video)) {
                return showStatus('generateStatus', 'Select the required assets for this recipe.', 'error');
            }
            const payload = { recipe_type: recipe, asset_selections: selections };
            if (cue !== '') payload.music_cues = { chorus_start_ms: Number(cue) };
            clearTimeout(timer);
            for (const id of ['projectInfo', 'statusDisplay', 'jobsDisplay', 'resultsDisplay']) byId(id).replaceChildren();
            byId('projectId').value = '';
            byId('generateButton').disabled = true;
            showStatus('generateStatus', 'Generating project...');
            try {
                const result = await request(`/releases/${releaseId}/jackpot`, {
                    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload)
                });
                if (!result.project_id || !result.render_jobs?.length) throw new Error('Invalid project response');
                byId('projectId').value = result.project_id;
                showStatus('generateStatus', `Project ${result.project_id}, timeline ${result.timeline_id}`);
                await checkStatus();
            } catch (error) {
                showStatus('generateStatus', `Generation failed: ${error.message}`, 'error');
                log(error.message, 'error');
            } finally {
                byId('generateButton').disabled = false;
            }
        }

        async function checkStatus() {
            clearTimeout(timer);
            const id = byId('projectId').value;
            if (!id) return showStatus('statusDisplay', 'Enter a project ID.', 'warning');
            try {
                const data = await request(`/jackpot/${id}`);
                if (id !== byId('projectId').value) return;
                showStatus('statusDisplay', `Project ${id}: ${data.status}`, data.status === 'failed' ? 'error' : 'info');
                displayStatus(data);
                if (data.variants.some(v => ['queued', 'running'].includes(v.status))) {
                    timer = setTimeout(checkStatus, 3000);
                }
            } catch (error) {
                byId('jobsDisplay').replaceChildren();
                byId('resultsDisplay').replaceChildren();
                showStatus('statusDisplay', `Status check failed: ${error.message}`, 'error');
                log(error.message, 'error');
            }
        }

        async function retryVariant(projectId, variantId) {
            try {
                await request(`/jackpot/${projectId}/variants/${variantId}/render`, { method: 'POST' });
                await checkStatus();
            } catch (error) {
                showStatus('statusDisplay', `Retry failed: ${error.message}`, 'error');
            }
        }

        function displayStatus(data) {
            const html = data.variants.map(variant => `
                <div class="card">
                    <h3>Variant ${variant.variant_id}</h3>
                    <span class="badge ${variant.status}">${variant.status}</span>
                    
                    ${variant.status === 'running' ? `
                        <div class="progress">
                            <div class="progress-bar" style="width: ${variant.progress_percent}%"></div>
                        </div>
                        <p>${variant.progress_percent}% complete</p>
                    ` : ''}
                    
                    ${variant.status === 'failed' ? `
                        <button onclick="retryVariant(${data.project_id}, '${variant.variant_id}')">Retry render</button>
                    ` : ''}
                </div>
            `).join('');
            byId('jobsDisplay').innerHTML = html;
            const completed = data.variants.filter(v => v.status === 'completed' && v.export_url);
            byId('resultsDisplay').innerHTML = `<div class="grid">${completed.map(variant => `
                <div class="card">
                    <h3>Variant ${variant.variant_id} (${variant.duration_ms / 1000}s)</h3>
                    <video controls playsinline preload="metadata" class="video-preview"
                        poster="${variant.poster_url || ''}" src="${variant.export_url}"></video>
                    <p><a style="color: var(--link)" href="${variant.export_url}" download>Download MP4</a></p>
                </div>
            `).join('')}</div>`;
        }

        log('Jackpot Engine Demo initialized');
    </script>
</body>
</html>
