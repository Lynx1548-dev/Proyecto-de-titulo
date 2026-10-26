import assert from 'node:assert/strict';
import test from 'node:test';
import { formatRutInput } from '../../resources/js/Components/formatRut.js';

test('formats a pasted RUT and keeps the cursor beside its edited digit', () => {
  assert.deepEqual(formatRutInput('123456789', 3), {
    value: '12.345.678-9',
    cursor: 4,
  });
});

test('groups a multi-group RUT body from the right', () => {
  assert.deepEqual(formatRutInput('123456789012', 12), {
    value: '12.345.678.901-2',
    cursor: 16,
  });
});

test('preserves the K verifier when formatting a pasted RUT', () => {
  assert.deepEqual(formatRutInput('1.234.567-k', 11), {
    value: '1.234.567-K',
    cursor: 11,
  });
});

test('keeps a deleted verifier editable instead of reclassifying the body', () => {
  assert.deepEqual(formatRutInput('12.345.678-', 11, '12.345.678-9', 'deleteContentBackward'), {
    value: '12.345.678',
    cursor: 10,
  });
});
