<?php

namespace App\Http\Requests\Admin\Template;

use App\Models\Template;

class UpdateTemplateRequest extends StoreTemplateRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'optimistic_lock' => 'nullable|date',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $template = $this->route('template');
            if ($template && ($template->type === Template::TYPE_POPUP) !== ($this->input('type') === Template::TYPE_POPUP)) {
                $validator->errors()->add('type', __('The popup type cannot be changed after creation.'));
            }
        }];
    }
}
