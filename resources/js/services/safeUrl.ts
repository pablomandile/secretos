/**
 * Convierte la URL guardada en una entrada en un href seguro para un <a>.
 *
 * Vue no sanea los href: una URL `javascript:` (pegada, importada de un KeePass
 * ajeno o plantada en la bóveda demo compartida) ejecutaría código en el origen
 * de la app, donde vive la vaultKey. Solo se enlazan http(s); sin esquema se
 * asume https (como hacen los navegadores con "ejemplo.com"). Cualquier otro
 * esquema devuelve null y la URL se muestra como texto.
 */
export function safeHref(raw: string | null | undefined): string | null {
    const value = raw?.trim();
    if (!value) return null;

    // Los navegadores ignoran tabs/saltos de línea dentro del esquema ("java\tscript:"):
    // se quitan antes de decidir si hay esquema, para no confundir uno real con un host.
    const compact = value.replace(/[\t\n\r]/g, '');
    const hasScheme = /^[a-z][a-z0-9+.-]*:/i.test(compact);
    // "host:puerto/..." parece un esquema pero no lo es.
    const looksLikeHostPort = /^[^/:]+:\d+(\/|$)/.test(compact);

    try {
        const url = new URL(hasScheme && !looksLikeHostPort ? compact : `https://${compact}`);
        return url.protocol === 'https:' || url.protocol === 'http:' ? url.href : null;
    } catch {
        return null;
    }
}
