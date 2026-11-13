<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $r)
    {
        $b = Tenant::business();
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        [$from, $to, $lf, $lt] = ReportService::period($b, $r->input('from'), $r->input('to'));
        $summary = ReportService::summary($b, $from, $to);
        $offers = ReportService::byOffer($b, $from, $to);
        $label = $lf->format('M j, Y').' – '.$lt->format('M j, Y');
        $narrative = ReportService::narrative($summary, $label);

        return view('app.reports', compact('b', 'summary', 'offers', 'lf', 'lt', 'label', 'narrative'));
    }
}
