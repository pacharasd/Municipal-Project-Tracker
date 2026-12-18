<?php
ob_start();
use App\Core\Router;
use App\Enums\ProjectStatus;

$title = 'ระบบรายงานโครงการและงบประมาณ - Municipal Project Tracker';

// Calculate totals from filtered dataset
$totalBudget = array_sum(array_column($projects, 'budget'));
$totalDisbursed = array_sum(array_column($projects, 'disbursed_amount'));
$totalRemaining = $totalBudget - $totalDisbursed;
$avgProgress = count($projects) > 0 ? round(array_sum(array_column($projects, 'progress')) / count($projects), 1) : 0;

$initPage = max(1, (int)($_GET['page'] ?? $page ?? 1));
$initPerPageRaw = $_GET['per_page'] ?? $perPage ?? '15';
$initPerPage = ($initPerPageRaw === 'all') ? 'all' : max(1, (int)$initPerPageRaw);

$selectedStatusValue = match($status ?? '') {
    'ยังไม่เริ่มดำเนินการ', 'ยังไม่เริ่ม', 'not_started' => 'not_started',
    'กำลังดำเนินการ', 'in_progress' => 'in_progress',
    'เสร็จสิ้น', 'completed' => 'completed',
    'มีปัญหา', 'has_problem' => 'has_problem',
    'ยกเลิก', 'cancelled' => 'cancelled',
    default => (string)($status ?? '')
};
?>

<style nonce="<?= \App\Core\SecurityHeaders::nonce() ?>">
@media print {
    /* Hide non-printable elements */
    header, aside, #role-switcher-banner, .no-print, nav, button, .pagination-bar {
        display: none !important;
    }
    main {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
    }
    body {
        background: #fff !important;
        color: #000 !important;
        font-size: 11pt !important;
    }
    .print-only {
        display: block !important;
    }
    table {
        page-break-inside: auto;
        border-collapse: collapse !important;
        width: 100% !important;
    }
    tr {
        page-break-inside: avoid;
        page-break-after: auto;
    }
    th, td {
        border: 1px solid #ccc !important;
        padding: 6px 8px !important;
    }
    .print-show-all {
        display: table-row !important;
    }
}
.print-only {
    display: none;
}
</style>

