import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const editorSource = fs.readFileSync(
    path.resolve(__dirname, '../../public/js/assessment-bundle-editor.js'),
    'utf8',
);

class FakeNode {
    constructor(tagName) {
        this.tagName = tagName.toUpperCase();
        this.attrs = new Map();
        this.children = [];
        this.parentNode = null;
        this.listeners = new Map();
        this.hidden = false;
        this.disabled = false;
        this.checked = false;
        this.selected = false;
        this._value = '';
        this._textContent = '';
    }

    get value() {
        if (this.tagName === 'SELECT') {
            const selected = this.children.find((c) => c.tagName === 'OPTION' && c.selected);
            return selected ? selected.value : this._value;
        }
        return this._value;
    }

    set value(val) {
        this._value = val == null ? '' : String(val);
        if (this.tagName === 'SELECT') {
            for (const c of this.children) {
                if (c.tagName === 'OPTION') {
                    c.selected = c.value === this._value;
                }
            }
        }
    }

    get textContent() {
        if (this.children.length === 0) {
            return this._textContent;
        }
        return this.children.map((c) => c.textContent).join('');
    }

    set textContent(val) {
        this._textContent = val == null ? '' : String(val);
        this.children = [];
    }

    set innerHTML(val) {
        this.children = [];
        this._textContent = val == null ? '' : String(val);
    }

    set className(val) {
        this.setAttribute('class', val);
    }

    get className() {
        return this.getAttribute('class') || '';
    }

    setAttribute(name, value) {
        if (name === 'value') {
            this.value = value;
        }
        if (name === 'disabled') {
            this.disabled = true;
        }
        this.attrs.set(name, String(value));
    }

    getAttribute(name) {
        if (name === 'value') {
            return this.value;
        }
        return this.attrs.has(name) ? this.attrs.get(name) : null;
    }

    hasAttribute(name) {
        return this.attrs.has(name);
    }

    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        return child;
    }

    addEventListener(type, fn) {
        if (!this.listeners.has(type)) {
            this.listeners.set(type, []);
        }
        this.listeners.get(type).push(fn);
    }

    dispatchEvent(event) {
        const list = this.listeners.get(event.type) || [];
        for (const fn of list) {
            fn(event);
        }
    }

    matches(selector) {
        if (selector.includes(',')) {
            return selector.split(',').some((part) => this.matches(part.trim()));
        }
        if (selector === 'input[name="settings[pool_mode]"]') {
            return this.tagName === 'INPUT' && this.getAttribute('name') === 'settings[pool_mode]';
        }
        if (selector === 'input[name="settings[pool_mode]"]:checked') {
            return this.tagName === 'INPUT' && this.getAttribute('name') === 'settings[pool_mode]' && this.checked;
        }
        if (selector === 'input[name="settings[start_number]"]') {
            return this.tagName === 'INPUT' && this.getAttribute('name') === 'settings[start_number]';
        }
        if (selector.startsWith('[') && selector.endsWith(']')) {
            const inner = selector.slice(1, -1);
            if (inner.includes('=')) {
                const [k, raw] = inner.split('=');
                return this.getAttribute(k) === raw.replace(/^"|"$/g, '');
            }
            return this.hasAttribute(inner);
        }
        return false;
    }

    querySelectorAll(selector) {
        const out = [];
        const walk = (node) => {
            for (const child of node.children) {
                if (child.matches(selector)) {
                    out.push(child);
                }
                walk(child);
            }
        };
        walk(this);
        return out;
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }
}

