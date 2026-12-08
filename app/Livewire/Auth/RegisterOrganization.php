<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Public self-service: a seller creates their own organisation and admin account.
 * The organisation starts in "pending" status until a platform super admin approves it.
 */
#[Layout('layouts.auth')]
#[Title('Register your organisation')]
class RegisterOrganization extends Component
{
    public string $name = '';

    public string $slug = '';

    public bool $slugTouched = false;

    public string $subdivisionLabel = 'Zone';

    public string $adminName = '';

    public string $adminEmail = '';

    public string $adminPhone = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function updatedName(string $value): void
    {
        if (!$this->slugTouched) {
            $this->slug = Str::slug($value);
        }
    }

    public function updatedSlug(string $value): void
    {
        $this->slugTouched = true;
        $this->slug = Str::slug($value);
    }

    public function register(): void
    {
        $this->slug = Str::slug($this->slug !== '' ? $this->slug : $this->name);

        $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:80',
                'alpha_dash',
                Rule::notIn(Organization::RESERVED_SLUGS),
                Rule::unique(Organization::class, 'slug'),
            ],
            'subdivisionLabel' => ['required', 'string', 'max:30'],
            'adminName' => ['required', 'string', 'max:255'],
            'adminEmail' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'adminPhone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $admin = null;
        $organization = null;

        try {
            DB::transaction(function () use (&$admin, &$organization): void {
            $admin = User::query()->create([
                'name' => trim($this->adminName),
                'email' => $this->adminEmail,
                'password' => $this->password,
            ]);

            $organization = Organization::query()->create([
                'name' => trim($this->name),
                'slug' => $this->slug,
                'subdivision_label' => trim($this->subdivisionLabel),
                'status' => \App\Enums\OrganizationStatus::Pending->value,
                'settings' => [
                    'currency' => 'GHS',
                    'timezone' => 'Africa/Accra',
                    'contact_email' => $this->adminEmail,
                    'contact_phone' => $this->adminPhone !== '' ? $this->adminPhone : null,
                ],
                'paystack_uses_platform' => true,
            ]);

            $admin->assignMembership('admin', $organization->id);
        });
        } catch (\Throwable $e) {
            session()->flash('status', 'ERROR: ' . $e->getMessage());
            $this->redirect(route('login'), navigate: true);

            return;
        }

        try {
            event(new Registered($admin));
        } catch (\Throwable $e) {
            session()->flash('status', 'EVENT ERROR: ' . $e->getMessage());
            $this->redirect(route('login'), navigate: true);

            return;
        }

        // Do not log in until the email is verified.
        session()->flash('status', 'Check your email to verify your address. Your organisation is pending review by the TicketLab team before it can sell tickets.');

        $this->redirect(route('login'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.auth.register-organization');
    }
}