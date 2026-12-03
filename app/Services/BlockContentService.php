<?php

namespace App\Services;

use App\Exceptions\StoredHtmlSanitizationException;
use App\Models\Template;

class BlockContentService
{
    private const MAX_REFERENCE_DEPTH = 5;

    public function __construct(private readonly StoredHtmlSanitizer $storedHtmlSanitizer) {}

    /**
     * Recursively resolve template references in a block structure.
     */
    public function resolveReferences(array $content, int $depth = 0, ?array $templateMap = null): array
    {
        $resolved = $this->resolveReferencesRecursively($content, $depth, $templateMap);

        return $this->storedHtmlSanitizer->sanitizeTree($resolved);
    }

    private function resolveReferencesRecursively(array $content, int $depth, ?array $templateMap): array
    {
        if ($depth > self::MAX_REFERENCE_DEPTH) {
            throw new StoredHtmlSanitizationException('stored_html_iteration_exhausted', 'content');
        }

        if ($templateMap === null) {
            $templateMap = $this->buildTemplateMap($content, self::MAX_REFERENCE_DEPTH);
        }

        return array_map(function ($block) use ($depth, $templateMap) {
            if (! is_array($block) || ! isset($block['type'])) {
                return $block;
            }

            // 1. Resolve template references
            if ($block['type'] === 'template_reference') {
                $templateId = $block['content']['template_id'] ?? null;
                if ($templateId) {
                    $template = $templateMap[(int) $templateId] ?? null;
                    if ($template && $template->type !== Template::TYPE_POPUP) {
                        $block['content']['template_content'] = $this->resolveReferencesRecursively($template->content ?: [], $depth + 1, $templateMap);
                        $block['content']['template_title'] = $template->title;
                    }
                }
            }

            // 2. Recurse into children
            if (isset($block['children']) && is_array($block['children'])) {
                $block['children'] = $this->resolveReferencesRecursively($block['children'], $depth + 1, $templateMap);
            }

            // 3. Recurse into content if it's a block list
            if (isset($block['content']) && is_array($block['content']) && $block['type'] !== 'template_reference') {
                $isBlockList = true;
                foreach ($block['content'] as $item) {
                    if (! is_array($item) || ! isset($item['type'])) {
                        $isBlockList = false;
                        break;
                    }
                }
                if ($isBlockList) {
                    $block['content'] = $this->resolveReferencesRecursively($block['content'], $depth + 1, $templateMap);
                }
            }

            return $block;
        }, $content);
    }

    /**
     * Preload referenced templates (including nested template references) in batches.
     *
     * @return array<int, Template>
     */
    private function buildTemplateMap(array $content, int $maxDepth = 5): array
    {
        $templateMap = [];
        $pendingIds = $this->extractTemplateIds($content);
        $currentDepth = 0;

        while (! empty($pendingIds) && $currentDepth <= $maxDepth) {
            $missingIds = array_values(array_diff($pendingIds, array_keys($templateMap)));
            if (empty($missingIds)) {
                $pendingIds = [];
                break;
            }

            $templates = Template::query()
                ->whereIn('id', $missingIds)
                ->where('type', '!=', Template::TYPE_POPUP)
                ->get()
                ->keyBy('id');

            $newPendingIds = [];
            foreach ($templates as $id => $template) {
                $templateMap[(int) $id] = $template;
                $newPendingIds = array_merge($newPendingIds, $this->extractTemplateIds($template->content ?: []));
            }

            $pendingIds = array_values(array_unique($newPendingIds));
            $currentDepth++;
        }

        if (! empty($pendingIds)) {
            throw new StoredHtmlSanitizationException('stored_html_iteration_exhausted', 'content');
        }

        return $templateMap;
    }

    /**
     * Extract all template ids from nested block content.
     *
     * @return array<int, int>
     */
    private function extractTemplateIds(array $content): array
    {
        $ids = [];

        foreach ($content as $block) {
            if (! is_array($block)) {
                continue;
            }

            if (($block['type'] ?? null) === 'template_reference') {
                $templateId = $block['content']['template_id'] ?? null;
                if (is_numeric($templateId)) {
                    $ids[] = (int) $templateId;
                }
            }

            if (isset($block['children']) && is_array($block['children'])) {
                $ids = array_merge($ids, $this->extractTemplateIds($block['children']));
            }

            if (isset($block['content']) && is_array($block['content'])) {
                $isBlockList = true;
                foreach ($block['content'] as $item) {
                    if (! is_array($item) || ! isset($item['type'])) {
                        $isBlockList = false;
                        break;
                    }
                }
                if ($isBlockList) {
                    $ids = array_merge($ids, $this->extractTemplateIds($block['content']));
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
