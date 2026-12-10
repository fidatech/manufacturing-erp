<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\CrudController;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserController extends CrudController
{
    protected string $model = User::class;

    protected string $route = 'users';

    protected string $permission = 'users';

    protected string $title = 'Users';

    protected string $singular = 'User';

    protected string $icon = 'users';

    protected array $search = ['name', 'email'];

    protected array $with = ['roles'];

    protected function fields(?Model $record): array
    {
        Permissions::sync();

        return [
            ['name' => 'name', 'label' => 'Full name', 'rules' => ['required', 'string', 'max:255']],
            ['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'rules' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($record?->id)]],
            ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'rules' => [$record ? 'nullable' : 'required', Password::min(8)],
                'help' => $record ? 'Leave empty to keep the current password' : 'At least 8 characters'],
            ['name' => 'role', 'label' => 'Role', 'type' => 'select', 'virtual' => true, 'value' => $record?->roles->first()?->name,
                'options' => Role::orderBy('name')->pluck('name', 'name')->all(), 'rules' => ['required', 'exists:roles,name']],
            ['name' => 'calendar', 'label' => 'Calendar', 'type' => 'select', 'default' => 'gregorian',
                'options' => ['gregorian' => __('Gregorian (27/10/2026)'), 'shamsi' => __('Solar Hijri (1405/08/05)')], 'rules' => ['required', 'in:gregorian,shamsi']],
            ['name' => 'is_active', 'label' => 'May sign in', 'type' => 'checkbox', 'default' => true],
            // permissions for this person only, on top of the role
            ['name' => 'permissions', 'label' => 'Extra permissions for this user', 'type' => 'permissions', 'virtual' => true, 'col' => 12,
                'section' => 'Extra permissions for this user',
                'section_help' => 'Usually the role is enough. Tick more here to give this one person something their role does not have.',
                'granted' => $record ? $record->getDirectPermissions()->pluck('name')->all() : [],
                'inherited' => $record ? $record->getPermissionsViaRoles()->pluck('name')->unique()->values()->all() : [],
                'rules' => ['nullable', 'array']],
        ];
    }

    protected function columns(): array
    {
        return [
            'Full name' => fn (User $u) => $u->name,
            'Email address' => fn (User $u) => $u->email,
            'Role' => fn (User $u) => $u->roles->pluck('name')->implode(', '),
            'May sign in' => fn (User $u) => $u->is_active ? __('Yes') : __('No'),
            'Signature / stamp' => fn (User $u) => new \Illuminate\Support\HtmlString('<a href="'.e(route('users.signature', ['id' => $u->id])).'">'.e($u->signature_path ? __('Change') : __('Add')).'</a>'.($u->signsPapers() ? '' : ' <span class="badge-soft secondary">'.e(__('Off')).'</span>')),
        ];
    }

    protected function beforeSave(array $data, ?Model $record, Request $request): array
    {
        // nobody can lock themselves out
        if ($record && $record->is($request->user())) {
            $data['is_active'] = true;
        }

        return $data;
    }

    protected function afterSave(Model $record, array $virtual, Request $request, bool $created): void
    {
        $keepAdmin = $record->is($request->user()) && $record->isAdmin();
        $record->syncRoles([$keepAdmin ? User::ADMIN_ROLE : $virtual['role']]);
        // only real permission names; the ones the role gives already are not kept twice
        $fromRole = $record->fresh()->getPermissionsViaRoles()->pluck('name')->all();
        $record->syncPermissions(array_values(array_diff(array_intersect((array) ($virtual['permissions'] ?? []), Permissions::all()), $fromRole)));
        \App\Support\Access::forget();
    }

    protected function deleteProblem(Model $record): ?string
    {
        return $record->is(request()->user()) ? __('You cannot delete your own user.') : null;
    }
}
