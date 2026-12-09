/**
 * Configuración de la instancia que el servidor publica en el <head> (app.blade.php).
 */
export function metaDelServidor(name: string): string {
    return document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)?.content ?? '';
}

/** ¿Se pueden crear cuentas nuevas? (REGISTRATION_ENABLED). Sin la meta, se asume que sí. */
export function registroAbierto(): boolean {
    return metaDelServidor('registro-abierto') !== '0';
}
