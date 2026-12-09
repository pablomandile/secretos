/**
 * Derivación de clave a partir de la contraseña maestra con Argon2id (hash-wasm).
 *
 * El resultado (32 bytes) es la `masterKey`, que NUNCA se envía al servidor:
 * de ella se derivan por separado el verifier (auth) y la wrappingKey. Ver keys.ts.
 */

import { argon2id } from 'hash-wasm';
import { fromBase64 } from './encoding';

export interface KdfParams {
    /** 1 = argon2id (único soportado hoy). */
    type: number;
    /** Memoria en KiB. */
    memory: number;
    iterations: number;
    parallelism: number;
}

export const DEFAULT_KDF_PARAMS: KdfParams = {
    type: 1,
    memory: 65536, // 64 MiB
    iterations: 3,
    parallelism: 4,
};

export const KDF_OUTPUT_BYTES = 32;

/**
 * Piso de seguridad para los parámetros que llegan del servidor. Con ellos se
 * deriva el verifier que se le ENVÍA al servidor: si uno comprometido mandara
 * parámetros ridículos (8 KiB, 1 iteración), el verifier saldría casi gratis de
 * atacar por fuerza bruta. El piso vive en el cliente, no en el servidor, porque
 * justamente es el servidor del que no hay que fiarse. Los techos evitan que un
 * servidor cuelgue el navegador pidiendo gigas de memoria.
 */
export const KDF_LIMITS = {
    minMemory: DEFAULT_KDF_PARAMS.memory,
    maxMemory: 1_048_576, // 1 GiB
    minIterations: DEFAULT_KDF_PARAMS.iterations,
    maxIterations: 10,
    minParallelism: 1,
    maxParallelism: 16,
} as const;

/** Parámetros KDF por debajo del piso: no se deriva ni se envía nada. */
export class WeakKdfError extends Error {
    constructor() {
        super(
            'El servidor pidió una configuración de cifrado más débil que la mínima permitida. ' +
                'Por seguridad no se usó tu contraseña maestra.',
        );
        this.name = 'WeakKdfError';
    }
}

/** Lanza WeakKdfError si los parámetros (venidos del servidor) no son aceptables. */
export function assertSafeKdfParams(params: KdfParams): void {
    const ok =
        params.type === 1 &&
        Number.isInteger(params.memory) &&
        Number.isInteger(params.iterations) &&
        Number.isInteger(params.parallelism) &&
        params.memory >= KDF_LIMITS.minMemory &&
        params.memory <= KDF_LIMITS.maxMemory &&
        params.iterations >= KDF_LIMITS.minIterations &&
        params.iterations <= KDF_LIMITS.maxIterations &&
        params.parallelism >= KDF_LIMITS.minParallelism &&
        params.parallelism <= KDF_LIMITS.maxParallelism;
    if (!ok) {
        throw new WeakKdfError();
    }
}

export async function deriveMasterKey(
    password: string,
    saltB64: string,
    params: KdfParams = DEFAULT_KDF_PARAMS,
): Promise<Uint8Array> {
    if (params.type !== 1) {
        throw new Error(`Tipo de KDF no soportado: ${params.type}`);
    }
    const salt = fromBase64(saltB64);
    return argon2id({
        password,
        salt,
        parallelism: params.parallelism,
        iterations: params.iterations,
        memorySize: params.memory,
        hashLength: KDF_OUTPUT_BYTES,
        outputType: 'binary',
    });
}
