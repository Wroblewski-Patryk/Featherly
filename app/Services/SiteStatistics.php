<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\SharedInertiaCache;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SiteStatistics
{
    public const SETTING = 'local_site_statistics_enabled';

    public const PAGE_ATTRIBUTE = 'featherly_public_view';

    public static function enabled(): bool
    {
        $settings = Cache::rememberForever(SharedInertiaCache::keySettings(), fn () => Setting::pluck('value', 'key')->all());

        return in_array($settings[self::SETTING] ?? false, [true, 1, '1'], true);
    }

    public function record(Request $request): void
    {
        $path = '/'.trim($request->getPathInfo(), '/');
        $locale = app()->getLocale();
        if (strlen($path) > 512 || str_starts_with($path, '//')
            || !preg_match('#^/[\pL\pN/_.%~-]*$#uD', $path)
            || !preg_match('/^[a-z]{2}(?:[-_][a-zA-Z]{2})?$/D', $locale)) {
            return;
        }

        DB::table('site_view_totals')->upsert([[
            'day' => now('UTC')->toDateString(),
            'locale' => $locale,
            'path_digest' => hash('sha256', $path),
            'path' => $path,
            'source' => $this->source($request->headers->get('referer')),
            'view_count' => 1,
        ]], ['day', 'locale', 'path_digest', 'source'], ['view_count' => DB::raw('site_view_totals.view_count + 1')]);
    }

    private function source(?string $referrer): string
    {
        if (!$referrer) {
            return 'direct';
        }
        $host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($referrer, PHP_URL_SCHEME));
        if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
            return 'other';
        }
        $site = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
        if (preg_replace('/^www\./', '', $site) === preg_replace('/^www\./', '', $host)) {
            return 'internal';
        }
        foreach ([
            'search' => ['google.com', 'google.pl', 'google.ch', 'google.de', 'google.fr', 'google.co.uk', 'bing.com', 'duckduckgo.com', 'search.yahoo.com', 'ecosia.org'],
            'social' => ['facebook.com', 'instagram.com', 'linkedin.com', 'twitter.com', 'x.com', 'youtube.com', 'tiktok.com', 'reddit.com', 'pinterest.com', 't.co'],
        ] as $source => $domains) {
            foreach ($domains as $domain) {
                if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                    return $source;
                }
            }
        }

        return 'other';
    }

    public function report(string $from, string $to, ?string $locale): array
    {
        $rows = DB::table('site_view_totals')->whereBetween('day', [$from, $to])
            ->when($locale, fn ($query) => $query->where('locale', $locale));
        $daily = (clone $rows)->selectRaw('day, SUM(view_count) AS total')->groupBy('day')->pluck('total', 'day');
        $dailyTotals = new Collection;
        for ($date = Carbon::parse($from, 'UTC'); $date->toDateString() <= $to; $date->addDay()) {
            $day = $date->toDateString();
            $dailyTotals->push(['date' => $day, 'views' => (int) ($daily[$day] ?? 0)]);
        }
        $top = (clone $rows)->selectRaw('path, SUM(view_count) AS views')->groupBy('path')
            ->orderByDesc('views')->orderBy('path')->limit(15)->get()
            ->map(fn ($row) => ['path' => $row->path, 'views' => (int) $row->views]);
        $sources = (clone $rows)->selectRaw('source, SUM(view_count) AS views')->groupBy('source')->orderByDesc('views')->orderBy('source')->get()
            ->map(fn ($row) => ['source' => $row->source, 'views' => (int) $row->views]);

        return [
            'views' => $dailyTotals->sum('views'),
            'paths' => (clone $rows)->distinct()->count('path_digest'),
            'days' => $dailyTotals,
            'top' => $top,
            'sources' => $sources,
        ];
    }
}
