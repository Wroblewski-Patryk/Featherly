<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Setting;
use App\Services\SiteStatistics;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class SiteStatisticsController extends Controller
{
    public function index(Request $request, SiteStatistics $statistics)
    {
        $today = now('UTC');
        $filters = Validator::make([
            'from' => $request->query('from', $today->copy()->subDays(29)->toDateString()),
            'to' => $request->query('to', $today->toDateString()),
            'content_locale' => $request->query('content_locale') ?: null,
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today->toDateString()],
            'content_locale' => ['nullable', 'string', 'max:12', Rule::exists('languages', 'code')],
        ])->validate();
        if (Carbon::parse($filters['from'], 'UTC')->diffInDays(Carbon::parse($filters['to'], 'UTC')) > 365) {
            throw ValidationException::withMessages(['from' => app()->getLocale() === 'pl'
                ? 'Wybierz zakres do 366 dni.' : 'Choose a range of up to 366 days.']);
        }

        return Inertia::render('Admin/Statistics/Index', [
            'enabled' => SiteStatistics::enabled(),
            'filters' => $filters,
            'report' => $statistics->report($filters['from'], $filters['to'], $filters['content_locale']),
            'contentLanguages' => Language::orderBy('name')->get(['code', 'name']),
            'today' => $today->toDateString(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        Setting::updateOrCreate(['key' => SiteStatistics::SETTING], ['value' => (bool) $data['enabled']]);

        return redirect()->back();
    }
}
