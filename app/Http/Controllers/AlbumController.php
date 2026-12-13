<?php

namespace App\Http\Controllers;

use App\Jobs\MasterAlbumTrack;
use App\Models\Album;
use App\Services\DistributionAllowance;
use App\Services\Media\AlbumMedia;
use Closure;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AlbumController
{
    public function __construct(private AlbumMedia $media) {}

    private function owned(Request $request): Builder
    {
        return Album::where('user_id', $request->user()->getAuthIdentifier());
    }

    public function index(Request $request): array
    {
        $albums = $this->owned($request)->latest('updated_at')->latest('id')->get();

        return ['data' => $albums->map->summary()];
    }

    private function metadata(Request $request): array
    {
        $required = $request->isMethod('patch') ? 'sometimes|required' : 'required';

        return $request->validate([
            'title' => $required.'|string|max:160',
            'artist' => $required.'|string|max:160',
            'release_type' => ['sometimes', 'required', 'string', Rule::in(array_keys(Album::TRACK_LIMITS))],
            'release_date' => 'nullable|date_format:Y-m-d',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $album = new Album($this->metadata($request));
        $album->user_id = $request->user()->getAuthIdentifier();

        return DB::transaction(function () use ($album) {
            $album->save();

            return response()->json($album->preview(), 201);
        });
    }

    public function show(Request $request, int $album): array
    {
        return $this->owned($request)->findOrFail($album)->preview();
    }

    // Serialize changes on the parent, including numbering and readiness transitions.
    private function change(Request $request, int $album, Closure $edit, File|UploadedFile|null $upload = null): array
    {
        $path = null;
        if ($upload) {
            $path = Storage::disk('local')->putFile("albums/$album", $upload);
            abort_unless($path, 503, 'Could not save the upload.');
        }

        try {
            return DB::transaction(function () use ($request, $album, $edit, $path) {
                $record = $this->owned($request)->lockForUpdate()->findOrFail($album);
                $record->ready_at = null;
                $record->demo_distributed_at = null;
                $edit($record, $path);
                $record->touch();

                return $record->unsetRelation('tracks')->preview();
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function update(Request $request, int $album): array
    {
        return $this->change($request, $album, function (Album $record) use ($request) {
            $record->fill($this->metadata($request));
            if ($record->isDirty('release_type') && $record->tracks()->count() > $record->trackLimit()) {
                throw ValidationException::withMessages(['release_type' => 'Too many tracks for this release type.']);
            }
        });
    }

    public function destroy(Request $request, int $album): Response
    {
        DB::transaction(function () use ($request, $album) {
            $record = $this->owned($request)->lockForUpdate()->findOrFail($album);
            $paths = $record->tracks->flatMap->audioFiles()->merge($record->coverFiles())->all();
            $record->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        });

        return response()->noContent();
    }

    public function uploadCover(Request $request, int $album): array
    {
        $this->owned($request)->findOrFail($album);
        $input = $request->validate([
            'cover' => 'required|file|max:10240|mimetypes:image/jpeg,image/png|dimensions:ratio=1/1,min_width=300,max_width=5000',
            'design' => 'required_with:photo,logo|filled|json|max:4096',
            'photo' => 'file|max:10240|mimetypes:image/jpeg,image/png,image/webp|dimensions:max_width=6000,max_height=6000',
            'logo' => 'file|max:10240|mimetypes:image/jpeg,image/png|dimensions:max_width=6000,max_height=6000',
        ]);
        $design = null;
        if (isset($input['design'])) {
            $font = 'sometimes|nullable|in:editorial,modern,impact,mono,condensed,classic,elegant,rounded,technical,expressive,pirata,metal,glitch,sync,anton,barlow,fraunces,space,pacifico,righteous,unifrakturmaguntia,creepster,nosifer,bungee-shade,monoton,orbitron,audiowide,staatliches,playfair-display,dancing-script,permanent-marker,special-elite,bebas-neue,almendra,cinzel,black-ops-one';
            $design = \Illuminate\Support\Facades\Validator::make(['layout' => json_decode($input['design'], true)], [
                'layout' => 'required|array:version,grid,typography,background,ink,showType,grain,focalX,focalY,titleOffset,fontId,titleBox,imageBox,artistBox,titleScale,textAlign,illustration,artistFont,artistScale,hideArtist,hideTitle,titleText,artistText,zoom,brightness,contrast,saturation,shade,titleTracking,artistTracking,titleUpper,artistUpper,titleEffect,artistEffect,titleEffectColor,artistEffectColor',
                'layout.version' => 'required|integer|in:1',
                'layout.grid' => ['required', 'regex:/^(portrait|flyer|type|blank|(?:[0-9]|10)-[0-9])$/D'],
                'layout.typography' => ['required', 'regex:/^(portrait|flyer|type|blank|(?:[0-9]|10)-[0-9])$/D'],
                'layout.background' => 'required|regex:/^#[0-9a-fA-F]{6}$/D',
                'layout.ink' => 'required|regex:/^#[0-9a-fA-F]{6}$/D',
                'layout.showType' => 'required|boolean',
                'layout.grain' => 'required|integer|between:0,70',
                'layout.focalX' => 'required|numeric|between:0,1',
                'layout.focalY' => 'required|numeric|between:0,1',
                'layout.titleOffset' => 'required|numeric|between:-0.07,0.07',
                'layout.fontId' => $font,
                'layout.artistFont' => $font,
                'layout.titleTracking' => 'sometimes|integer|between:-4,24',
                'layout.artistTracking' => 'sometimes|integer|between:-4,24',
                'layout.titleUpper' => 'sometimes|boolean',
                'layout.artistUpper' => 'sometimes|boolean',
                'layout.titleEffectColor' => 'sometimes|regex:/^#[0-9a-fA-F]{6}$/D',
                'layout.artistEffectColor' => 'sometimes|regex:/^#[0-9a-fA-F]{6}$/D',
                'layout.titleEffect' => 'sometimes|in:plain,shadow,outline,glow',
                'layout.artistEffect' => 'sometimes|in:plain,shadow,outline,glow',
                'layout.artistScale' => 'sometimes|numeric|between:0.5,2',
                'layout.illustration' => 'sometimes|boolean',
                'layout.hideArtist' => 'sometimes|boolean',
                'layout.hideTitle' => 'sometimes|boolean',
                'layout.titleText' => 'sometimes|string|max:160',
                'layout.artistText' => 'sometimes|string|max:160',
                'layout.zoom' => 'sometimes|numeric|between:1,4',
                'layout.brightness' => 'sometimes|integer|between:0,200',
                'layout.contrast' => 'sometimes|integer|between:0,200',
                'layout.saturation' => 'sometimes|integer|between:0,200',
                'layout.shade' => 'sometimes|integer|between:0,100',
                'layout.titleScale' => 'sometimes|numeric|between:0.5,2',
                'layout.textAlign' => 'sometimes|in:left,center,right',
                'layout.titleBox' => 'sometimes|array|list|size:4',
                'layout.imageBox' => 'sometimes|array|list|size:4',
                'layout.artistBox' => 'sometimes|array|list|size:4',
                'layout.titleBox.*' => 'required|numeric|between:0,1',
                'layout.imageBox.*' => 'required|numeric|between:0,1',
                'layout.artistBox.*' => 'required|numeric|between:0,1',
            ])->validate();
            $size = getimagesize($input['cover']->getRealPath());
            if ($input['cover']->getMimeType() !== 'image/png' || $size[0] !== 1600 || $size[1] !== 1600) {
                throw ValidationException::withMessages(['cover' => 'Use the 1600 × 1600 PNG export for an assisted design.']);
            }
        }
        foreach (['cover', 'photo', 'logo'] as $layer) {
            if (isset($input[$layer]) && ! @imagecreatefromstring($input[$layer]->get())) {
                throw ValidationException::withMessages([$layer => 'Unreadable cover image.']);
            }
        }

        $stored = [];
        try {
            foreach (['photo', 'logo'] as $layer) {
                if (isset($input[$layer])) {
                    $path = $input[$layer]->store("albums/$album", 'local');
                    abort_unless($path, 503, 'Could not save the artwork layer.');
                    $stored[$layer] = $path;
                }
            }
            return $this->change($request, $album, function (Album $record, string $path) use ($design, $stored) {
                $old = $record->coverFiles();
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
                $record->cover_path = $path;
                $record->cover_design = $design === null ? null : $design + $stored;
            }, $input['cover']);
        } catch (Throwable $e) {
            Storage::disk('local')->delete(array_values($stored));
            throw $e;
        }
    }

    public function coverLayer(Request $request, int $album, string $layer): BinaryFileResponse
    {
        $record = $this->owned($request)->findOrFail($album);

        return $this->media->send($record->cover_design[$layer] ?? null);
    }

    public function cover(Request $request, int $album): BinaryFileResponse
    {
        return $this->media->send($this->owned($request)->findOrFail($album)->cover_path);
    }

    public function addTrack(Request $request, int $album): JsonResponse
    {
        $this->owned($request)->findOrFail($album);

        return $this->saveTrack($request, $album, $request->only('title', 'upload_id', 'audio', 'auto_master'));
    }

    public function uploadTrack(Request $request, int $album): JsonResponse
    {
        $this->owned($request)->findOrFail($album);
        abort_unless($request->header('Content-Type') === 'application/octet-stream', 415);
        $temp = tmpfile();
        abort_unless($temp, 503, 'Could not receive the upload.');

        try {
            // Bound the actual stream even when the client omits Content-Length.
            $size = stream_copy_to_stream($request->getContent(true), $temp, AlbumMedia::MAX_AUDIO_BYTES + 1);
            abort_if($size === false || ! fflush($temp), 503, 'Could not receive the upload.');
            abort_if($size > AlbumMedia::MAX_AUDIO_BYTES, 413, 'Maximum track size is 200 MiB.');
            if ($size === 0 || $size !== (int) $request->header('Content-Length', $size)) {
                throw ValidationException::withMessages(['audio' => 'Incomplete audio upload.']);
            }

            return $this->saveTrack($request, $album, [
                'title' => trim(rawurldecode($request->header('X-Track-Title', ''))),
                'upload_id' => $request->header('X-Upload-Id'),
                'auto_master' => $request->header('X-Auto-Master', '0'),
                'audio' => new File(stream_get_meta_data($temp)['uri']),
            ]);
        } finally {
            fclose($temp);
        }
    }

    private function saveTrack(Request $request, int $album, array $input): JsonResponse
    {
        $data = Validator::make($input, [
            'title' => 'required|string|max:160',
            'upload_id' => 'sometimes|uuid',
            'auto_master' => 'sometimes|boolean',
            'audio' => 'required|file|max:'.(AlbumMedia::MAX_AUDIO_BYTES / 1024).'|mimetypes:audio/mpeg,audio/wav,audio/x-wav,audio/wave,audio/flac,audio/x-flac',
        ])->validate();
        $duration = $this->media->duration($data['audio']);
        $save = function (Album $record, string $path) use ($data, $duration) {
            $count = $record->tracks()->count();
            if ($count >= $record->trackLimit()) {
                throw ValidationException::withMessages(['tracks' => 'Track limit reached.']);
            }
            $item = $record->tracks()->create([
                'upload_id' => $data['upload_id'] ?? null,
                'title' => $data['title'], 'position' => $count + 1,
                'audio_path' => $path, 'duration_ms' => $duration,
            ]);
            if ($data['auto_master'] ?? false) {
                MasterAlbumTrack::schedule($item);
            }
        };

        return DB::transaction(function () use ($request, $album, $data, $save) {
            // Serialize retries before storing a second file or resetting approval.
            if (isset($data['upload_id'])) {
                $record = $this->owned($request)->lockForUpdate()->findOrFail($album);
                if ($record->tracks()->where('upload_id', $data['upload_id'])->exists()) {
                    return response()->json($record->preview());
                }
            }

            return response()->json($this->change($request, $album, $save, $data['audio']), 201);
        });
    }

    public function audio(Request $request, int $album, int $track): BinaryFileResponse
    {
        $item = $this->owned($request)->findOrFail($album)->tracks()->findOrFail($track);

        return $this->media->send($item->audioPath($request->validate(['version' => 'in:original,master'])['version'] ?? null));
    }

    public function waveform(Request $request, int $album, int $track): JsonResponse
    {
        $item = $this->owned($request)->findOrFail($album)->tracks()->findOrFail($track);
        $path = $item->audioPath($request->validate(['version' => 'in:original,master'])['version'] ?? null);
        abort_unless($path, 404);
        $peaks = $this->media->peaks($path, $item->duration_ms);

        return response()->json(['peaks' => $peaks], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function mastering(Request $request, int $album, int $track): array
    {
        $action = $request->validate(['action' => 'required|in:original,master,retry'])['action'];

        return $this->change($request, $album, function (Album $record) use ($track, $action) {
            $item = $record->tracks()->findOrFail($track);
            if ($action === 'retry') {
                abort_unless($item->master_status === 'failed', 409);
                MasterAlbumTrack::schedule($item);
                return;
            }
            if ($action === 'master') {
                abort_unless($item->master_path && Storage::disk('local')->exists($item->master_path), 409);
            } elseif (! $item->master_path) {
                $item->master_status = 'off';
                $item->master_attempt = null;
            }
            $item->use_master = $action === 'master';
            $item->save();
        });
    }

    public function renameTrack(Request $request, int $album, int $track): array
    {
        return $this->change($request, $album, function (Album $record) use ($request, $track) {
            $item = $record->tracks()->findOrFail($track);
            $data = $request->validate([
                'title' => 'required|string|max:160',
                'catalog' => 'sometimes|array:primary_artist,credits,featuring,language,territories,isrc,explicit',
                'catalog.primary_artist' => 'required_with:catalog|string|max:180',
                'catalog.credits' => 'nullable|string|max:1000',
                'catalog.featuring' => 'nullable|string|max:500',
                'catalog.language' => 'nullable|string|regex:/^[a-z]{2,3}(-[A-Z]{2})?$/',
                'catalog.territories' => 'nullable|string|max:500',
                'catalog.isrc' => 'nullable|string|regex:/^[A-Z]{2}[A-Z0-9]{3}[0-9]{7}$/',
                'catalog.explicit' => 'sometimes|boolean',
            ]);
            if (isset($data['catalog'])) {
                $catalog = $data['catalog'];
                if (isset($catalog['isrc']) && $record->tracks->contains(fn ($other) =>
                    $other->id !== $item->id && ($other->catalog['isrc'] ?? null) === $catalog['isrc']
                )) {
                    throw ValidationException::withMessages(['catalog.isrc' => 'Another track already uses this ISRC.']);
                }
                $item->catalog = $catalog + ($item->catalog ?? []);
            }
            $item->title = $data['title'];
            $item->save();
        });
    }

    public function reorder(Request $request, int $album): array
    {
        return $this->change($request, $album, function (Album $record) use ($request) {
            $data = $request->validate([
                'track_ids' => 'required|array|list|max:'.Album::MAX_TRACKS,
                'track_ids.*' => 'integer:strict|distinct',
            ]);
            $record->reorder($data['track_ids']);
        });
    }

    public function removeTrack(Request $request, int $album, int $track): array
    {
        return $this->change($request, $album, function (Album $record) use ($track) {
            $item = $record->tracks()->findOrFail($track);
            $item->delete();
            $record->reorder($record->tracks->modelKeys());
            DB::afterCommit(fn () => Storage::disk('local')->delete($item->audioFiles()));
        });
    }

    public function distribute(Request $request, int $album): array
    {
        return DB::transaction(function () use ($request, $album) {
            $record = $this->owned($request)->lockForUpdate()->findOrFail($album);
            if ($record->preview()['status'] !== 'ready') {
                throw ValidationException::withMessages(['album' => 'Approve a complete album before simulation.']);
            }
            if (! $record->demo_distributed_at) {
                app(DistributionAllowance::class)->reserve($record->user_id, $album, null);
                $record->demo_distributed_at = now()->toDateTimeString();
                $record->save();
            }

            return $record->preview();
        });
    }

    public function ready(Request $request, int $album): array
    {
        return $this->change($request, $album, function (Album $record) use ($request) {
            $request->validate(['rights_consent' => 'required|accepted']);
            if ($issues = $record->preview()['issues']) {
                throw ValidationException::withMessages($issues);
            }
            $record->ready_at = now();
        });
    }
}
