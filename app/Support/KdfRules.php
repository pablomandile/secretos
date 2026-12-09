<?php

namespace App\Support;

/**
 * Reglas de validación de los parámetros KDF + verifier + protected_key, comunes
 * al registro, al setup de clave (cuentas de Google) y al cambio de clave maestra.
 *
 * El piso coincide con DEFAULT_KDF_PARAMS del cliente (Argon2id 64 MiB, 3
 * iteraciones) y con el piso que el cliente exige antes de derivar (kdf.ts):
 * no se aceptan cuentas con parámetros más débiles que los que el propio
 * cliente usaría después para iniciar sesión.
 */
class KdfRules
{
    public const MIN_MEMORY = 65536;      // KiB = 64 MiB

    public const MAX_MEMORY = 1048576;    // KiB = 1 GiB

    public const MIN_ITERATIONS = 3;

    public const MAX_ITERATIONS = 10;

    public static function rules(): array
    {
        return [
            'kdf_type' => ['required', 'integer', 'in:1'],
            'kdf_memory' => ['required', 'integer', 'min:'.self::MIN_MEMORY, 'max:'.self::MAX_MEMORY],
            'kdf_iterations' => ['required', 'integer', 'min:'.self::MIN_ITERATIONS, 'max:'.self::MAX_ITERATIONS],
            'kdf_parallelism' => ['required', 'integer', 'min:1', 'max:16'],
            // base64 de 16 bytes.
            'kdf_salt' => ['required', 'string', 'size:24', 'regex:/^[A-Za-z0-9+\/]{22}==$/'],
            // verifier = base64 de 32 bytes (44 chars con padding).
            'verifier' => ['required', 'string', 'size:44', 'regex:/^[A-Za-z0-9+\/]{43}=$/'],
            // protected_key = ciphertext "v1.iv.ct" de una clave de 32 bytes.
            'protected_key' => ['required', 'string', 'max:200', 'regex:/^v\d+\.[A-Za-z0-9+\/=]+\.[A-Za-z0-9+\/=]+$/D'],
        ];
    }
}