function mountMatchEditor(stateObj) {
    const byId = new Map();
    const make = (tag, id, attrs = {}) => {
        const node = new FakeNode(tag);
        if (id) {
            node.setAttribute('id', id);
            byId.set(id, node);
        }
        for (const [k, v] of Object.entries(attrs)) {
            node.setAttribute(k, v);
        }
        return node;
    };

    const form = make('form', 'assessment-bundle-form', { 'data-locked': '0' });
    const stateEl = make('script', 'assessment-bundle-state');
    stateEl.textContent = JSON.stringify(stateObj);

    const radioText = make('input', 'pool_mode_text', { type: 'radio', name: 'settings[pool_mode]', value: 'text' });
    radioText.checked = stateObj.poolMode !== 'letters';
    const radioLetters = make('input', 'pool_mode_letters', { type: 'radio', name: 'settings[pool_mode]', value: 'letters' });
    radioLetters.checked = stateObj.poolMode === 'letters';

    const poolLettersWrap = make('div', 'bundle-pool-letters-wrap');
    const poolCountEl = make('select', 'bundle-pool-count', { name: 'pool_count' });
    for (let n = 2; n <= 26; n++) {
        const opt = make('option', null, { value: String(n) });
        opt.textContent = `A - ${String.fromCharCode(64 + n)}`;
        opt.selected = n === (stateObj.poolCount || 8);
        poolCountEl.appendChild(opt);
    }
    poolLettersWrap.appendChild(poolCountEl);

    const poolTextWrap = make('div', 'bundle-pool-text-wrap');
    const poolLabelEl = make('input', 'settings_pool_label', { type: 'text', name: 'settings[pool_label]' });
    const poolEl = make('div', 'bundle-pool');
    poolTextWrap.appendChild(poolLabelEl);
    poolTextWrap.appendChild(poolEl);

    const itemsEl = make('div', 'bundle-items');
    const warningEl = make('div', 'bundle-match-warning');
    const reusableEl = make('input', 'options_reusable', { type: 'checkbox' });

    form.appendChild(radioText);
    form.appendChild(radioLetters);
    form.appendChild(poolLettersWrap);
    form.appendChild(poolTextWrap);
    form.appendChild(itemsEl);
    form.appendChild(warningEl);
    form.appendChild(reusableEl);

    const sandbox = {
        document: {
            getElementById: (id) => byId.get(id) || null,
            createElement: (tag) => new FakeNode(tag),
        },
        window: {},
        CustomEvent: class {
            constructor(type, init = {}) {
                this.type = type;
                this.detail = init.detail;
            }
        },
    };
    vm.createContext(sandbox);
    vm.runInContext(editorSource, sandbox);

    return { form, radioText, radioLetters, poolLettersWrap, poolTextWrap, poolCountEl, poolLabelEl, poolEl, itemsEl };
}

test('match editor switches between letters-only (A-H) and text pool modes and updates item letter dropdowns', () => {
    const env = mountMatchEditor({
        mechanism: 'match',
        builder: null,
        poolMode: 'letters',
        poolCount: 8,
        pool: [],
        items: [{ prompt: 'Bird hide', correct: 'G', explanation: '' }],
    });

    assert.equal(env.poolLettersWrap.hidden, false);
    assert.equal(env.poolTextWrap.hidden, true);
    assert.equal(env.poolCountEl.disabled, false);
    assert.equal(env.poolLabelEl.disabled, true);
    assert.equal(env.poolEl.querySelectorAll('[data-pool-text]').length, 0);

    const itemSelect = env.itemsEl.querySelector('[data-correct]');
    assert.ok(itemSelect);
    // 1 placeholder + 8 letters (A..H)
    assert.equal(itemSelect.children.length, 9);
    assert.equal(itemSelect.children[8].value, 'H');
    assert.equal(itemSelect.value, 'G');

    // Switch to text mode
    env.radioLetters.checked = false;
    env.radioText.checked = true;
    env.radioText.dispatchEvent({ type: 'change' });

    assert.equal(env.poolLettersWrap.hidden, true);
    assert.equal(env.poolTextWrap.hidden, false);
    assert.equal(env.poolCountEl.disabled, true);
    assert.equal(env.poolLabelEl.disabled, false);
    assert.equal(env.poolEl.querySelectorAll('[data-pool-text]').length, 3);
});
