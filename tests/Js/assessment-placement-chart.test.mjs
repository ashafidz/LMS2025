import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SCRIPT_PATH = path.resolve(__dirname, '../../public/js/assessment-placement-chart.js');

function loadChartModule() {
    const src = fs.readFileSync(SCRIPT_PATH, 'utf8');
    const sandbox = { module: { exports: {} } };
    vm.runInNewContext(src, sandbox);
    return sandbox.module.exports;
}

test('builds chronological line datasets for overall and numeric sections', () => {
    const { buildPlacementChartConfig } = loadChartModule();
    const cfg = buildPlacementChartConfig({
        sections: [
            { code: 'listening', label: 'Listening' },
            { code: 'reading', label: 'Reading' },
        ],
        rows: [
            { number: 1, short_date: '01 Dec', overall: '300', estimated: { listening: '150', reading: '150' } },
            { number: 2, short_date: '05 Dec', overall: '750', estimated: { listening: '400', reading: '350' } },
        ],
    });

    assert.equal(cfg.type, 'line');
    assert.deepEqual(cfg.data.labels, ['#1 (01 Dec)', '#2 (05 Dec)']);
    assert.equal(cfg.data.datasets.length, 3);
    assert.equal(cfg.data.datasets[0].label, 'Overall');
    assert.deepEqual(cfg.data.datasets[0].data, [300, 750]);
    assert.equal(cfg.data.datasets[1].label, 'Listening');
    assert.deepEqual(cfg.data.datasets[1].data, [150, 400]);
    assert.equal(cfg.data.datasets[2].label, 'Reading');
    assert.deepEqual(cfg.data.datasets[2].data, [150, 350]);
});

test('skips datasets when no numeric estimates exist', () => {
    const { buildPlacementChartConfig } = loadChartModule();
    const cfg = buildPlacementChartConfig({
        sections: [{ code: 'listening', label: 'Listening' }],
        rows: [{ number: 1, short_date: '01 Dec', overall: null, estimated: {} }],
    });

    assert.equal(cfg.data.datasets.length, 0);
});
