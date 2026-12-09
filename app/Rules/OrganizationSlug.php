<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Organization;
use Illuminate\Validation\Rule;

/**
 * The rules for an organisation's web address, shared by every form that creates one: the public register form and
 * super-admin onboarding. Kept in one place so the two paths can never disagree.
 */
final class OrganizationSlug
{
    /**
     * @return array<int, mixed>
     */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'max:80',
            'alpha_dash',
            Rule::notIn(Organization::RESERVED_SLUGS),
            Rule::unique(Organization::class, 'slug'),
        ];
    }
}
