<?php
ob_start();
$title = "จัดการโครงการหลักและกิจกรรมหลัก";

// Prepare JSON summary for reactive Alpine.js pagination & live search
$projectsSummary = [];
$totalInitialSubCount = 0;
$notStartedCount = 0;
$inProgressCount = 0;
$completedCount = 0;
$hasProblemCount = 0;
$cancelledCount = 0;

foreach ($projects as $p) {
    $subKeywords = [];
    foreach ($p['sub_projects'] as $sub) {
        $subResp = !empty($sub['responsible_person']) ? $sub['responsible_person'] : ($sub['responsible_name'] ?? '');
        $subKeywords[] = ($sub['name'] ?? '') . ' ' . $subResp;
    }

    $totalInitialSubCount += count($p['sub_projects']);

    $rawStatus = trim((string)($p['status'] ?? ''));
    $calcStatus = match($rawStatus) {
        'in_progress', 'กำลังดำเนินการ' => 'in_progress',
        'completed', 'เสร็จสิ้น' => 'completed',
        'has_problem', 'มีปัญหา' => 'has_problem',
        'cancelled', 'ยกเลิก' => 'cancelled',
        default => 'not_started',
    };

    if ($calcStatus === 'not_started') $notStartedCount++;
    elseif ($calcStatus === 'in_progress') $inProgressCount++;
    elseif ($calcStatus === 'completed') $completedCount++;
    elseif ($calcStatus === 'has_problem') $hasProblemCount++;
    elseif ($calcStatus === 'cancelled') $cancelledCount++;

    $evalScore = $p['evaluation_score'] ?? null;
    $isEvaluated = $evalScore !== null;
    $projectGrade = $isEvaluated
        ? (\App\Services\ProjectService::calculateEvaluationGrade((float)$evalScore)['grade'] ?? 'D')
        : 'ungraded';

    $projectsSummary[] = [
        'id' => (int)$p['id'],
        'name' => (string)$p['name'],
        'project_code' => (string)($p['project_code'] ?? ''),
        'fiscal_year_id' => (string)$p['fiscal_year_id'],
        'department_id' => (string)$p['department_id'],
        'budget' => (float)$p['budget'],
        'sub_count' => count($p['sub_projects']),
        'status' => $calcStatus,
        'evaluated' => $isEvaluated,
        'grade' => $projectGrade,
        'search_text' => mb_strtolower(
            ($p['project_code'] ?? '') . ' ' . 
            ($p['name'] ?? '') . ' ' . 
            ($p['responsible_person'] ?? '') . ' ' . 
            ($p['department_name'] ?? '') . ' ' . 
            ($p['fiscal_year'] ?? '') . ' ' . 
            ($p['description'] ?? '') . ' ' . 
            implode(' ', $subKeywords),
            'UTF-8'
        ),
    ];
}
$projectsJson = json_encode($projectsSummary, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

$initPage = max(1, (int)($_GET['page'] ?? 1));
$initPerPageRaw = $_GET['per_page'] ?? '20';
$initPerPage = ($initPerPageRaw === 'all') ? 'all' : max(1, (int)$initPerPageRaw);
$validInitStatuses = ['not_started', 'in_progress', 'completed', 'has_problem', 'cancelled'];
$rawInitStatus = $_GET['status'] ?? ($filters['status'] ?? '');
$initStatus = is_string($rawInitStatus) && in_array($rawInitStatus, $validInitStatuses, true) ? $rawInitStatus : 'all';

$validInitEvaluations = ['evaluated', 'ungraded', 'A+', 'A', 'B', 'C', 'D'];
$rawInitEvaluation = $filters['evaluation'] ?? ($_GET['evaluation'] ?? '');
$initEvaluation = is_string($rawInitEvaluation) && in_array($rawInitEvaluation, $validInitEvaluations, true) ? $rawInitEvaluation : 'all';
$initSearch = mb_strtolower(trim((string)($filters['search'] ?? '')), 'UTF-8');

$initialMatchingIds = [];
foreach ($projectsSummary as $ps) {
    $matchSearch = $initSearch === '' || str_contains($ps['search_text'], $initSearch);
    $matchEval = $initEvaluation === 'all'
        || ($initEvaluation === 'evaluated' && $ps['evaluated'])
        || ($initEvaluation === 'ungraded' && !$ps['evaluated'])
        || (in_array($initEvaluation, ['A+', 'A', 'B', 'C', 'D'], true) && $ps['grade'] === $initEvaluation);
    $matchStatus = $initStatus === 'all' || $ps['status'] === $initStatus;
    if ($matchSearch && $matchEval && $matchStatus) {
        $initialMatchingIds[] = $ps['id'];
    }
}
if ($initPerPage === 'all') {
    $initialVisibleIdMap = array_fill_keys($initialMatchingIds, true);
} else {
    $totalInitPages = max(1, (int)ceil(count($initialMatchingIds) / (int)$initPerPage));
    $clampedInitPage = min($initPage, $totalInitPages);
    $initSlice = array_slice($initialMatchingIds, ($clampedInitPage - 1) * (int)$initPerPage, (int)$initPerPage);
    $initialVisibleIdMap = array_fill_keys($initSlice, true);
}

$currentFyLabel = '-- ทุกปีงบประมาณ --';
if (!empty($filters['fiscal_year_id'])) {
    foreach ($fiscalYears as $fy) {
        if ((string)$fy['id'] === (string)$filters['fiscal_year_id']) {
            $currentFyLabel = 'ปี ' . $fy['year'] . ($fy['is_active'] ? ' (ปัจจุบัน)' : '');
            break;
        }
    }
}
?>

<script nonce="<?= \App\Core\SecurityHeaders::nonce() ?>">
window.mainProjectsPage = function mainProjectsPage() {
    return {
        createModal: false,
        allProjects: Object.freeze(<?= $projectsJson ?>),
        search: <?= json_encode($filters['search'], JSON_UNESCAPED_UNICODE) ?> || '',
        fiscalYearFilter: <?= json_encode($filters['fiscal_year_id'], JSON_UNESCAPED_UNICODE) ?> || '',
        departmentFilter: <?= json_encode($filters['department_id'], JSON_UNESCAPED_UNICODE) ?> || '',
        statusFilter: 'all',
        evaluationFilter: <?= json_encode($filters['evaluation'] ?: 'all', JSON_UNESCAPED_UNICODE) ?>,
        currentPage: 1,
        perPage: 20,
        fiscalYearOptions: Object.freeze(<?= json_encode($fiscalYears, JSON_UNESCAPED_UNICODE) ?>),

        get currentFiscalYearLabel() {
            if (!this.fiscalYearFilter) return '-- ทุกปีงบประมาณ --';
            const found = this.fiscalYearOptions.find(f => String(f.id) === String(this.fiscalYearFilter));
            return found ? 'ปี ' + found.year : '-- ทุกปีงบประมาณ --';
        },

        get notStartedCount() {
            return this.projectsMatchingOtherFilters.filter(p => p.status === 'not_started').length;
        },

        get inProgressCount() {
            return this.projectsMatchingOtherFilters.filter(p => p.status === 'in_progress').length;
        },

        get completedCount() {
            return this.projectsMatchingOtherFilters.filter(p => p.status === 'completed').length;
        },

        get hasProblemCount() {
            return this.projectsMatchingOtherFilters.filter(p => p.status === 'has_problem').length;
        },

        get cancelledCount() {
            return this.projectsMatchingOtherFilters.filter(p => p.status === 'cancelled').length;
        },

        init() {
            const params = new URLSearchParams(window.location.search);
            const pageParam = parseInt(params.get('page'));
            if (pageParam && pageParam > 0) {
                this.currentPage = pageParam;
            }
            const perPageParam = params.get('per_page');
            if (perPageParam) {
                this.perPage = perPageParam === 'all' ? 'all' : parseInt(perPageParam);
            }
            const validStatuses = ['not_started', 'in_progress', 'completed', 'has_problem', 'cancelled'];
            const statusParam = params.get('status');
            let normalizeUrl = params.has('evaluation') && this.evaluationFilter === 'all';
            if (statusParam) {
                if (validStatuses.includes(statusParam)) {
                    this.statusFilter = statusParam;
                } else {
                    this.statusFilter = 'all';
                    normalizeUrl = true;
                }
            }
            if (this.currentPage > this.totalPages) {
                this.currentPage = this.totalPages;
                normalizeUrl = true;
            }
            if (normalizeUrl) this.syncUrl();
        },

        get projectsMatchingOtherFilters() {
            const q = (this.search || '').trim().toLowerCase();
            const fy = this.fiscalYearFilter;
            const dept = this.departmentFilter;
            const evaluation = this.evaluationFilter;

            return this.allProjects.filter(p => {
                const matchSearch = !q || (p.search_text && p.search_text.includes(q));
                const matchFy = !fy || String(p.fiscal_year_id) === String(fy);
                const matchDept = !dept || String(p.department_id) === String(dept);
                const matchEvaluation = evaluation === 'all'
                    || (evaluation === 'evaluated' && p.evaluated)
                    || (evaluation === 'ungraded' && !p.evaluated)
                    || (['A+', 'A', 'B', 'C', 'D'].includes(evaluation) && p.grade === evaluation);
                return matchSearch && matchFy && matchDept && matchEvaluation;
            });
        },

        get filteredProjects() {
            return this.projectsMatchingOtherFilters.filter(p => this.statusFilter === 'all' || p.status === this.statusFilter);
        },

        get totalPages() {
            if (this.perPage === 'all') return 1;
            const per = parseInt(this.perPage) || 20;
            return Math.max(1, Math.ceil(this.filteredProjects.length / per));
        },

        _cachedPaginatedIds: null,
        _lastFilterKey: '',

        get paginatedIds() {
            const currentKey = `${this.search}|${this.fiscalYearFilter}|${this.departmentFilter}|${this.statusFilter}|${this.evaluationFilter}|${this.currentPage}|${this.perPage}`;
            if (this._lastFilterKey === currentKey && this._cachedPaginatedIds) {
                return this._cachedPaginatedIds;
            }
            this._lastFilterKey = currentKey;
            if (this.perPage === 'all') {
                this._cachedPaginatedIds = new Set(this.filteredProjects.map(p => p.id));
            } else {
                const per = parseInt(this.perPage) || 20;
                const start = (this.currentPage - 1) * per;
                const slice = this.filteredProjects.slice(start, start + per);
                this._cachedPaginatedIds = new Set(slice.map(p => p.id));
            }
            return this._cachedPaginatedIds;
        },

        isProjectVisible(id) {
            return this.paginatedIds.has(id);
        },

        get startIndex() {
            if (this.filteredProjects.length === 0) return 0;
            if (this.perPage === 'all') return 1;
            const per = parseInt(this.perPage) || 20;
            return (this.currentPage - 1) * per + 1;
        },

        get endIndex() {
            if (this.filteredProjects.length === 0) return 0;
            if (this.perPage === 'all') return this.filteredProjects.length;
            const per = parseInt(this.perPage) || 20;
            return Math.min(this.currentPage * per, this.filteredProjects.length);
        },

        get totalFilteredBudget() {
            const total = this.filteredProjects.reduce((sum, p) => sum + (p.budget || 0), 0);
            return new Intl.NumberFormat('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(total);
        },

        get totalFilteredSubCount() {
            return this.filteredProjects.reduce((sum, p) => sum + (p.sub_count || 0), 0);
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
            this.currentPage = p;
            this.syncUrl();
            this.$nextTick(() => {
                this.scrollToTop();
            });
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
            this.perPage = val === 'all' ? 'all' : parseInt(val);
            this.currentPage = 1;
            this.syncUrl();
            this.$nextTick(() => {
                this.scrollToTop();
            });
        },

        setStatusFilter(val) {
            this.statusFilter = val;
            this.currentPage = 1;
            this.syncUrl();
            this.$nextTick(() => {
                this.scrollToTop();
            });
        },

        setEvaluationFilter(val) {
            this.evaluationFilter = ['evaluated', 'ungraded', 'A+', 'A', 'B', 'C', 'D'].includes(val) ? val : 'all';
            this.currentPage = 1;
            this.syncUrl();
            this.$nextTick(() => {
                this.scrollToTop();
            });
        },

        setFiscalYearFilter(val) {
            this.fiscalYearFilter = val;
            this.currentPage = 1;
            window.location.assign(this.filterUrl().toString());
        },

        resetFilters() {
            window.location.assign(<?= json_encode(\App\Core\Router::url('/projects'), JSON_UNESCAPED_UNICODE) ?>);
        },

        filterUrl() {
            const url = new URL(window.location.href);
            const search = (this.search || '').trim();
            if (search) {
                url.searchParams.set('search', search);
            } else {
                url.searchParams.delete('search');
            }
            // No year in the URL means "current fiscal year" on the server, so "all years" must be explicit
            url.searchParams.set('fiscal_year_id', this.fiscalYearFilter || 'all');
            if (this.currentPage > 1) {
                url.searchParams.set('page', this.currentPage);
            } else {
                url.searchParams.delete('page');
            }
            if (this.perPage !== 20) {
                url.searchParams.set('per_page', this.perPage);
            } else {
                url.searchParams.delete('per_page');
            }
            if (this.statusFilter !== 'all') {
                url.searchParams.set('status', this.statusFilter);
            } else {
                url.searchParams.delete('status');
            }
            if (this.evaluationFilter !== 'all') {
                url.searchParams.set('evaluation', this.evaluationFilter);
            } else {
                url.searchParams.delete('evaluation');
            }
            return url;
        },

        syncUrl() {
            const url = this.filterUrl();
            window.history.replaceState({}, '', url.toString());
        },

        scrollToTop() {
            const main = document.querySelector('main');
            const target = document.getElementById('projects-toolbar') || document.getElementById('projects-container');
            if (main && target) {
                const targetRect = target.getBoundingClientRect();
                const mainRect = main.getBoundingClientRect();
                const scrollOffset = main.scrollTop + (targetRect.top - mainRect.top) - 16;
                main.scrollTo({
                    top: Math.max(0, scrollOffset),
                    behavior: 'smooth'
                });
            } else if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else if (main) {
                main.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
    };
};

function registerMainProjectsPage() {
    if (window.Alpine && typeof Alpine.data === 'function') {
        Alpine.data('mainProjectsPage', window.mainProjectsPage);
    }
}
document.addEventListener('alpine:init', registerMainProjectsPage);
if (window.Alpine && typeof Alpine.data === 'function') {
    registerMainProjectsPage();
}
</script>

<div class="space-y-6" x-data="mainProjectsPage">
    <!-- Header with Action -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white dark:bg-[#181a20] p-5 sm:p-6 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-sm">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-emerald-600 dark:text-emerald-400 mb-1">
                <a href="<?= \App\Core\Router::url('/dashboard') ?>" class="hover:underline">หน้าหลัก</a>
                <span>/</span>
                <span>โครงการหลักและกิจกรรมหลัก</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold font-heading text-slate-900 dark:text-white tracking-tight">โครงการหลักและกิจกรรมหลัก</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">บริหารจัดการโครงการตามแผนพัฒนาเทศบาล ติดตามความก้าวหน้าและงบประมาณแบบลำดับชั้น</p>
        </div>
        <div class="flex items-center gap-2 w-full sm:w-auto">
            <?php if (\App\Core\Auth::canManageParentProjects()): ?>
                <button type="button" @click="createModal = true" class="w-full sm:w-auto justify-center inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700 transition-colors shadow-sm shadow-emerald-600/30 cursor-pointer">
                    <i data-lucide="plus-circle" class="w-4 h-4"></i> สร้างโครงการหลักใหม่
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filters Section -->
    <form action="<?= \App\Core\Router::url('/projects') ?>" method="GET" @submit.prevent="currentPage = 1; scrollToTop(); syncUrl()" class="bg-white dark:bg-[#181a20] p-3.5 sm:p-4 rounded-2xl border border-slate-200 dark:border-white/10 shadow-sm grid grid-cols-1 sm:grid-cols-12 gap-2.5 sm:gap-3">
        <!-- Search Keyword -->
        <div class="sm:col-span-6 lg:col-span-4 relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                <i data-lucide="search" class="w-4 h-4"></i>
            </div>
            <input type="text" name="search" x-model.debounce.250ms="search" @input.debounce.250ms="currentPage = 1; syncUrl()" value="<?= htmlspecialchars($filters['search']) ?>" placeholder="ค้นหาชื่อโครงการ หรือกิจกรรมหลัก..." class="w-full pl-9 pr-4 py-2 text-xs sm:text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
        </div>

        <!-- Fiscal Year Filter (Custom Dropdown) -->
        <div class="sm:col-span-6 lg:col-span-3 relative" x-data="{ openFy: false }" @click.outside="openFy = false">
            <input type="hidden" name="fiscal_year_id" :value="fiscalYearFilter">
            <button type="button" 
                    @click="openFy = !openFy" 
                    class="w-full px-3 py-2 text-xs sm:text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white flex items-center justify-between focus:outline-none focus:ring-2 focus:ring-emerald-500 cursor-pointer transition-all">
                <span x-text="currentFiscalYearLabel" class="truncate font-medium"><?= htmlspecialchars($currentFyLabel) ?></span>
                <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 flex-shrink-0" :class="{ 'rotate-180': openFy }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
            </button>
            <div x-show="openFy" 
                 x-transition:enter="transition ease-out duration-100"
                 x-transition:enter-start="transform opacity-0 scale-95"
                 x-transition:enter-end="transform opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-75"
                 x-transition:leave-start="transform opacity-100 scale-100"
                 x-transition:leave-end="transform opacity-0 scale-95"
                 class="absolute z-40 mt-1.5 w-full bg-white dark:bg-[#1f222e] rounded-xl shadow-xl border border-slate-200 dark:border-white/10 py-1 max-h-56 overflow-y-auto" 
                 style="display: none;">
                <div @click="setFiscalYearFilter(''); openFy = false"
                     class="px-3 py-2 text-xs sm:text-sm text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 cursor-pointer flex items-center justify-between"
                     :class="{ 'bg-emerald-50/70 dark:bg-emerald-500/20 !text-emerald-700 dark:!text-emerald-400 font-semibold': !fiscalYearFilter }">
                    <span>-- ทุกปีงบประมาณ --</span>
                    <svg x-show="!fiscalYearFilter" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                </div>
                <template x-for="fy in fiscalYearOptions" :key="fy.id">
                    <div @click="setFiscalYearFilter(fy.id); openFy = false"
                         class="px-3 py-2 text-xs sm:text-sm text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 cursor-pointer flex items-center justify-between transition-colors"
                         :class="{ 'bg-emerald-50/70 dark:bg-emerald-500/20 !text-emerald-700 dark:!text-emerald-400 font-semibold': String(fiscalYearFilter) === String(fy.id) }">
                        <span x-text="'ปี ' + fy.year + (fy.is_active ? ' (ปัจจุบัน)' : '')"></span>
                        <svg x-show="String(fiscalYearFilter) === String(fy.id)" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                </template>
            </div>
        </div>

        <!-- Evaluation Filter -->
        <div class="sm:col-span-8 lg:col-span-3" @select-changed="if ($event.detail.name === 'evaluation') setEvaluationFilter($event.detail.value)">
            <?php \App\Core\View::component('custom-select', [
                'name' => 'evaluation',
                'id' => 'project-evaluation-filter',
                'value' => $filters['evaluation'] ?: 'all',
                'ariaLabel' => 'ผลประเมินโครงการหลัก',
                'searchable' => false,
                'options' => [
                    ['value' => 'all', 'label' => 'ผลประเมินทั้งหมด'],
                    ['value' => 'evaluated', 'label' => 'ประเมินแล้ว'],
                    ['value' => 'A+', 'label' => 'เกรด A+ · ดีเยี่ยมมาก', 'dot' => 'bg-emerald-500'],
                    ['value' => 'A', 'label' => 'เกรด A · ดีเยี่ยม', 'dot' => 'bg-sky-500'],
                    ['value' => 'B', 'label' => 'เกรด B · ดี', 'dot' => 'bg-indigo-500'],
                    ['value' => 'C', 'label' => 'เกรด C · พอใช้', 'dot' => 'bg-amber-500'],
                    ['value' => 'D', 'label' => 'เกรด D · ต้องปรับปรุง', 'dot' => 'bg-rose-500'],
                    ['value' => 'ungraded', 'label' => 'ยังไม่ประเมิน', 'dot' => 'bg-slate-400'],
                ],
            ]); ?>
        </div>

        <!-- Submit & Clear Buttons -->
        <div class="sm:col-span-4 lg:col-span-2 flex items-center gap-2">
            <button type="submit" class="flex-1 py-2 px-4 text-xs sm:text-sm font-medium text-white bg-slate-800 dark:bg-slate-700 rounded-xl hover:bg-slate-900 dark:hover:bg-slate-600 transition-colors cursor-pointer text-center">
                ค้นหา
            </button>
            <button type="button" @click="resetFilters()" class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5 rounded-xl cursor-pointer transition-colors shrink-0" title="ล้างตัวกรอง">
                <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
            </button>
        </div>
    </form>

    <?php if (!empty($filters['category_id'])): ?>
        <?php 
        $activeCategory = null;
        foreach ($categories as $cat) {
            if ((string)$cat['id'] === (string)$filters['category_id']) {
                $activeCategory = $cat;
                break;
            }
        }
        ?>
        <?php if ($activeCategory): ?>
            <div class="p-3.5 rounded-2xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/20 flex items-center justify-between text-xs text-emerald-800 dark:text-emerald-300 shadow-xs">
                <div class="flex items-center gap-2.5">
                    <span class="p-1.5 rounded-lg bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                        <i data-lucide="tags" class="w-4 h-4"></i>
                    </span>
                    <span>กำลังแสดงเฉพาะโครงการในหมวดหมู่: <strong class="font-bold text-emerald-900 dark:text-emerald-200"><?= htmlspecialchars($activeCategory['name']) ?></strong></span>
                </div>
                <a href="<?= \App\Core\Router::url('/projects') ?>" class="px-3 py-1.5 rounded-xl bg-white dark:bg-white/10 hover:bg-emerald-100 dark:hover:bg-white/20 text-emerald-700 dark:text-emerald-200 font-bold flex items-center gap-1.5 border border-emerald-300/60 dark:border-white/10 transition text-[11px] shadow-xs cursor-pointer">
                    <i data-lucide="x" class="w-3.5 h-3.5"></i> ล้างการกรองหมวดหมู่
                </a>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Toolbar: Per Page Selector, Total Counts & Status Filter Pills -->
    <div id="projects-toolbar" class="flex flex-col md:flex-row md:items-center justify-between gap-3 bg-white dark:bg-[#181a20] p-3.5 rounded-2xl border border-slate-200 dark:border-white/10 shadow-sm text-xs text-slate-600 dark:text-slate-400">
        <!-- Left: Per Page Selector & Summary Counts -->
        <div class="flex items-center justify-between md:justify-start gap-2.5 sm:gap-3 w-full md:w-auto">
            <div class="flex items-center gap-1.5 shrink-0">
                <span class="font-medium text-slate-500 dark:text-slate-400">แสดง:</span>
                <div class="relative" x-data="{ openPerPage: false }" @click.outside="openPerPage = false">
                    <button type="button" 
                            @click="openPerPage = !openPerPage" 
                            class="px-2.5 py-1 text-xs rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] font-semibold text-slate-700 dark:text-slate-200 flex items-center gap-1.5 focus:outline-none focus:ring-2 focus:ring-emerald-500 cursor-pointer shadow-xs">
                        <span x-text="perPage === 'all' ? 'ทั้งหมด' : perPage + '/หน้า'"><?= ($initPerPage === 'all') ? 'ทั้งหมด' : $initPerPage . '/หน้า' ?></span>
                        <svg class="w-3 h-3 text-slate-400 transition-transform duration-200" :class="{ 'rotate-180': openPerPage }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div x-show="openPerPage" 
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="transform opacity-0 scale-95"
                         x-transition:enter-end="transform opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="transform opacity-100 scale-100"
                         x-transition:leave-end="transform opacity-0 scale-95"
                         class="absolute left-0 z-40 mt-1 w-36 bg-white dark:bg-[#1f222e] rounded-xl shadow-xl border border-slate-200 dark:border-white/10 py-1 overflow-hidden" 
                         style="display: none;">
                        <div @click="setPerPage(5); openPerPage = false" class="px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 cursor-pointer flex items-center justify-between" :class="{ 'font-bold !text-emerald-600 dark:!text-emerald-400 bg-emerald-50/60 dark:bg-emerald-500/10': perPage == 5 }">
                            <span>5 โครงการ / หน้า</span>
                            <svg x-show="perPage == 5" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        </div>
                        <div @click="setPerPage(10); openPerPage = false" class="px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 cursor-pointer flex items-center justify-between" :class="{ 'font-bold !text-emerald-600 dark:!text-emerald-400 bg-emerald-50/60 dark:bg-emerald-500/10': perPage == 10 }">
                            <span>10 โครงการ / หน้า</span>
                            <svg x-show="perPage == 10" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        </div>
                        <div @click="setPerPage(20); openPerPage = false" class="px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 cursor-pointer flex items-center justify-between" :class="{ 'font-bold !text-emerald-600 dark:!text-emerald-400 bg-emerald-50/60 dark:bg-emerald-500/10': perPage == 20 }">
                            <span>20 โครงการ / หน้า</span>
                            <svg x-show="perPage == 20" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        </div>
                        <div @click="setPerPage('all'); openPerPage = false" class="px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 cursor-pointer flex items-center justify-between" :class="{ 'font-bold !text-emerald-600 dark:!text-emerald-400 bg-emerald-50/60 dark:bg-emerald-500/10': perPage === 'all' }">
                            <span>แสดงทั้งหมด</span>
                            <svg x-show="perPage === 'all'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        </div>
                    </div>
                </div>
            </div>

            <div class="hidden sm:block text-slate-300">|</div>

            <div class="text-right sm:text-left text-xs truncate">
                พบ <span class="font-bold text-slate-900 dark:text-white" x-text="filteredProjects.length"><?= count($projects) ?></span> โครงการ 
                <span class="text-slate-400 hidden sm:inline">(รวม <span class="font-bold text-emerald-600" x-text="totalFilteredSubCount"><?= $totalInitialSubCount ?></span> กิจกรรมหลัก)</span>
            </div>
        </div>

        <!-- Right: Status Filter Pills (Scrollable on mobile) -->
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0 -mx-1 px-1 w-full md:w-auto shrink-0 no-scrollbar touch-pan-y overscroll-x-contain">
            <button type="button" @click="setStatusFilter('all')" 
                    :class="{ 'bg-slate-800 dark:bg-slate-700 text-white font-semibold shadow-sm': statusFilter === 'all', 'bg-slate-50 dark:bg-white/[0.05] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] border border-slate-200 dark:border-white/[0.08]': statusFilter !== 'all' }"
                    class="px-2.5 py-1 rounded-xl text-xs whitespace-nowrap transition-colors duration-150 cursor-pointer shrink-0 <?= $initStatus === 'all' ? 'bg-slate-800 dark:bg-slate-700 text-white font-semibold shadow-sm' : 'bg-slate-50 dark:bg-white/[0.05] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] border border-slate-200 dark:border-white/[0.08]' ?>">
                ทั้งหมด (<span x-text="projectsMatchingOtherFilters.length"><?= count($projects) ?></span>)
            </button>
            <button type="button" @click="setStatusFilter('not_started')"
                    :class="{ 'bg-indigo-600 text-white font-semibold shadow-sm': statusFilter === 'not_started', 'bg-indigo-50/60 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100/60 dark:hover:bg-indigo-900/40 border border-indigo-200 dark:border-indigo-800/40': statusFilter !== 'not_started' }"
                    class="px-2.5 py-1 rounded-xl text-xs whitespace-nowrap transition-colors duration-150 cursor-pointer shrink-0 <?= $initStatus === 'not_started' ? 'bg-indigo-600 text-white font-semibold shadow-sm' : 'bg-indigo-50/60 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100/60 dark:hover:bg-indigo-900/40 border border-indigo-200 dark:border-indigo-800/40' ?>">
                ยังไม่เริ่ม (<span x-text="notStartedCount"><?= $notStartedCount ?></span>)
            </button>
            <button type="button" @click="setStatusFilter('in_progress')" 
                    :class="{ 'bg-blue-600 text-white font-semibold shadow-sm': statusFilter === 'in_progress', 'bg-blue-50/60 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 hover:bg-blue-100/60 dark:hover:bg-blue-900/40 border border-blue-200 dark:border-blue-800/40': statusFilter !== 'in_progress' }"
                    class="px-2.5 py-1 rounded-xl text-xs whitespace-nowrap transition-colors duration-150 cursor-pointer shrink-0 <?= $initStatus === 'in_progress' ? 'bg-blue-600 text-white font-semibold shadow-sm' : 'bg-blue-50/60 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 hover:bg-blue-100/60 dark:hover:bg-blue-900/40 border border-blue-200 dark:border-blue-800/40' ?>">
                กำลังดำเนินการ (<span x-text="inProgressCount"><?= $inProgressCount ?></span>)
            </button>
            <button type="button" @click="setStatusFilter('completed')" 
                    :class="{ 'bg-emerald-600 text-white font-semibold shadow-sm': statusFilter === 'completed', 'bg-emerald-50/60 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100/60 dark:hover:bg-emerald-900/40 border border-emerald-200 dark:border-emerald-800/40': statusFilter !== 'completed' }"
                    class="px-2.5 py-1 rounded-xl text-xs whitespace-nowrap transition-colors duration-150 cursor-pointer shrink-0 <?= $initStatus === 'completed' ? 'bg-emerald-600 text-white font-semibold shadow-sm' : 'bg-emerald-50/60 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100/60 dark:hover:bg-emerald-900/40 border border-emerald-200 dark:border-emerald-800/40' ?>">
                เสร็จสิ้น (<span x-text="completedCount"><?= $completedCount ?></span>)
            </button>
            <button type="button" @click="setStatusFilter('has_problem')" 
                    :class="{ 'bg-rose-600 text-white font-semibold shadow-sm': statusFilter === 'has_problem', 'bg-rose-50/60 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 hover:bg-rose-100/60 dark:hover:bg-rose-900/40 border border-rose-200 dark:border-rose-800/40': statusFilter !== 'has_problem' }"
                    class="px-2.5 py-1 rounded-xl text-xs whitespace-nowrap transition-colors duration-150 cursor-pointer shrink-0 <?= $initStatus === 'has_problem' ? 'bg-rose-600 text-white font-semibold shadow-sm' : 'bg-rose-50/60 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 hover:bg-rose-100/60 dark:hover:bg-rose-900/40 border border-rose-200 dark:border-rose-800/40' ?>">
                มีปัญหา (<span x-text="hasProblemCount"><?= $hasProblemCount ?></span>)
            </button>
            <button type="button" @click="setStatusFilter('cancelled')"
                    :class="{ 'bg-slate-600 text-white font-semibold shadow-sm': statusFilter === 'cancelled', 'bg-slate-100 dark:bg-white/[0.05] text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/[0.08] border border-slate-200 dark:border-white/[0.08]': statusFilter !== 'cancelled' }"
                    class="px-2.5 py-1 rounded-xl text-xs whitespace-nowrap transition-colors duration-150 cursor-pointer shrink-0 <?= $initStatus === 'cancelled' ? 'bg-slate-600 text-white font-semibold shadow-sm' : 'bg-slate-100 dark:bg-white/[0.05] text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/[0.08] border border-slate-200 dark:border-white/[0.08]' ?>">
                ยกเลิก (<span x-text="cancelledCount"><?= $cancelledCount ?></span>)
            </button>
        </div>
    </div>

    <!-- Main Projects List (Hierarchical Structure) -->
    <div id="projects-container" class="space-y-4">
        <!-- Empty state when search or filter yields no results -->
        <div x-show="filteredProjects.length === 0" x-cloak style="display: none;" class="bg-white p-12 text-center rounded-2xl border border-slate-200 shadow-sm">
            <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            </div>
            <h3 class="text-base font-bold text-slate-800">ไม่พบโครงการตามเงื่อนไขที่ระบุ</h3>
            <p class="text-xs text-slate-500 mt-1">กรุณาลองปรับเปลี่ยนคำค้นหาหรือตัวกรองใหม่อีกครั้ง</p>
            <button type="button" @click="resetFilters()" class="mt-4 px-4 py-2 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition cursor-pointer">
                ล้างตัวกรองทั้งหมด
            </button>
        </div>

        <?php foreach ($projects as $index => $p): ?>
            <?php
            $isInitiallyVisible = isset($initialVisibleIdMap[(int)$p['id']]);
            ?>
            <div class="bg-white dark:bg-[#181a20] rounded-2xl border border-slate-200/80 dark:border-white/[0.08] shadow-sm overflow-hidden" 
                 x-show="isProjectVisible(<?= $p['id'] ?>)" 
                 style="<?= $isInitiallyVisible ? '' : 'display: none;' ?>"
                 x-data="{ expanded: true }">
                <!-- Main Project Bar -->
                <div class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-100 dark:border-white/[0.06]">
                    <div class="flex items-start gap-3 sm:gap-4">
                        <button type="button" @click="expanded = !expanded" class="mt-1 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/[0.06] transition-colors cursor-pointer shrink-0" title="ย่อ/ขยายกิจกรรมหลัก">
                            <i data-lucide="chevron-down" class="w-5 h-5 transform transition-transform" :class="expanded ? 'rotate-0' : '-rotate-90'"></i>
                        </button>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <?php if (!empty($p['project_code'])): ?>
                                    <span class="px-2.5 py-0.5 text-xs font-mono font-bold rounded-full bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-300/80 dark:border-emerald-500/30 shrink-0">
                                        <?= htmlspecialchars($p['project_code']) ?>
                                    </span>
                                <?php endif; ?>
                                <span class="px-2.5 py-0.5 text-xs font-medium rounded-full bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800/40 truncate max-w-[200px]"><?= htmlspecialchars(!empty($p['responsible_person']) ? $p['responsible_person'] : $p['department_name']) ?></span>
                                <span class="px-2 py-0.5 text-xs text-slate-500 dark:text-slate-400">ปีงบ <?= $p['fiscal_year'] ?></span>
                                <?php if (!empty($p['category_name'])): ?>
                                    <span class="px-2.5 py-0.5 text-xs font-medium rounded-full bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800/40 truncate max-w-[260px]" title="<?= htmlspecialchars($p['category_name']) ?>">
                                        <?= htmlspecialchars($p['category_name']) ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($p['start_date']) || !empty($p['end_date'])): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400 bg-emerald-50/80 dark:bg-emerald-950/30 rounded-full border border-emerald-200/60 dark:border-emerald-800/40">
                                        <i data-lucide="calendar" class="w-3 h-3 text-emerald-600 dark:text-emerald-400"></i>
                                        <?= !empty($p['start_date']) ? date('d/m/', strtotime($p['start_date'])) . (date('Y', strtotime($p['start_date'])) + 543) : '-' ?> – <?= !empty($p['end_date']) ? date('d/m/', strtotime($p['end_date'])) . (date('Y', strtotime($p['end_date'])) + 543) : '-' ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (isset($p['evaluation_score']) && $p['evaluation_score'] !== null): ?>
                                    <?php $cardGrade = \App\Services\ProjectService::calculateEvaluationGrade((float)$p['evaluation_score']); ?>
                                    <?php if ($cardGrade): ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-xs font-bold rounded-full border <?= $cardGrade['bgClass'] ?>">
                                            <i data-lucide="award" class="w-3 h-3"></i>
                                            <span>เกรด <?= $cardGrade['grade'] ?> (<?= number_format((float)$p['evaluation_score'], 1) ?>)</span>
                                        </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white mt-1">
                                <a href="<?= \App\Core\Router::url("/projects/{$p['id']}") ?>" class="hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors">
                                    <?= htmlspecialchars($p['name']) ?>
                                </a>
                            </h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 line-clamp-1"><?= htmlspecialchars($p['description']) ?></p>
                        </div>
                    </div>

                    <!-- Right KPIs for Main Project (Clean Responsive Grid & Alignment) -->
                    <?php
                        $cardStatus = $p['status'] ?? 'not_started';
                        $cardStBadge = match($cardStatus) {
                            'completed' => [
                                'label' => 'เสร็จสิ้น',
                                'class' => 'bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
                                'dot' => 'bg-emerald-500',
                            ],
                            'in_progress' => [
                                'label' => 'กำลังดำเนินการ',
                                'class' => 'bg-sky-50 text-sky-700 border-sky-300 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30',
                                'dot' => 'bg-sky-500',
                            ],
                            'has_problem' => [
                                'label' => 'มีปัญหา / ล่าช้า',
                                'class' => 'bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
                                'dot' => 'bg-rose-500',
                            ],
                            'cancelled' => [
                                'label' => 'ยกเลิก',
                                'class' => 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-white/10 dark:text-slate-300 dark:border-white/10',
                                'dot' => 'bg-slate-400',
                            ],
                            default => [
                                'label' => 'ยังไม่เริ่ม',
                                'class' => 'bg-indigo-50 text-indigo-700 border-indigo-300 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
                                'dot' => 'bg-indigo-500',
                            ]
                        };
                    ?>
                    <div class="pt-3 border-t border-slate-100 dark:border-white/[0.06] lg:border-t-0 lg:pt-0 grid grid-cols-2 sm:flex sm:items-center gap-2.5 sm:gap-6 lg:justify-end w-full lg:w-auto lg:shrink-0">
                        <!-- สถานะโครงการหลัก (Right Section) -->
                        <div class="p-2.5 sm:p-0 rounded-xl sm:rounded-none bg-slate-50/70 dark:bg-white/[0.02] sm:bg-transparent sm:dark:bg-transparent border border-slate-200/60 dark:border-white/[0.05] sm:border-0 flex flex-col justify-center sm:items-end shrink-0 min-w-fit">
                            <div class="text-[11px] sm:text-xs text-slate-400 dark:text-slate-400 mb-1 whitespace-nowrap">สถานะ</div>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-bold rounded-full border shadow-2xs shrink-0 whitespace-nowrap <?= $cardStBadge['class'] ?>" title="สถานะภาพรวมโครงการหลัก">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0 <?= $cardStBadge['dot'] ?> <?= $cardStatus === 'in_progress' ? 'animate-pulse' : '' ?>"></span>
                                <span class="whitespace-nowrap"><?= $cardStBadge['label'] ?></span>
                            </span>
                        </div>

                        <!-- งบประมาณรวม -->
                        <div class="text-left sm:text-right p-2.5 sm:p-0 rounded-xl sm:rounded-none bg-slate-50/70 dark:bg-white/[0.02] sm:bg-transparent sm:dark:bg-transparent border border-slate-200/60 dark:border-white/[0.05] sm:border-0">
                            <div class="text-[11px] sm:text-xs text-slate-400 dark:text-slate-400 mb-0.5">งบประมาณรวม</div>
                            <?= \App\Core\Helper::moneyDisplay($p['budget'], 'table', 'right') ?>
                        </div>

                        <!-- Progress indicator -->
                        <?php $pTier = \App\Services\ProgressService::getProgressTier((float)$p['progress'], $p['status'] ?? null); ?>
                        <div class="col-span-2 sm:col-span-1 p-2.5 sm:p-0 rounded-xl sm:rounded-none bg-slate-50/70 dark:bg-white/[0.02] sm:bg-transparent sm:dark:bg-transparent border border-slate-200/60 dark:border-white/[0.05] sm:border-0 flex flex-col justify-center sm:w-36">
                            <div class="flex items-center justify-between text-[11px] sm:text-xs mb-1">
                                <span class="text-slate-500 dark:text-slate-400">ความก้าวหน้า</span>
                                <span class="font-bold <?= $pTier['textClass'] ?>"><?= number_format($p['progress'], 1) ?>%</span>
                            </div>
                            <div class="w-full bg-slate-100 dark:bg-white/[0.08] rounded-full h-2 overflow-hidden p-0.5">
                                <div class="bg-gradient-to-r <?= $pTier['gradient'] ?> h-1.5 rounded-full transition-all duration-500" style="width: <?= min(100, (float)$p['progress']) ?>%"></div>
                            </div>
                        </div>

                        <!-- View detail button -->
                        <a href="<?= \App\Core\Router::url("/projects/{$p['id']}") ?>" 
                           class="col-span-2 sm:col-span-1 py-2 sm:p-2 rounded-xl text-xs sm:text-sm font-semibold sm:font-normal flex items-center justify-center gap-1.5 text-emerald-700 sm:text-slate-400 bg-emerald-50 sm:bg-transparent dark:bg-emerald-950/30 sm:dark:bg-transparent hover:text-emerald-600 dark:hover:text-emerald-400 hover:bg-emerald-100/70 dark:hover:bg-emerald-950/50 transition-colors shrink-0" 
                           title="ดูรายละเอียดโครงการ">
                            <span class="sm:hidden">ดูรายละเอียดโครงการ</span>
                            <i data-lucide="arrow-right" class="w-4 h-4 sm:w-5 sm:h-5"></i>
                        </a>
                    </div>
                </div>

                <!-- Sub-projects accordion table -->
                <div x-show="expanded" class="bg-slate-50/70 dark:bg-[#101217] border-t border-slate-100 dark:border-white/[0.06] p-4 sm:p-5">
                    <div class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-3.5 flex items-center justify-between">
                        <span class="flex items-center gap-1.5">
                            <i data-lucide="layers" class="w-3.5 h-3.5 text-slate-400 dark:text-slate-500"></i>
                            กิจกรรมหลักในความรับผิดชอบ (<?= count($p['sub_projects']) ?> กิจกรรมหลัก)
                        </span>
                        <a href="<?= \App\Core\Router::url("/projects/{$p['id']}") ?>" class="text-emerald-600 dark:text-emerald-400 hover:underline normal-case font-semibold text-xs flex items-center gap-1">
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i> เพิ่มกิจกรรมหลัก
                        </a>
                    </div>

                    <?php if (empty($p['sub_projects'])): ?>
                        <div class="p-4 text-center text-xs text-slate-400 dark:text-slate-500 bg-white dark:bg-[#181a20] rounded-xl border border-slate-200 dark:border-white/[0.08]">
                            ยังไม่มีกิจกรรมหลักภายใต้โครงการหลักนี้
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
                            <?php foreach ($p['sub_projects'] as $sub): ?>
                                <a href="<?= \App\Core\Router::url("/sub-projects/{$sub['id']}") ?>" 
                                   class="group flex flex-col justify-between p-4 rounded-xl bg-white dark:bg-[#181a20] border border-slate-200/90 dark:border-white/[0.08] hover:border-emerald-500/50 dark:hover:border-emerald-500/50 shadow-sm hover:shadow-md transition-all">
                                    <div>
                                        <div class="flex items-center justify-end gap-2">
                                            <?php
                                            $statusClass = match($sub['status']) {
                                                'completed' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/40',
                                                'in_progress' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800/40',
                                                'has_problem' => 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800/40',
                                                'cancelled' => 'bg-slate-100 dark:bg-slate-900/40 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-800/40',
                                                default => 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800/40'
                                            };
                                            $statusLabel = match($sub['status']) {
                                                'completed' => 'เสร็จสิ้น',
                                                'in_progress' => 'กำลังดำเนินการ',
                                                'has_problem' => 'มีปัญหา',
                                                'cancelled' => 'ยกเลิก',
                                                default => 'ยังไม่เริ่ม'
                                            };
                                            ?>
                                            <span class="inline-flex items-center px-2 py-0.5 text-[10px] font-semibold rounded-full border whitespace-nowrap <?= $statusClass ?>">
                                                <?= $statusLabel ?>
                                            </span>
                                        </div>
                                        <h3 class="text-sm font-bold text-slate-800 dark:text-white mt-2.5 line-clamp-2 min-h-[2.5rem] group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors" title="<?= htmlspecialchars($sub['name']) ?>">
                                            <?= htmlspecialchars($sub['name']) ?>
                                        </h3>
                                    </div>
                                    
                                    <?php $subTier = \App\Services\ProgressService::getProgressTier((float)$sub['progress'], $sub['status'] ?? null); ?>
                                    <div class="mt-3.5">
                                        <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                                            <span>กิจกรรมย่อย: <b class="text-slate-700 dark:text-slate-200"><?= $sub['actual_activity_count'] ?></b> / <?= $sub['planned_activity_count'] ?> ครั้ง</span>
                                            <span class="font-bold <?= $subTier['textClass'] ?>"><?= number_format($sub['progress'], 1) ?>%</span>
                                        </div>

                                        <div class="w-full bg-slate-100 dark:bg-white/[0.08] rounded-full h-1.5 mt-1.5 overflow-hidden">
                                            <div class="h-1.5 rounded-full bg-gradient-to-r <?= $subTier['gradient'] ?> transition-all duration-500" style="width: <?= min(100, (float)$sub['progress']) ?>%"></div>
                                        </div>

                                        <div class="mt-3 pt-2.5 pb-0.5 border-t border-slate-100 dark:border-white/[0.06] flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                            <span>งบ: <?= \App\Core\Helper::moneyDisplay($sub['budget'], 'inline') ?></span>
                                            <?php $cardSubResp = !empty($sub['responsible_person']) ? $sub['responsible_person'] : ($sub['responsible_name'] ?? 'ผู้รับผิดชอบ'); ?>
                                            <span class="truncate max-w-[150px] text-right" title="<?= htmlspecialchars($cardSubResp) ?>"><?= htmlspecialchars($cardSubResp) ?></span>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination & Summary Footer Card -->
    <div class="p-4 bg-white rounded-2xl border border-slate-200 shadow-sm flex flex-col md:flex-row items-center justify-between gap-4 text-xs text-slate-500">
        <!-- Left: Showing X to Y of Z & Budget totals -->
        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div>
                <template x-if="filteredProjects.length > 0">
                    <span>
                        แสดง <span class="font-bold text-slate-800" x-text="startIndex"></span> ถึง <span class="font-bold text-slate-800" x-text="endIndex"></span> 
                        จาก <span class="font-bold text-slate-800" x-text="filteredProjects.length"></span> โครงการหลัก
                        <template x-if="filteredProjects.length !== allProjects.length">
                            <span class="text-slate-400">(จากทั้งหมด <span x-text="allProjects.length"></span> โครงการ)</span>
                        </template>
                    </span>
                </template>
                <template x-if="filteredProjects.length === 0">
                    <span class="text-slate-400">ไม่พบรายการ</span>
                </template>
            </div>

            <div class="hidden sm:block text-slate-300">|</div>

            <div class="flex items-center gap-4 text-[11px]">
                <div>งบประมาณรวม: <span class="font-bold text-slate-900" x-text="totalFilteredBudget"></span> บาท</div>
                <div>กิจกรรมหลักรวม: <span class="font-bold text-emerald-600" x-text="totalFilteredSubCount"></span> รายการ</div>
            </div>
        </div>

        <!-- Right: Pagination Buttons -->
        <template x-if="totalPages > 1 && perPage !== 'all'">
            <div class="flex items-center gap-1.5">
                <!-- First Page Button -->
                <button type="button" 
                        @click="setPage(1)" 
                        :disabled="currentPage === 1"
                        class="p-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer"
                        title="หน้าแรก">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" /></svg>
                </button>

                <!-- Prev Button -->
                <button type="button" 
                        aria-label="หน้าก่อนหน้า"
                        @click="prevPage()"
                        :disabled="currentPage === 1"
                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
                    <span class="hidden sm:inline">ก่อนหน้า</span>
                </button>

                <!-- Page Numbers -->
                <div class="flex items-center gap-1">
                    <template x-for="(p, i) in visiblePages" :key="i">
                        <div>
                            <template x-if="p === '...'">
                                <span class="px-2 py-1 text-slate-400 font-semibold select-none">...</span>
                            </template>
                            <template x-if="p !== '...'">
                                <button type="button" 
                                        @click="setPage(p)" 
                                        :class="currentPage === p ? 'bg-emerald-600 text-white !font-bold shadow-sm shadow-emerald-600/30 border-emerald-600' : 'bg-white dark:bg-[#12141a] text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 border-slate-200 dark:border-white/10'"
                                        class="w-8 h-8 rounded-lg border text-xs flex items-center justify-center font-medium transition cursor-pointer"
                                        x-text="p">
                                </button>
                            </template>
                        </div>
                    </template>
                </div>

                <!-- Next Button -->
                <button type="button" 
                        aria-label="หน้าถัดไป"
                        @click="nextPage()"
                        :disabled="currentPage === totalPages"
                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed font-medium transition cursor-pointer flex items-center gap-1">
                    <span class="hidden sm:inline">ถัดไป</span>
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                </button>

                <!-- Last Page Button -->
                <button type="button" 
                        @click="setPage(totalPages)" 
                        :disabled="currentPage === totalPages"
                        class="p-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer"
                        title="หน้าสุดท้าย">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 5l7 7-7 7M5 5l7 7-7 7" /></svg>
                </button>
            </div>
        </template>
    </div>

    <!-- Modal: Create Main Project -->
    <?php if (\App\Core\Auth::canManageParentProjects()): ?>
    <template x-teleport="body">
        <div x-show="createModal" x-cloak data-teleport-modal="true" style="display: none;" @click.self="createModal = false" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 modal-backdrop-smooth overflow-y-auto">
            <div class="bg-white dark:bg-[#181a20] w-full max-w-2xl rounded-2xl shadow-xl border border-slate-200 dark:border-white/10 relative modal-box-smooth transform-gpu overflow-hidden max-h-[90vh] flex flex-col my-auto">
                <div class="p-4 sm:p-6 border-b border-slate-100 dark:border-white/10 flex items-center justify-between flex-shrink-0 bg-white dark:bg-[#181a20]">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white">สร้างโครงการหลักใหม่</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">เพิ่มโครงการหลักประจำปีงบประมาณตามแผนพัฒนาเทศบาล</p>
                    </div>
                    <button type="button" @click.stop="createModal = false" class="p-2 -mr-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5 rounded-xl transition cursor-pointer flex items-center justify-center" title="ปิดหน้าต่าง">
                        <i data-lucide="x" class="w-5 h-5 pointer-events-none"></i>
                    </button>
                </div>

                <form action="<?= \App\Core\Router::url('/projects') ?>" method="POST" 
                      @submit="
                        const cat = $el.querySelector('input[name=category_id]')?.value;
                        const resp = $el.querySelector('input[name=responsible_person]')?.value;
                        const start = $el.querySelector('input[name=start_date]')?.value;
                        const end = $el.querySelector('input[name=end_date]')?.value;
                        if (!cat) {
                            window.notify.warning('กรุณาเลือกประเภทโครงการ');
                            $event.preventDefault();
                            return false;
                        }
                        if (!resp || !resp.trim()) {
                            window.notify.warning('กรุณาระบุชื่อผู้รับผิดชอบโครงการ');
                            $event.preventDefault();
                            return false;
                        }
                        if (!start) {
                            window.notify.warning('กรุณาเลือกวันที่เริ่มต้นโครงการ');
                            $event.preventDefault();
                            return false;
                        }
                        if (!end) {
                            window.notify.warning('กรุณาเลือกวันที่สิ้นสุดโครงการ');
                            $event.preventDefault();
                            return false;
                        }
                        if (start > end) {
                            window.notify.warning('วันที่สิ้นสุดโครงการต้องไม่น้อยกว่าวันที่เริ่มต้น');
                            $event.preventDefault();
                            return false;
                        }
                      "
                      class="flex flex-col flex-1 min-h-0 overflow-hidden">
                    <input type="hidden" name="_token" value="<?= $csrfToken ?>">

                    <!-- Scrollable Form Fields -->
                    <div class="p-4 sm:p-6 space-y-4 overflow-y-auto flex-1 min-h-0 custom-scrollbar">

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="sm:col-span-1">
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                รหัสโครงการหลัก
                            </label>
                            <input type="text" name="project_code" placeholder="เช่น PRJ-2569-001" class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white font-mono focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20">
                            <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-1">เว้นว่างไว้เพื่อสร้างอัตโนมัติ</p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                ชื่อโครงการหลัก <span class="text-rose-500">*</span>
                            </label>
                            <input type="text" name="name" required placeholder="ระบุชื่อโครงการหลัก..." class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">ปีงบประมาณ <span class="text-rose-500">*</span></label>
                            <?php 
                                $defaultFyId = '';
                                $defaultFyName = '-- เลือกปีงบประมาณ --';
                                foreach ($fiscalYears as $fy) {
                                    if (!empty($fy['is_active'])) {
                                        $defaultFyId = $fy['id'];
                                        $defaultFyName = 'ปี ' . $fy['year'];
                                        break;
                                    }
                                }
                                if (empty($defaultFyId) && !empty($fiscalYears)) {
                                    $defaultFyId = $fiscalYears[0]['id'];
                                    $defaultFyName = 'ปี ' . $fiscalYears[0]['year'];
                                }
                            ?>
                            <div class="relative" x-data="{
                                open: false,
                                val: '<?= $defaultFyId ?>',
                                label: '<?= htmlspecialchars($defaultFyName) ?>',
                                select(id, name) {
                                    this.val = id;
                                    this.label = name;
                                    this.open = false;
                                }
                            }" @click.outside="open = false">
                                <input type="hidden" name="fiscal_year_id" :value="val">
                                <button type="button" 
                                        @click="open = !open" 
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white flex items-center justify-between focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-colors cursor-pointer">
                                    <span x-text="label" class="truncate font-medium"></span>
                                    <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 flex-shrink-0" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </button>
                                <div x-show="open" 
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="transform opacity-0 scale-95"
                                     x-transition:enter-end="transform opacity-100 scale-100"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="transform opacity-100 scale-100"
                                     x-transition:leave-end="transform opacity-0 scale-95"
                                     class="absolute z-50 mt-1.5 w-full bg-white dark:bg-[#1f222e] rounded-xl shadow-xl border border-slate-200 dark:border-white/10 py-1 max-h-56 overflow-y-auto" 
                                     style="display: none;">
                                    <?php foreach ($fiscalYears as $fy): ?>
                                        <div @click="select('<?= $fy['id'] ?>', 'ปี <?= $fy['year'] ?>')" 
                                             class="px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 hover:text-emerald-700 dark:hover:text-emerald-400 cursor-pointer flex items-center justify-between transition-colors"
                                             :class="{ 'bg-emerald-50/70 dark:bg-emerald-500/20 !text-emerald-700 dark:!text-emerald-400 font-semibold': val == '<?= $fy['id'] ?>' }">
                                            <span>ปี <?= $fy['year'] ?> <?= !empty($fy['is_active']) ? '<span class="text-xs text-emerald-600 dark:text-emerald-400 font-normal ml-1">(ปัจจุบัน)</span>' : '' ?></span>
                                            <svg x-show="val == '<?= $fy['id'] ?>'" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                            </svg>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">ประเภทโครงการ <span class="text-rose-500">*</span></label>
                            <?php 
                                $defaultCatId = '';
                                $defaultCatName = '-- เลือกประเภทโครงการ --';
                                if (!empty($categories)) {
                                    $defaultCatId = (string)$categories[0]['id'];
                                    $defaultCatName = $categories[0]['name'];
                                }
                            ?>
                            <div class="relative" x-data="{
                                open: false,
                                val: '<?= $defaultCatId ?>',
                                label: '<?= htmlspecialchars(addslashes($defaultCatName)) ?>',
                                select(id, name) {
                                    this.val = id;
                                    this.label = name;
                                    this.open = false;
                                }
                            }" @click.outside="open = false">
                                <input type="hidden" name="category_id" :value="val">
                                <button type="button" 
                                        @click="open = !open" 
                                        class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white flex items-center justify-between focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-colors cursor-pointer">
                                    <span x-text="label" :class="{ 'text-slate-400 dark:text-slate-500 font-normal': !val, 'text-slate-900 dark:text-white font-medium': val }" class="truncate"></span>
                                    <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 flex-shrink-0" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </button>
                                <div x-show="open" 
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="transform opacity-0 scale-95"
                                     x-transition:enter-end="transform opacity-100 scale-100"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="transform opacity-100 scale-100"
                                     x-transition:leave-end="transform opacity-0 scale-95"
                                     class="absolute z-50 mt-1.5 w-full bg-white dark:bg-[#1f222e] rounded-xl shadow-xl border border-slate-200 dark:border-white/10 py-1 max-h-56 overflow-y-auto" 
                                     style="display: none;">
                                    <?php foreach ($categories as $cat): ?>
                                        <div @click="select('<?= $cat['id'] ?>', '<?= htmlspecialchars(addslashes($cat['name'])) ?>')" 
                                             class="px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 hover:text-emerald-700 dark:hover:text-emerald-400 cursor-pointer flex items-center justify-between transition-colors"
                                             :class="{ 'bg-emerald-50/70 dark:bg-emerald-500/20 !text-emerald-700 dark:!text-emerald-400 font-semibold': val == '<?= $cat['id'] ?>' }">
                                            <span><?= htmlspecialchars($cat['name']) ?></span>
                                            <svg x-show="val == '<?= $cat['id'] ?>'" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                            </svg>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">คำอธิบายโครงการ</label>
                        <textarea name="description" rows="2" placeholder="ระบุรายละเอียดหรือคำอธิบายของโครงการ..." class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">วัตถุประสงค์โครงการ</label>
                        <textarea name="objective" rows="2" placeholder="ระบุวัตถุประสงค์ของโครงการ..." class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">ผู้รับผิดชอบโครงการ <span class="text-rose-500">*</span></label>
                        <input type="text" 
                               name="responsible_person" 
                               required 
                               placeholder="ระบุชื่อผู้รับผิดชอบโครงการ..." 
                               class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20">
                    </div>

                    <?php
                        $defaultStartDate = date('Y-m-d');
                        $defaultEndDate = date('Y-12-31');
                        if (!empty($defaultFyId)) {
                            foreach ($fiscalYears as $fy) {
                                if ($fy['id'] == $defaultFyId) {
                                    $ceYear = (int)$fy['year'] - 543;
                                    $defaultStartDate = date('Y-m-d');
                                    $defaultEndDate = "{$ceYear}-09-30";
                                    break;
                                }
                            }
                        }
                    ?>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                งบประมาณรวม (บาท) <span class="text-rose-500">*</span>
                            </label>
                            <input type="number" step="0.01" min="0" name="budget" required placeholder="0.00" 
                                   class="w-full px-3.5 py-2 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-[#12141a] text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20">
                        </div>
                        <div>
                            <?php \App\Core\View::component('thai-datepicker', [
                                'name' => 'start_date',
                                'label' => 'วันที่เริ่มต้น',
                                'value' => $defaultStartDate,
                                'required' => true,
                                'placement' => 'auto',
                                'align' => 'left'
                            ]); ?>
                        </div>
                        <div>
                            <?php \App\Core\View::component('thai-datepicker', [
                                'name' => 'end_date',
                                'label' => 'วันที่สิ้นสุด',
                                'value' => $defaultEndDate,
                                'required' => true,
                                'placement' => 'auto',
                                'align' => 'right'
                            ]); ?>
                        </div>
                    </div>

                    <!-- Sticky Modal Footer -->
                    <div class="p-4 sm:px-6 sm:py-3.5 border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-3 flex-shrink-0 bg-slate-50/70 dark:bg-white/[0.02]">
                        <button type="button" @click="createModal = false" class="px-4 py-2 text-sm font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/5 rounded-xl transition-colors cursor-pointer">
                            ยกเลิก
                        </button>
                        <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl transition-colors shadow-sm shadow-emerald-600/30 cursor-pointer">
                            บันทึกโครงการหลัก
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
