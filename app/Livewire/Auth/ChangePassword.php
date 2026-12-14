<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Forces a user created with a temporary password to set their own before continuing.
 */
#[Layout('layouts.auth')]
#[Title('Change password')]
class ChangePassword extends Component
{
    use PasswordValidationRules;

    public string $password = '';

    public string $password_confirmation = '';

    public function change(): void
    {
        $this->validate(['password' => $this->passwordRules()]);

        $user = Auth::user();

        if (!$user instanceof User) {
            abort(403);
        }

        $user->forceFill([
            'password' => $this->password,
            'must_change_password' => false,
        ])->save();

        session()->regenerate();

        $this->redirect($user->staffHomeUrl() ?? route('dashboard'));
    }

    public function render(): View
    {
        return view('livewire.auth.change-password');
    }
}
