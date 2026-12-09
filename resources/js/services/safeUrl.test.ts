import { describe, expect, it } from 'vitest';

import { safeHref } from './safeUrl';

describe('safeHref', () => {
    it('deja pasar http y https', () => {
        expect(safeHref('https://banco.com/login')).toBe('https://banco.com/login');
        expect(safeHref('http://intranet.local')).toBe('http://intranet.local/');
    });

    it('sin esquema asume https', () => {
        expect(safeHref('github.com')).toBe('https://github.com/');
        expect(safeHref('  mail.example.com/inbox ')).toBe('https://mail.example.com/inbox');
        expect(safeHref('localhost:8080/admin')).toBe('https://localhost:8080/admin');
    });

    it('bloquea esquemas peligrosos o no web', () => {
        expect(safeHref('javascript:alert(1)')).toBeNull();
        expect(safeHref('JavaScript:alert(1)')).toBeNull();
        expect(safeHref('java\tscript:alert(1)')).toBeNull();
        expect(safeHref(' \njavascript:alert(1)')).toBeNull();
        expect(safeHref('data:text/html,<script>alert(1)</script>')).toBeNull();
        expect(safeHref('vbscript:msgbox(1)')).toBeNull();
        expect(safeHref('file:///etc/passwd')).toBeNull();
    });

    it('vacío o inválido devuelve null', () => {
        expect(safeHref('')).toBeNull();
        expect(safeHref(null)).toBeNull();
        expect(safeHref(undefined)).toBeNull();
        expect(safeHref('http://')).toBeNull();
    });
});
