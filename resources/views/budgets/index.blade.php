<?php
ob_start();
use App\Core\Auth;
use App\Core\Router;
use App\Core\Session;

$title = 'ระบบงบประมาณและการเบิกจ่าย - Municipal Project Tracker';
$totalBudget = array_sum(array_column($mainBudgets, 'budget'));
$totalDisbursed = array_sum(array_column($mainBudgets, 'disbursed_amount'));
$totalRemaining = $totalBudget - $totalDisbursed;
$overallPercentage = $totalBudget > 0 ? round(($totalDisbursed / $totalBudget) * 100, 2) : 0;
?>

<script nonce="<?= \App\Core\SecurityHeaders::nonce() ?>">
(function () {
    // Alpine CSP build: components with methods/getters must be registered, not written inline in x-data
    function register() { Alpine.data('budgetsPage', function () { return { 
    allBudgets: Object.freeze(<?= json_encode($mainBudgets, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>),
    allDisbursements: Object.freeze(<?= json_encode($recentDisbursements, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>),
    subProjects: Object.freeze(<?= json_encode($subProjects, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>),
    
    disburseModalOpen: false,
    selectedSubProject: '',
    disburseAmount: '',

    // Pagination for Main Budgets
    budgetSearch: '',
    budgetPage: 1,
    budgetPerPage: 10,

    // Pagination for Disbursements
    disbSearch: '',
    disbPage: 1,
    disbPerPage: 10,

    get selectedProjectInfo() {
        return this.subProjects.find(p => p.id == this.selectedSubProject) || null;
    },

    // --- Main Budgets Pagination Getters ---
    get filteredBudgets() {
        const q = this.budgetSearch.trim().toLowerCase();
        if (!q) return this.allBudgets;
        return this.allBudgets.filter(b => {
            const name = (b.name || '').toLowerCase();
            const dept = (b.department_name || '').toLowerCase();
            const fy = String(b.fiscal_year || '');
            return name.includes(q) || dept.includes(q) || fy.includes(q);
        });
    },

    get totalBudgetPages() {
        if (this.budgetPerPage === 'all') return 1;
        const per = parseInt(this.budgetPerPage) || 10;
        return Math.max(1, Math.ceil(this.filteredBudgets.length / per));
    },

    get paginatedBudgets() {
        if (this.budgetPerPage === 'all') return this.filteredBudgets;
        const per = parseInt(this.budgetPerPage) || 10;
        const start = (this.budgetPage - 1) * per;
        return this.filteredBudgets.slice(start, start + per);
    },

    get budgetStartIndex() {
        if (this.filteredBudgets.length === 0) return 0;
        if (this.budgetPerPage === 'all') return 1;
        const per = parseInt(this.budgetPerPage) || 10;
        return (this.budgetPage - 1) * per + 1;
    },

    get budgetEndIndex() {
        if (this.filteredBudgets.length === 0) return 0;
        if (this.budgetPerPage === 'all') return this.filteredBudgets.length;
        const per = parseInt(this.budgetPerPage) || 10;
        return Math.min(this.filteredBudgets.length, this.budgetPage * per);
    },

    get budgetVisiblePages() {
        return this.calculateVisiblePages(this.budgetPage, this.totalBudgetPages);
    },

    // --- Disbursements Pagination Getters ---
    get filteredDisbursements() {
        const q = this.disbSearch.trim().toLowerCase();
        if (!q) return this.allDisbursements;
        return this.allDisbursements.filter(d => {
            const pName = (d.project_name || '').toLowerCase();
            const desc = (d.description || '').toLowerCase();
            const recip = (d.recipient || '').toLowerCase();
            const creator = (d.creator_name || '').toLowerCase();
            return pName.includes(q) || desc.includes(q) || recip.includes(q) || creator.includes(q);
        });
    },

    get totalDisbPages() {
        if (this.disbPerPage === 'all') return 1;
        const per = parseInt(this.disbPerPage) || 10;
        return Math.max(1, Math.ceil(this.filteredDisbursements.length / per));
    },

    get paginatedDisbursements() {
        if (this.disbPerPage === 'all') return this.filteredDisbursements;
        const per = parseInt(this.disbPerPage) || 10;
        const start = (this.disbPage - 1) * per;
        return this.filteredDisbursements.slice(start, start + per);
    },

    get disbStartIndex() {
        if (this.filteredDisbursements.length === 0) return 0;
        if (this.disbPerPage === 'all') return 1;
        const per = parseInt(this.disbPerPage) || 10;
        return (this.disbPage - 1) * per + 1;
    },

    get disbEndIndex() {
        if (this.filteredDisbursements.length === 0) return 0;
        if (this.disbPerPage === 'all') return this.filteredDisbursements.length;
        const per = parseInt(this.disbPerPage) || 10;
        return Math.min(this.filteredDisbursements.length, this.disbPage * per);
    },

    get disbVisiblePages() {
        return this.calculateVisiblePages(this.disbPage, this.totalDisbPages);
    },

    calculateVisiblePages(current, total) {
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

    formatCurrency(val) {
        return Number(val || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },

    formatDate(dtStr) {
        if (!dtStr) return '-';
        const d = new Date(dtStr.replace(/-/g, '/'));
        if (isNaN(d.getTime())) return dtStr;
        const day = String(d.getDate()).padStart(2, '0');
        const mon = String(d.getMonth() + 1).padStart(2, '0');
        const year = d.getFullYear() + 543;
        return `${day}/${mon}/${year}`;
    },

    setBudgetPerPage(val) {
        this.budgetPerPage = (val === 'all') ? 'all' : parseInt(val);
        this.budgetPage = 1;
    },

    setDisbPerPage(val) {
        this.disbPerPage = (val === 'all') ? 'all' : parseInt(val);
        this.disbPage = 1;
    }
}; }); }
    if (window.Alpine) { register(); } else { document.addEventListener('alpine:init', register); }
})();
</script>
<div class="space-y-6" x-data="budgetsPage">

    <?php /* Page Header */ ?>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="p-2.5 bg-emerald-100 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 rounded-2xl shadow-sm shrink-0">
                <i data-lucide="wallet" class="w-6 h-6"></i>
            </span>
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white tracking-tight font-heading">ระบบบริหารและติดตามงบประมาณ</h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">ควบคุมเพดานงบประมาณ การจัดสรร และการเบิกจ่ายโครงการตามระเบียบกระทรวงมหาดไทย</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <?php if (\App\Core\Auth::canDisburse()): ?>
            <button @click="disburseModalOpen = true" 
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white font-medium rounded-xl shadow-sm hover:shadow-md transition-all text-sm cursor-pointer">
                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                <span>บันทึกการเบิกจ่ายเงิน</span>
            </button>
            <?php endif; ?>
        </div>
    </div>

    <?php /* 4 Summary Stat Cards */ ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <?php /* Card 1: Total Budget */ ?>
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-5 border border-slate-200/80 dark:border-white/[0.08] shadow-sm relative overflow-hidden group">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider font-heading">งบประมาณรวมทั้งหมด</span>
                <span class="p-2 bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 rounded-xl">
                    <i data-lucide="coins" class="w-5 h-5"></i>
                </span>
            </div>
            <div class="mt-3">
                <?= \App\Core\Helper::moneyDisplay($totalBudget, 'card', 'left', 'text-slate-900 dark:text-white') ?>
                <div class="flex items-center gap-1.5 mt-2 text-xs text-slate-500 dark:text-slate-400">
                    <i data-lucide="layers" class="w-3.5 h-3.5 text-blue-500"></i>
                    <span>งบโครงการหลัก <?= count($mainBudgets) ?> โครงการ</span>
                </div>
            </div>
        </div>

        <?php /* Card 2: Accumulated Disbursed */ ?>
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-5 border border-slate-200/80 dark:border-white/[0.08] shadow-sm relative overflow-hidden group">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider font-heading">ยอดเบิกจ่ายสะสม</span>
                <span class="p-2 bg-purple-50 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 rounded-xl">
                    <i data-lucide="arrow-up-right" class="w-5 h-5"></i>
                </span>
            </div>
            <div class="mt-3">
                <?= \App\Core\Helper::moneyDisplay($totalDisbursed, 'card', 'left', 'text-purple-600 dark:text-purple-400') ?>
                <div class="flex items-center gap-1.5 mt-2 text-xs text-slate-500 dark:text-slate-400">
                    <i data-lucide="activity" class="w-3.5 h-3.5 text-purple-500"></i>
                    <span>เบิกจ่ายแล้วคิดเป็น <?= $overallPercentage ?>%</span>
                </div>
            </div>
        </div>

        <?php /* Card 3: Remaining Budget */ ?>
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-5 border border-slate-200/80 dark:border-white/[0.08] shadow-sm relative overflow-hidden group">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider font-heading">งบประมาณคงเหลือ</span>
                <span class="p-2 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 rounded-xl">
                    <i data-lucide="shield-check" class="w-5 h-5"></i>
                </span>
            </div>
            <div class="mt-3">
                <?= \App\Core\Helper::moneyDisplay($totalRemaining, 'card', 'left', 'text-emerald-600 dark:text-emerald-400') ?>
                <div class="flex items-center gap-1.5 mt-2 text-xs text-slate-500 dark:text-slate-400">
                    <i data-lucide="check-circle" class="w-3.5 h-3.5 text-emerald-500"></i>
                    <span>คงเหลือพร้อมจัดสรร</span>
                </div>
            </div>
        </div>

        <?php /* Card 4: Overall Percentage (Redesigned) */ ?>
        <div class="bg-white dark:bg-[#181a20] rounded-2xl p-5 border border-slate-200/80 dark:border-white/[0.08] shadow-sm relative overflow-hidden group">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider font-heading">ภาพรวมอัตราการเบิกจ่าย</span>
                <span class="p-2 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 rounded-xl">
                    <i data-lucide="percent" class="w-5 h-5"></i>
                </span>
            </div>
            <div class="mt-3">
                <div class="flex items-baseline justify-between">
                    <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight font-heading">
                        <?= number_format($overallPercentage, 2) ?>%
                    </div>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-bold <?= $overallPercentage >= 50 ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60' ?>">
                        <span class="w-1.5 h-1.5 rounded-full <?= $overallPercentage >= 50 ? 'bg-emerald-500' : 'bg-amber-500' ?>"></span>
                        <?= $overallPercentage >= 50 ? 'ตามเป้าหมาย' : 'ต้องเร่งรัด' ?>
                    </span>
                </div>

                <?php /* Progress Bar Track */ ?>
                <div class="w-full bg-slate-100 dark:bg-slate-800/90 h-2.5 rounded-full mt-2.5 overflow-hidden shadow-inner p-0.5">
                    <div class="bg-gradient-to-r from-emerald-500 via-teal-500 to-emerald-400 h-full rounded-full transition-all duration-700 shadow-xs" 
                         style="width: <?= min(100, $overallPercentage) ?>%"></div>
                </div>

                <?php /* Footer Metric Note (Aligned with Cards 1-3) */ ?>
                <div class="flex items-center gap-1.5 mt-2 text-xs text-slate-500 dark:text-slate-400">
                    <i data-lucide="pie-chart" class="w-3.5 h-3.5 text-emerald-500 shrink-0"></i>
                    <span class="truncate">เบิกจ่าย <?= \App\Core\Helper::compactMoney($totalDisbursed)['value'] ?> ล. / เหลือ <?= \App\Core\Helper::compactMoney($totalRemaining)['value'] ?> ล.</span>
                </div>
            </div>
        </div>
    </div>

    <?php /* 1. Main Project Budget Ceiling Table */ ?>
    <div class="bg-white dark:bg-[#181a20] rounded-2xl border border-slate-200/80 dark:border-white/[0.08] shadow-sm overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-white/[0.06] flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4">
            <div class="flex items-start gap-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-950/50 border border-blue-200/70 dark:border-blue-800/50 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0 shadow-sm mt-0.5">
                    <i data-lucide="landmark" class="w-5 h-5"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white font-heading leading-snug">
                        สถานะเพดานงบประมาณโครงการหลัก
                        <span class="block sm:inline text-xs sm:text-sm font-medium text-slate-500 dark:text-slate-400 sm:ml-1">(Project Budget Allocations)</span>
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">ยอดเบิกจ่ายจะคำนวณและสรุปอัตโนมัติจากกิจกรรมหลักทั้งหมดภายใต้โครงการหลัก</p>
                </div>
            </div>

            <?php /* Search & Per-Page Controls (Aligned side-by-side on mobile) */ ?>
            <div class="flex items-center gap-2 w-full md:w-auto">
                <div class="relative flex-1 md:w-64">
                    <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text" x-model="budgetSearch" @input="budgetPage = 1" placeholder="ค้นหาชื่อโครงการหลัก, กอง..." 
                           class="w-full pl-9 pr-3 py-2 bg-slate-50 dark:bg-white/[0.04] border border-slate-200 dark:border-white/10 rounded-xl text-xs focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus:outline-none dark:text-white transition">
                </div>

                <?php /* Custom Themed Per-Page Dropdown */ ?>
                <div class="relative shrink-0" x-data="{ openPerPage: false }" @click.outside="openPerPage = false">
                    <button type="button" 
                            @click="openPerPage = !openPerPage" 
                            class="flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-slate-50 dark:bg-white/[0.04] hover:bg-slate-100 dark:hover:bg-white/[0.08] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 hover:border-emerald-500/40 transition-all cursor-pointer shadow-2xs">
                        <span class="text-slate-400 dark:text-slate-500 font-normal">แสดง:</span>
                        <span class="font-bold text-slate-900 dark:text-white font-mono" x-text="budgetPerPage === 'all' ? 'ทั้งหมด' : budgetPerPage"></span>
                        <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150 shrink-0" :class="{ 'rotate-180': openPerPage }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <?php /* Themed Dropdown Flyout */ ?>
                    <div x-show="openPerPage" 
                         x-cloak
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="absolute right-0 mt-1.5 w-32 bg-white dark:bg-[#181a20] rounded-2xl shadow-xl dark:shadow-2xl border border-slate-200 dark:border-white/10 p-1.5 z-50 text-xs text-left">
                        
                        <div class="px-2.5 py-1 text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider font-heading border-b border-slate-100 dark:border-white/[0.06] mb-1">
                            จำนวนต่อหน้า
                        </div>

                        <div class="space-y-0.5">
                            <template x-for="opt in [5, 10, 25, 50, 'all']" :key="opt">
                                <button type="button" 
                                        @click="$do(setBudgetPerPage(opt), openPerPage = false)" 
                                        class="w-full text-left px-2.5 py-1.5 rounded-xl text-xs flex items-center justify-between transition cursor-pointer"
                                        :class="budgetPerPage == opt 
                                            ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold border border-emerald-500/20' 
                                            : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5'">
                                    <span x-text="opt === 'all' ? 'ทั้งหมด' : opt + ' รายการ'"></span>
                                    <svg x-show="budgetPerPage == opt" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php /* Mobile Scroll Hint */ ?>
        <div class="md:hidden px-4 py-2 bg-slate-50/50 dark:bg-white/[0.02] border-b border-slate-100 dark:border-white/[0.04] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
            <span class="flex items-center gap-1">
                <i data-lucide="chevrons-left" class="w-3.5 h-3.5 text-blue-500"></i>
                <i data-lucide="chevrons-right" class="w-3.5 h-3.5 text-blue-500"></i>
                <span>เลื่อนแนวนอนเพื่อดูคอลัมน์ทั้งหมด</span>
            </span>
            <span class="font-mono text-[10px]" x-text="'' + (filteredBudgets.length) + ' โครงการ'"></span>
        </div>

        <div class="overflow-x-auto overscroll-x-contain">
            <table class="w-full text-left border-collapse min-w-[780px]">
                <thead>
                    <tr class="border-b border-slate-200/80 dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.02] text-slate-600 dark:text-slate-400 text-xs font-semibold uppercase tracking-wider">
                        <th class="py-3 px-4 min-w-[220px]">ชื่อโครงการหลัก</th>
                        <th class="py-3 px-4 min-w-[130px] whitespace-nowrap">ปีงบ / กองสำนัก</th>
                        <th class="py-3 px-4 text-right min-w-[125px] whitespace-nowrap">งบประมาณที่ได้รับ</th>
                        <th class="py-3 px-4 text-right min-w-[115px] whitespace-nowrap">เบิกจ่ายแล้ว</th>
                        <th class="py-3 px-4 text-right min-w-[115px] whitespace-nowrap">คงเหลือ</th>
                        <th class="py-3 px-4 text-center min-w-[135px] whitespace-nowrap">สัดส่วนการเบิกจ่าย</th>
                        <th class="py-3 px-4 text-center min-w-[85px] whitespace-nowrap">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06] text-sm">
                    <template x-if="paginatedBudgets.length === 0">
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <i data-lucide="inbox" class="w-8 h-8 mx-auto mb-2 opacity-40"></i>
                                ไม่พบข้อมูลโครงการที่ค้นหา
                            </td>
                        </tr>
                    </template>

                    <template x-for="b in paginatedBudgets" :key="b.id">
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.045] transition-colors duration-150 group">
                            <td class="py-3.5 px-4 min-w-[220px]">
                                <a :href="'<?= Router::url('/projects/') ?>' + b.id" 
                                   class="font-semibold text-slate-900 dark:text-white hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors duration-150 leading-relaxed block" 
                                   x-text="b.name"></a>
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="text-xs font-medium text-slate-700 dark:text-slate-300" x-text="b.department_name || 'ไม่ระบุ'"></div>
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-400 mt-1"
                                      x-text="'ปีงบฯ ' + (b.fiscal_year || '-')"></span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="flex flex-col items-end leading-tight">
                                    <span class="font-bold font-mono text-xs sm:text-sm text-slate-900 dark:text-white" x-text="$fmtM(b.budget).short"></span>
                                    <span class="text-[10px] sm:text-[10.5px] text-slate-400 dark:text-slate-500 font-mono mt-0.5" x-text="$fmtM(b.budget).full"></span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="flex flex-col items-end leading-tight">
                                    <span class="font-bold font-mono text-xs sm:text-sm text-purple-600 dark:text-purple-400" x-text="$fmtM(b.disbursed_amount).short"></span>
                                    <span class="text-[10px] sm:text-[10.5px] text-slate-400 dark:text-slate-500 font-mono mt-0.5" x-text="$fmtM(b.disbursed_amount).full"></span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="flex flex-col items-end leading-tight">
                                    <span class="font-bold font-mono text-xs sm:text-sm text-emerald-600 dark:text-emerald-400" x-text="$fmtM(b.remaining_amount).short"></span>
                                    <span class="text-[10px] sm:text-[10.5px] text-slate-400 dark:text-slate-500 font-mono mt-0.5" x-text="$fmtM(b.remaining_amount).full"></span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="w-32 mx-auto">
                                    <div class="flex items-center justify-between text-xs mb-1">
                                        <span class="font-bold font-mono text-slate-700 dark:text-slate-200" x-text="'' + (b.disbursement_percentage) + '%'"></span>
                                        <template x-if="$num(b.disbursement_percentage) >= 100">
                                            <span class="text-[10px] px-1.5 py-0.5 rounded font-bold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400">ครบงบ</span>
                                        </template>
                                        <template x-if="$num(b.disbursement_percentage) >= 80 && $num(b.disbursement_percentage) < 100">
                                            <span class="text-[10px] px-1.5 py-0.5 rounded font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400">ใกล้เต็ม</span>
                                        </template>
                                    </div>
                                    <div class="w-full bg-slate-100 dark:bg-white/10 h-2 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full transition-all duration-500"
                                             :class="$num(b.disbursement_percentage) > 90 ? 'bg-amber-500' : 'bg-blue-600'"
                                             :style="'width: ' + ($min(100, $num(b.disbursement_percentage))) + '%'"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <a :href="'<?= Router::url('/projects/') ?>' + b.id" 
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 rounded-xl transition-colors border border-emerald-200/60 dark:border-emerald-800/60">
                                    <span>ดูโครงการ</span>
                                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                </a>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <?php /* Budget Pagination Bar */ ?>
        <div class="p-4 bg-slate-50/70 dark:bg-[#12141a]/60 border-t border-slate-100 dark:border-white/[0.06] flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500 dark:text-slate-400">
            <div>
                <template x-if="filteredBudgets.length > 0">
                    <span>
                        แสดง <span class="font-bold text-slate-900 dark:text-white font-mono" x-text="budgetStartIndex"></span> ถึง <span class="font-bold text-slate-900 dark:text-white font-mono" x-text="budgetEndIndex"></span> จากทั้งหมด <span class="font-bold text-emerald-600 dark:text-emerald-400 font-mono" x-text="filteredBudgets.length"></span> โครงการหลัก
                    </span>
                </template>
                <template x-if="filteredBudgets.length === 0">
                    <span class="text-slate-400">ไม่มีข้อมูลสำหรับแสดงผล</span>
                </template>
            </div>

            <?php /* Page Navigation Buttons */ ?>
            <template x-if="totalBudgetPages > 1 && budgetPerPage !== 'all'">
                <div class="flex items-center gap-1">
                    <?php /* First Page */ ?>
                    <button type="button" 
                            @click="budgetPage = 1" 
                            :disabled="budgetPage === 1"
                            class="p-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer" 
                            title="หน้าแรก">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                        </svg>
                    </button>

                    <?php /* Previous Page */ ?>
                    <button type="button" 
                            aria-label="หน้าก่อนหน้า"
                            @click="budgetPage > 1 ? budgetPage-- : null"
                            :disabled="budgetPage === 1"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                        </svg>
                        <span class="hidden sm:inline font-sans">ก่อนหน้า</span>
                    </button>

                    <?php /* Numbered Pages */ ?>
                    <div class="flex items-center gap-1">
                        <template x-for="(p, i) in budgetVisiblePages" :key="i">
                            <div>
                                <template x-if="p === '...'">
                                    <span class="px-1.5 py-1 text-slate-400 font-semibold select-none">...</span>
                                </template>
                                <template x-if="p !== '...'">
                                    <button type="button" 
                                            @click="budgetPage = p"
                                            :class="budgetPage === p 
                                                ? 'bg-emerald-600 text-white !font-bold shadow-sm shadow-emerald-600/30 border border-emerald-600' 
                                                : 'bg-white dark:bg-[#181a20] text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 border border-slate-200 dark:border-white/10'"
                                            class="w-8 h-8 rounded-lg text-xs font-mono flex items-center justify-center font-medium transition cursor-pointer"
                                            x-text="p">
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>

                    <?php /* Next Page */ ?>
                    <button type="button" 
                            aria-label="หน้าถัดไป"
                            @click="budgetPage < totalBudgetPages ? budgetPage++ : null"
                            :disabled="budgetPage === totalBudgetPages"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                        <span class="hidden sm:inline font-sans">ถัดไป</span>
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                    </button>

                    <?php /* Last Page */ ?>
                    <button type="button" 
                            @click="budgetPage = totalBudgetPages" 
                            :disabled="budgetPage === totalBudgetPages"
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

    <?php /* 2. Recent Disbursements Log Table */ ?>
    <div class="bg-white dark:bg-[#181a20] rounded-2xl border border-slate-200/80 dark:border-white/[0.08] shadow-sm overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-white/[0.06] flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4">
            <div class="flex items-start gap-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200/70 dark:border-emerald-800/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 shadow-sm mt-0.5">
                    <i data-lucide="banknote" class="w-5 h-5"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white font-heading leading-snug">
                        ประวัติรายการเบิกจ่ายงบประมาณ
                        <span class="block sm:inline text-xs sm:text-sm font-medium text-slate-500 dark:text-slate-400 sm:ml-1">(Disbursement Logs)</span>
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">บันทึกประวัติการเบิกเงินพร้อมรายละเอียดผู้รับเงินและเอกสารหลักฐาน</p>
                </div>
            </div>

            <?php /* Search & Per-Page Controls (Aligned side-by-side on mobile) */ ?>
            <div class="flex items-center gap-2 w-full md:w-auto">
                <div class="relative flex-1 md:w-64">
                    <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text" x-model="disbSearch" @input="disbPage = 1" placeholder="ค้นหารายการ, ผู้รับเงิน, โครงการ..." 
                           class="w-full pl-9 pr-3 py-2 bg-slate-50 dark:bg-white/[0.04] border border-slate-200 dark:border-white/10 rounded-xl text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none dark:text-white transition">
                </div>
                <?php /* Custom Themed Per-Page Dropdown */ ?>
                <div class="relative shrink-0" x-data="{ openDisbPerPage: false }" @click.outside="openDisbPerPage = false">
                    <button type="button" 
                            @click="openDisbPerPage = !openDisbPerPage" 
                            class="flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-slate-50 dark:bg-white/[0.04] hover:bg-slate-100 dark:hover:bg-white/[0.08] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 hover:border-emerald-500/40 transition-all cursor-pointer shadow-2xs">
                        <span class="text-slate-400 dark:text-slate-500 font-normal">แสดง:</span>
                        <span class="font-bold text-slate-900 dark:text-white font-mono" x-text="disbPerPage === 'all' ? 'ทั้งหมด' : disbPerPage"></span>
                        <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150 shrink-0" :class="{ 'rotate-180': openDisbPerPage }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <?php /* Themed Dropdown Flyout */ ?>
                    <div x-show="openDisbPerPage" 
                         x-cloak
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="absolute right-0 mt-1.5 w-32 bg-white dark:bg-[#181a20] rounded-2xl shadow-xl dark:shadow-2xl border border-slate-200 dark:border-white/10 p-1.5 z-50 text-xs text-left">
                        
                        <div class="px-2.5 py-1 text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider font-heading border-b border-slate-100 dark:border-white/[0.06] mb-1">
                            จำนวนต่อหน้า
                        </div>

                        <div class="space-y-0.5">
                            <template x-for="opt in [5, 10, 20, 50, 'all']" :key="opt">
                                <button type="button" 
                                        @click="$do(setDisbPerPage(opt), openDisbPerPage = false)" 
                                        class="w-full text-left px-2.5 py-1.5 rounded-xl text-xs flex items-center justify-between transition cursor-pointer"
                                        :class="disbPerPage == opt 
                                            ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold border border-emerald-500/20' 
                                            : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5'">
                                    <span x-text="opt === 'all' ? 'ทั้งหมด' : opt + ' รายการ'"></span>
                                    <svg x-show="disbPerPage == opt" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php /* Mobile Scroll Hint */ ?>
        <div class="md:hidden px-4 py-2 bg-slate-50/50 dark:bg-white/[0.02] border-b border-slate-100 dark:border-white/[0.04] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
            <span class="flex items-center gap-1">
                <i data-lucide="chevrons-left" class="w-3.5 h-3.5 text-emerald-500"></i>
                <i data-lucide="chevrons-right" class="w-3.5 h-3.5 text-emerald-500"></i>
                <span>เลื่อนแนวนอนเพื่อดูคอลัมน์ทั้งหมด</span>
            </span>
            <span class="font-mono text-[10px]" x-text="'' + (filteredDisbursements.length) + ' รายการ'"></span>
        </div>

        <div class="overflow-x-auto overscroll-x-contain">
            <table class="w-full text-left border-collapse min-w-[880px]">
                <thead>
                    <tr class="border-b border-slate-200/80 dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.02] text-slate-600 dark:text-slate-400 text-xs font-semibold uppercase tracking-wider">
                        <th class="py-3 px-4 min-w-[110px] whitespace-nowrap">วันที่เบิกจ่าย</th>
                        <th class="py-3 px-4 min-w-[220px]">กิจกรรมหลัก</th>
                        <th class="py-3 px-4 min-w-[180px] max-w-xs">รายละเอียด / วัตถุประสงค์</th>
                        <th class="py-3 px-4 min-w-[140px] whitespace-nowrap">ผู้รับเงิน / หน่วยงาน</th>
                        <th class="py-3 px-4 text-right min-w-[130px] whitespace-nowrap">จำนวนเงิน (บาท)</th>
                        <th class="py-3 px-4 min-w-[100px] whitespace-nowrap">ผู้บันทึก</th>
                        <th class="py-3 px-4 text-center min-w-[80px] whitespace-nowrap">หลักฐาน</th>
                        <?php if (Auth::isAdmin()): ?>
                        <th class="py-3 px-4 text-center min-w-[70px] whitespace-nowrap">จัดการ</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06] text-sm">
                    <template x-if="paginatedDisbursements.length === 0">
                        <tr>
                            <td colspan="<?= Auth::isAdmin() ? 8 : 7 ?>" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <i data-lucide="inbox" class="w-8 h-8 mx-auto mb-2 opacity-40"></i>
                                ไม่พบข้อมูลรายการเบิกจ่ายตามเงื่อนไขที่ค้นหา
                            </td>
                        </tr>
                    </template>

                    <template x-for="d in paginatedDisbursements" :key="d.id">
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.045] transition-colors duration-150 group">
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="font-mono text-xs font-medium text-slate-800 dark:text-slate-200" x-text="formatDate(d.disbursement_date)"></div>
                            </td>
                            <td class="py-3.5 px-4 min-w-[220px]">
                                <a :href="'<?= Router::url('/sub-projects/') ?>' + d.project_id" 
                                   class="font-semibold text-slate-900 dark:text-white hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors duration-150 leading-relaxed block"
                                   x-text="d.project_name"></a>
                            </td>
                            <td class="py-3.5 px-4 min-w-[180px] max-w-xs text-slate-700 dark:text-slate-300 leading-relaxed" x-text="d.description"></td>
                            <td class="py-3.5 px-4 whitespace-nowrap text-slate-600 dark:text-slate-400" x-text="d.recipient || '-'"></td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="flex flex-col items-end leading-tight">
                                    <span class="font-bold font-mono text-xs sm:text-sm text-emerald-600 dark:text-emerald-400" x-text="$fmtM(d.amount).short"></span>
                                    <span class="text-[10px] sm:text-[10.5px] text-slate-400 dark:text-slate-500 font-mono mt-0.5" x-text="$fmtM(d.amount).full"></span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap text-slate-500 dark:text-slate-400 text-xs" x-text="d.creator_name || 'ระบบ'"></td>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <template x-if="d.evidence_file">
                                    <a :href="'<?= Router::url('/uploads/') ?>' + d.evidence_file" target="_blank"
                                       class="inline-flex items-center gap-1 text-xs text-blue-600 dark:text-blue-400 hover:underline px-2 py-1 rounded-lg bg-blue-50 dark:bg-blue-950/40 border border-blue-200/60 dark:border-blue-800/60">
                                        <i data-lucide="paperclip" class="w-3.5 h-3.5"></i>
                                        <span>ไฟล์</span>
                                    </a>
                                </template>
                                <template x-if="!d.evidence_file">
                                    <span class="text-slate-300 dark:text-slate-600 text-xs">-</span>
                                </template>
                            </td>
                            <?php if (Auth::isAdmin()): ?>
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <form :action="'<?= Router::url('/budgets/disbursements/') ?>' + d.id + '/delete'" method="POST"
                                      :data-confirm="'ยืนยันยกเลิกรายการเบิกจ่ายจำนวน ฿' + (formatCurrency(d.amount)) + ' บาท? (ยอดเงินจะคืนกลับเข้างบโครงการ)'"
                                      data-confirm-type="danger">
                                    <input type="hidden" name="_token" value="<?= $csrfToken ?>">
                                    <button type="submit" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 rounded-lg transition cursor-pointer" title="ยกเลิกรายการเบิกจ่าย">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <?php /* Disbursements Pagination Bar */ ?>
        <div class="p-4 bg-slate-50/60 dark:bg-white/[0.01] border-t border-slate-200/80 dark:border-white/[0.08] flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500 dark:text-slate-400">
            <div>
                <template x-if="filteredDisbursements.length > 0">
                    <span>
                        แสดง <strong class="text-slate-800 dark:text-slate-200 font-mono" x-text="disbStartIndex"></strong> ถึง <strong class="text-slate-800 dark:text-slate-200 font-mono" x-text="disbEndIndex"></strong> จากทั้งหมด <strong class="text-slate-800 dark:text-slate-200 font-mono" x-text="filteredDisbursements.length"></strong> รายการเบิกจ่าย
                    </span>
                </template>
                <template x-if="filteredDisbursements.length === 0">
                    <span>ไม่มีข้อมูลสำหรับแสดงผล</span>
                </template>
            </div>

            <?php /* Page Navigation Buttons */ ?>
            <template x-if="totalDisbPages > 1 && disbPerPage !== 'all'">
                <div class="flex items-center gap-1">
                    <?php /* First Page */ ?>
                    <button type="button" 
                            @click="disbPage = 1" 
                            :disabled="disbPage === 1"
                            class="p-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer" 
                            title="หน้าแรก">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                        </svg>
                    </button>

                    <?php /* Prev Page */ ?>
                    <button type="button" 
                            aria-label="หน้าก่อนหน้า"
                            @click="disbPage > 1 ? disbPage-- : null"
                            :disabled="disbPage === 1"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                        </svg>
                        <span class="hidden sm:inline font-sans">ก่อนหน้า</span>
                    </button>

                    <?php /* Page Numbers */ ?>
                    <div class="flex items-center gap-1">
                        <template x-for="(p, i) in disbVisiblePages" :key="i">
                            <div>
                                <template x-if="p === '...'">
                                    <span class="px-1.5 py-1 text-slate-400 font-semibold select-none">...</span>
                                </template>
                                <template x-if="p !== '...'">
                                    <button type="button" 
                                            @click="disbPage = p"
                                            :class="disbPage === p 
                                                ? 'bg-emerald-600 text-white !font-bold shadow-sm shadow-emerald-600/30 border border-emerald-600' 
                                                : 'bg-white dark:bg-[#181a20] text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 border border-slate-200 dark:border-white/10'"
                                            class="w-8 h-8 rounded-lg text-xs font-mono flex items-center justify-center font-medium transition cursor-pointer"
                                            x-text="p">
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>

                    <?php /* Next Page */ ?>
                    <button type="button" 
                            aria-label="หน้าถัดไป"
                            @click="disbPage < totalDisbPages ? disbPage++ : null"
                            :disabled="disbPage === totalDisbPages"
                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#181a20] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                        <span class="hidden sm:inline font-sans">ถัดไป</span>
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                    </button>

                    <?php /* Last Page */ ?>
                    <button type="button" 
                            @click="disbPage = totalDisbPages" 
                            :disabled="disbPage === totalDisbPages"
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

    <?php /* Modal: Disburse Budget */ ?>
    <?php if (\App\Core\Auth::canDisburse()): ?>
    <template x-teleport="body">
    <div x-show="disburseModalOpen" 
         x-cloak 
         data-teleport-modal="true"
         style="display: none;"
         @click.self="disburseModalOpen = false" 
         class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto modal-backdrop-smooth"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
        
        <div class="bg-white dark:bg-[#181a20] rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-5 modal-box-smooth transform-gpu"
             @click.outside="disburseModalOpen = false">
            
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-white/10">
                <div class="flex items-center gap-3">
                    <span class="p-2.5 bg-emerald-100 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 rounded-xl">
                        <i data-lucide="coins" class="w-5 h-5"></i>
                    </span>
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white font-heading">บันทึกการเบิกจ่ายงบประมาณ</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">ห้ามเบิกจ่ายเกินเพดานงบประมาณที่ได้รับจัดสรร</p>
                    </div>
                </div>
                <button type="button" @click.stop="disburseModalOpen = false" class="p-2 -mr-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5 rounded-xl transition cursor-pointer flex items-center justify-center" title="ปิดหน้าต่าง">
                    <i data-lucide="x" class="w-5 h-5 pointer-events-none"></i>
                </button>
            </div>

            <form action="<?= Router::url('/budgets/disburse') ?>" method="POST" enctype="multipart/form-data" class="space-y-4">
                <?= Session::csrfField() ?>
                <input type="hidden" name="redirect" value="<?= Router::url('/budgets') ?>">

                <?php /* Select Sub Project */ ?>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        เลือกกิจกรรมหลักที่ทำการเบิกจ่าย <span class="text-rose-500">*</span>
                    </label>
                    <select name="project_id" x-model="selectedSubProject" required
                            class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-[#12141a] border border-slate-200 dark:border-white/10 rounded-xl text-sm focus:ring-2 focus:ring-emerald-500 focus:outline-none dark:text-white">
                        <option value="">-- กรุณาเลือกกิจกรรมหลัก --</option>
                        <?php foreach ($subProjects as $p): ?>
                            <option value="<?= $p['id'] ?>">
                                <?= htmlspecialchars($p['name'] . ' (คงเหลือ ฿' . number_format($p['remaining'], 2) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php /* Info Box When Project Selected */ ?>
                <div x-show="selectedProjectInfo" class="p-3 bg-slate-50 dark:bg-white/[0.03] rounded-xl border border-slate-200 dark:border-white/10 text-xs space-y-1">
                    <div class="flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">งบประมาณจัดสรร:</span>
                        <span class="font-bold font-mono text-slate-900 dark:text-white" x-text="'฿' + ($num(selectedProjectInfo ? selectedProjectInfo.budget : 0).toLocaleString('th-TH', {minimumFractionDigits: 2}))"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500 dark:text-slate-400">เบิกจ่ายแล้ว:</span>
                        <span class="font-bold font-mono text-purple-600 dark:text-purple-400" x-text="'฿' + ($num(selectedProjectInfo ? selectedProjectInfo.disbursed_amount : 0).toLocaleString('th-TH', {minimumFractionDigits: 2}))"></span>
                    </div>
                    <div class="flex justify-between pt-1 border-t border-slate-200 dark:border-white/10">
                        <span class="text-slate-700 dark:text-slate-300 font-semibold">งบประมาณคงเหลือ:</span>
                        <span class="font-bold font-mono text-emerald-600 dark:text-emerald-400" x-text="'฿' + ($num(selectedProjectInfo ? selectedProjectInfo.remaining : 0).toLocaleString('th-TH', {minimumFractionDigits: 2}))"></span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            จำนวนเงินที่เบิกจ่าย (บาท) <span class="text-rose-500">*</span>
                        </label>
                        <input type="number" step="0.01" min="1" name="amount" x-model="disburseAmount" required placeholder="0.00"
                               class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-[#12141a] border border-slate-200 dark:border-white/10 rounded-xl text-sm focus:ring-2 focus:ring-emerald-500 focus:outline-none dark:text-white font-mono">
                    </div>
                    <div>
                        <?php \App\Core\View::component('thai-datepicker', [
                            'name' => 'disbursement_date',
                            'label' => 'วันที่เบิกจ่าย',
                            'value' => date('Y-m-d'),
                            'required' => true,
                            'placement' => 'top',
                            'align' => 'right',
                        ]); ?>
                    </div>
                </div>

                <?php /* Over-budget warning alert in client */ ?>
                <div x-show="selectedProjectInfo && $num(disburseAmount) > $num(selectedProjectInfo.remaining)" 
                     class="p-3 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900 rounded-xl text-xs text-rose-600 dark:text-rose-400 flex items-center gap-2">
                    <i data-lucide="alert-triangle" class="w-4 h-4 flex-shrink-0"></i>
                    <span>คำเตือน: ยอดเบิกจ่ายเกินงบประมาณคงเหลือ (ระบบจะปฏิเสธรายการ เว้นแต่ได้รับสิทธิ์ Administrator Override)</span>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        ผู้รับเงิน / บริษัทคู่สัญญา / หน่วยงาน
                    </label>
                    <input type="text" name="recipient" placeholder="เช่น บจก. รวมมิตรการค้า, นายสมชาย ใจดี"
                           class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-[#12141a] border border-slate-200 dark:border-white/10 rounded-xl text-sm focus:ring-2 focus:ring-emerald-500 focus:outline-none dark:text-white">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        วัตถุประสงค์ / รายการค่าใช้จ่าย <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="description" rows="2" required placeholder="ระบุรายละเอียดค่าใช้จ่าย เช่น ค่าอาหารกลางวัน, ค่าจ้างเหมาบริการ..."
                              class="w-full px-3.5 py-2 bg-slate-50 dark:bg-[#12141a] border border-slate-200 dark:border-white/10 rounded-xl text-sm focus:ring-2 focus:ring-emerald-500 focus:outline-none dark:text-white"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        แนบเอกสารหลักฐาน / ใบเสร็จรับเงิน (PDF, รูปภาพ)
                    </label>
                    <input type="file" name="evidence_file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                           class="w-full text-xs text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 dark:file:bg-[#12141a] dark:file:text-slate-300">
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="disburseModalOpen = false" 
                            class="px-4 py-2.5 text-sm font-medium text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5 rounded-xl transition-colors cursor-pointer">
                        ยกเลิก
                    </button>
                    <button type="submit" 
                            class="inline-flex items-center gap-2 px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-medium rounded-xl shadow-sm transition-all text-sm cursor-pointer">
                        <i data-lucide="check-circle" class="w-4 h-4"></i>
                        <span>ยืนยันการเบิกจ่าย</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    </template>
    <?php endif; ?>

</div>

<?php
$content = ob_get_clean();
include dirname(__DIR__) . '/layouts/app.blade.php';
?>
