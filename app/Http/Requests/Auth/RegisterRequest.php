<?php

namespace App\Http\Requests\Auth;

use App\Support\KdfRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    /** Corre antes que la validación: con el registro cerrado no se revela si un email existe. */
    public function authorize(): bool
    {
        return (bool) config('secretos.registro_abierto');
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('El registro de cuentas nuevas está cerrado en esta instancia.');
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'name' => ['nullable', 'string', 'max:100'],

            // Parámetros KDF entre un piso seguro y un techo anti-DoS.
            ...KdfRules::rules(),
        ];
    }
}
