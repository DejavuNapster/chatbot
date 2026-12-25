import { expect, test } from 'vitest';
import { isThisComputer } from './address';

test.each([
    ['http://localhost:9887/v1', true],
    ['http://127.0.0.1:1234/v1', true],
    ['http://[::1]:1234/v1', true],
    ['http://192.168.1.10:1234/v1', false],
    ['https://localhost.example.com/v1', false],
    ['http://local', false],
    ['', false],
])('%s', (url, expected) => {
    expect(isThisComputer(url)).toBe(expected);
});
