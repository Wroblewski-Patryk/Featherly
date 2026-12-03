<?php

namespace App\Services;

use App\Exceptions\StoredHtmlSanitizationException;
use App\Models\Template;
use Illuminate\Http\Request;

final class PublicPopups
{
    public function __construct(private readonly BlockContentService $blocks) {}

    public function forRequest(Request $request): array
    {
        $path = $this->path(rawurldecode($request->getPathInfo()));
        $locale = '/'.app()->getLocale();
        $localPath = $path === $locale ? '/' : (str_starts_with($path, $locale.'/') ? substr($path, strlen($locale)) : $path);
        $public = [];

        foreach (Template::query()->where('type', Template::TYPE_POPUP)->where('is_active', true)->orderBy('id')->cursor() as $popup) {
            $rules = $popup->popup_rules ?? [];
            $matches = match ($rules['scope'] ?? '') {
                'all' => true,
                'home' => $localPath === '/',
                'paths' => collect($rules['paths'] ?? [])->contains(fn ($entry) => is_string($entry)
                    && in_array($this->path(rawurldecode($entry)), [$path, $localPath], true)),
                default => false,
            };

            if (!$matches || !in_array($rules['trigger'] ?? null, ['manual', 'delay', 'scroll'], true) || !$popup->content) {
                continue;
            }
            try {
                $content = $this->blocks->resolveReferences($popup->content);
            } catch (StoredHtmlSanitizationException $exception) {
                report($exception);
                continue;
            }
            $public[] = [
                'id' => $popup->id,
                'title' => $popup->title,
                'content' => $content,
                'trigger' => $rules['trigger'],
                'delay' => (int) ($rules['delay'] ?? 5),
                'scroll' => (int) ($rules['scroll'] ?? 50),
                'frequency' => $rules['frequency'] ?? 'session',
            ];
        }

        return $public;
    }

    private function path(string $path): string
    {
        return '/'.trim($path, '/');
    }
}
