<?php

namespace App\Services\AdminSearch;

use App\Models\User;

class AdminSearchManager
{
    /**
     * @param  iterable<AdminSearchProvider>  $providers
     */
    public function __construct(private readonly iterable $providers)
    {
    }

    /**
     * @return array<int, array<string, int|string|float|null>>
     */
    public function search(User $user, string $query, int $perProviderLimit = 5): array
    {
        $results = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->search($user, $query, $perProviderLimit) as $result) {
                $results[] = $result->toArray();
            }
        }

        usort($results, static function (array $a, array $b): int {
            return ($b['score'] <=> $a['score']);
        });

        return $results;
    }
}
