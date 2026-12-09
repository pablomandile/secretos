<?php

/*
 * Opciones propias de Secretos.
 */

return [
    /*
     * Alta de cuentas nuevas (formulario de registro y primer ingreso con Google).
     * En una instancia personal conviene cerrarlo una vez creada la cuenta propia:
     * con el registro abierto, cualquiera puede crearse una y usar el almacenamiento.
     * Las cuentas existentes siguen entrando igual.
     */
    'registro_abierto' => (bool) env('REGISTRATION_ENABLED', true),
];
