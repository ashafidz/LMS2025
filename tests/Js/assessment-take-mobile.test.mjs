import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SCRIPT_PATH = path.resolve(__dirname, '../../public/js/assessment-take.js');

function loadTakeMobileHelpers() {
    const src = fs.readFileSync(SCRIPT_PATH, 'utf8');
    const sandbox = {
        window: {},
        document: {
            getElementById: () => null,
        },
    };
    vm.runInNewContext(src, sandbox);
    assert.ok(sandbox.window.RsAssessmentTakeMobile, 'window.RsAssessmentTakeMobile must be exposed');
    return sandbox.window.RsAssessmentTakeMobile;
}

function makeFakeEl(attrs = {}) {
    const classes = new Set();
    const map = { ...attrs };
    return {
        hidden: false,
        classList: {
            add: (c) => classes.add(c),
            remove: (c) => classes.delete(c),
            toggle: (c, force) => (force ? classes.add(c) : classes.delete(c)),
            contains: (c) => classes.has(c),
        },
        getAttribute: (k) => (Object.prototype.hasOwnProperty.call(map, k) ? map[k] : null),
        setAttribute: (k, v) => { map[k] = String(v); },
    };
}

test('setSplitTab toggles data-active-tab and aria-selected between passage and questions', () => {
    const { setSplitTab } = loadTakeMobileHelpers();

    const passageTab = makeFakeEl({ 'data-split-tab': 'passage' });
    const questionsTab = makeFakeEl({ 'data-split-tab': 'questions' });
    const bundle = makeFakeEl({ 'data-active-tab': 'passage' });
    bundle.querySelectorAll = () => [passageTab, questionsTab];

    setSplitTab(bundle, 'questions');
    assert.equal(bundle.getAttribute('data-active-tab'), 'questions');
    assert.equal(passageTab.getAttribute('aria-selected'), 'false');
    assert.equal(questionsTab.getAttribute('aria-selected'), 'true');
    assert.equal(passageTab.classList.contains('is-active'), false);
    assert.equal(questionsTab.classList.contains('is-active'), true);

    setSplitTab(bundle, 'passage');
    assert.equal(bundle.getAttribute('data-active-tab'), 'passage');
    assert.equal(passageTab.getAttribute('aria-selected'), 'true');
    assert.equal(questionsTab.getAttribute('aria-selected'), 'false');
});

test('setDrawerOpen toggles bottom drawer open state, backdrop visibility, and aria-expanded', () => {
    const { setDrawerOpen } = loadTakeMobileHelpers();

    const navWrap = makeFakeEl();
    const backdrop = makeFakeEl();
    backdrop.hidden = true;
    const toggleBtn = makeFakeEl({ 'aria-expanded': 'false' });

    setDrawerOpen(navWrap, backdrop, toggleBtn, true);
    assert.equal(navWrap.classList.contains('is-open'), true);
    assert.equal(backdrop.hidden, false);
    assert.equal(toggleBtn.getAttribute('aria-expanded'), 'true');

    setDrawerOpen(navWrap, backdrop, toggleBtn, false);
    assert.equal(navWrap.classList.contains('is-open'), false);
    assert.equal(backdrop.hidden, true);
    assert.equal(toggleBtn.getAttribute('aria-expanded'), 'false');
});

test('primeAudioForIos primes audio with silent WAV synchronously on user gesture without autoplay', () => {
    const { primeAudioForIos } = loadTakeMobileHelpers();

    let played = 0;
    const fakeAudio = {
        src: '',
        autoplay: false,
        play: () => {
            played += 1;
            return Promise.resolve();
        },
    };

    primeAudioForIos(fakeAudio);
    assert.ok(fakeAudio.src.startsWith('data:audio/wav;base64,'));
    assert.equal(played, 1);
    assert.equal(fakeAudio.autoplay, false);
});
