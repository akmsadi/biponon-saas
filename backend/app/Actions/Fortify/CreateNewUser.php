<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Self sign-up (REGISTRATION_ENABLED): creates the user together with their own organization, which they
 * admin and which pays one month at a time. The organization stays locked until the first month is paid.
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /** Sign-ups one visitor (by IP address) may send per minute. */
    private const PER_MINUTE = 5;

    /**
     * Validate and create a newly registered user and their organization.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $limiterKey = 'register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::PER_MINUTE)) {
            throw ValidationException::withMessages([
                'email' => __('Too many sign-up attempts. Please try again in :seconds seconds.', [
                    'seconds' => RateLimiter::availableIn($limiterKey),
                ]),
            ]);
        }

        RateLimiter::hit($limiterKey);

        Validator::make($input, [
            ...$this->profileRules(),
            'organization_name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
            // Honeypot: hidden from people, so only bots fill it in.
            'website' => ['prohibited'],
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $organization = Organization::create([
                'name' => $input['organization_name'],
                'slug' => Organization::uniqueSlugFor($input['organization_name']),
                'status' => 'active',
                'created_by' => $user->id,
            ]);
            $organization->forceFill(['requires_payment' => true])->save();

            $organization->users()->attach($user->id, [
                'role' => 'admin',
                'status' => 'active',
                'joined_at' => now(),
            ]);

            return $user;
        });
    }
}
