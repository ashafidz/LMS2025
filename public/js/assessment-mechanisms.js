/*
 * Helper interaksi mechanism `letters` (Complete the Words) dan `order` (Build a Sentence) (Run 14).
 * Dipakai bersama oleh assessment-take.js dan assessment-preview.js.
 */
(function (root) {
    'use strict';

    function stripPrefix(value, prefix) {
        var text = String(value || '');
        var pref = String(prefix || '');
        if (pref && text.toLowerCase().indexOf(pref.toLowerCase()) === 0) {
            return text.slice(pref.length);
        }
        return text;
    }

    function combineLetters(prefix, chars) {
        var filled = false;
        var tail = '';
        for (var i = 0; i < chars.length; i++) {
            var ch = String(chars[i] || '');
            if (ch !== '') {
                filled = true;
            }
            tail += ch;
        }
        return filled ? String(prefix || '') + tail : null;
    }

    function readLettersValue(itemEl) {
        var wrap = itemEl.querySelector('[data-letters-prefix]');
        if (!wrap) {
            return null;
        }
        var prefix = wrap.getAttribute('data-letters-prefix') || '';
        var boxes = wrap.querySelectorAll('[data-letter-box]');
        var chars = [];
        for (var i = 0; i < boxes.length; i++) {
            chars.push(boxes[i].value || '');
        }
        return combineLetters(prefix, chars);
    }

    function writeLettersValue(itemEl, value) {
        var wrap = itemEl.querySelector('[data-letters-prefix]');
        if (!wrap) {
            return;
        }
        var prefix = wrap.getAttribute('data-letters-prefix') || '';
        var boxes = wrap.querySelectorAll('[data-letter-box]');
        var rest = value === null || value === undefined ? '' : stripPrefix(value, prefix);
        for (var i = 0; i < boxes.length; i++) {
            boxes[i].value = rest.charAt(i) || '';
        }
    }

    function bindLetters(container, onChange) {
        if (!container || container.getAttribute('data-letters-bound') === '1') {
            return;
        }
        container.setAttribute('data-letters-bound', '1');

        container.addEventListener('input', function (e) {
            var box = e.target && e.target.closest ? e.target.closest('[data-letter-box]') : null;
            if (!box) {
                return;
            }
            var wrap = box.closest('[data-letters-prefix]');
            var boxes = wrap ? Array.prototype.slice.call(wrap.querySelectorAll('[data-letter-box]')) : [];
            var idx = boxes.indexOf(box);
            var val = box.value || '';

            if (val.length > 1) {
                for (var k = 0; k < val.length && idx + k < boxes.length; k++) {
                    boxes[idx + k].value = val.charAt(k);
                }
                var nextIdx = Math.min(idx + val.length, boxes.length - 1);
                boxes[nextIdx].focus();
            } else if (val.length === 1 && idx >= 0 && idx + 1 < boxes.length) {
                boxes[idx + 1].focus();
            }

            if (onChange) {
                var itemEl = box.closest('[data-item-id]');
                if (itemEl) {
                    onChange(itemEl);
                }
            }
        });

        container.addEventListener('keydown', function (e) {
            var box = e.target && e.target.closest ? e.target.closest('[data-letter-box]') : null;
            if (!box) {
                return;
            }
            var wrap = box.closest('[data-letters-prefix]');
            var boxes = wrap ? Array.prototype.slice.call(wrap.querySelectorAll('[data-letter-box]')) : [];
            var idx = boxes.indexOf(box);

            if (e.key === 'Backspace' && box.value === '' && idx > 0) {
                boxes[idx - 1].focus();
                boxes[idx - 1].value = '';
                e.preventDefault();
                if (onChange) {
                    var itemEl = box.closest('[data-item-id]');
                    if (itemEl) {
                        onChange(itemEl);
                    }
                }
            } else if (e.key === 'ArrowLeft' && idx > 0) {
                boxes[idx - 1].focus();
                e.preventDefault();
            } else if (e.key === 'ArrowRight' && idx + 1 < boxes.length) {
                boxes[idx + 1].focus();
                e.preventDefault();
            }
        });
    }

    function readOrderValue(itemEl) {
        var target = itemEl.querySelector('[data-order-target]');
        if (!target) {
            return null;
        }
        var chips = target.querySelectorAll('[data-chunk]');
        if (!chips.length) {
            return null;
        }
        var seq = [];
        for (var i = 0; i < chips.length; i++) {
            seq.push(chips[i].getAttribute('data-chunk'));
        }
        return seq;
    }

    function writeOrderValue(itemEl, value) {
        var target = itemEl.querySelector('[data-order-target]');
        var bank = itemEl.querySelector('[data-order-bank]');
        if (!target || !bank) {
            return;
        }
        var allChips = Array.prototype.slice.call(itemEl.querySelectorAll('[data-chunk]'));
        allChips.sort(function (a, b) {
            return (parseInt(a.getAttribute('data-chunk-idx'), 10) || 0) - (parseInt(b.getAttribute('data-chunk-idx'), 10) || 0);
        });
        allChips.forEach(function (chip) {
            bank.appendChild(chip);
        });

        if (!Array.isArray(value)) {
            return;
        }
        value.forEach(function (chunk) {
            var bankChips = bank.querySelectorAll('[data-chunk]');
            for (var i = 0; i < bankChips.length; i++) {
                if (bankChips[i].getAttribute('data-chunk') === chunk) {
                    target.appendChild(bankChips[i]);
                    break;
                }
            }
        });
    }

    function initOrder(container, onChange) {
        if (!container) {
            return;
        }
        var blocks = container.querySelectorAll('[data-order-item]');
        Array.prototype.forEach.call(blocks, function (block) {
            if (block.getAttribute('data-order-init') === '1') {
                return;
            }
            block.setAttribute('data-order-init', '1');

            var target = block.querySelector('[data-order-target]');
            var bank = block.querySelector('[data-order-bank]');
            var itemEl = block.closest('[data-item-id]');
            if (!target || !bank || !itemEl) {
                return;
            }

            var notify = function () {
                if (block.getAttribute('data-order-disabled') === '1') {
                    return;
                }
                if (onChange) {
                    onChange(itemEl);
                }
            };

            var isDisabled = block.getAttribute('data-order-disabled') === '1';
            block._rsSortables = [];
            if (typeof window !== 'undefined' && window.Sortable) {
                var groupName = 'rs-order-' + block.getAttribute('data-order-item');
                block._rsSortables.push(
                    new window.Sortable(target, {
                        group: groupName,
                        animation: 150,
                        disabled: isDisabled,
                        ghostClass: 'sortable-ghost',
                        onSort: notify
                    }),
                    new window.Sortable(bank, {
                        group: groupName,
                        animation: 150,
                        sort: false,
                        disabled: isDisabled,
                        ghostClass: 'sortable-ghost',
                        onAdd: notify
                    })
                );
            }

            block.addEventListener('click', function (e) {
                if (block.getAttribute('data-order-disabled') === '1') {
                    return;
                }
                var chip = e.target && e.target.closest ? e.target.closest('[data-chunk]') : null;
                if (!chip || chip.disabled) {
                    return;
                }
                if (chip.parentNode === bank) {
                    target.appendChild(chip);
                } else if (chip.parentNode === target) {
                    bank.appendChild(chip);
                }
                notify();
            });
        });
    }

    function disableOrder(container) {
        if (!container) {
            return;
        }
        var blocks = [];
        if (container.getAttribute && container.getAttribute('data-order-item') !== null) {
            blocks.push(container);
        }
        if (container.querySelectorAll) {
            Array.prototype.forEach.call(container.querySelectorAll('[data-order-item]'), function (b) {
                blocks.push(b);
            });
        }
        blocks.forEach(function (block) {
            block.setAttribute('data-order-disabled', '1');
            if (Array.isArray(block._rsSortables)) {
                block._rsSortables.forEach(function (sortable) {
                    if (sortable && typeof sortable.option === 'function') {
                        sortable.option('disabled', true);
                    }
                });
            }
            if (block.querySelectorAll) {
                Array.prototype.forEach.call(block.querySelectorAll('[data-chunk]'), function (chip) {
                    chip.disabled = true;
                });
            }
        });
    }

    var api = {
        stripPrefix: stripPrefix,
        combineLetters: combineLetters,
        readLettersValue: readLettersValue,
        writeLettersValue: writeLettersValue,
        bindLetters: bindLetters,
        readOrderValue: readOrderValue,
        writeOrderValue: writeOrderValue,
        initOrder: initOrder,
        disableOrder: disableOrder
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else if (root) {
        root.RsAssessmentMechanisms = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
