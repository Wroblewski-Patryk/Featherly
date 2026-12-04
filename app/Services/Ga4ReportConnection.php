<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class Ga4ReportConnection
{
    public static function saved(): ?object
    {
        return DB::table('ga4_report_connection')->where('id', 1)->first();
    }

    public static function credentials(?object $connection): ?array
    {
        if (!$connection) {
            return null;
        }
        try {
            return self::parse(Crypt::decryptString($connection->encrypted_credentials));
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return null;
        }
    }

    public static function parse(string $input): ?array
    {
        $data = json_decode($input, true);
        if (($data['type'] ?? null) !== 'service_account' || !is_string($data['private_key'] ?? null)
            || !is_string($data['client_email'] ?? null) || !filter_var($data['client_email'], FILTER_VALIDATE_EMAIL)
            || !str_ends_with(strtolower($data['client_email']), '.gserviceaccount.com')) {
            return null;
        }
        $key = openssl_pkey_get_private($data['private_key']);
        $details = $key ? openssl_pkey_get_details($key) : false;
        if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            return null;
        }

        // No caller-supplied endpoint, audience, domain delegation or other scope.
        return ['type' => 'service_account', 'client_email' => $data['client_email'], 'private_key' => $data['private_key']];
    }

    public static function store(string $property, array $credentials): void
    {
        DB::table('ga4_report_connection')->upsert([
            ['id' => 1, 'property_id' => $property, 'encrypted_credentials' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR))],
        ], ['id'], ['property_id', 'encrypted_credentials']);
    }

    public static function disconnect(): void
    {
        DB::table('ga4_report_connection')->where('id', 1)->delete();
    }
}
