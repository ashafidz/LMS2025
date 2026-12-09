import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SCRIPT_PATH = path.resolve(__dirname, '../../public/js/assessment-mechanisms.js');

function loadMechanisms() {
    const src = fs.readFileSync(SCRIPT_PATH, 'utf8');
    const sandbox = { window: {}, globalThis: {} };
    vm.runInNewContext(src, sandbox);
    return sandbox.window.RsAssessmentMechanisms;
}

const mech = loadMechanisms();

test('combineLetters returns null when all boxes are empty', () => {
    assert.equal(mech.combineLetters('envi', ['', '', '', '']), null);
});

test('combineLetters joins prefix and typed characters', () => {
    assert.equal(mech.combineLetters('envi', ['r', 'o', 'n', 'm', 'e', 'n', 't']), 'environment');
    assert.equal(mech.combineLetters('cli', ['m', '', 't', 'e']), 'climte');
});

test('stripPrefix removes leading prefix case-insensitively', () => {
    assert.equal(mech.stripPrefix('environment', 'envi'), 'ronment');
    assert.equal(mech.stripPrefix('ENVIRONMENT', 'envi'), 'RONMENT');
    assert.equal(mech.stripPrefix('other', 'envi'), 'other');
    assert.equal(mech.stripPrefix('', 'envi'), '');
});

test('readOrderValue and writeOrderValue preserve sequence and reset to bank', () => {
    function makeChip(chunk, idx) {
        return {
            parentNode: null,
            getAttribute(name) {
                if (name === 'data-chunk') return chunk;
                if (name === 'data-chunk-idx') return String(idx);
                return null;
            },
        };
    }
    function makeZone(initial) {
        const children = [...initial];
        const zone = {
            children,
            appendChild(el) {
                if (el.parentNode && el.parentNode.children) {
                    const i = el.parentNode.children.indexOf(el);
                    if (i !== -1) el.parentNode.children.splice(i, 1);
                }
                el.parentNode = zone;
                children.push(el);
            },
            querySelectorAll(sel) {
                return sel === '[data-chunk]' ? [...children] : [];
            },
        };
        children.forEach((c) => { c.parentNode = zone; });
        return zone;
    }

    const chips = [
        makeChip('I', 0),
        makeChip('had to', 1),
        makeChip('visit', 2),
        makeChip('was', 3),
    ];
    const target = makeZone([]);
    const bank = makeZone(chips);
    const itemEl = {
        querySelector(sel) {
            if (sel === '[data-order-target]') return target;
            if (sel === '[data-order-bank]') return bank;
            return null;
        },
        querySelectorAll(sel) {
            return sel === '[data-chunk]' ? [...target.children, ...bank.children] : [];
        },
    };

    assert.equal(mech.readOrderValue(itemEl), null);

    mech.writeOrderValue(itemEl, ['I', 'had to', 'visit']);
    assert.deepEqual(Array.from(mech.readOrderValue(itemEl)), ['I', 'had to', 'visit']);
    assert.deepEqual(bank.children.map((c) => c.getAttribute('data-chunk')), ['was']);

    mech.writeOrderValue(itemEl, null);
    assert.equal(mech.readOrderValue(itemEl), null);
    assert.deepEqual(bank.children.map((c) => c.getAttribute('data-chunk')), ['I', 'had to', 'visit', 'was']);
});

