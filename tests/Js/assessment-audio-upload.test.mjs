import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const uploadSource = fs.readFileSync(
    path.resolve(__dirname, '../../public/js/assessment-audio-upload.js'),
    'utf8',
);
const takeSource = fs.readFileSync(
    path.resolve(__dirname, '../../public/js/assessment-take.js'),
    'utf8',
);

function makeElement(attrs = {}) {
    const listeners = new Map();
    return {
        attrs: new Map(Object.entries(attrs)),
        value: '',
        hidden: false,
        disabled: false,
        checked: false,
        textContent: '',
        className: '',
        style: {},
        files: [],
        getAttribute(name) { return this.attrs.has(name) ? this.attrs.get(name) : null; },
        setAttribute(name, val) { this.attrs.set(name, String(val)); },
        addEventListener(type, fn) {
            if (!listeners.has(type)) { listeners.set(type, []); }
            listeners.get(type).push(fn);
        },
        dispatchEvent(ev) {
            for (const fn of listeners.get(ev.type) || []) { fn(ev); }
        },
        _listeners: listeners,
    };
}

function makeUploadWidget(csrfToken) {
    const tokenField = makeElement({ name: '_token' });
    tokenField.value = csrfToken;

    const form = makeElement();
    form.querySelector = (sel) => (sel === 'input[name="_token"]' ? tokenField : null);

    const fileInput = makeElement({ type: 'file' });
    const tokenInput = makeElement();
    const durationInput = makeElement();
    const bar = makeElement();
    const progress = makeElement();
    progress.querySelector = (sel) => (sel === '.progress-bar' ? bar : null);
    const statusEl = makeElement();
    const cancelBtn = makeElement();
    const preview = makeElement();
    const removeInput = makeElement();

    const box = makeElement({
        'data-start-url': '/uploads/start',
        'data-chunk-url': '/uploads/00000000-0000-0000-0000-000000000000/chunks/0',
        'data-complete-url': '/uploads/00000000-0000-0000-0000-000000000000/complete',
        'data-audio-done-text': 'Selesai part.',
    });
    box.closest = (sel) => (sel === 'form' ? form : null);
    box.querySelector = (sel) => {
        if (sel === '[data-audio-file]' || sel === 'input[type="file"]') { return fileInput; }
        if (sel === '[data-audio-token]') { return tokenInput; }
        if (sel === '[data-audio-duration]') { return durationInput; }
        if (sel === '[data-audio-progress]') { return progress; }
        if (sel === '[data-audio-status]') { return statusEl; }
        if (sel === '[data-audio-cancel]') { return cancelBtn; }
        if (sel === '[data-audio-preview]') { return preview; }
        if (sel === '[data-audio-remove]' || sel === 'input[name="remove_audio"]') { return removeInput; }
        return null;
    };

    return { box, form, fileInput, tokenInput, statusEl };
}

test('assessment-audio-upload.js initializes multiple [data-audio-upload] boxes independently', () => {
    const w1 = makeUploadWidget('csrf-1');
    const w2 = makeUploadWidget('csrf-2');
    const alerts = [];

    const context = {
        document: {
            querySelectorAll(sel) {
                return sel === '[data-audio-upload]' ? [w1.box, w2.box] : [];
            },
            querySelector() { return null; },
        },
        window: {
            rsAlert(payload) { alerts.push(payload); },
        },
    };
    vm.runInNewContext(uploadSource, context);

    // Trigger invalid extension on widget 2 only; widget 1 stays untouched.
    w2.fileInput.files = [{ name: 'bad.wav', size: 100 }];
    w2.fileInput.value = 'bad.wav';
    w2.fileInput.dispatchEvent({ type: 'change' });

    assert.equal(w2.fileInput.value, '');
    assert.equal(alerts.length, 1);
    assert.match(alerts[0].text, /MP3 atau M4A/);
    assert.equal(w1.statusEl.textContent, '');
});

test('assessment-take.js wires both bundle-level and part-level audio players', () => {
    assert.match(takeSource, /\[data-audio-bundle\],\s*\[data-audio-part\]/);
});
