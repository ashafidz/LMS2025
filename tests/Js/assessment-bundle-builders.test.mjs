import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SCRIPT_PATH = path.resolve(__dirname, '../../public/js/assessment-bundle-builders.js');

class StubElement {
    constructor(tagName) {
        this.tagName = String(tagName || 'div').toUpperCase();
        this.id = '';
        this.className = '';
        this.type = '';
        this.name = '';
        this.value = '';
        this.checked = false;
        this.disabled = false;
        this.hidden = false;
        this.textContent = '';
        this.style = {};
        this.attrs = {};
        this.children = [];
        this.parentNode = null;
        this.listeners = {};
        this.files = [];
        this.src = '';
    }

    setAttribute(k, v) {
        this.attrs[k] = String(v);
        if (k === 'id') this.id = String(v);
        if (k === 'name') this.name = String(v);
        if (k === 'type') this.type = String(v);
        if (k === 'value') this.value = String(v);
    }

    getAttribute(k) {
        if (k === 'id' && this.id) return this.id;
        if (k === 'name' && this.name) return this.name;
        return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null;
    }

    removeAttribute(k) {
        delete this.attrs[k];
        if (k === 'src') this.src = '';
    }

    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        return child;
    }

    addEventListener(type, fn) {
        (this.listeners[type] = this.listeners[type] || []).push(fn);
    }

    dispatchEvent(ev) {
        const list = this.listeners[ev.type] || [];
        for (const fn of list) fn(ev);
        return true;
    }

    set innerHTML(val) {
        if (val === '') {
            this.children = [];
            this.textContent = '';
        }
    }

    get innerHTML() {
        return this.textContent;
    }

    matches(selector) {
        return selector.split(',').some((raw) => {
            const s = raw.trim();
            if (s.startsWith('#')) return this.id === s.slice(1);
            if (s.startsWith('.')) return this.className.split(/\s+/).includes(s.slice(1));
            const attrMatch = s.match(/^([a-z0-9_-]*)\[([^\]=]+)(?:="([^"]*)")?\]$/i);
            if (attrMatch) {
                const [, tag, attr, val] = attrMatch;
                if (tag && this.tagName !== tag.toUpperCase()) return false;
                const actual = this.getAttribute(attr);
                return val === undefined ? actual !== null : actual === val;
            }
            return this.tagName === s.toUpperCase();
        });
    }

    querySelectorAll(selector) {
        const out = [];
        const walk = (node) => {
            for (const c of node.children) {
                if (c.matches(selector)) out.push(c);
                walk(c);
            }
        };
        walk(this);
        return out;
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }

    closest(selector) {
        let cur = this;
        while (cur) {
            if (cur.matches(selector)) return cur;
            cur = cur.parentNode;
        }
        return null;
    }

    focus() {}

    getBoundingClientRect() {
        return { left: 0, top: 0, width: 400, height: 200 };
    }
}

function createDiagramPinsHarness(state) {
    const byId = {};
    const register = (id, tag = 'div') => {
        const node = new StubElement(tag);
        node.id = id;
        byId[id] = node;
        return node;
    };

    const form = register('assessment-bundle-form', 'form');
    const stateScript = register('assessment-bundle-state', 'script');
    stateScript.textContent = JSON.stringify(state);

    // Note: #builder-gap-keys is intentionally absent on diagram_pins forms.
    const serialized = register('builder-serialized-inputs');
    const canvas = register('builder-pin-canvas');
    const img = register('builder-pin-img', 'img');
    const layer = register('builder-pin-layer');
    const empty = register('builder-pin-empty', 'p');
    const list = register('builder-pin-list');

    const startNumberInput = new StubElement('input');
    startNumberInput.setAttribute('name', 'settings[start_number]');
    if (state.start_number !== undefined) {
        startNumberInput.value = String(state.start_number);
    }

    form.appendChild(startNumberInput);
    form.appendChild(serialized);
    form.appendChild(canvas);
    canvas.appendChild(img);
    canvas.appendChild(layer);
    form.appendChild(empty);
    form.appendChild(list);

    const doc = {
        getElementById: (id) => byId[id] || null,
        createElement: (tag) => new StubElement(tag),
        addEventListener: () => {},
        removeEventListener: () => {},
    };

    const win = {
        addEventListener: () => {},
        rsAlert: () => {},
    };

    class CustomEventStub {
        constructor(type, detail) {
            this.type = type;
            this.detail = detail;
        }
    }

    const sandbox = {
        document: doc,
        window: win,
        CustomEvent: CustomEventStub,
        URL: { createObjectURL: () => 'blob:stub', revokeObjectURL: () => {} },
        console,
        Math,
        Array,
        Object,
        String,
        Number,
        JSON,
        parseFloat,
        parseInt,
        isNaN,
    };

    const code = fs.readFileSync(SCRIPT_PATH, 'utf8');
    vm.runInNewContext(code, sandbox, { filename: SCRIPT_PATH });

    return { form, list, layer, serialized, startNumberInput };
}

