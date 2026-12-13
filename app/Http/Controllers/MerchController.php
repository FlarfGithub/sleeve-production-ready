<?php

namespace App\Http\Controllers;

use App\Services\Merch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class MerchController extends Controller
{
    private function owned(Request $request)
    {
        return DB::table('merch_products as m')->join('artists as a', 'a.id', '=', 'm.artist_id')
            ->join('releases as r', function ($join) {
                $join->on('r.id', '=', 'm.release_id')->on('r.artist_id', '=', 'm.artist_id');
            })
            ->where('a.user_id', $request->user()->id)->select('m.*', 'r.title as release_title');
    }

    public function index(Request $request)
    {
        return ['products' => $this->owned($request)->orderByDesc('m.id')->get()->map(fn ($p) => Merch::summary($p))];
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'release_id' => 'required|integer|exists:releases,id',
            'kind' => 'required|in:shirt,poster',
            'title' => 'required|string|max:120',
            'design' => 'required|array', 'design.text' => 'required|string|max:200', 'design.color' => 'required|regex:/^#[0-9a-f]{6}$/i',
            'design.size' => 'nullable|in:small,medium,large', 'design.position' => 'nullable|in:center,top-left,top-right',
            'price_eur' => 'required|integer|min:5|max:200',
            'allow_pickup' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $id = DB::transaction(function () use ($data, $user) {
            $release = DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
                ->where('a.user_id', $user->id)->where('r.id', $data['release_id'])->select('r.*')->firstOrFail();

            $result = Merch::generate($data['kind'], $data['design'], $release);
            $artworkPath = 'merch/'.$release->id.'/'.$data['kind'].'_'.Str::random(12).'.png';
            $disk = Storage::disk(config('media.disk'));
            abort_unless($disk->put($artworkPath, $result['print'], 'private'), 500, 'Unable to save print artwork.');

            $mockupPath = 'merch/'.$release->id.'/mockup_'.Str::random(12).'.png';
            try {
                abort_unless($disk->put($mockupPath, $result['mockup'], 'private'), 500, 'Unable to save mockup.');
                $id = DB::table('merch_products')->insertGetId([
                    'artist_id' => $release->artist_id, 'release_id' => $release->id,
                    'product_type' => $data['kind'], 'print_artwork_url' => $artworkPath,
                    'mockup_url' => $mockupPath, 'dpi_verified' => false,
                    'price_eur' => $data['price_eur'], 'allow_concert_pickup' => $data['allow_pickup'] ?? false,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (\Throwable $exception) {
                $disk->delete([$artworkPath, $mockupPath]);
                throw $exception;
            }
            return $id;
        });
        $product = $this->owned($request)->where('m.id', $id)->firstOrFail();

        return response()->json(['id' => $id, 'product' => Merch::summary($product)], 201);
    }

    public function download(Request $request, int $id, string $file)
    {
        $product = $this->owned($request)->where('m.id', $id)->firstOrFail();

        $path = match ($file) {
            'mockup' => $product->mockup_url,
            'print' => $product->print_artwork_url,
            default => abort(404),
        };

        $disk = Storage::disk(config('media.disk'));
        abort_unless(is_string($path) && $path !== '' && $disk->exists($path), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        return $file === 'mockup'
            ? $disk->response($path, null, $headers)
            : $disk->download($path, null, $headers);
    }
}
