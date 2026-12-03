<?php

namespace App\Services\AdminSearch\Providers;

use App\Models\Media;
use App\Models\User;
use App\Services\AdminSearch\AdminSearchProvider;
use App\Services\AdminSearch\AdminSearchResult;
use Illuminate\Database\Eloquent\Builder;

final class MediaSearchProvider implements AdminSearchProvider
{
    public function key(): string
    {
        return 'media';
    }

    public function search(User $user, string $query, int $limit = 5): array
    {
        $term = trim($query);
        if (!$user->can('manage-content') || $term === '') {
            return [];
        }

        $needle = mb_strtolower($term);

        return Media::query()
            ->where(fn (Builder $builder) => $builder
                ->where('path', 'like', "%{$term}%")
                ->orWhere('alt_text', 'like', "%{$term}%"))
            ->latest('id')
            ->limit(max(5, $limit * 4))
            ->get(['id', 'path', 'alt_text'])
            ->map(function (Media $media) use ($needle) {
                $filename = basename(parse_url($media->path, PHP_URL_PATH) ?: $media->path);
                $alt = trim((string) $media->alt_text);
                $keys = [mb_strtolower($filename), mb_strtolower($alt)];
                $score = match (true) {
                    in_array($needle, $keys, true) => 1.0,
                    str_starts_with($keys[0], $needle), str_starts_with($keys[1], $needle) => 0.9,
                    default => 0.75,
                };

                return new AdminSearchResult(
                    type: 'media',
                    id: $media->id,
                    title: $alt ?: $filename,
                    url: route('admin.media.index', ['preview' => $media->id]),
                    subtitle: $alt ? $filename : null,
                    score: $score,
                );
            })->sortByDesc(fn (AdminSearchResult $result) => $result->score)
            ->take($limit)->values()->all();
    }
}
