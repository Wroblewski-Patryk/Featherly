<?php

namespace App\Services\AdminSearch\Providers;

use App\Models\User;
use App\Services\AdminSearch\AdminSearchProvider;
use App\Services\AdminSearch\AdminSearchResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

abstract class AbstractLocalizedContentSearchProvider implements AdminSearchProvider
{
    /**
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    abstract protected function resultType(): string;

    abstract protected function editRouteName(): string;

    protected function canList(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', $this->modelClass());
    }

    protected function canOpen(User $user, Model $record): bool
    {
        return Gate::forUser($user)->allows('update', $record);
    }

    protected function slugColumn(string $locale): string
    {
        return "slug->{$locale}";
    }

    protected function recordSlug(Model $record): mixed
    {
        return $record->getAttribute('slug');
    }

    public function search(User $user, string $query, int $limit = 5): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $locale = app()->getLocale();
        $modelClass = $this->modelClass();
        if (!$this->canList($user)) {
            return [];
        }

        $records = $modelClass::query()
            ->where(function ($builder) use ($query, $locale) {
                $builder
                    ->where("title->{$locale}", 'like', '%' . $query . '%')
                    ->orWhere($this->slugColumn($locale), 'like', '%' . $query . '%');
            })
            ->latest('updated_at')
            ->limit(max(5, $limit * 4))
            ->get();

        $results = $records
            ->filter(fn (Model $record) => $this->canOpen($user, $record))
            ->map(function ($record) use ($query, $locale) {
                $id = $record->getKey();
                $status = $record->getAttribute('status');
                $title = $this->resolveLocalizedValue($record->getAttribute('title'), $locale, "Untitled #{$id}");
                $slug = $this->resolveLocalizedValue($this->recordSlug($record), $locale, (string) $id);

                return new AdminSearchResult(
                    type: $this->resultType(),
                    id: $id,
                    title: $title,
                    url: route($this->editRouteName(), [
                        'locale' => app()->getLocale(),
                        $this->resultType() => $id,
                    ]),
                    subtitle: sprintf('%s · %s', $status ?? 'draft', $slug),
                    score: $this->calculateScore($query, $title, $slug, (string) ($status ?? 'draft')),
                );
            })
            ->sortByDesc(fn (AdminSearchResult $result) => $result->score)
            ->take($limit)
            ->values()
            ->all();

        return $results;
    }

    private function calculateScore(string $query, string $title, string $slug, string $status): float
    {
        $query = mb_strtolower($query);
        $title = mb_strtolower($title);
        $slug = mb_strtolower($slug);
        $score = 0.45;

        if ($title === $query) {
            $score = 1.0;
        } elseif (str_starts_with($title, $query)) {
            $score = 0.9;
        } elseif (str_contains($title, $query)) {
            $score = 0.75;
        } elseif ($slug === $query) {
            $score = 0.65;
        } elseif (str_starts_with($slug, $query)) {
            $score = 0.55;
        }

        $statusBoost = match ($status) {
            'published' => 0.03,
            'planned' => 0.015,
            default => 0.0,
        };

        return $score + $statusBoost;
    }

    private function resolveLocalizedValue(mixed $rawValue, string $locale, string $fallback): string
    {
        if (is_string($rawValue) && $rawValue !== '') {
            return $rawValue;
        }

        if (!is_array($rawValue)) {
            return $fallback;
        }

        $localized = trim((string) ($rawValue[$locale] ?? ''));
        if ($localized !== '') {
            return $localized;
        }

        foreach ($rawValue as $value) {
            $candidate = trim((string) $value);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return $fallback;
    }
}
