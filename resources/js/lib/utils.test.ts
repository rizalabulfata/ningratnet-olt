import { describe, expect, it } from 'vitest';
import { cn, toUrl } from './utils';

describe('utils', () => {
    it('merges tailwind classes with cn', () => {
        expect(cn('px-2 py-1', 'px-4')).toBe('py-1 px-4');
    });

    it('extracts url from string or object with toUrl', () => {
        expect(toUrl('/devices')).toBe('/devices');
        expect(toUrl({ url: '/devices', method: 'get' })).toBe('/devices');
    });
});
