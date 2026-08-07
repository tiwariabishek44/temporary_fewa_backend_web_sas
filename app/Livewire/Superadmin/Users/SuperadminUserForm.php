<?php

namespace App\Livewire\Superadmin\Users;

use App\Models\SuperadminUser;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Component;

class SuperadminUserForm extends Component
{
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_active = true;

    public bool $editing = false;

    public function mount(?int $user = null): void
    {
        if ($user) {
            $model = SuperadminUser::findOrFail($user);
            $this->userId = $model->id;
            $this->name = $model->name;
            $this->email = $model->email;
            $this->is_active = $model->is_active;
            $this->editing = true;
        }
    }

    public function rules(): array
    {
        $emailRule = $this->editing
            ? Rule::unique('central.superadmin_users', 'email')->ignore($this->userId)
            : Rule::unique('central.superadmin_users', 'email');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', $emailRule],
            'is_active' => ['boolean'],
        ];

        if (! $this->editing) {
            $rules['password'] = ['required', 'string', 'min:8', 'confirmed'];
        } else {
            $rules['password'] = ['nullable', 'string', 'min:8', 'confirmed'];
        }

        return $rules;
    }

    public function save(): mixed
    {
        $this->validate();

        if ($this->editing) {
            $user = SuperadminUser::findOrFail($this->userId);
            $data = [
                'name' => $this->name,
                'email' => $this->email,
                'is_active' => $this->is_active,
            ];
            if ($this->password !== '') {
                $data['password'] = Hash::make($this->password);
            }
            $user->update($data);
            session()->flash('message', "User '{$this->name}' updated.");
        } else {
            SuperadminUser::create([
                'name' => $this->name,
                'email' => $this->email,
                'password' => Hash::make($this->password),
                'is_active' => $this->is_active,
            ]);
            session()->flash('message', "User '{$this->name}' created.");
        }

        return $this->redirect(route('superadmin.users.index'), navigate: false);
    }

    public function render(): View
    {
        return view('livewire.superadmin.users.superadmin-user-form')
            ->layout('layouts.superadmin-dashboard', [
                'title' => $this->editing ? 'Edit User' : 'Create User',
            ]);
    }
}
