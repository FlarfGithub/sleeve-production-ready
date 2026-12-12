# Jackpot Engine - Backend Implementation Guide

> Historical notes. Do not run the old setup, database reset or API examples below. See the [current feature and integration guide](../docs/integrations.md) and [setup](../QUICK_START.md).

## ✅ Implementation Status

**All core components for Hackstage demo are implemented!**

### Completed Components

1. **Database Schema** ✓
   - 9 new tables: `media_assets`, `asset_analyses`, `jackpot_projects`, `provider_requests`, `jackpot_timelines`, `render_jobs`, `media_exports`, `campaign_links`, `campaign_events`
   - Migration run successfully

2. **Services** ✓
   - `AssetIngestService` - Upload, validation, FFprobe metadata extraction, SHA-256 hashing
   - `AudioMasteringService` - FFmpeg loudnorm normalization (-14 LUFS)
   - `SceneDetectionService` - Scene boundary detection with FFmpeg
   - `RecipeRegistry` - 7 preset recipe types (moving_sleeve, music_video_ab, etc.)
   - `TimelineCompilerService` - JSON timeline generation with A/B variants
   - `VideoRenderService` - **CRITICAL** FFmpeg rendering with A/B variants (1080x1920, 30fps)

3. **Queue Jobs** ✓
   - `RenderVariantJob` - Asynchronous video rendering with progress tracking

4. **Controllers** ✓
   - `AssetController` - Upload and list media assets
   - `JackpotController` - Generate projects, show status, trigger renders
   - `JobController` - Check render job status and progress
   - `AttributionController` - Campaign links, tracking, analytics

5. **API Endpoints** ✓
   - `POST /api/v1/releases/{id}/assets` - Upload media
   - `GET /api/v1/releases/{id}/assets` - List assets
   - `POST /api/v1/releases/{id}/jackpot` - Generate Jackpot project
   - `GET /api/v1/jackpot/{id}` - Get project status
   - `POST /api/v1/jackpot/{id}/variants/{variant}/render` - Render variant
   - `GET /api/v1/jobs/{id}` - Job status
   - `POST /api/v1/campaign/links` - Create tracking link
   - `POST /api/v1/campaign/track` - Track events
   - `GET /api/v1/campaign/analytics/{id}` - Get analytics
   - `GET /r/{opaqueId}` - Attribution redirect

## 🚀 Quick Start

### Prerequisites
- PHP 8.3+
- Composer 2
- PostgreSQL 17 or SQLite
- MinIO (via Docker Compose)
- FFmpeg 8.0+

### Setup

```bash
# 1. Backend setup
cd backend
composer install
cp .env.example .env
php artisan key:generate

# 2. Database setup (SQLite for testing)
php artisan migrate
php artisan db:seed

# 3. Start Docker services (PostgreSQL + MinIO)
cd ..
docker compose up -d

# 4. Configure .env for MinIO (optional, for full integration)
# DB_CONNECTION=pgsql
# DB_HOST=127.0.0.1
# DB_PORT=5432
# DB_DATABASE=sleeve
# DB_USERNAME=sleeve
# DB_PASSWORD=sleeve_local
# FILESYSTEM_DISK=s3
# AWS_ACCESS_KEY_ID=sleeve
# AWS_SECRET_ACCESS_KEY=sleeve_local
# AWS_ENDPOINT=http://127.0.0.1:9000
# AWS_BUCKET=sleeve
# AWS_USE_PATH_STYLE_ENDPOINT=true

# 5. Create MinIO bucket
# Open http://127.0.0.1:9001 (login: sleeve/sleeve_local)
# Create bucket named "sleeve"

# 6. Start queue worker (for rendering jobs)
php artisan queue:work &

# 7. Start Laravel server
php artisan serve
```

## 📋 Usage Workflow

### 1. Upload Assets

```bash
# Upload master audio
curl -X POST http://127.0.0.1:8000/api/v1/releases/1/assets \
  -F "file=@master.mp3" \
  -F "role=master" \
  -F "rights_consent=true"

# Upload cover image
curl -X POST http://127.0.0.1:8000/api/v1/releases/1/assets \
  -F "file=@cover.jpg" \
  -F "role=cover" \
  -F "rights_consent=true"

# Upload music video (optional)
curl -X POST http://127.0.0.1:8000/api/v1/releases/1/assets \
  -F "file=@video.mp4" \
  -F "role=music_video" \
  -F "rights_consent=true"
```

### 2. Generate Jackpot Project

