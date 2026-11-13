<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Membership;
use App\Support\Audit;
use Illuminate\Http\Request;

class OnboardingController extends Controller
{
    public function show(Request $r)
    {
        if ($r->user()->businesses()->exists()) {
            return redirect()->route('app.overview');
        }

        return view('app.onboarding', ['timezones' => \DateTimeZone::listIdentifiers(\DateTimeZone::ASIA)]);
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'timezone' => 'required|timezone:all',
            'pickup_address' => 'nullable|string|max:255',
            'pickup_instructions' => 'nullable|string|max:1000',
        ]);
        $b = Business::create($data + ['currency' => 'PHP', 'mode' => 'test']);
        Membership::create(['business_id' => $b->id, 'user_id' => $r->user()->id, 'role' => 'owner']);
        $r->user()->forceFill(['current_business_id' => $b->id])->save();
        Audit::log('business.created', $b, [], $b->id);

        return redirect()->route('app.overview')->with('success', 'Business created in test mode. Start by adding products.');
    }
}
