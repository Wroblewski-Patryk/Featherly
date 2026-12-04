<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class Ga4Report
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const API = 'https://analyticsdata.googleapis.com/v1beta/properties/';

    public function fetch(object $connection, array $credentials, string $start, string $end): array
    {
        if (!preg_match('/^[1-9][0-9]{2,19}$/D', $connection->property_id)) {
            throw new RuntimeException('configuration');
        }
        $key = 'featherly:ga4-report:v1:'.hash('sha256', implode(':', [
            $connection->property_id, $connection->encrypted_credentials, $start, $end,
        ]));
        try {
            return Cache::remember($key, now()->addMinutes(5), fn () => $this->request($connection, $credentials, $start, $end));
        } catch (ConnectionException) {
            throw new RuntimeException('network');
        }
    }

    private function request(object $connection, array $credentials, string $start, string $end): array
    {
        $token = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->assertion($credentials),
        ]);
        $this->ensureSuccess($token, 'credentials');
        $access = $token->json('access_token');
        if (!is_string($access) || strlen($access) > 4096 || !preg_match('~^[A-Za-z0-9._/+\-=]+$~D', $access)) {
            throw new RuntimeException('credentials');
        }

        $range = ['dateRanges' => [['startDate' => $start, 'endDate' => $end]]];
        $views = ['name' => 'screenPageViews'];
        $sessions = ['name' => 'sessions'];
        $response = Http::acceptJson()->withToken($access)->withoutRedirecting()->connectTimeout(3)->timeout(12)
            ->post(self::API.$connection->property_id.':batchRunReports', ['requests' => [
                $range + ['metrics' => [$views, ['name' => 'activeUsers'], $sessions], 'limit' => '1'],
                $range + ['dimensions' => [['name' => 'date']], 'metrics' => [$views],
                    'orderBys' => [['dimension' => ['dimensionName' => 'date']]], 'limit' => '366'],
                $range + ['dimensions' => [['name' => 'pagePath']], 'metrics' => [$views],
                    'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]], 'limit' => '15'],
                $range + ['dimensions' => [['name' => 'sessionDefaultChannelGroup']], 'metrics' => [$sessions],
                    'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]], 'limit' => '15'],
            ]]);
        $this->ensureSuccess($response, 'provider');
        $reports = $response->json('reports');
        if (!is_array($reports) || !array_is_list($reports) || count($reports) !== 4
            || collect($reports)->contains(fn ($item) => !is_array($item))) {
            throw new RuntimeException('provider');
        }

        $total = $reports[0]['rows'][0] ?? [];
        $total = is_array($total) ? $total : [];
        $timezone = data_get($reports[0], 'metadata.timeZone');
        return [
            'totals' => [
                'views' => $this->metric($total, 0),
                'activeUsers' => $this->metric($total, 1),
                'sessions' => $this->metric($total, 2),
            ],
            'days' => $this->rows($reports[1], 'date', 366),
            'pages' => $this->rows($reports[2], 'path', 15),
            'channels' => $this->rows($reports[3], 'channel', 15),
            'timezone' => is_string($timezone) ? mb_substr($timezone, 0, 100) : '',
            'thresholded' => collect($reports)->contains(fn ($item) => data_get($item, 'metadata.subjectToThresholding') === true),
            'sampled' => collect($reports)->contains(fn ($item) => !empty(data_get($item, 'metadata.samplingMetadatas'))),
            'fetchedAt' => now()->toIso8601String(),
        ];
    }

    private function rows(mixed $report, string $type, int $limit): array
    {
        $rows = [];
        foreach (array_slice((array) ($report['rows'] ?? []), 0, $limit) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $value = data_get($row, 'dimensionValues.0.value');
            $count = $this->metric($row, 0);
            if (!is_string($value) || $count === null) {
                continue;
            }
            if ($type === 'date') {
                if (!preg_match('/^([0-9]{4})([0-9]{2})([0-9]{2})$/D', $value, $parts)
                    || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    continue;
                }
                $value = "$parts[1]-$parts[2]-$parts[3]";
            } elseif ($type === 'path') {
                $value = preg_split('/[?#]/', $value, 2)[0];
            }
            $rows[] = ['label' => mb_substr($value, 0, 512), 'count' => $count];
        }

        return $rows;
    }

    private function metric(array $row, int $index): ?int
    {
        $value = data_get($row, "metricValues.{$index}.value");

        return is_numeric($value) && (float) $value >= 0 && (float) $value < PHP_INT_MAX ? (int) $value : null;
    }

    private function ensureSuccess(Response $response, string $fallback): void
    {
        if (!$response->successful()) {
            throw new RuntimeException(match ($response->status()) {
                403, 404 => 'permission',
                429 => 'quota',
                default => $fallback,
            });
        }
    }

    private function assertion(array $credentials): string
    {
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $time = now()->timestamp;
        $head = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $body = $encode(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
            'aud' => self::TOKEN_URL,
            'iat' => $time,
            'exp' => $time + 300,
        ], JSON_THROW_ON_ERROR));
        $signed = $head.'.'.$body;
        if (!openssl_sign($signed, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('credentials');
        }

        return $signed.'.'.$encode($signature);
    }
}
