import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SCRIPT_PATH = path.resolve(__dirname, '../../public/js/assessment-writing-review.js');

function loadWritingReview() {
    const src = fs.readFileSync(SCRIPT_PATH, 'utf8');
    const sandbox = { window: {} };
    vm.runInNewContext(src, sandbox);
    assert.ok(sandbox.window.RsWritingReview, 'window.RsWritingReview must be exposed');
    return sandbox.window.RsWritingReview;
}

test('computeTaskScore rounds IELTS 4-criteria average to nearest 0.5', () => {
    const { computeTaskScore } = loadWritingReview();

    // 6+6+5+5 = 22 / 4 = 5.5
    assert.equal(computeTaskScore('ielts', ['6', '6', '5', '5']), '5.5');
    // 6+7+5+5 = 23 / 4 = 5.75 -> 6.0
    assert.equal(computeTaskScore('ielts', ['6', '7', '5', '5']), '6.0');
    // 6+6+6+7 = 25 / 4 = 6.25 -> 6.5
    assert.equal(computeTaskScore('ielts', ['6', '6', '6', '7']), '6.5');
    // Missing criterion -> null
    assert.equal(computeTaskScore('ielts', ['6', '', '5', '5']), null);
});

test('computeTaskScore returns holistic score for TOEFL', () => {
    const { computeTaskScore } = loadWritingReview();

    assert.equal(computeTaskScore('toefl_ibt', ['4']), '4.0');
    assert.equal(computeTaskScore('toefl_ibt', ['0']), '0.0');
    assert.equal(computeTaskScore('toefl_ibt', ['']), null);
});