```bash
curl -X POST http://127.0.0.1:8000/api/v1/releases/1/jackpot \
  -H "Content-Type: application/json" \
  -d '{
    "recipe_type": "moving_sleeve",
    "asset_selections": {
      "master": {"id": 1},
      "cover": {"id": 2}
    },
    "music_cues": {
      "chorus_start_ms": 38000
    },
    "captions": [
      {"text": "Unde scurte", "startMs": 4000, "endMs": 6000, "source": "artist_approved"}
    ]
  }'
```

**Response:**
```json
{
  "project_id": 1,
  "timeline_id": 1,
  "render_jobs": [
    {"job_id": 1, "variant_id": "A", "status": "queued"},
    {"job_id": 2, "variant_id": "B", "status": "queued"}
  ]
}
```

### 3. Check Status

```bash
# Check project status
curl http://127.0.0.1:8000/api/v1/jackpot/1

# Check specific job
curl http://127.0.0.1:8000/api/v1/jobs/1
```

### 4. Download Rendered Videos

Once jobs are completed, the response includes `export_url` and `poster_url` for each variant.

### 5. Create Campaign Links

```bash
curl -X POST http://127.0.0.1:8000/api/v1/campaign/links \
  -H "Content-Type: application/json" \
  -d '{
    "project_id": 1,
    "variant_id": "A",
    "destination_type": "release_hub",
    "destination_id": 1
  }'
```

### 6. Track Analytics

```bash
# Get analytics
curl http://127.0.0.1:8000/api/v1/campaign/analytics/1

# Track events
curl -X POST http://127.0.0.1:8000/api/v1/campaign/track \
  -H "Content-Type: application/json" \
  -d '{
    "opaque_id": "abc123def456",
    "event_type": "play_3s",
    "event_data": {}
  }'
```

## 🎨 Recipe Types

1. **moving_sleeve** - Cover with lyrics reveal (requires: master + cover)
2. **behind_the_line** - Voice note opening (requires: master + voice_note)
3. **demo_to_final** - Early demo to final cut (requires: early_demo + master)
4. **music_video_ab** - Different opening scenes (requires: music_video + master)
5. **personal_commentary** - Artist commentary (requires: music_video + voice_note + master)
6. **phone_montage** - Phone clips with beat sync (requires: phone_clip + master)
7. **fan_invitation** - Event invitation (requires: cover + master)

## 🔧 Technical Details

### A/B Rendering Strategy

- **Opening (0-3s)**: Different for variant A vs B
- **Body (3-15s)**: Identical shared body across all variants
- **Audio**: Same synchronized master track
- **Output**: 1080x1920, 30fps, H.264/AAC, MP4 with faststart

### FFmpeg Pipeline

1. Extract opening segment (0-3s) from selected asset
2. Extract body segment (3-15s) from body assets
3. Extract audio (15s) from master
4. Scale/crop to fit 1080x1920 canvas
5. Concatenate segments with audio
6. Generate poster thumbnail

### Caching

- Asset analysis cached by SHA-256 + version
- Timeline cached by content hash
- Render results reused for identical timelines

## 📊 Database Tables

- `media_assets` - Uploaded files with metadata
- `asset_analyses` - Cached FFprobe/scene detection results
- `jackpot_projects` - One per release revision
- `jackpot_timelines` - Versioned JSON timeline definitions
- `render_jobs` - Queue jobs with progress tracking
- `media_exports` - Final rendered MP4s with URLs
- `campaign_links` - Short tracking URLs
- `campaign_events` - Append-only analytics events
- `provider_requests` - AI API call tracking (for future Gemini integration)

## 🎯 Next Steps (Optional)

1. **Gemini Integration** - `EditorialPlannerService` for AI-powered hook suggestions
2. **Groq Whisper** - Speech-to-text for voice notes
3. **Advanced Transitions** - Fades, zooms, effects in timeline
4. **Subtitle Generation** - ASS/SRT files with custom styling
5. **Cloud Render Fallback** - Shotstack integration if FFmpeg fails
6. **Production Hardening** - Rate limiting, authentication, validation

## ✅ Testing Checklist

- [ ] Upload audio asset via API
- [ ] Upload image asset via API
- [ ] Generate Jackpot project with moving_sleeve recipe
- [ ] Check job status progresses from queued → running → completed
- [ ] Download rendered MP4 from export URL
- [ ] Verify video is 1080x1920, 30fps, 15 seconds
- [ ] Verify A and B variants have different openings
- [ ] Create campaign link
- [ ] Test attribution redirect
- [ ] Track analytics events
- [ ] View analytics summary

## 📝 Notes

- Current implementation uses local FFmpeg rendering (fast, no external costs)
- MinIO provides S3-compatible local storage for development
- Queue worker must be running for async rendering
- For production, consider cloud render fallback and CDN distribution
- Demo uses seeded data from `contracts/demo.json`

---

**Implementation Date**: 2026-12-12  
**Status**: Core features complete, ready for Hackstage demo
