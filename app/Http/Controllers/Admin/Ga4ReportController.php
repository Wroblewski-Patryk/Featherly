<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ga4Report;
use App\Services\Ga4ReportConnection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use RuntimeException;

final class Ga4ReportController extends Controller
{
    public function index()
    {
        $config = Ga4ReportConnection::saved();
        $today = now('UTC');

        return Inertia::render('Admin/Statistics/Ga4', [
            'connection' => [
                'configured' => Ga4ReportConnection::credentials($config) !== null,
                'property' => $config?->property_id,
            ],
            'defaultRange' => ['from' => $today->copy()->subDays(29)->toDateString(), 'to' => $today->toDateString()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->only('property_id', 'ga4_credentials'), [
            'property_id' => ['required', 'string', 'regex:/^[1-9][0-9]{2,19}$/D'],
            'ga4_credentials' => ['nullable', 'string', 'max:16384'],
        ]);
        if ($validator->fails()) {
            return $this->json(['code' => $validator->errors()->has('property_id') ? 'property' : 'configuration'], 422);
        }
        $data = $validator->validated();
        $credentials = !empty($data['ga4_credentials'])
            ? Ga4ReportConnection::parse($data['ga4_credentials'])
            : Ga4ReportConnection::credentials(Ga4ReportConnection::saved());
        if (!$credentials) {
            // Always return JSON; the private input must never become old form input.
            return $this->json(['code' => 'configuration'], 422);
        }
        Ga4ReportConnection::store($data['property_id'], $credentials);

        return $this->json(['configured' => true, 'property' => $data['property_id']]);
    }

    public function destroy(): JsonResponse
    {
        Ga4ReportConnection::disconnect();

        return $this->json(['configured' => false, 'property' => null]);
    }

    public function report(Request $request, Ga4Report $ga4): JsonResponse
    {
        $input = Validator::make($request->only('from', 'to'), [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.now('UTC')->toDateString()],
        ]);
        if ($input->fails()) {
            return $this->json(['code' => 'range'], 422);
        }
        $data = $input->validated();
        if (Carbon::parse($data['from'], 'UTC')->diffInDays(Carbon::parse($data['to'], 'UTC')) > 365) {
            return $this->json(['code' => 'range'], 422);
        }
        $connection = Ga4ReportConnection::saved();
        $credentials = Ga4ReportConnection::credentials($connection);
        if (!$credentials) {
            return $this->json(['code' => 'configuration'], 422);
        }
        try {
            return $this->json($ga4->fetch($connection, $credentials, $data['from'], $data['to']));
        } catch (RuntimeException $error) {
            $codes = ['configuration', 'credentials', 'permission', 'quota', 'network', 'provider'];
            $code = in_array($error->getMessage(), $codes, true) ? $error->getMessage() : 'provider';

            return $this->json(['code' => $code], 502);
        }
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