<script nonce="<?= \App\Core\SecurityHeaders::nonce() ?>">
(function () {
    // Alpine CSP build: components with methods/getters must be registered, not written inline in x-data
    function register() { Alpine.data('reportsPage', function () { return {
    allProjects: <?= json_encode($allProjects ?? $projects, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
    searchKeyword: '',
    selectedFiscalYear: <?= json_encode((string)$fiscalYearId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
    selectedDepartment: <?= json_encode((string)$departmentId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
    selectedStatus: <?= json_encode((string)$selectedStatusValue, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
    currentPage: <?= (int)$initPage ?>,
    perPage: <?= ($initPerPage === 'all') ? "'all'" : (int)$initPerPage ?>,

    init() {
        window.addEventListener('popstate', () => {
            const url = new URL(window.location.href);
            const p = parseInt(url.searchParams.get('page')) || 1;
            const pp = url.searchParams.get('per_page') || '15';
            this.currentPage = p;
            this.perPage = (pp === 'all') ? 'all' : (parseInt(pp) || 15);
            this.selectedFiscalYear = url.searchParams.get('fiscal_year_id') || '';
            this.selectedDepartment = url.searchParams.get('department_id') || '';
            this.selectedStatus = url.searchParams.get('status') || '';
        });
    },

    handleSelectChanged(detail) {
        if (!detail || !detail.name) return;
        if (detail.name === 'fiscal_year_id') {
            this.selectedFiscalYear = String(detail.value || '');
        } else if (detail.name === 'department_id') {
            this.selectedDepartment = String(detail.value || '');
        } else if (detail.name === 'status') {
            this.selectedStatus = String(detail.value || '');
        }
        this.currentPage = 1;
        this.syncUrl();
    },

    get filteredProjects() {
        const q = (this.searchKeyword || '').trim().toLowerCase();
        const fy = String(this.selectedFiscalYear || '');
        const dept = String(this.selectedDepartment || '');
        const st = String(this.selectedStatus || '');

        return this.allProjects.filter(p => {
            // Keyword Search
            if (q) {
                const name = (p.name || '').toLowerCase();
                const code = (p.project_code || '').toLowerCase();
                const deptName = (p.department_name || '').toLowerCase();
                const parent = (p.parent_name || '').toLowerCase();
                const resp = (p.responsible_person || p.responsible_name || '').toLowerCase();
                if (!name.includes(q) && !code.includes(q) && !deptName.includes(q) && !parent.includes(q) && !resp.includes(q)) {
                    return false;
                }
            }
            // Fiscal Year Filter
            if (fy && String(p.fiscal_year_id || '') !== fy) {
                return false;
            }
            // Department Filter
            if (dept && String(p.department_id || '') !== dept) {
                return false;
            }
            // Status Filter
            if (st) {
                const pStatus = String(p.status || '');
                const matchStatus = (pStatus === st) ||
                    (st === 'not_started' && (pStatus === 'not_started' || pStatus === 'ยังไม่เริ่ม' || pStatus === 'ยังไม่เริ่มดำเนินการ')) ||
                    (st === 'in_progress' && (pStatus === 'in_progress' || pStatus === 'กำลังดำเนินการ')) ||
                    (st === 'completed' && (pStatus === 'completed' || pStatus === 'เสร็จสิ้น')) ||
                    (st === 'has_problem' && (pStatus === 'has_problem' || pStatus === 'มีปัญหา')) ||
                    (st === 'cancelled' && (pStatus === 'cancelled' || pStatus === 'ยกเลิก'));
                if (!matchStatus) return false;
            }
            return true;
        });
    },

    get totalFilteredBudget() {
        return this.filteredProjects.reduce((sum, p) => sum + (parseFloat(p.budget) || 0), 0);
    },

    get totalFilteredDisbursed() {
        return this.filteredProjects.reduce((sum, p) => sum + (parseFloat(p.disbursed_amount) || 0), 0);
    },

    get totalFilteredRemaining() {
        return this.totalFilteredBudget - this.totalFilteredDisbursed;
    },

    get avgFilteredProgress() {
        if (this.filteredProjects.length === 0) return 0;
        const sum = this.filteredProjects.reduce((s, p) => s + (parseFloat(p.progress) || 0), 0);
        return Math.round((sum / this.filteredProjects.length) * 10) / 10;
    },

    formatMillion(num) {
        const val = (num || 0) / 1000000;
        return val.toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ล้าน';
    },

    getExportUrl(type) {
        let base = '<?= Router::url('/reports/export-excel') ?>';
        if (type === 'pdf') {
            base = '<?= Router::url('/reports/export-pdf') ?>';
        } else if (type === 'print') {
            base = '<?= Router::url('/reports/print') ?>';
        }
        const params = new URLSearchParams();
        if (this.selectedFiscalYear) params.set('fiscal_year_id', this.selectedFiscalYear);
        if (this.selectedDepartment) params.set('department_id', this.selectedDepartment);
        if (this.selectedStatus) params.set('status', this.selectedStatus);
        if (this.searchKeyword) params.set('search', this.searchKeyword);
        const qs = params.toString();
        return qs ? base + '?' + qs : base;
    },

    resetAllFilters() {
        this.searchKeyword = '';
        this.selectedFiscalYear = '';
        this.selectedDepartment = '';
        this.selectedStatus = '';
        this.currentPage = 1;
        window.dispatchEvent(new CustomEvent('set-select-fiscal_year_id', { detail: '' }));
        window.dispatchEvent(new CustomEvent('set-select-department_id', { detail: '' }));
        window.dispatchEvent(new CustomEvent('set-select-status', { detail: '' }));
        this.syncUrl();
    },

    get totalPages() {
        if (this.perPage === 'all') return 1;
        const per = parseInt(this.perPage) || 15;
        return Math.max(1, Math.ceil(this.filteredProjects.length / per));
    },

    get paginatedProjects() {
        if (this.perPage === 'all') return this.filteredProjects;
        const per = parseInt(this.perPage) || 15;
        const start = (this.currentPage - 1) * per;
        return this.filteredProjects.slice(start, start + per);
    },

    get startIndex() {
        if (this.filteredProjects.length === 0) return 0;
        if (this.perPage === 'all') return 1;
        const per = parseInt(this.perPage) || 15;
        return (this.currentPage - 1) * per + 1;
    },

    get endIndex() {
        if (this.filteredProjects.length === 0) return 0;
        if (this.perPage === 'all') return this.filteredProjects.length;
        const per = parseInt(this.perPage) || 15;
        return Math.min(this.filteredProjects.length, this.currentPage * per);
    },

    get visiblePages() {
        const total = this.totalPages;
        const current = this.currentPage;
        if (total <= 7) {
            const pages = [];
            for (let i = 1; i <= total; i++) pages.push(i);
            return pages;
        }
        if (current <= 4) {
            return [1, 2, 3, 4, 5, '...', total];
        }
        if (current >= total - 3) {
            return [1, '...', total - 4, total - 3, total - 2, total - 1, total];
        }
        return [1, '...', current - 1, current, current + 1, '...', total];
    },

    setPage(p) {
        if (p === '...' || p < 1 || p > this.totalPages || p === this.currentPage) return;
        this.currentPage = Math.max(1, Math.min(this.totalPages, parseInt(p)));
        this.syncUrl();
        this.$nextTick(() => this.scrollToTop());
    },

    prevPage() {
        if (this.currentPage > 1) {
            this.setPage(this.currentPage - 1);
        }
    },

    nextPage() {
        if (this.currentPage < this.totalPages) {
            this.setPage(this.currentPage + 1);
        }
    },

    setPerPage(val) {
        this.perPage = (val === 'all') ? 'all' : parseInt(val);
        this.currentPage = 1;
        this.syncUrl();
        this.$nextTick(() => this.scrollToTop());
    },

    scrollToTop() {
        const target = document.getElementById('report-table-card');
        const main = document.querySelector('main');
        if (target && main) {
            const targetRect = target.getBoundingClientRect();
            const mainRect = main.getBoundingClientRect();
            const scrollOffset = main.scrollTop + (targetRect.top - mainRect.top) - 20;
            main.scrollTo({ top: Math.max(0, scrollOffset), behavior: 'smooth' });
        } else if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    },

    syncUrl() {
        try {
            const url = new URL(window.location.href);
            if (this.currentPage > 1) {
                url.searchParams.set('page', this.currentPage);
            } else {
                url.searchParams.delete('page');
            }
            if (this.perPage !== 15 && this.perPage !== '15') {
                url.searchParams.set('per_page', this.perPage);
            } else {
                url.searchParams.delete('per_page');
            }
            if (this.selectedFiscalYear) {
                url.searchParams.set('fiscal_year_id', this.selectedFiscalYear);
            } else {
                url.searchParams.delete('fiscal_year_id');
            }
            if (this.selectedDepartment) {
                url.searchParams.set('department_id', this.selectedDepartment);
            } else {
                url.searchParams.delete('department_id');
            }
            if (this.selectedStatus) {
                url.searchParams.set('status', this.selectedStatus);
            } else {
                url.searchParams.delete('status');
            }
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    },

    formatNumber(val) {
        return Number(val || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },

    getStatusBadge(status) {
        switch (status) {
            case 'completed': return { label: 'เสร็จสิ้น', class: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/40' };
            case 'in_progress': return { label: 'กำลังดำเนินการ', class: 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800/40' };
            case 'has_problem': return { label: 'มีปัญหา', class: 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800/40' };
            case 'cancelled': return { label: 'ยกเลิก', class: 'bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-white/10' };
            default: return { label: 'ยังไม่เริ่ม', class: 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800/40' };
        }
    }
}; }); }
    if (window.Alpine) { register(); } else { document.addEventListener('alpine:init', register); }
})();
</script>
<div class="space-y-6" x-data="reportsPage">

    <?php /* Print-Only Header */ ?>
    <div class="print-only text-center mb-6">
        <h1 class="text-xl font-bold text-black">รายงานความคืบหน้าและการติดตามโครงการเทศบาล</h1>
        <p class="text-sm text-gray-600">ข้อมูล ณ วันที่ <?= date('d/m/Y H:i น.') ?> โดยระบบ Municipal Project Tracker</p>
    </div>

    <?php /* Page Header & Export Hub (No Print) */ ?>
    <div class="bg-white dark:bg-[#181a20] rounded-2xl border border-slate-200/80 dark:border-white/[0.08] p-4 sm:p-5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4 no-print">
        <div class="flex items-start gap-3 min-w-0">
            <?php /* Icon Badge (Emerald Themed & Top-Aligned on Mobile) */ ?>
            <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-2xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/70 dark:border-emerald-800/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 shadow-xs mt-0.5 sm:mt-0">
                <i data-lucide="file-bar-chart-2" class="w-5 h-5 sm:w-6 sm:h-6"></i>
            </div>
            <?php /* Heading Content */ ?>
            <div class="min-w-0">
                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 mb-0.5">
                    <span>รายงานสรุปภาพรวม</span>
                    <span class="text-slate-300 dark:text-slate-600">•</span>
                    <span>โครงการและงบประมาณ</span>
                </div>
                <h1 class="text-xl sm:text-2xl font-bold font-heading text-slate-900 dark:text-white tracking-tight leading-snug">
                    ระบบรายงานและการส่งออกข้อมูล
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                    สร้างรายงานสรุปความก้าวหน้าโครงการและงบประมาณ พร้อมพิมพ์หรือส่งออกไฟล์
                </p>
            </div>
        </div>

        <?php /* Export Actions (Excel, PDF, Print) */ ?>
        <div class="grid grid-cols-3 sm:flex items-center gap-2 pt-3 sm:pt-0 border-t sm:border-t-0 border-slate-100 dark:border-white/[0.06] w-full sm:w-auto shrink-0">
            <?php /* Export Excel (Filtered) */ ?>
            <a :href="getExportUrl('excel')" href="<?= Router::url('/reports/export-excel?' . http_build_query($_GET)) ?>" target="_blank"
               class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-xl shadow-xs transition-all text-center cursor-pointer">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0"></i>
                <span class="truncate">Excel</span>
            </a>

            <?php /* Export PDF (Filtered) */ ?>
            <a :href="getExportUrl('pdf')" href="<?= Router::url('/reports/export-pdf?' . http_build_query($_GET)) ?>" target="_blank"
               class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-xl shadow-xs transition-all text-center cursor-pointer">
                <i data-lucide="file-text" class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0"></i>
                <span class="truncate">PDF</span>
            </a>

            <?php /* Print Page (Standard Browser Print) */ ?>
            <button @click="$print()" 
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-slate-700 hover:bg-slate-800 text-white text-xs font-semibold rounded-xl shadow-xs transition-all cursor-pointer text-center">
                <i data-lucide="printer" class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0"></i>
                <span class="truncate">พิมพ์</span>
            </button>
        </div>
    </div>

    <?php /* Filter Card (No Print) */ ?>
    <div class="bg-white dark:bg-[#181a20] rounded-2xl p-5 border border-slate-200/80 dark:border-white/[0.08] shadow-sm no-print">
        <?php
        $fySelectOptions = [
            ['value' => '', 'label' => '-- ทุกปีงบประมาณ --']
        ];
        foreach ($fiscalYears as $fy) {
            $fySelectOptions[] = [
                'value' => (string)$fy['id'],
                'label' => 'ปี ' . $fy['year'],
                'badge' => !empty($fy['is_active']) ? 'ปัจจุบัน' : '',
            ];
        }

        $deptSelectOptions = [
            ['value' => '', 'label' => '-- ทุกหน่วยงาน --']
        ];
        foreach ($departments as $dept) {
            $deptSelectOptions[] = [
                'value' => (string)$dept['id'],
                'label' => $dept['name'],
            ];
        }

        $statusSelectOptions = [
            ['value' => '', 'label' => '-- ทุกสถานะ --', 'dot' => ''],
            ['value' => 'not_started', 'label' => 'ยังไม่เริ่ม', 'dot' => 'bg-indigo-500'],
            ['value' => 'in_progress', 'label' => 'กำลังดำเนินการ', 'dot' => 'bg-sky-500'],
            ['value' => 'completed', 'label' => 'เสร็จสิ้น', 'dot' => 'bg-emerald-500'],
            ['value' => 'has_problem', 'label' => 'มีปัญหา', 'dot' => 'bg-rose-500'],
            ['value' => 'cancelled', 'label' => 'ยกเลิก', 'dot' => 'bg-slate-400'],
        ];
        ?>
        <form action="<?= Router::url('/reports') ?>" method="GET" @submit.prevent="$do(currentPage = 1, syncUrl())" @select-changed="handleSelectChanged($event.detail)" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
            
            <?php /* Fiscal Year */ ?>
            <div>
                <?php \App\Core\View::component('custom-select', [
                    'name' => 'fiscal_year_id',
                    'label' => 'ปีงบประมาณ',
                    'value' => (string)$fiscalYearId,
                    'placeholder' => '-- ทุกปีงบประมาณ --',
                    'options' => $fySelectOptions,
                    'searchable' => true,
                    'searchPlaceholder' => 'ค้นหาปีงบประมาณ...',
                    'icon' => 'calendar',
                ]); ?>
            </div>

            <?php /* Department */ ?>
            <div>
                <?php \App\Core\View::component('custom-select', [
                    'name' => 'department_id',
                    'label' => 'หน่วยงาน / สำนัก / กอง',
                    'value' => (string)$departmentId,
                    'placeholder' => '-- ทุกหน่วยงาน --',
                    'options' => $deptSelectOptions,
                    'searchable' => true,
                    'searchPlaceholder' => 'ค้นหาหน่วยงาน / สำนัก / กอง...',
                    'icon' => 'building-2',
                ]); ?>
            </div>

            <?php /* Status */ ?>
            <div>
                <?php \App\Core\View::component('custom-select', [
                    'name' => 'status',
                    'label' => 'สถานะโครงการ',
                    'value' => $selectedStatusValue,
                    'placeholder' => '-- ทุกสถานะ --',
                    'options' => $statusSelectOptions,
                    'searchable' => true,
                    'searchPlaceholder' => 'ค้นหาสถานะ...',
                    'icon' => 'activity',
                ]); ?>
            </div>

            <?php /* Buttons */ ?>
            <div class="flex items-center gap-2">
                <button type="submit" 
                        class="flex-1 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-medium rounded-xl text-sm shadow-sm shadow-emerald-600/20 transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                    <i data-lucide="filter" class="w-4 h-4"></i>
                    <span>กรองข้อมูล</span>
                </button>
                <button type="button" 
                   @click="resetAllFilters()"
                   class="px-3 py-2 bg-slate-100 dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-600 dark:text-slate-400 rounded-xl text-sm transition-colors text-center cursor-pointer"
                   title="ล้างตัวกรอง">
                    รีเซ็ต
                </button>
            </div>
        </form>
    </div>

    <?php /* Summary Metrics for Report */ ?>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-4 border border-slate-200/80 dark:border-white/[0.08] shadow-sm">
            <span class="text-xs font-medium text-slate-500 dark:text-slate-400">จำนวนโครงการที่รายงาน</span>
            <div class="text-xl font-bold text-slate-900 dark:text-white mt-1">
                <span x-text="filteredProjects.length.toLocaleString('th-TH')"><?= number_format(count($projects)) ?></span> โครงการ
            </div>
        </div>
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-4 border border-slate-200/80 dark:border-white/[0.08] shadow-sm">
            <span class="text-xs font-medium text-slate-500 dark:text-slate-400">งบประมาณรวมตามเกณฑ์</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-xl font-bold text-blue-600 dark:text-blue-400" x-text="formatMillion(totalFilteredBudget)">
                    <?= \App\Core\Helper::moneyDisplay($totalBudget, 'card', 'left', 'text-blue-600 dark:text-blue-400') ?>
                </span>
            </div>
        </div>
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-4 border border-slate-200/80 dark:border-white/[0.08] shadow-sm">
            <span class="text-xs font-medium text-slate-500 dark:text-slate-400">ยอดเบิกจ่ายสะสม</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-xl font-bold text-purple-600 dark:text-purple-400" x-text="formatMillion(totalFilteredDisbursed)">
                    <?= \App\Core\Helper::moneyDisplay($totalDisbursed, 'card', 'left', 'text-purple-600 dark:text-purple-400') ?>
                </span>
            </div>
        </div>
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-4 border border-slate-200/80 dark:border-white/[0.08] shadow-sm">
            <span class="text-xs font-medium text-slate-500 dark:text-slate-400">ความคืบหน้าเฉลี่ย</span>
            <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">
                <span x-text="avgFilteredProgress"><?= $avgProgress ?></span>%
            </div>
        </div>
    </div>

    <?php /* Report Table with In-Page Search & Pagination (No Print Controls) */ ?>
    <div id="report-table-card" class="bg-white dark:bg-[#181a20] rounded-2xl border border-slate-200 dark:border-white/10 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-100 dark:border-white/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-3 no-print">
            <h2 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="table" class="w-4 h-4 text-emerald-600 dark:text-emerald-400"></i>
                ตารางข้อมูลรายงานความคืบหน้าโครงการ
            </h2>
            
            <div class="relative w-full sm:w-72">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="text" x-model="searchKeyword" @input="$do(currentPage = 1, syncUrl())" placeholder="ค้นหาในตารางรายงาน..." 
                       class="w-full pl-9 pr-3 py-1.5 bg-slate-50 dark:bg-[#12141a] border border-slate-200 dark:border-white/10 rounded-xl text-xs focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus:outline-none text-slate-900 dark:text-white">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/70 text-slate-600 dark:text-slate-400 font-semibold uppercase tracking-wider">
                        <th class="py-3 px-3 w-10 text-center whitespace-nowrap">#</th>
                        <th class="py-3 px-3 min-w-[220px]">ชื่อโครงการ / ระดับ</th>
                        <th class="py-3 px-3 whitespace-nowrap">สำนัก / กอง</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">ปีงบ</th>
                        <th class="py-3 px-3 text-right whitespace-nowrap">งบประมาณ (บาท)</th>
                        <th class="py-3 px-3 text-right whitespace-nowrap">เบิกจ่าย (บาท)</th>
                        <th class="py-3 px-3 text-right whitespace-nowrap">คงเหลือ (บาท)</th>
                        <th class="py-3 px-3 text-center w-28 whitespace-nowrap">ความคืบหน้า</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">สถานะ</th>
                        <th class="py-3 px-3 whitespace-nowrap">ผู้รับผิดชอบ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <template x-if="paginatedProjects.length === 0">
                        <tr>
                            <td colspan="10" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <i data-lucide="inbox" class="w-8 h-8 mx-auto mb-2 opacity-40"></i>
                                ไม่พบข้อมูลโครงการตามเงื่อนไขที่ค้นหา
                            </td>
                        </tr>
                    </template>

                    <template x-for="(p, idx) in paginatedProjects" :key="p.id">
                        <tr class="hover:bg-slate-50/75 dark:hover:bg-slate-800/40 transition-colors"
                            :class="!p.parent_id ? 'bg-slate-50/40 dark:bg-slate-800/20 font-medium' : ''">
                            <td class="py-3 px-3 text-center text-slate-400 font-mono whitespace-nowrap"
                                x-text="(perPage === 'all' ? idx + 1 : (currentPage - 1) * perPage + idx + 1)"></td>
                            <td class="py-3 px-3">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <template x-if="p.project_code">
                                        <span class="px-1.5 py-0.5 text-[10px] font-mono font-bold rounded bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300 border border-emerald-300/80 dark:border-emerald-500/30" x-text="p.project_code"></span>
                                    </template>
                                    <span class="font-medium text-slate-900 dark:text-white" x-text="p.name"></span>
                                </div>
                                <div class="text-[11px] text-slate-500">
                                    <template x-if="!p.parent_id">
                                        <span class="text-blue-600 dark:text-blue-400 font-semibold">[โครงการหลัก]</span>
                                    </template>
                                    <template x-if="p.parent_id">
                                        <span x-text="'กิจกรรมหลักภายใต้: ' + (p.parent_name || '-')"></span>
                                    </template>
                                </div>
                                <template x-if="p.problem_description">
                                    <div class="text-[11px] text-rose-600 dark:text-rose-400 mt-0.5 flex items-center gap-1">
                                        <i data-lucide="alert-circle" class="w-3 h-3"></i>
                                        <span x-text="'ปัญหา: ' + p.problem_description"></span>
                                    </div>
                                </template>
                            </td>
                            <td class="py-3 px-3 text-slate-600 dark:text-slate-300 whitespace-nowrap" x-text="p.department_name || 'ไม่ระบุ'"></td>
                            <td class="py-3 px-3 text-center text-slate-600 dark:text-slate-400 whitespace-nowrap" x-text="p.fiscal_year || '-'"></td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <div class="flex flex-col items-end leading-tight">
                                    <span class="font-bold font-mono text-xs text-slate-900 dark:text-white" x-text="$fmtM(p.budget).short"></span>
                                    <span class="text-[10px] text-slate-400 dark:text-slate-500 font-mono mt-0.5" x-text="$fmtM(p.budget).full"></span>
                                </div>
                            </td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <div class="flex flex-col items-end leading-tight">
                                    <span class="font-bold font-mono text-xs text-purple-600 dark:text-purple-400" x-text="$fmtM(p.disbursed_amount).short"></span>
                                    <span class="text-[10px] text-slate-400 dark:text-slate-500 font-mono mt-0.5" x-text="$fmtM(p.disbursed_amount).full"></span>
                                </div>
                            </td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <div class="flex flex-col items-end leading-tight">
                                    <span class="font-bold font-mono text-xs text-emerald-600 dark:text-emerald-400" x-text="$fmtM($num(p.budget || 0) - $num(p.disbursed_amount || 0)).short"></span>
                                    <span class="text-[10px] text-slate-400 dark:text-slate-500 font-mono mt-0.5" x-text="$fmtM($num(p.budget || 0) - $num(p.disbursed_amount || 0)).full"></span>
                                </div>
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1 font-semibold text-slate-700 dark:text-slate-200">
                                    <span x-text="'' + ($num(p.progress || 0).toFixed(1)) + '%'"></span>
                                </div>
                                <div class="w-20 mx-auto bg-slate-100 dark:bg-slate-800 h-1.5 rounded-full overflow-hidden mt-1">
                                    <div class="h-full rounded-full bg-emerald-500" :style="'width: ' + ($min(100, $num(p.progress || 0))) + '%'"></div>
                                </div>
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border whitespace-nowrap"
                                      :class="getStatusBadge(p.status).class"
                                      x-text="getStatusBadge(p.status).label"></span>
                            </td>
                            <td class="py-3 px-3 text-slate-600 dark:text-slate-400 whitespace-nowrap" x-text="p.responsible_person || p.responsible_name || '-'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <?php /* Unified Pagination Bar (Hidden in Print) */ ?>
        <div class="pagination-bar p-4 bg-slate-50/70 dark:bg-[#12141a]/60 border-t border-slate-100 dark:border-white/[0.06] flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500 dark:text-slate-400 no-print">
            <?php /* Left: Showing items summary & Per-page selector */ ?>
            <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto justify-between sm:justify-start">
                <div>
                    <template x-if="filteredProjects.length > 0">
                        <span>
                            แสดง <span class="font-bold text-slate-900 dark:text-white font-mono" x-text="startIndex"></span> ถึง <span class="font-bold text-slate-900 dark:text-white font-mono" x-text="endIndex"></span> จาก <span class="font-bold text-emerald-600 dark:text-emerald-400 font-mono" x-text="filteredProjects.length"></span> รายการ
                            <template x-if="filteredProjects.length !== allProjects.length">
                                <span class="text-slate-400 dark:text-slate-500 text-[11px]">(จากทั้งหมด <span x-text="allProjects.length"></span> รายการ)</span>
                            </template>
                        </span>
                    </template>
                    <template x-if="filteredProjects.length === 0">
                        <span class="text-slate-400">ไม่มีข้อมูลสำหรับแสดงผล</span>
                    </template>
                </div>

                <div class="hidden sm:block text-slate-200 dark:text-white/10">|</div>

                <?php /* Custom Themed Per-Page Dropdown */ ?>
                <div class="relative shrink-0" x-data="{ openPerPage: false }" @click.outside="openPerPage = false">
                    <button type="button" 
                            @click="openPerPage = !openPerPage" 
                            class="flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-slate-50 dark:bg-white/[0.04] hover:bg-slate-100 dark:hover:bg-white/[0.08] px-2.5 py-1 rounded-xl border border-slate-200 dark:border-white/10 hover:border-emerald-500/40 transition-all cursor-pointer shadow-2xs">
                        <span class="text-slate-400 dark:text-slate-500 font-normal text-[11px]">แสดงต่อหน้า:</span>
                        <span class="font-bold text-slate-900 dark:text-white font-mono" x-text="perPage === 'all' ? 'ทั้งหมด' : perPage"></span>
                        <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150 shrink-0" :class="{ 'rotate-180': openPerPage }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <?php /* Themed Dropdown Flyout (Pops Up) */ ?>
                    <div x-show="openPerPage" 
                         x-cloak
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="absolute left-0 bottom-full mb-1.5 w-32 bg-white dark:bg-[#181a20] rounded-2xl shadow-xl dark:shadow-2xl border border-slate-200 dark:border-white/10 p-1.5 z-50 text-xs text-left">
                        
                        <div class="px-2.5 py-1 text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider font-heading border-b border-slate-100 dark:border-white/[0.06] mb-1">
                            จำนวนต่อหน้า
                        </div>

                        <div class="space-y-0.5">
                            <template x-for="opt in [10, 15, 25, 50, 'all']" :key="opt">
                                <button type="button" 
                                        @click="$do(setPerPage(opt), openPerPage = false)" 
                                        class="w-full text-left px-2.5 py-1.5 rounded-xl text-xs flex items-center justify-between transition cursor-pointer"
                                        :class="perPage == opt 
                                            ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold border border-emerald-500/20' 
                                            : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5'">
                                    <span x-text="opt === 'all' ? 'ทั้งหมด' : opt + ' รายการ'"></span>
                                    <svg x-show="perPage == opt" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <?php /* Right: Pagination Buttons with Crisp Inline SVGs */ ?>
            <template x-if="totalPages > 1 && perPage !== 'all'">
                <div class="flex items-center gap-1">
                    <?php /* First Page Button */ ?>
                    <button type="button" 
                            @click="setPage(1)" 
                            :disabled="currentPage === 1"
                            class="p-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer"
                            title="หน้าแรก">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                        </svg>
                    </button>

                    <?php /* Previous Page Button */ ?>
                    <button type="button" 
                            aria-label="หน้าก่อนหน้า"
                            @click="prevPage()"
                            :disabled="currentPage === 1"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                        </svg>
                        <span class="hidden sm:inline font-sans">ก่อนหน้า</span>
                    </button>

                    <?php /* Numbered Pages */ ?>
                    <div class="flex items-center gap-1">
                        <template x-for="(p, i) in visiblePages" :key="i">
                            <div>
                                <template x-if="p === '...'">
                                    <span class="px-1.5 py-1 text-slate-400 font-semibold select-none">...</span>
                                </template>
                                <template x-if="p !== '...'">
                                    <button type="button" 
                                            @click="setPage(p)"
                                            :class="currentPage === p 
                                                ? 'bg-emerald-600 text-white !font-bold shadow-sm shadow-emerald-600/30 border border-emerald-600' 
                                                : 'bg-white dark:bg-[#181a20] text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 border border-slate-200 dark:border-white/10'"
                                            class="w-8 h-8 rounded-lg text-xs font-mono flex items-center justify-center font-medium transition cursor-pointer"
                                            x-text="p">
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>

                    <?php /* Next Page Button */ ?>
                    <button type="button" 
                            aria-label="หน้าถัดไป"
                            @click="nextPage()"
                            :disabled="currentPage === totalPages"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                        <span class="hidden sm:inline font-sans">ถัดไป</span>
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                    </button>

                    <?php /* Last Page Button */ ?>
                    <button type="button" 
                            @click="setPage(totalPages)" 
                            :disabled="currentPage === totalPages"
                            class="p-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer"
                            title="หน้าสุดท้าย">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 5l7 7-7 7M5 5l7 7-7 7" />
                        </svg>
                    </button>
                </div>
            </template>
        </div>
    </div>

</div>

<?php
$content = ob_get_clean();
include dirname(__DIR__) . '/layouts/app.blade.php';
?>
