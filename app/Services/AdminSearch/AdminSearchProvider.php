<?php

namespace App\Services\AdminSearch;

use App\Models\User;

interface AdminSearchProvider
{
    public function key(): string;

    /**
     * @return array<int, AdminSearchResult>
     */
    public function search(User $user, string $query, int $limit = 5): array;
}
