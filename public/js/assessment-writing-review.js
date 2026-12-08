(function () {
    'use strict';

    function roundToHalf(value) {
        return Math.round(value * 2) / 2;
    }

    function computeTaskScore(exam, values) {
        if (!Array.isArray(values) || values.length === 0) {
            return null;
        }
        var sum = 0;
        for (var i = 0; i < values.length; i++) {
            var num = Number(values[i]);
            if (values[i] === '' || values[i] === null || Number.isNaN(num)) {
                return null;
            }
            sum += num;
        }
        var score = exam === 'ielts' ? roundToHalf(sum / values.length) : Number(values[0]);
        return score.toFixed(1);
    }

    function initWritingReview() {
        var root = document.getElementById('writing-review-root');
        if (!root) {
            return;
        }

        var exam = root.getAttribute('data-exam') || 'ielts';
        var selects = Array.prototype.slice.call(root.querySelectorAll('.js-writing-criterion'));
        var scoreEl = document.getElementById('writing-live-score');

        function recalc() {
            var vals = [];
            selects.forEach(function (sel) {
                vals.push(sel.value);
                var code = sel.getAttribute('data-criterion');
                var aiVal = sel.getAttribute('data-ai-value');
                var diffEl = root.querySelector('[data-diff-for="' + code + '"]');
                if (diffEl) {
                    var changed = aiVal !== '' && sel.value !== '' && sel.value !== aiVal;
                    diffEl.hidden = !changed;
                }
            });

            if (scoreEl) {
                var result = computeTaskScore(exam, vals);
                scoreEl.textContent = result === null ? 'belum ada data' : result;
            }
        }

        selects.forEach(function (sel) {
            sel.addEventListener('change', recalc);
        });

        var essayView = document.getElementById('writing-essay-view');
        if (essayView) {
            essayView.addEventListener('click', function (ev) {
                var mark = ev.target.closest ? ev.target.closest('mark[data-correction-index]') : null;
                if (!mark) {
                    return;
                }
                var idx = mark.getAttribute('data-correction-index');
                var items = root.querySelectorAll('[data-correction-item]');
                items.forEach(function (item) {
                    var active = item.getAttribute('data-correction-item') === idx;
                    item.classList.toggle('is-active', active);
                    if (active && typeof item.scrollIntoView === 'function') {
                        item.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                });
            });
        }

        recalc();
    }

    if (typeof window !== 'undefined') {
        window.RsWritingReview = {
            roundToHalf: roundToHalf,
            computeTaskScore: computeTaskScore,
        };
    }

    if (typeof document !== 'undefined') {
        document.addEventListener('DOMContentLoaded', initWritingReview);
    }
})();
