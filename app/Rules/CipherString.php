<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida que un valor tenga forma de ciphertext "vN.base64(iv).base64(ct)".
 * No descifra nada (el servidor no puede): solo verifica la forma, evitando que
 * se cuele texto plano por error del cliente.
 *
 * También acota el largo: sin tope, cualquiera con una cuenta (o la demo
 * compartida) podría llenar la base con megas por campo.
 */
class CipherString implements ValidationRule
{
    /** Campos cortos (título, usuario, contraseña, URL, nombres): ~6 KB de texto plano. */
    public const SHORT = 8192;

    /** Campos largos (notas, valores de campos personalizados): ~190 KB de texto plano. */
    public const LONG = 262144;

    public function __construct(private int $maxLength = self::SHORT) {}

    public static function long(): self
    {
        return new self(self::LONG);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // /D: que `$` no acepte un salto de línea final.
        if (! is_string($value) || ! preg_match('/^v\d+\.[A-Za-z0-9+\/=]+\.[A-Za-z0-9+\/=]+$/D', $value)) {
            $fail('El campo :attribute debe estar cifrado.');

            return;
        }

        if (strlen($value) > $this->maxLength) {
            $fail('El campo :attribute es demasiado largo.');
        }
    }
}