test('disableOrder disables Sortable instances, disables chips, and blocks clicks', () => {
    const sortableCalls = [];
    class FakeSortable {
        constructor(el, opts) {
            this.el = el;
            this.opts = { ...opts };
            sortableCalls.push(this);
        }
        option(key, val) {
            this.opts[key] = val;
        }
    }

    const src = fs.readFileSync(SCRIPT_PATH, 'utf8');
    const sandbox = { window: { Sortable: FakeSortable }, globalThis: {} };
    vm.runInNewContext(src, sandbox);
    const localMech = sandbox.window.RsAssessmentMechanisms;

    function makeChip(chunk, idx) {
        return {
            parentNode: null,
            disabled: false,
            closest(sel) {
                return sel === '[data-chunk]' ? this : null;
            },
            getAttribute(name) {
                if (name === 'data-chunk') return chunk;
                if (name === 'data-chunk-idx') return String(idx);
                return null;
            },
        };
    }

    function makeZone(initial) {
        const children = [...initial];
        const zone = {
            children,
            appendChild(el) {
                if (el.parentNode && el.parentNode.children) {
                    const i = el.parentNode.children.indexOf(el);
                    if (i !== -1) el.parentNode.children.splice(i, 1);
                }
                el.parentNode = zone;
                children.push(el);
            },
            querySelectorAll(sel) {
                return sel === '[data-chunk]' ? [...children] : [];
            },
        };
        children.forEach((c) => { c.parentNode = zone; });
        return zone;
    }

    const chipA = makeChip('I', 0);
    const chipB = makeChip('went', 1);
    const target = makeZone([]);
    const bank = makeZone([chipA, chipB]);
    const attrs = { 'data-order-item': '42' };
    const listeners = {};
    const itemEl = { id: 'item-42' };

    const block = {
        getAttribute: (k) => (k in attrs ? attrs[k] : null),
        setAttribute: (k, v) => { attrs[k] = String(v); },
        querySelector(sel) {
            if (sel === '[data-order-target]') return target;
            if (sel === '[data-order-bank]') return bank;
            return null;
        },
        querySelectorAll(sel) {
            return sel === '[data-chunk]' ? [...target.children, ...bank.children] : [];
        },
        closest: (sel) => (sel === '[data-item-id]' ? itemEl : null),
        addEventListener: (ev, fn) => { listeners[ev] = fn; },
    };

    const container = {
        querySelectorAll: (sel) => (sel === '[data-order-item]' ? [block] : []),
    };

    let changes = 0;
    localMech.initOrder(container, () => { changes++; });
    assert.equal(sortableCalls.length, 2);
    assert.equal(sortableCalls[0].opts.disabled, false);

    // Click works before disableOrder
    listeners.click({ target: chipA });
    assert.equal(changes, 1);
    assert.equal(target.children.length, 1);

    // After disableOrder, Sortables + chips are disabled and clicks do nothing
    localMech.disableOrder(container);
    assert.equal(sortableCalls[0].opts.disabled, true);
    assert.equal(sortableCalls[1].opts.disabled, true);
    assert.equal(chipA.disabled, true);
    assert.equal(chipB.disabled, true);

    listeners.click({ target: chipB });
    assert.equal(changes, 1);
    assert.equal(target.children.length, 1);
});

test('bindLetters distributes multi-character paste across boxes', () => {
    const boxes = [0, 1, 2, 3].map((i) => ({
        value: '',
        focused: false,
        focus() { this.focused = true; },
        closest(sel) {
            if (sel === '[data-letter-box]') return this;
            if (sel === '[data-letters-prefix]') return wrap;
            if (sel === '[data-item-id]') return itemEl;
            return null;
        },
    }));
    const wrap = {
        getAttribute: (k) => (k === 'data-letters-prefix' ? 'cli' : null),
        querySelectorAll: (sel) => (sel === '[data-letter-box]' ? boxes : []),
    };
    const itemEl = {
        querySelector: (sel) => (sel === '[data-letters-prefix]' ? wrap : null),
    };
    const listeners = {};
    const attrs = {};
    const container = {
        getAttribute: (k) => (k in attrs ? attrs[k] : null),
        setAttribute: (k, v) => { attrs[k] = String(v); },
        addEventListener: (ev, fn) => { listeners[ev] = fn; },
    };

    let changed = 0;
    mech.bindLetters(container, () => { changed++; });

    boxes[0].value = 'mate';
    listeners.input({ target: boxes[0] });

    assert.deepEqual(boxes.map((b) => b.value), ['m', 'a', 't', 'e']);
    assert.equal(mech.readLettersValue(itemEl), 'climate');
    assert.equal(changed, 1);
});
