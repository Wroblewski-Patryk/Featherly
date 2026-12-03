<?php

namespace App\Services\AdminSearch\Providers;

use App\Models\Form;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class FormSearchProvider extends AbstractLocalizedContentSearchProvider
{
    public function key(): string
    {
        return 'forms';
    }

    protected function modelClass(): string
    {
        return Form::class;
    }

    protected function resultType(): string
    {
        return 'form';
    }

    protected function editRouteName(): string
    {
        return 'admin.forms.edit';
    }

    protected function canList(User $user): bool
    {
        return $user->can('manage-settings');
    }

    protected function canOpen(User $user, Model $record): bool
    {
        return $this->canList($user);
    }

    protected function slugColumn(string $locale): string
    {
        return 'settings->slug';
    }

    protected function recordSlug(Model $record): mixed
    {
        return $record->getAttribute('settings')['slug'] ?? null;
    }
}
