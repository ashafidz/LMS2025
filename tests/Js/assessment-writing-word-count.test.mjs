import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SCRIPT_PATH = path.resolve(__dirname, '../../public/js/assessment-take.js');

function extractWritingWordCount() {
    const src = fs.readFileSync(SCRIPT_PATH, 'utf8');
    const match = src.match(/function writingWordCount\(text\)\s*\{[\s\S]*?\n\s*\}/);
    assert.ok(match, 'writingWordCount function must exist in public/js/assessment-take.js');
    const sandbox = {};
    vm.runInNewContext(match[0] + '; this.writingWordCount = writingWordCount;', sandbox);
    return sandbox.writingWordCount;
}

test('writingWordCount matches server RuleChecker::countWords', () => {
    const writingWordCount = extractWritingWordCount();

    assert.equal(writingWordCount(''), 0);
    assert.equal(writingWordCount('   \n\t  '), 0);
    assert.equal(writingWordCount('This is a check-in.'), 4);
    assert.equal(writingWordCount('well-known\n  part-time   student'), 3);
    assert.equal(writingWordCount('Hello, world!'), 2);
});
