<?php

namespace App\Http\Controllers;

use App\Services\MockRoyalties;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class RoyaltyController extends Controller
{
    public function __construct(private MockRoyalties $royalties) {}

    public function page(Request $request)
    {
        return Inertia::render('Royalties', ['statement' => $this->royalties->overview($request->user()->id)])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request)
    {
        $data = $request->validate([
            'slot' => 'required|integer:strict|min:1', 'platform' => 'required|string|max:80',
            'grossCents' => 'required|integer:strict|between:1,100000000',
            'month' => 'required|date_format:Y-m-d', 'plan' => 'required|string|max:24',
            'confirm' => 'required|accepted',
        ]);
        abort_if(array_diff_key($request->all(), $data), 422);
        $this->royalties->report($request->user()->id, $data);
        return response()->json($this->royalties->overview($request->user()->id), 201)->header('Cache-Control', 'no-store');
    }

    public function withdraw(Request $request)
    {
        $data = $request->validate([
            'expectedCents' => 'required|integer:strict|min:1', 'revision' => 'required|integer:strict|min:1',
            'confirm' => 'required|accepted',
        ]);
        abort_if(array_diff_key($request->all(), $data), 422);
        $this->royalties->withdraw($request->user()->id, $data['expectedCents'], $data['revision']);
        return response()->json($this->royalties->overview($request->user()->id))->header('Cache-Control', 'no-store');
    }

    public function export(Request $request)
    {
        $lines = $this->royalties->lines($request->user()->id)->orderBy('id');
        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Demo ID', 'Month UTC', 'Title', 'Platform', 'Plan', 'Rate %', 'Gross EUR', 'Sleeve EUR', 'Artist EUR', 'Demo payout'], escape: '');
            $money = static fn ($cents) => number_format($cents / 100, 2, '.', '');
            foreach ($lines->lazyById() as $line) {
                $title = preg_match('/^[\s\p{Z}]*[=+\-@]/u', $line->title) ? "'".$line->title : $line->title;
                fputcsv($out, [$line->id, $line->month, $title, $line->platform, $line->plan,
                    $line->commission_bps / 100, $money($line->gross_cents), $money($line->fee_cents),
                    $money($line->gross_cents - $line->fee_cents), $line->payout_id], escape: '');
            }
            fclose($out);
        }, 'sleeve-royalties-demo.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
