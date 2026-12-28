<?php

namespace App\Actions\Fortify;

use Laravel\Fortify\Rules\Password;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, mixed>
     */
    protected function passwordRules(): array
    {
        return [
            'required',
            'string',
            (new Password)
                ->length(12)
                ->requireUppercase()
                ->requireNumeric()
                ->requireSpecialCharacter(),
            'confirmed',
        ];
    }
}
