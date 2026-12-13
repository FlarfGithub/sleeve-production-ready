<?php

namespace App\Http\Controllers;

use App\Services\MockSubscription;
use App\Services\DistributionAllowance;
use App\Services\SubscriptionPlans;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class SubscriptionController extends Controller
{
    public function page(Request $request, MockSubscription $subscription)
    {
        return Inertia::render('Subscription', [
            'catalog' => SubscriptionPlans::catalog(),
            'subscription' => $subscription->summary($request->user()->id),
            'history' => $subscription->history($request->user()->id),
            'distribution' => app(DistributionAllowance::class)->terms($request->user()->id),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function checkout(Request $request, MockSubscription $subscription, DistributionAllowance $distribution)
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::in(array_keys(SubscriptionPlans::PLANS))],
            'revision' => 'required|integer:strict|min:0',
            'outcome' => 'required|in:approved,declined',
            'confirm' => 'required|accepted',
        ]);
        abort_if(array_diff(array_keys($request->all()), array_keys($data)), 422, 'Only simulated checkout fields are accepted.');

        $userId = $request->user()->id;
        $result = $subscription->change($userId, $data['plan'], $data['revision'], $data['outcome']);
        $result['distributionUsed'] = $distribution->terms($userId)['used'];

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
