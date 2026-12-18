/*
 * Helpers for Alpine expressions under the Alpine CSP build (no 'unsafe-eval').
 * The CSP build cannot use JS globals (String, Math, window, ...) or several statements in one
 * expression, so pages use these magics instead, e.g. @click="$do(setPerPage(5), open = false)".
 * Each magic returns a NEW wrapper function: the CSP build refuses to hand out global objects.
 * Load this file (defer) BEFORE alpine-csp.min.js.
 */
document.addEventListener('alpine:init', function () {
    var A = window.Alpine;

    // Run several expressions in order (arguments are evaluated left to right); returns the last one.
    A.magic('do', function () { return function () { return arguments.length ? arguments[arguments.length - 1] : undefined; }; });

    // Type conversion and math
    A.magic('str', function () { return function (v) { return String(v); }; });
    A.magic('num', function () { return function (v) { return Number(v); }; });
    A.magic('float', function () { return function (v) { return parseFloat(v); }; });
    A.magic('int', function () { return function (v) { return parseInt(v, 10); }; });
    A.magic('min', function () { return function () { return Math.min.apply(null, arguments); }; });
    A.magic('floor', function () { return function (v) { return Math.floor(v); }; });
    A.magic('fixed', function () { return function (v, d) { return (Number(v) || 0).toFixed(d === undefined ? 1 : d); }; });
    A.magic('baht', function () {
        return function (v) { return '฿' + Number(v || 0).toLocaleString('th-TH', { minimumFractionDigits: 2 }); };
    });

    // Page helpers defined as globals elsewhere (wrapped so the CSP build accepts them)
    A.magic('fmtM', function () { return function (v) { return window.formatMillionCompact(v); }; });
    A.magic('icons', function () {
        return function () {
            A.nextTick(function () {
                if (window.safeCreateIcons) { window.safeCreateIcons(); } else if (window.lucide) { window.lucide.createIcons(); }
            });
        };
    });
    A.magic('notify', function () {
        var n = function (type) { return function (msg) { if (window.notify && window.notify[type]) { window.notify[type](msg); } }; };
        return { warning: n('warning'), error: n('error'), success: n('success'), info: n('info') };
    });
    A.magic('print', function () { return function () { window.print(); }; });
    A.magic('vw', function () { return window.innerWidth; });
    A.magic('later', function () { return function (fn, ms) { return setTimeout(fn, ms); }; });

    // Form checks: @submit="$guard($event, cond1, 'message 1', cond2, 'message 2', ...)"
    // Stops at the first true condition: shows its warning and cancels the submit (like if/return false).
    A.magic('guard', function () {
        return function (event) {
            for (var i = 1; i < arguments.length; i += 2) {
                if (arguments[i]) {
                    if (window.notify && window.notify.warning) { window.notify.warning(arguments[i + 1]); }
                    event.preventDefault();
                    return false;
                }
            }
            return true;
        };
    });
    // Sub-project create/edit forms: budget + date checks, ask before saving dates outside the parent's
    // range, then submit (replaces inline @submit handler with identical checks and messages).
    A.magic('submitInParent', function () {
        return function (event, c) {
            var form = event.target;
            var q = function (n) { var f = form.querySelector('input[name="' + n + '"]'); return f ? f.value : ''; };
            var warn = function (m) { if (window.notify && window.notify.warning) { window.notify.warning(m); } return false; };
            var fmt = function (v) { return v.toLocaleString('th-TH', { minimumFractionDigits: 2 }); };
            var start = q('start_date'), end = q('end_date');
            var budget = parseFloat(q('budget') || 0);
            var budgetBad = c.budgetOnlyWhenMaxPositive ? (c.maxBudget > 0 && budget > c.maxBudget) : (budget > c.maxBudget);
            var budgetMsg = c.budgetLabel + ' (' + fmt(budget) + ' บาท) ต้องไม่เกินงบประมาณคงเหลือของโครงการหลักที่จัดสรรได้ (' + fmt(c.maxBudget) + ' บาท)';

            if (c.budgetFirst && budgetBad) { return warn(budgetMsg); }
            if (c.missingDatesMsg) {
                if (!start || !end) { return warn(c.missingDatesMsg); }
            } else {
                if (!start) { return warn(c.missingStartMsg); }
                if (!end) { return warn(c.missingEndMsg); }
            }
            if (start > end) { return warn(c.startAfterEndMsg); }
            if (!c.budgetFirst && budgetBad) { return warn(budgetMsg); }

            var isOutsideBounds = (c.pStart && start < c.pStart) || (c.pEnd && end > c.pEnd);
            var confirmInput = form.querySelector('input[name=confirm_outside_dates]');
            if (isOutsideBounds && confirmInput && confirmInput.value !== '1') {
                var warnDetails = [];
                if (c.pStart && start < c.pStart) { warnDetails.push('วันที่เริ่มต้นอยู่ก่อนกำหนดการของโครงการหลัก (' + c.pStartThai + ')'); }
                if (c.pEnd && end > c.pEnd) { warnDetails.push('วันที่สิ้นสุดเกินกำหนดการของโครงการหลัก (' + c.pEndThai + ')'); }
                window.confirmModal({
                    type: 'warning',
                    title: 'ยืนยันกำหนดวันที่นอกกรอบเวลา',
                    message: 'วันที่ของกิจกรรมหลักอยู่นอกกรอบเวลาของโครงการหลัก (' + c.pStartThai + ' ถึง ' + c.pEndThai + ')\n• ' + warnDetails.join('\n• ') + '\n\nคุณต้องการยืนยันการบันทึกกิจกรรมหลักนี้หรือไม่?',
                    confirmText: 'ยืนยันบันทึก',
                    cancelText: 'กลับไปแก้ไข'
                }).then(function (confirmed) {
                    if (confirmed) { confirmInput.value = '1'; form.submit(); }
                });
                return false;
            }
            form.submit();
        };
    });

    // Value of a named field inside a form/element, '' if missing: $val($el, 'start_date')
    A.magic('val', function () {
        return function (root, name) { var f = root.querySelector('input[name="' + name + '"]'); return f ? f.value : ''; };
    });

    // Counts `remaining` down to 0 once per second: x-data="countdown(90)"
    A.data('countdown', function (seconds) {
        return {
            remaining: seconds,
            timer: null,
            init: function () {
                var self = this;
                this.timer = setInterval(function () { if (self.remaining > 0) { self.remaining--; } else { clearInterval(self.timer); } }, 1000);
            },
            destroy: function () { clearInterval(this.timer); }
        };
    });

    // Visible element that hides itself after `ms`: x-data="autoHide(3500)" x-show="show"
    A.data('autoHide', function (ms) {
        return {
            show: true,
            init: function () { var self = this; setTimeout(function () { self.show = false; }, ms); }
        };
    });

    // Shared small dropdown used by several forms: x-data="simpleSelect('<id>', '<label>')"
    A.data('simpleSelect', function (val, label) {
        return {
            open: false,
            val: val,
            label: label,
            select: function (id, name) { this.val = id; this.label = name; this.open = false; }
        };
    });
});
