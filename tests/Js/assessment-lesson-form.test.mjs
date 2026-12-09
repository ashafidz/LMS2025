import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SCRIPT_PATH = path.resolve(__dirname, '../../public/js/assessment-lesson-form.js');

class FakeElement {
    constructor(tag = 'div', attrs = {}) {
        this.tagName = tag.toUpperCase();
        this.id = attrs.id || '';
        this.name = attrs.name || '';
        this.type = attrs.type || '';
        this.value = attrs.value ?? '';
        this.checked = Boolean(attrs.checked);
        this.disabled = Boolean(attrs.disabled);
        this.className = attrs.className || '';
        this.textContent = attrs.textContent || '';
        this.style = { display: '' };
        this.children = [];
        this.attributes = {};
        this.listeners = {};
    }

    setAttribute(key, value) {
        this.attributes[key] = String(value);
    }

    appendChild(child) {
        this.children.push(child);
        return child;
    }

    set innerHTML(val) {
        if (val === '') {
            this.children = [];
        }
    }

    addEventListener(event, fn) {
        this.listeners[event] = this.listeners[event] || [];
        this.listeners[event].push(fn);
    }

    dispatch(event) {
        for (const fn of this.listeners[event] || []) {
            fn({ target: this });
        }
    }

    querySelectorAll(selector) {
        const results = [];
        const walk = (node) => {
            for (const child of node.children) {
                if (selector === '.js-placement-minute' && child.className.includes('js-placement-minute')) {
                    results.push(child);
                }
                walk(child);
            }
        };
        walk(this);
        return results;
    }
}

function setupForm(initialKind = 'practice', initialProfile = 'toeic_lr') {
    const kinds = ['practice', 'exam', 'placement'].map((val) => new FakeElement('input', {
        type: 'radio',
        value: val,
        checked: val === initialKind,
        className: 'js-assessment-kind',
    }));
    const visibilities = ['immediate', 'after_review'].map((val) => new FakeElement('input', {
        type: 'radio',
        value: val,
        checked: val === 'immediate',
        className: 'js-writing-visibility',
    }));
    const profileSelect = new FakeElement('select', { id: 'profile_key', value: initialProfile });
    const maxAttemptsInput = new FakeElement('input', { id: 'max_attempts', value: '3' });
    const maxAttemptsNote = new FakeElement('small', { id: 'max_attempts_placement_note' });
    const placementGroup = new FakeElement('div', { id: 'placement-minutes-group' });
    const placementFields = new FakeElement('div', { id: 'placement-minutes-fields' });
    const placementSummary = new FakeElement('small', { id: 'placement-minutes-summary' });
    const metaEl = new FakeElement('script', {
        id: 'assessment-profiles-meta',
        textContent: JSON.stringify({
            profiles: {
                toeic_lr: [
                    { section: 'listening', title: 'Listening' },
                    { section: 'reading', title: 'Reading' },
                ],
                custom: [],
            },
            minutes: { listening: 10, reading: 15 },
        }),
    });

    const byId = {
        profile_key: profileSelect,
        max_attempts: maxAttemptsInput,
        max_attempts_placement_note: maxAttemptsNote,
        'placement-minutes-group': placementGroup,
        'placement-minutes-fields': placementFields,
        'placement-minutes-summary': placementSummary,
        'assessment-profiles-meta': metaEl,
    };

    const document = {
        querySelectorAll(selector) {
            if (selector === '.js-assessment-kind') return kinds;
            if (selector === '.js-writing-visibility') return visibilities;
            return [];
        },
        getElementById(id) {
            return byId[id] || null;
        },
        createElement(tag) {
            return new FakeElement(tag);
        },
    };

    const src = fs.readFileSync(SCRIPT_PATH, 'utf8');
    vm.runInNewContext(src, { document });

    return {
        kinds,
        visibilities,
        profileSelect,
        maxAttemptsInput,
        maxAttemptsNote,
        placementGroup,
        placementFields,
        placementSummary,
    };
}

test('switching kind to placement disables max_attempts, shows minutes group, and sets immediate writing visibility', () => {
    const f = setupForm('exam', 'toeic_lr');
    assert.equal(f.maxAttemptsInput.disabled, false);
    assert.equal(f.placementGroup.style.display, 'none');

    f.kinds.forEach((k) => { k.checked = k.value === 'placement'; });
    f.kinds[2].dispatch('change');

    assert.equal(f.maxAttemptsInput.disabled, true);
    assert.equal(f.maxAttemptsInput.value, '');
    assert.equal(f.maxAttemptsNote.style.display, '');
    assert.equal(f.placementGroup.style.display, '');
    assert.equal(f.visibilities[0].checked, true);
    assert.equal(f.visibilities[1].checked, false);
});

test('rendering placement parts calculates 20-30 min summary and warns when outside range', () => {
    const f = setupForm('placement', 'toeic_lr');
    f.profileSelect.dispatch('change');

    const inputs = f.placementFields.querySelectorAll('.js-placement-minute');
    assert.equal(inputs.length, 2);
    assert.equal(inputs[0].value, '10');
    assert.equal(inputs[1].value, '15');
    assert.match(f.placementSummary.textContent, /Total durasi: 25 menit/);
    assert.match(f.placementSummary.className, /text-success/);

    inputs[1].value = '30';
    inputs[1].dispatch('input');
    assert.match(f.placementSummary.textContent, /Total durasi: 40 menit/);
    assert.match(f.placementSummary.className, /text-warning/);

    f.profileSelect.value = 'custom';
    f.profileSelect.dispatch('change');
    assert.equal(f.placementFields.querySelectorAll('.js-placement-minute').length, 0);
    assert.match(f.placementSummary.textContent, /Profil Custom/);
});
