<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UserResource::regenerateApiTokenAction(),
            UserResource::revokeApiTokenAction(),
            DeleteAction::make(),
        ];
    }

    /**
     * Administrators cannot remove their own administrator role.
     */
    protected function beforeSave(): void
    {
        if ($this->getRecord()->isNot(auth()->user())) {
            return;
        }

        $adminRoleId = Role::query()->where('slug', Role::ADMINISTRATOR)->value('id');
        $roles = array_map('intval', (array) ($this->data['roles'] ?? []));

        if ($adminRoleId !== null && ! in_array((int) $adminRoleId, $roles, true)) {
            Notification::make()
                ->danger()
                ->title('You cannot remove your own administrator role.')
                ->send();

            $this->halt();
        }
    }
}
