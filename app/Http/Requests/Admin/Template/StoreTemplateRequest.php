<?php

namespace App\Http\Requests\Admin\Template;

use App\Support\CanonicalUrlNormalizer;
use App\Models\Template;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-settings');
    }

    public function rules(): array
    {
        return [
            'title' => 'required|array',
            'title.*' => 'nullable|string',
            'content' => 'required|array',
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
            'type' => 'required|in:'.implode(',', Template::getTypes()),
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'popup_rules' => 'exclude_unless:type,popup|required|array:scope,paths,trigger,delay,scroll,frequency',
            'popup_rules.scope' => 'required_if:type,popup|in:all,home,paths',
            'popup_rules.paths' => 'required_if:popup_rules.scope,paths|nullable|array|max:50',
            'popup_rules.paths.*' => ['required', 'string', 'max:255', 'distinct', 'regex:#^/(?:[\pL\pN._%~-]+(?:/[\pL\pN._%~-]+)*/?)?$#uD'],
            'popup_rules.trigger' => 'required_if:type,popup|in:manual,delay,scroll',
            'popup_rules.delay' => 'required_if:popup_rules.trigger,delay|nullable|integer|between:1,120',
            'popup_rules.scroll' => 'required_if:popup_rules.trigger,scroll|nullable|integer|between:10,100',
            'popup_rules.frequency' => 'required_if:type,popup|in:page,session',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('type') === Template::TYPE_POPUP) {
            $this->merge(['is_default' => false]);
        }
        if ($this->has('canonical_url')) {
            $this->merge([
                'canonical_url' => CanonicalUrlNormalizer::normalize($this->input('canonical_url')),
            ]);
        }
    }
}
