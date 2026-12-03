<?php

namespace App\Http\Requests\Admin\Page;

use App\Models\Page;
use App\Rules\NotReservedRouteSlug;
use App\Rules\UniqueLocalizedSlug;
use App\Support\CanonicalUrlNormalizer;
use App\Support\LocalizedSlugNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class StorePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|array',
            'title.*' => 'nullable|string',
            'slug' => 'required|array',
            'slug.*' => [
                'nullable',
                'string',
                new NotReservedRouteSlug(),
                new UniqueLocalizedSlug(Page::class),
            ],
            // A private draft can be saved before any blocks are added.
            'content' => $this->input('status', 'draft') === 'draft' ? 'present|array' : 'required|array',
            'status' => 'nullable|string',
            'published_at' => 'nullable|date',
            'meta_title' => 'nullable|array',
            'meta_title.*' => 'nullable|string',
            'meta_description' => 'nullable|array',
            'meta_description.*' => 'nullable|string',
            'canonical_url' => 'nullable|string|max:2048|url:http,https',
            'og_image' => 'nullable|array',
            'og_image.*' => 'nullable|string',
            'seo_index' => 'nullable|boolean',
            'seo_follow' => 'nullable|boolean',
            'header_override_id' => 'nullable|exists:templates,id,type,header',
            'footer_override_id' => 'nullable|exists:templates,id,type,footer',
            'sidebar_override_id' => 'nullable|exists:templates,id,type,sidebar',
            'template_id' => 'nullable|exists:templates,id,type,page',
        ];
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        if ($this->has('slug')) {
            $payload['slug'] = LocalizedSlugNormalizer::normalizeTranslations($this->input('slug'));
        }

        if ($this->has('canonical_url')) {
            $payload['canonical_url'] = CanonicalUrlNormalizer::normalize($this->input('canonical_url'));
        }

        if (!empty($payload)) {
            $this->merge($payload);
        }
    }
}