test('diagram_pins initializes, reorders pins via Naik/Turun without #builder-gap-keys, and deletes pins', () => {
    const { list, serialized } = createDiagramPinsHarness({
        builder: 'diagram_pins',
        mechanism: 'fill',
        locked: false,
        image_url: '/storage/diagram.png',
        layout: {
            type: 'diagram_pins',
            pins: [
                { x: 10, y: 20 },
                { x: 80, y: 90 },
            ],
        },
        items: [
            { prompt: 'North gate', keys: 'entrance', explanation: '' },
            { prompt: 'South hall', keys: 'library', explanation: '' },
        ],
    });

    const rowsBefore = list.querySelectorAll('[data-pin-row]');
    assert.equal(rowsBefore.length, 2);

    // Click "Turun" on first pin row (exercises createMoveButtons + collectKeys null guard).
    const downBtn = rowsBefore[0].querySelectorAll('button').find((b) => b.textContent === 'Turun');
    assert.ok(downBtn, 'Turun button should exist on first pin');
    assert.equal(downBtn.disabled, false);
    downBtn.dispatchEvent({ type: 'click' });

    const xInputsAfterSwap = serialized.querySelectorAll('input').filter((i) => i.name.endsWith('[x]'));
    assert.deepEqual(
        xInputsAfterSwap.map((i) => i.value),
        ['80', '10'],
        'Pin coordinates should swap order after clicking Turun'
    );

    const rowsAfterSwap = list.querySelectorAll('[data-pin-row]');
    assert.equal(rowsAfterSwap[0].querySelector('[data-pin-field="keys"]').value, 'library');
    assert.equal(rowsAfterSwap[1].querySelector('[data-pin-field="keys"]').value, 'entrance');

    // Click "Hapus" on first pin row.
    const delBtn = rowsAfterSwap[0].querySelectorAll('button').find((b) => b.textContent === 'Hapus');
    assert.ok(delBtn, 'Hapus button should exist');
    delBtn.dispatchEvent({ type: 'click' });

    assert.equal(list.querySelectorAll('[data-pin-row]').length, 1);
});

test('diagram_pins updates pin markers and labels live when settings[start_number] changes', () => {
    const { list, layer, startNumberInput } = createDiagramPinsHarness({
        builder: 'diagram_pins',
        mechanism: 'fill',
        locked: false,
        start_number: 6,
        image_url: '/storage/diagram.png',
        layout: {
            type: 'diagram_pins',
            pins: [
                { x: 10, y: 20 },
                { x: 80, y: 90 },
            ],
        },
        items: [
            { prompt: 'North gate', keys: 'entrance', explanation: '' },
            { prompt: 'South hall', keys: 'library', explanation: '' },
        ],
    });

    assert.deepEqual(
        layer.querySelectorAll('.rs-pin-marker').map((m) => m.textContent),
        ['6', '7']
    );
    assert.deepEqual(
        list.querySelectorAll('strong').map((s) => s.textContent),
        ['Pin #6', 'Pin #7']
    );

    startNumberInput.value = '17';
    startNumberInput.dispatchEvent({ type: 'input' });

    assert.deepEqual(
        layer.querySelectorAll('.rs-pin-marker').map((m) => m.textContent),
        ['17', '18']
    );
    assert.deepEqual(
        list.querySelectorAll('strong').map((s) => s.textContent),
        ['Pin #17', 'Pin #18']
    );

    startNumberInput.value = '';
    startNumberInput.dispatchEvent({ type: 'input' });

    assert.deepEqual(
        layer.querySelectorAll('.rs-pin-marker').map((m) => m.textContent),
        ['1', '2']
    );
});
