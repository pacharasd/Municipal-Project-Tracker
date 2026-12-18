<?php
ob_start();

// Thai Date formatting for footer timestamps
$thaiMonths = [
    1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
    5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
    9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
];
$currentDateThai = date('j') . ' ' . $thaiMonths[(int)date('n')] . ' ' . (date('Y') + 543);

// Calculations for Status Breakdown (AGENTS.md Rule #10.1: 5 Statuses)
$totalMain = max(1, (int)$stats['main_total']);
$mainInProgPct = round(((int)($stats['main_in_progress'] ?? 0) / $totalMain) * 100, 1);
$mainNotStartPct = round(((int)($stats['main_not_started'] ?? 0) / $totalMain) * 100, 1);
$mainCompPct = round(((int)($stats['main_completed'] ?? 0) / $totalMain) * 100, 1);
$mainProbPct = round(((int)($stats['main_has_problem'] ?? 0) / $totalMain) * 100, 1);
$mainCancPct = round(((int)($stats['main_cancelled'] ?? 0) / $totalMain) * 100, 1);

$totalSub = max(1, (int)$stats['sub_total']);
$inProgPct = round(((int)$stats['in_progress'] / $totalSub) * 100, 1);
$notStartPct = round(((int)$stats['not_started'] / $totalSub) * 100, 1);
$compPct = round(((int)$stats['completed'] / $totalSub) * 100, 1);
$probPct = round(((int)$stats['has_problem'] / $totalSub) * 100, 1);
$cancPct = round(((int)($stats['cancelled'] ?? 0) / $totalSub) * 100, 1);

// AGENTS.md Rule #10.3 & 10.4 Data
$topProjects = $stats['top_projects'] ?? [];
$bottomProjects = $stats['bottom_projects'] ?? [];
$categoryData = $stats['category_data'] ?? [];
$gradeDistribution = $stats['grade_distribution'] ?? [];
$gradeMeta = [
    'A+' => ['label' => 'ดีเยี่ยมมาก', 'color' => '#10b981'],
    'A' => ['label' => 'ดีเยี่ยม', 'color' => '#0ea5e9'],
    'B' => ['label' => 'ดี', 'color' => '#6366f1'],
    'C' => ['label' => 'พอใช้', 'color' => '#f59e0b'],
    'D' => ['label' => 'ต้องปรับปรุง', 'color' => '#f43f5e'],
    'ungraded' => ['label' => 'ยังไม่ประเมิน', 'color' => '#94a3b8'],
];


// Calculations for Progress Tiers
$tierOver75 = 0;
$tier50to75 = 0;
$tier25to50 = 0;
$tierUnder25 = 0;
$tierNotStarted = 0;

$subCount = max(1, count($subProjects));
foreach ($subProjects as $sp) {
    $prog = (float)($sp['progress'] ?? 0);
    $st = $sp['status'] ?? 'not_started';
    if ($st === 'not_started' || $prog <= 0) {
        $tierNotStarted++;
    } elseif ($prog >= 75) {
        $tierOver75++;
    } elseif ($prog >= 50) {
        $tier50to75++;
    } elseif ($prog >= 25) {
        $tier25to50++;
    } else {
        $tierUnder25++;
    }
}

$tierOver75Pct = round(($tierOver75 / $subCount) * 100, 1);
$tier50to75Pct = round(($tier50to75 / $subCount) * 100, 1);
$tier25to50Pct = round(($tier25to50 / $subCount) * 100, 1);
$tierUnder25Pct = round(($tierUnder25 / $subCount) * 100, 1);
$tierNotStartedPct = round(($tierNotStarted / $subCount) * 100, 1);

// Fiscal Year Label Resolution for Custom Dropdown
$currentSelectedLabel = 'ทุกปีงบประมาณ';
$currentSelectedIsActive = false;
if (isset($selectedYearId) && $selectedYearId !== 'all') {
    foreach ($fiscalYears as $fy) {
        if ((string)$fy['id'] === (string)$selectedYearId) {
            $currentSelectedLabel = 'ปี ' . $fy['year'];
            $currentSelectedIsActive = !empty($fy['is_active']);
            break;
        }
    }
}
?>

<div class="space-y-5 sm:space-y-6 w-full max-w-full min-w-0">

    <?php /* 1. Header Section (Title & Fiscal Year Selector) */ ?>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 w-full max-w-full">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold font-heading text-slate-900 dark:text-white tracking-tight">Dashboard</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">ภาพรวมโครงการที่ได้รับการสนับสนุนโดยเงินกองทุนหลักประกันสุขภาพเทศบาล</p>
        </div>

        <?php /* Fiscal Year Custom Dropdown (Right) */ ?>
        <div class="relative w-full sm:w-auto shrink-0" 
             x-data="fiscalYearDropdown" 
             @click.outside="close()" 
             @keydown.escape.window="close()">
            
            <?php /* Trigger Button */ ?>
            <button type="button" 
                    id="fiscal-year-selector-btn"
                    @click="toggle()" 
                    class="w-full sm:w-auto flex items-center justify-between sm:justify-start gap-2.5 px-3.5 py-2 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:border-emerald-400/60 dark:hover:border-emerald-500/40 hover:shadow transition-all cursor-pointer text-left">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-7 h-7 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="calendar" class="w-4 h-4"></i>
                    </div>
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 whitespace-nowrap">ปีงบประมาณ:</span>
                    <div class="flex items-center gap-1.5 truncate">
                        <span class="text-xs font-bold text-slate-900 dark:text-white font-heading truncate"><?= htmlspecialchars($currentSelectedLabel) ?></span>
                        <?php if ($currentSelectedIsActive): ?>
                            <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded-full bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 whitespace-nowrap shrink-0">ปัจจุบัน</span>
                        <?php endif; ?>
                    </div>
                </div>
                <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200 shrink-0 ml-1" :class="{ 'rotate-180': open }"></i>
            </button>

            <?php /* Custom Dropdown Menu Panel */ ?>
            <div x-show="open" 
                 x-cloak 
                 style="display: none;"
                 x-transition:enter="transition ease-out duration-100"
                 x-transition:enter-start="transform opacity-0 scale-95"
                 x-transition:enter-end="transform opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-75"
                 x-transition:leave-start="transform opacity-100 scale-100"
                 x-transition:leave-end="transform opacity-0 scale-95"
                 class="absolute right-0 mt-2 w-full sm:w-64 bg-white dark:bg-[#181a20] rounded-2xl shadow-xl dark:shadow-2xl border border-slate-200 dark:border-white/10 p-1.5 z-50 text-left">
                
                <div class="px-3 py-1.5 text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider font-heading border-b border-slate-100 dark:border-white/[0.06] mb-1 flex items-center justify-between">
                    <span>เลือกปีงบประมาณ</span>
                    <span class="text-[9px] text-emerald-600 dark:text-emerald-400 font-medium">ถึงปีล่าสุด</span>
                </div>

                <div class="space-y-0.5 max-h-60 overflow-y-auto">
                    <?php /* Option: ทุกปีงบประมาณ */ ?>
                    <?php $isAllSelected = (isset($selectedYearId) && $selectedYearId === 'all'); ?>
                    <a href="<?= \App\Core\Router::url('/dashboard') ?>?fiscal_year_id=all"
                       @click="open = false"
                       class="w-full text-left px-3 py-2 rounded-xl text-xs flex items-center justify-between transition cursor-pointer hover:bg-slate-100 dark:hover:bg-white/5 <?= $isAllSelected ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold border border-emerald-500/20' : 'text-slate-700 dark:text-slate-200 font-medium' ?>">
                        <div class="flex items-center gap-2">
                            <i data-lucide="layers" class="w-3.5 h-3.5 <?= $isAllSelected ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' ?>"></i>
                            <span>ทุกปีงบประมาณ</span>
                        </div>
                        <?php if ($isAllSelected): ?>
                            <i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                        <?php endif; ?>
                    </a>

                    <?php /* Options: รายการปีงบประมาณ (แสดงถึงปีงบประมาณปัจจุบันลงไป) */ ?>
                    <?php if (!empty($fiscalYears)): ?>
                        <?php foreach ($fiscalYears as $fy): ?>
                            <?php 
                                $isYearSelected = (isset($selectedYearId) && (string)$selectedYearId === (string)$fy['id']);
                            ?>
                            <a href="<?= \App\Core\Router::url('/dashboard') ?>?fiscal_year_id=<?= $fy['id'] ?>" 
                               @click="open = false"
                               class="w-full text-left px-3 py-2 rounded-xl text-xs flex items-center justify-between transition cursor-pointer hover:bg-slate-100 dark:hover:bg-white/5 <?= $isYearSelected ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold border border-emerald-500/20' : 'text-slate-700 dark:text-slate-200 font-medium' ?>">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono">ปี <?= htmlspecialchars((string)$fy['year']) ?></span>
                                    <?php if (!empty($fy['is_active'])): ?>
                                        <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded-full bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30">ปัจจุบัน</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isYearSelected): ?>
                                    <i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($suggestedYear)): ?>
        <?php /* Alert Banner: แนะนำให้สลับไปยังปีงบประมาณที่มีข้อมูลโครงการ */ ?>
        <div class="p-3.5 sm:p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs sm:text-sm">
            <div class="flex items-center gap-2.5 text-amber-900 dark:text-amber-200 min-w-0">
                <div class="w-8 h-8 rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                    <i data-lucide="info" class="w-4 h-4"></i>
                </div>
                <div class="truncate">
                    <span class="font-bold">ปีงบประมาณ <?= htmlspecialchars($currentSelectedLabel) ?> ยังไม่มีข้อมูลโครงการ</span>
                    <span class="text-amber-800/80 dark:text-amber-300/80 text-xs block sm:inline sm:ml-1">พบข้อมูลโครงการที่กำลังติดตามอยู่ในปีงบประมาณ <?= htmlspecialchars((string)$suggestedYear['year']) ?></span>
                </div>
            </div>
            <a href="<?= \App\Core\Router::url('/dashboard') ?>?fiscal_year_id=<?= $suggestedYear['id'] ?>" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs shadow-sm transition shrink-0 cursor-pointer">
                <span>สลับไปดูปี <?= htmlspecialchars((string)$suggestedYear['year']) ?></span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>
    <?php endif; ?>

    <?php /* 2. 5 Primary KPI Metric Cards (Single Clean Row / 2-Col Grid on Mobile) */ ?>
    <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-2.5 sm:gap-4 w-full max-w-full">
        <?php /* 1. โครงการหลักทั้งหมด (Full width on mobile) */ ?>
        <div class="col-span-2 sm:col-span-1 group relative p-3 sm:p-4 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md hover:border-blue-400/60 dark:hover:border-blue-500/40 transition-all overflow-hidden flex flex-col justify-between">
            <div class="absolute top-0 left-0 right-0 h-1 bg-blue-500"></div>
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 font-heading truncate">โครงการหลักทั้งหมด</span>
                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl bg-blue-50 dark:bg-blue-500/15 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0">
                    <i data-lucide="folder-kanban" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="my-1.5 sm:my-2">
                <div class="text-2xl sm:text-3xl font-black text-blue-600 dark:text-blue-400 font-heading tracking-tight leading-tight">
                    <?= number_format($stats['main_total']) ?>
                </div>
                <div class="text-[10px] sm:text-[10.5px] text-slate-400 mt-0.5 truncate">โครงการหลักในระบบ</div>
            </div>
            <div class="pt-2 border-t border-slate-100 dark:border-white/[0.06] text-[10px] sm:text-[10.5px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>กิจกรรมหลัก</span>
                <span class="font-bold text-slate-800 dark:text-slate-200 font-mono"><?= number_format($stats['sub_total']) ?></span>
            </div>
        </div>

        <?php /* 2. งบประมาณทั้งหมด */ ?>
        <?php $cBudget = \App\Core\Helper::formatMillionCompact((float)($stats['total_budget'] ?? 0)); ?>
        <div class="group relative p-3 sm:p-4 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md hover:border-indigo-400/60 dark:hover:border-indigo-500/40 transition-all overflow-hidden flex flex-col justify-between">
            <div class="absolute top-0 left-0 right-0 h-1 bg-indigo-500"></div>
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 font-heading truncate">งบประมาณทั้งหมด</span>
                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <i data-lucide="coins" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="my-1.5 sm:my-2">
                <div class="text-base sm:text-xl lg:text-2xl font-black text-slate-900 dark:text-white font-heading tracking-tight leading-tight truncate" title="<?= number_format((float)$stats['total_budget'], 2) ?> บาท">
                    <?= $cBudget['short'] ?>
                </div>
                <div class="text-[10px] sm:text-[10.5px] text-slate-400 dark:text-slate-500 mt-0.5 font-mono truncate" title="จำนวนเงินเต็ม">
                    <?= $cBudget['full'] ?>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 dark:border-white/[0.06] text-[10px] sm:text-[10.5px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>กรอบงบ</span>
                <span class="font-semibold text-indigo-600 dark:text-indigo-400 font-mono">100%</span>
            </div>
        </div>

        <?php /* 3. งบประมาณที่เบิกจ่าย */ ?>
        <?php $cDisbursed = \App\Core\Helper::formatMillionCompact((float)($stats['total_disbursed'] ?? 0)); ?>
        <div class="group relative p-3 sm:p-4 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md hover:border-emerald-400/60 dark:hover:border-emerald-500/40 transition-all overflow-hidden flex flex-col justify-between">
            <div class="absolute top-0 left-0 right-0 h-1 bg-emerald-500"></div>
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 font-heading truncate">งบที่เบิกจ่าย</span>
                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                    <i data-lucide="wallet" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="my-1.5 sm:my-2">
                <div class="text-base sm:text-xl lg:text-2xl font-black text-emerald-600 dark:text-emerald-400 font-heading tracking-tight leading-tight truncate" title="<?= number_format((float)$stats['total_disbursed'], 2) ?> บาท">
                    <?= $cDisbursed['short'] ?>
                </div>
                <div class="text-[10px] sm:text-[10.5px] text-slate-400 dark:text-slate-500 mt-0.5 font-mono truncate" title="จำนวนเงินเต็ม">
                    <?= $cDisbursed['full'] ?>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 dark:border-white/[0.06] text-[10px] sm:text-[10.5px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>เบิกจ่ายแล้ว</span>
                <span class="font-bold text-emerald-600 dark:text-emerald-400 font-mono"><?= number_format((float)$stats['disbursement_pct'], 1) ?>%</span>
            </div>
        </div>

        <?php /* 4. งบประมาณคงเหลือ */ ?>
        <?php $cRemaining = \App\Core\Helper::formatMillionCompact((float)($stats['total_remaining'] ?? 0)); ?>
        <div class="group relative p-3 sm:p-4 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md hover:border-sky-400/60 dark:hover:border-sky-500/40 transition-all overflow-hidden flex flex-col justify-between">
            <div class="absolute top-0 left-0 right-0 h-1 bg-sky-500"></div>
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 font-heading truncate">งบคงเหลือ</span>
                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                    <i data-lucide="piggy-bank" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="my-1.5 sm:my-2">
                <div class="text-base sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 font-heading tracking-tight leading-tight truncate" title="<?= number_format((float)$stats['total_remaining'], 2) ?> บาท">
                    <?= $cRemaining['short'] ?>
                </div>
                <div class="text-[10px] sm:text-[10.5px] text-slate-400 dark:text-slate-500 mt-0.5 font-mono truncate" title="จำนวนเงินเต็ม">
                    <?= $cRemaining['full'] ?>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 dark:border-white/[0.06] text-[10px] sm:text-[10.5px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>คงเหลือ</span>
                <span class="font-semibold text-sky-600 dark:text-sky-400 font-mono"><?= number_format(max(0, 100 - (float)$stats['disbursement_pct']), 1) ?>%</span>
            </div>
        </div>

        <?php /* 5. เปอร์เซ็นต์ความสำเร็จเฉลี่ย */ ?>
        <div class="group relative p-3 sm:p-4 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md hover:border-purple-400/60 dark:hover:border-purple-500/40 transition-all overflow-hidden flex flex-col justify-between">
            <div class="absolute top-0 left-0 right-0 h-1 bg-purple-500"></div>
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 font-heading truncate">ความสำเร็จเฉลี่ย</span>
                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl bg-purple-50 dark:bg-purple-500/15 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                    <i data-lucide="target" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="my-1.5 sm:my-2">
                <div class="text-base sm:text-xl lg:text-2xl font-black text-purple-600 dark:text-purple-400 font-heading tracking-tight leading-tight">
                    <?= number_format((float)($stats['avg_progress'] ?? 0), 1) ?>%
                </div>
                <div class="w-full bg-slate-100 dark:bg-white/10 h-1.5 rounded-full overflow-hidden mt-1.5">
                    <div class="bg-purple-500 h-full rounded-full" style="width: <?= min(100, max(0, (float)($stats['avg_progress'] ?? 0))) ?>%"></div>
                </div>
            </div>
            <div class="pt-2 border-t border-slate-100 dark:border-white/[0.06] text-[10px] sm:text-[10.5px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>ภาพรวม</span>
                <span class="font-semibold text-purple-600 dark:text-purple-400">เฉลี่ยทุกโครงการ</span>
            </div>
        </div>
    </div>

    <?php /* 3. Dashboard Charts: status and grade first, then budget, progress, and categories */ ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 w-full max-w-full">

        <?php /* กราฟที่ 1: จำนวนโครงการตามสถานะ (Rule #10.1: 5 Statuses - Full-Width Executive Row) */ ?>
        <?php
        $statusBaseParams = [];
        if (isset($selectedYearId) && $selectedYearId !== 'all' && $selectedYearId !== '') {
            $statusBaseParams['fiscal_year_id'] = (string)$selectedYearId;
        } else {
            $statusBaseParams['fiscal_year_id'] = 'all'; // projects page defaults to the current year
        }
        $statusKeys = ['not_started', 'in_progress', 'completed', 'has_problem', 'cancelled'];
        $statusLinks = [];
        foreach ($statusKeys as $stKey) {
            $statusLinks[$stKey] = \App\Core\Router::url('/projects') . '?' . http_build_query(array_merge($statusBaseParams, ['status' => $stKey]));
        }
        ?>
        <script nonce="<?= \App\Core\SecurityHeaders::nonce() ?>">
(function () {
    // Alpine CSP build: components with methods/getters must be registered, not written inline in x-data
    function register() { Alpine.data('statusModeToggle', function () { return {
                 statusMode: 'main',
                 switchMode(mode) {
                     this.statusMode = mode;
                     if (window.updateStatusDonutMode) {
                         window.updateStatusDonutMode(mode);
                     }
                 }
             }; }); }
    if (window.Alpine) { register(); } else { document.addEventListener('alpine:init', register); }
})();
</script>
        <div class="lg:col-span-2 p-5 sm:p-8 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between w-full max-w-full min-w-0 overflow-hidden"
             x-data="statusModeToggle">
            <div>
                <?php /* Title Header & View Mode Switcher */ ?>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 mb-5 border-b border-slate-100 dark:border-white/[0.06] gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0">
                            <i data-lucide="pie-chart" class="w-5 h-5"></i>
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white font-heading truncate">จำนวนโครงการตามสถานะ</h2>
                            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 truncate">5 สถานะตามเกณฑ์มาตรฐานเทศบาล</p>
                        </div>
                    </div>
                    <?php /* Interactive Toggle: โครงการหลัก vs กิจกรรมหลัก */ ?>
                    <div class="flex items-center p-1 rounded-xl bg-slate-100 dark:bg-white/5 border border-slate-200/60 dark:border-white/10 shrink-0 self-start sm:self-auto select-none">
                        <button type="button" 
                                @click="switchMode('main')" 
                                class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold transition-all cursor-pointer flex items-center gap-2"
                                :class="statusMode === 'main' ? 'bg-white dark:bg-[#1f222e] text-blue-600 dark:text-blue-400 shadow-xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'">
                            <span>โครงการหลัก</span>
                            <span class="px-1.5 py-0.5 rounded-md text-[11px] font-mono font-bold"
                                  :class="statusMode === 'main' ? 'bg-blue-50 dark:bg-blue-500/20 text-blue-600 dark:text-blue-400' : 'bg-slate-200/60 dark:bg-white/10 text-slate-500 dark:text-slate-400'"><?= $stats['main_total'] ?></span>
                        </button>
                        <button type="button" 
                                @click="switchMode('sub')" 
                                class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold transition-all cursor-pointer flex items-center gap-2"
                                :class="statusMode === 'sub' ? 'bg-white dark:bg-[#1f222e] text-blue-600 dark:text-blue-400 shadow-xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'">
                            <span>กิจกรรมหลัก</span>
                            <span class="px-1.5 py-0.5 rounded-md text-[11px] font-mono font-bold"
                                  :class="statusMode === 'sub' ? 'bg-blue-50 dark:bg-blue-500/20 text-blue-600 dark:text-blue-400' : 'bg-slate-200/60 dark:bg-white/10 text-slate-500 dark:text-slate-400'"><?= $stats['sub_total'] ?></span>
                        </button>
                    </div>
                </div>

                <?php /* Donut Chart & 5-Item Legend */ ?>
                <div class="grid grid-cols-1 xl:grid-cols-12 items-center gap-8 xl:gap-10 py-4 w-full max-w-6xl mx-auto">
                    <?php /* Donut Canvas with Center Text (6 cols) */ ?>
                    <div class="xl:col-span-6 flex justify-center items-center min-w-0">
                        <div class="w-64 sm:w-80 xl:w-96 2xl:w-[26rem] relative max-w-full aspect-square mx-auto flex items-center justify-center touch-pan-y" style="touch-action: pan-y;">
                            <canvas id="statusDonutChart"
                                    style="touch-action: pan-y;"
                                    role="img"
                                    aria-label="จำนวนโครงการตามสถานะ 5 กลุ่ม คลิกที่ชิ้นกราฟหรือรายการด้านขวาเพื่อดูรายละเอียด"
                                    data-status-links='<?= htmlspecialchars(json_encode($statusLinks, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                                    data-main-not-started="<?= (int)($stats['main_not_started'] ?? 0) ?>"
                                    data-main-in-progress="<?= (int)($stats['main_in_progress'] ?? 0) ?>"
                                    data-main-completed="<?= (int)($stats['main_completed'] ?? 0) ?>"
                                    data-main-has-problem="<?= (int)($stats['main_has_problem'] ?? 0) ?>"
                                    data-main-cancelled="<?= (int)($stats['main_cancelled'] ?? 0) ?>"
                                    data-main-total="<?= (int)$stats['main_total'] ?>"
                                    data-sub-not-started="<?= (int)$stats['not_started'] ?>"
                                    data-sub-in-progress="<?= (int)$stats['in_progress'] ?>"
                                    data-sub-completed="<?= (int)$stats['completed'] ?>"
                                    data-sub-has-problem="<?= (int)$stats['has_problem'] ?>"
                                    data-sub-cancelled="<?= (int)($stats['cancelled'] ?? 0) ?>"
                                    data-sub-total="<?= (int)$stats['sub_total'] ?>"></canvas>
                            <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none text-center select-none">
                                <span class="text-xs sm:text-sm font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider font-sans">รวมทั้งหมด</span>
                                <span class="text-5xl sm:text-6xl 2xl:text-7xl font-black text-slate-900 dark:text-white font-heading tracking-tight my-2 leading-none"
                                      x-text="statusMode === 'main' ? '<?= $stats['main_total'] ?>' : '<?= $stats['sub_total'] ?>'"><?= $stats['main_total'] ?></span>
                                <span class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-semibold"
                                      x-text="statusMode === 'main' ? 'โครงการหลัก' : 'กิจกรรมหลัก'">โครงการหลัก</span>
                            </div>
                        </div>
                    </div>

                    <?php /* 5-Item Legend (6 cols) */ ?>
                    <div class="xl:col-span-6 grid gap-2.5 text-sm sm:text-base min-w-0" aria-label="จำนวนโครงการแยกตามสถานะ">
                        <?php /* 1. ยังไม่เริ่ม (Modern Tech Indigo) */ ?>
                        <a href="<?= htmlspecialchars($statusLinks['not_started'], ENT_QUOTES, 'UTF-8') ?>"
                           class="px-3 sm:px-4 py-3 sm:py-3.5 rounded-xl bg-slate-50/90 dark:bg-[#12141c] border border-slate-200/80 dark:border-white/[0.08] hover:bg-white dark:hover:bg-[#1a1d28] hover:border-indigo-400/70 dark:hover:border-indigo-500/40 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 flex items-center justify-between gap-3 transition-all group cursor-pointer">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-4 h-4 rounded-full bg-[#6366f1] shrink-0 shadow-[0_0_8px_rgba(99,102,241,0.5)] group-hover:scale-110 transition-transform"></span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors truncate">ยังไม่เริ่ม</span>
                            </div>
                            <div class="flex items-center gap-2.5 sm:gap-3 shrink-0 font-mono">
                                <span class="font-black text-slate-900 dark:text-white"
                                      x-text="statusMode === 'main' ? '<?= (int)($stats['main_not_started'] ?? 0) ?>' : '<?= (int)$stats['not_started'] ?>'"><?= (int)($stats['main_not_started'] ?? 0) ?></span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold font-mono bg-indigo-500/10 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 min-w-[3.25rem] text-center"
                                      x-text="statusMode === 'main' ? '<?= $mainNotStartPct ?>%' : '<?= $notStartPct ?>%'"><?= $mainNotStartPct ?>%</span>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 group-hover:translate-x-0.5 transition-all shrink-0"></i>
                            </div>
                        </a>

                        <?php /* 2. กำลังดำเนินการ (Electric Sky Blue) */ ?>
                        <a href="<?= htmlspecialchars($statusLinks['in_progress'], ENT_QUOTES, 'UTF-8') ?>"
                           class="px-3 sm:px-4 py-3 sm:py-3.5 rounded-xl bg-slate-50/90 dark:bg-[#12141c] border border-slate-200/80 dark:border-white/[0.08] hover:bg-white dark:hover:bg-[#1a1d28] hover:border-sky-400/70 dark:hover:border-sky-500/40 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 flex items-center justify-between gap-3 transition-all group cursor-pointer">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-4 h-4 rounded-full bg-[#0ea5e9] shrink-0 shadow-[0_0_8px_rgba(14,165,233,0.5)] group-hover:scale-110 transition-transform"></span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors truncate">กำลังดำเนินการ</span>
                            </div>
                            <div class="flex items-center gap-2.5 sm:gap-3 shrink-0 font-mono">
                                <span class="font-black text-slate-900 dark:text-white"
                                      x-text="statusMode === 'main' ? '<?= (int)($stats['main_in_progress'] ?? 0) ?>' : '<?= (int)$stats['in_progress'] ?>'"><?= (int)($stats['main_in_progress'] ?? 0) ?></span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold font-mono bg-sky-500/10 dark:bg-sky-500/20 text-sky-700 dark:text-sky-300 border border-sky-500/30 min-w-[3.25rem] text-center"
                                      x-text="statusMode === 'main' ? '<?= $mainInProgPct ?>%' : '<?= $inProgPct ?>%'"><?= $mainInProgPct ?>%</span>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-sky-600 dark:group-hover:text-sky-400 group-hover:translate-x-0.5 transition-all shrink-0"></i>
                            </div>
                        </a>

                        <?php /* 3. เสร็จสิ้น (Luminous Jade Mint) */ ?>
                        <a href="<?= htmlspecialchars($statusLinks['completed'], ENT_QUOTES, 'UTF-8') ?>"
                           class="px-3 sm:px-4 py-3 sm:py-3.5 rounded-xl bg-slate-50/90 dark:bg-[#12141c] border border-slate-200/80 dark:border-white/[0.08] hover:bg-white dark:hover:bg-[#1a1d28] hover:border-emerald-400/70 dark:hover:border-emerald-500/40 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 flex items-center justify-between gap-3 transition-all group cursor-pointer">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-4 h-4 rounded-full bg-[#10b981] shrink-0 shadow-[0_0_8px_rgba(16,185,129,0.5)] group-hover:scale-110 transition-transform"></span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors truncate">เสร็จสิ้น</span>
                            </div>
                            <div class="flex items-center gap-2.5 sm:gap-3 shrink-0 font-mono">
                                <span class="font-black text-slate-900 dark:text-white"
                                      x-text="statusMode === 'main' ? '<?= (int)($stats['main_completed'] ?? 0) ?>' : '<?= (int)$stats['completed'] ?>'"><?= (int)($stats['main_completed'] ?? 0) ?></span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold font-mono bg-emerald-500/10 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 min-w-[3.25rem] text-center"
                                      x-text="statusMode === 'main' ? '<?= $mainCompPct ?>%' : '<?= $compPct ?>%'"><?= $mainCompPct ?>%</span>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-emerald-600 dark:group-hover:text-emerald-400 group-hover:translate-x-0.5 transition-all shrink-0"></i>
                            </div>
                        </a>

                        <?php /* 4. มีปัญหา (Radiant Coral Crimson) */ ?>
                        <a href="<?= htmlspecialchars($statusLinks['has_problem'], ENT_QUOTES, 'UTF-8') ?>"
                           class="px-3 sm:px-4 py-3 sm:py-3.5 rounded-xl bg-slate-50/90 dark:bg-[#12141c] border border-slate-200/80 dark:border-white/[0.08] hover:bg-white dark:hover:bg-[#1a1d28] hover:border-rose-400/70 dark:hover:border-rose-500/40 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 flex items-center justify-between gap-3 transition-all group cursor-pointer">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-4 h-4 rounded-full bg-[#f43f5e] shrink-0 shadow-[0_0_8px_rgba(244,63,94,0.5)] group-hover:scale-110 transition-transform"></span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 group-hover:text-rose-600 dark:group-hover:text-rose-400 transition-colors truncate">มีปัญหา/ล่าช้า</span>
                            </div>
                            <div class="flex items-center gap-2.5 sm:gap-3 shrink-0 font-mono">
                                <span class="font-black text-slate-900 dark:text-white"
                                      x-text="statusMode === 'main' ? '<?= (int)($stats['main_has_problem'] ?? 0) ?>' : '<?= (int)$stats['has_problem'] ?>'"><?= (int)($stats['main_has_problem'] ?? 0) ?></span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold font-mono bg-rose-500/10 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-500/30 min-w-[3.25rem] text-center"
                                      x-text="statusMode === 'main' ? '<?= $mainProbPct ?>%' : '<?= $probPct ?>%'"><?= $mainProbPct ?>%</span>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-rose-600 dark:group-hover:text-rose-400 group-hover:translate-x-0.5 transition-all shrink-0"></i>
                            </div>
                        </a>

                        <?php /* 5. ยกเลิก (Deep Graphite Slate) */ ?>
                        <a href="<?= htmlspecialchars($statusLinks['cancelled'], ENT_QUOTES, 'UTF-8') ?>"
                           class="px-3 sm:px-4 py-3 sm:py-3.5 rounded-xl bg-slate-50/90 dark:bg-[#12141c] border border-slate-200/80 dark:border-white/[0.08] hover:bg-white dark:hover:bg-[#1a1d28] hover:border-slate-400/70 dark:hover:border-slate-500/40 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 flex items-center justify-between gap-3 transition-all group cursor-pointer">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-4 h-4 rounded-full bg-[#64748b] shrink-0 shadow-[0_0_8px_rgba(100,116,139,0.3)] group-hover:scale-110 transition-transform"></span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 group-hover:text-slate-600 dark:group-hover:text-slate-300 transition-colors truncate">ยกเลิก</span>
                            </div>
                            <div class="flex items-center gap-2.5 sm:gap-3 shrink-0 font-mono">
                                <span class="font-black text-slate-900 dark:text-white"
                                      x-text="statusMode === 'main' ? '<?= (int)($stats['main_cancelled'] ?? 0) ?>' : '<?= (int)($stats['cancelled'] ?? 0) ?>'"><?= (int)($stats['main_cancelled'] ?? 0) ?></span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold font-mono bg-slate-500/10 dark:bg-slate-500/20 text-slate-700 dark:text-slate-300 border border-slate-500/30 min-w-[3.25rem] text-center"
                                      x-text="statusMode === 'main' ? '<?= $mainCancPct ?>%' : '<?= $cancPct ?>%'"><?= $mainCancPct ?>%</span>
                                <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-slate-600 dark:group-hover:text-slate-300 group-hover:translate-x-0.5 transition-all shrink-0"></i>
                            </div>
                        </a>
                    </div>
                </div>
            </div>

            <?php /* Footer Timestamp */ ?>
            <div class="pt-3 mt-4 border-t border-slate-100 dark:border-white/[0.06] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
                <span>Rule #10.1: สถานะ 5 กลุ่ม</span>
                <span>ข้อมูล ณ วันที่ <?= $currentDateThai ?></span>
            </div>
        </div>

        <?php /* สัดส่วนเกรดของโครงการหลัก (รวมโครงการที่ยังไม่ประเมิน - Full-Width Executive Row) */ ?>
        <div class="lg:col-span-2 p-5 sm:p-8 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between w-full max-w-full min-w-0 overflow-hidden">
            <div>
                <div class="flex items-center gap-3 pb-4 mb-5 border-b border-slate-100 dark:border-white/[0.06]">
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="award" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <h2 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white font-heading">เกรดโครงการหลัก</h2>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">สัดส่วนจำนวนโครงการตามผลประเมิน</p>
                    </div>
                </div>

                <?php
                $gradeBaseParams = [];
                if (isset($selectedYearId) && $selectedYearId !== 'all' && $selectedYearId !== '') {
                    $gradeBaseParams['fiscal_year_id'] = (string)$selectedYearId;
                } else {
                    $gradeBaseParams['fiscal_year_id'] = 'all';
                }
                $gradeLinks = [];
                foreach (array_keys($gradeMeta) as $gKey) {
                    $gradeLinks[$gKey] = \App\Core\Router::url('/projects') . '?' . http_build_query(array_merge($gradeBaseParams, ['evaluation' => $gKey]));
                }
                ?>
                <div class="grid grid-cols-1 xl:grid-cols-12 items-center gap-8 xl:gap-10 py-4 w-full max-w-6xl mx-auto">
                    <div class="xl:col-span-6 flex justify-center items-center min-w-0">
                        <div class="w-64 sm:w-80 xl:w-96 2xl:w-[26rem] relative max-w-full aspect-square mx-auto flex items-center justify-center touch-pan-y" style="touch-action: pan-y;">
                            <canvas id="gradeDonutChart"
                                    data-grade-distribution='<?= htmlspecialchars(json_encode($gradeDistribution, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                                    data-grade-meta='<?= htmlspecialchars(json_encode($gradeMeta, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                                    data-grade-links='<?= htmlspecialchars(json_encode($gradeLinks, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                                    role="img"
                                    aria-label="สัดส่วนเกรดของโครงการหลัก คลิกที่ชิ้นกราฟหรือรายการด้านขวาเพื่อดูรายละเอียดโครงการในแต่ละเกรด"
                                    style="touch-action: pan-y;"></canvas>
                            <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none text-center select-none">
                                <span class="text-xs sm:text-sm font-bold text-slate-500 dark:text-slate-400">โครงการหลักทั้งหมด</span>
                                <span class="text-5xl sm:text-6xl 2xl:text-7xl font-black text-slate-900 dark:text-white font-heading tracking-tight my-2 leading-none"><?= number_format((int)$stats['main_total']) ?></span>
                                <?php if ((int)$stats['main_total'] === 0): ?>
                                    <span class="text-sm text-slate-500 dark:text-slate-400">ไม่มีข้อมูลโครงการ</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-6 grid gap-2.5 text-sm sm:text-base min-w-0" aria-label="จำนวนโครงการหลักแยกตามเกรด">
                        <?php foreach ($gradeMeta as $gradeKey => $meta): ?>
                            <?php
                            $gradeCount = (int)($gradeDistribution[$gradeKey] ?? 0);
                            $gradePct = (int)$stats['main_total'] > 0 ? round($gradeCount / (int)$stats['main_total'] * 100, 1) : 0.0;
                            $gradeDisplayLabel = $gradeKey === 'ungraded' ? $meta['label'] : 'เกรด ' . $gradeKey . ' · ' . $meta['label'];
                            $gradeHref = $gradeLinks[$gradeKey];
                            ?>
                            <a href="<?= htmlspecialchars($gradeHref, ENT_QUOTES, 'UTF-8') ?>"
                               aria-label="ดูรายละเอียดโครงการหลัก <?= htmlspecialchars($gradeDisplayLabel, ENT_QUOTES, 'UTF-8') ?> จำนวน <?= number_format($gradeCount) ?> โครงการ (<?= number_format($gradePct, 1) ?>%)"
                               class="group flex items-center justify-between gap-3 rounded-xl bg-slate-50/90 dark:bg-[#12141c] border border-slate-200/80 dark:border-white/[0.08] hover:bg-white dark:hover:bg-[#1a1d28] hover:border-emerald-400/70 dark:hover:border-emerald-500/40 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 px-3 sm:px-4 py-3 sm:py-3.5 transition-all cursor-pointer">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="w-4 h-4 rounded-full shrink-0 ring-2 ring-transparent group-hover:scale-110 transition-transform" style="background-color: <?= $meta['color'] ?>;"></span>
                                    <span class="font-semibold text-slate-800 dark:text-slate-200 group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors truncate"><?= htmlspecialchars($gradeDisplayLabel) ?></span>
                                </div>
                                <div class="flex items-center gap-2.5 sm:gap-3 shrink-0 font-mono">
                                    <span class="font-extrabold text-slate-900 dark:text-white"><?= number_format($gradeCount) ?></span>
                                    <span class="text-slate-600 dark:text-slate-400 w-14 text-right"><?= number_format($gradePct, 1) ?>%</span>
                                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-emerald-600 dark:group-hover:text-emerald-400 group-hover:translate-x-0.5 transition-all shrink-0"></i>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="pt-3 mt-4 border-t border-slate-100 dark:border-white/[0.06] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
                <span>โครงการหลัก 1 โครงการนับ 1 ครั้ง</span>
                <span>ข้อมูล ณ วันที่ <?= $currentDateThai ?></span>
            </div>
        </div>

        <?php /* กราฟที่ 2: งบประมาณ (Rule #10.2: Budget Comparison Chart) */ ?>
        <div class="p-4 sm:p-6 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between w-full max-w-full min-w-0 overflow-hidden">
            <div>
                <?php /* Title Header */ ?>
                <div class="flex items-center justify-between pb-3 mb-2 border-b border-slate-100 dark:border-white/[0.06]">
                    <div class="flex items-center gap-2 min-w-0">
                        <div class="w-7 h-7 rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                            <i data-lucide="wallet" class="w-4 h-4"></i>
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-slate-900 dark:text-white font-heading truncate">งบประมาณและการเบิกจ่าย</h2>
                            <p class="text-[11px] text-slate-400 truncate">งบประมาณทั้งหมด เทียบกับ ยอดเบิกจ่ายและคงเหลือ</p>
                        </div>
                    </div>
                    <span class="text-[11px] font-mono font-semibold px-2.5 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20 shrink-0">
                        เบิกจ่ายสะสม <?= number_format((float)$stats['disbursement_pct'], 1) ?>%
                    </span>
                </div>

                <?php /* Budget Bar Chart Canvas */ ?>
                <div class="h-56 sm:h-64 relative w-full max-w-full pt-1 touch-pan-y" style="touch-action: pan-y;">
                    <canvas id="budgetComparisonChart" 
                            data-total-budget="<?= (float)($stats['total_budget'] ?? 0) ?>"
                            data-total-disbursed="<?= (float)($stats['total_disbursed'] ?? 0) ?>"
                            data-total-remaining="<?= max(0, (float)($stats['total_remaining'] ?? 0)) ?>"
                            class="w-full h-full block"
                            style="touch-action: pan-y;"></canvas>
                </div>

                <?php /* Bottom Quick Stats Strip */ ?>
                <div class="grid grid-cols-3 gap-2 mt-3 pt-3 border-t border-slate-100 dark:border-white/[0.06] text-center">
                    <div class="p-1.5 rounded-xl bg-slate-50 dark:bg-white/[0.03]">
                        <span class="text-[10px] text-slate-400 block mb-0.5">งบรวม</span>
                        <?= \App\Core\Helper::moneyDisplay((float)$stats['total_budget'], 'table', 'center', 'text-slate-800 dark:text-slate-200') ?>
                    </div>
                    <div class="p-1.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-500/10">
                        <span class="text-[10px] text-emerald-600 dark:text-emerald-400 block mb-0.5">เบิกจ่าย</span>
                        <?= \App\Core\Helper::moneyDisplay((float)$stats['total_disbursed'], 'table', 'center', 'text-emerald-700 dark:text-emerald-300') ?>
                    </div>
                    <div class="p-1.5 rounded-xl bg-sky-50/70 dark:bg-sky-500/10">
                        <span class="text-[10px] text-sky-600 dark:text-sky-400 block mb-0.5">คงเหลือ</span>
                        <?= \App\Core\Helper::moneyDisplay((float)$stats['total_remaining'], 'table', 'center', 'text-sky-700 dark:text-sky-300') ?>
                    </div>
                </div>
            </div>

            <?php /* Footer Timestamp */ ?>
            <div class="pt-3 mt-3 border-t border-slate-100 dark:border-white/[0.06] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
                <span>Rule #10.2: เปรียบเทียบงบประมาณ</span>
                <span>ข้อมูล ณ วันที่ <?= $currentDateThai ?></span>
            </div>
        </div>

        <?php /* กราฟที่ 3: ความก้าวหน้าของโครงการหลัก (Rule #10.3: Top / Bottom Main Projects Horizontal Bar Chart) */ ?>
        <script nonce="<?= \App\Core\SecurityHeaders::nonce() ?>">
(function () {
    // Top/Bottom switch of the success chart (Alpine CSP build: logic lives in a registered component)
    function register() {
        Alpine.data('successModeToggle', function () {
            return {
                mode: 'top',
                setMode: function (m) { this.mode = m; if (window.toggleProjectSuccessMode) { window.toggleProjectSuccessMode(m); } }
            };
        });
    }
    if (window.Alpine) { register(); } else { document.addEventListener('alpine:init', register); }
})();
</script>
        <div class="p-4 sm:p-6 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between w-full max-w-full min-w-0 overflow-hidden"
             x-data="successModeToggle">
            <div>
                <?php /* Title Header & Toggle Buttons */ ?>
                <div class="flex items-center justify-between pb-3 mb-2 border-b border-slate-100 dark:border-white/[0.06]">
                    <div class="flex items-center gap-2 min-w-0">
                        <div class="w-7 h-7 rounded-lg bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <i data-lucide="award" class="w-4 h-4"></i>
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-slate-900 dark:text-white font-heading truncate">ความก้าวหน้าของโครงการหลัก</h2>
                            <p class="text-[11px] text-slate-400 truncate">Top / Bottom โครงการหลัก (ความก้าวหน้า 0 - 100%)</p>
                        </div>
                    </div>
                    <?php /* Mode Selector Toggle */ ?>
                    <div class="flex items-center bg-slate-100 dark:bg-white/10 p-0.5 rounded-xl text-[11px] font-semibold">
                        <button type="button" 
                                @click="setMode('top')"
                                :class="mode === 'top' ? 'bg-white dark:bg-[#161922] text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                                class="px-2.5 py-1 rounded-lg transition cursor-pointer">
                            Top 5
                        </button>
                        <button type="button" 
                                @click="setMode('bottom')"
                                :class="mode === 'bottom' ? 'bg-white dark:bg-[#161922] text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                                class="px-2.5 py-1 rounded-lg transition cursor-pointer">
                            Bottom 5
                        </button>
                    </div>
                </div>

                <?php /* Project Success Horizontal Bar Chart Canvas */ ?>
                <div class="h-64 sm:h-[270px] relative w-full max-w-full pt-1 touch-pan-y" style="touch-action: pan-y;">
                    <canvas id="projectSuccessChart" 
                            data-top='<?= htmlspecialchars(json_encode($stats['top_projects'] ?? [], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                            data-bottom='<?= htmlspecialchars(json_encode($stats['bottom_projects'] ?? [], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                            class="w-full h-full block"
                            style="touch-action: pan-y;"></canvas>
                </div>
            </div>

            <?php /* Footer Timestamp */ ?>
            <div class="pt-3 mt-4 border-t border-slate-100 dark:border-white/[0.06] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
                <span>Rule #10.3: ความก้าวหน้าของโครงการหลัก</span>
                <span>ข้อมูล ณ วันที่ <?= $currentDateThai ?></span>
            </div>
        </div>

        <?php /* กราฟที่ 4: โครงการตามประเภท/หมวดหมู่ (Rule #10.4: Projects by Category Chart) */ ?>
        <div class="lg:col-span-2 p-4 sm:p-6 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between w-full max-w-full min-w-0 overflow-hidden">
            <div>
                <?php /* Title Header */ ?>
                <div class="flex items-center justify-between pb-3 mb-2 border-b border-slate-100 dark:border-white/[0.06]">
                    <div class="flex items-center gap-2 min-w-0">
                        <div class="w-7 h-7 rounded-lg bg-violet-500/10 text-violet-600 dark:text-violet-400 flex items-center justify-center shrink-0">
                            <i data-lucide="layers" class="w-4 h-4"></i>
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-slate-900 dark:text-white font-heading truncate">โครงการตามประเภท</h2>
                            <p class="text-[11px] text-slate-400 truncate">จัดกลุ่มจากประเภทของโครงการหลัก</p>
                        </div>
                    </div>
                    <span class="text-[11px] font-mono font-semibold px-2.5 py-0.5 rounded-full bg-violet-50 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300 border border-violet-500/20 shrink-0">
                        <?= count($categoryData) ?> หมวดหมู่
                    </span>
                </div>

                <?php /* Category Distribution Bar Chart Canvas */ ?>
                <div class="h-64 sm:h-[270px] relative w-full max-w-full pt-1 touch-pan-y" style="touch-action: pan-y;">
                    <?php if (empty($categoryData)): ?>
                        <div class="absolute inset-0 flex items-center justify-center text-sm text-slate-500 dark:text-slate-400">ไม่มีข้อมูลโครงการหลัก</div>
                    <?php endif; ?>
                    <canvas id="categoryBarChart" 
                            data-categories='<?= htmlspecialchars(json_encode($stats['category_data'] ?? [], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                            class="w-full h-full block"
                            style="touch-action: pan-y;"></canvas>
                </div>
            </div>

            <?php /* Footer Timestamp */ ?>
            <div class="pt-3 mt-4 border-t border-slate-100 dark:border-white/[0.06] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
                <span>Rule #10.4: จัดกลุ่มตามหมวดหมู่</span>
                <span>ข้อมูล ณ วันที่ <?= $currentDateThai ?></span>
            </div>
        </div>

    </div>

    <?php /* 5. Row 4: โครงการที่ต้องติดตาม (Watchlist Table with Soft Pills - Rule #14) */ ?>
    <div class="p-4 sm:p-6 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md transition-shadow w-full max-w-full min-w-0 overflow-hidden">
        <?php /* Table Title Header */ ?>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 mb-4 border-b border-slate-100 dark:border-white/[0.06]">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 rounded-lg bg-rose-500/10 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                    <i data-lucide="alert-triangle" class="w-4 h-4"></i>
                </div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white font-heading">โครงการที่ต้องติดตาม (Watchlist)</h2>
            </div>
            
            <?php /* Summary Badges for Rule #14 Criteria */ ?>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-medium">
                <?php if (($watchlistSummary['has_problem'] ?? 0) > 0): ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60 font-semibold">
                        <i data-lucide="alert-triangle" class="w-3 h-3"></i> มีปัญหา <?= $watchlistSummary['has_problem'] ?>
                    </span>
                <?php endif; ?>
                <?php if (($watchlistSummary['overdue'] ?? 0) > 0): ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-red-50 dark:bg-red-950/40 text-red-600 dark:text-red-300 border border-red-200 dark:border-red-800/60 font-semibold">
                        <i data-lucide="clock" class="w-3 h-3"></i> เกินกำหนด <?= $watchlistSummary['overdue'] ?>
                    </span>
                <?php endif; ?>
                <?php if (($watchlistSummary['ending_soon'] ?? 0) > 0): ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 font-semibold">
                        <i data-lucide="hourglass" class="w-3 h-3"></i> ใกล้ครบกำหนด <?= $watchlistSummary['ending_soon'] ?>
                    </span>
                <?php endif; ?>
                <?php if (($watchlistSummary['high_budget'] ?? 0) > 0): ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-purple-50 dark:bg-purple-950/40 text-purple-600 dark:text-purple-300 border border-purple-200 dark:border-purple-800/60 font-semibold">
                        <i data-lucide="wallet" class="w-3 h-3"></i> เบิกจ่าย > 80% <?= $watchlistSummary['high_budget'] ?>
                    </span>
                <?php endif; ?>
                <?php if (($watchlistSummary['stale'] ?? 0) > 0): ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 font-semibold">
                        <i data-lucide="history" class="w-3 h-3"></i> ไม่อัปเดต > 30 วัน <?= $watchlistSummary['stale'] ?>
                    </span>
                <?php endif; ?>
                <span class="text-[11px] font-mono font-semibold px-2.5 py-0.5 rounded-full bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-white/10">
                    รวม <?= count($watchlist) ?> รายการ
                </span>
            </div>
        </div>

        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-left text-xs border-collapse min-w-[580px] sm:min-w-[640px]">
                <thead>
                    <tr class="border-b border-slate-100 dark:border-white/[0.06] text-slate-500 dark:text-slate-400 text-[11px] font-bold uppercase tracking-wider">
                        <th class="py-3 px-3 w-12 text-center whitespace-nowrap">ลำดับ</th>
                        <th class="py-3 px-3 min-w-[200px]">โครงการ</th>
                        <th class="py-3 px-3 whitespace-nowrap min-w-[100px]">หน่วยงาน</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap min-w-[130px]">สถานะแจ้งเตือน</th>
                        <th class="py-3 px-3 w-36 whitespace-nowrap">ความก้าวหน้า</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap min-w-[110px]">กำหนดแล้วเสร็จ</th>
                        <th class="py-3 px-3 min-w-[160px]">เหตุผลการเฝ้าระวัง</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.04] text-slate-700 dark:text-slate-300">
                    <?php if (!empty($watchlist)): ?>
                        <?php $idx = 1; foreach (array_slice($watchlist, 0, 8) as $w): ?>
                            <?php
                            $wProg = (float)($w['progress'] ?? 0);
                            $wTier = \App\Services\ProgressService::getProgressTier($wProg, $w['status'] ?? null);
                            $badgeClass = $w['alert_class'] ?? 'bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60';
                            $badgeLabel = $w['alert_label'] ?? 'เฝ้าระวัง';
                            $badgeIcon = $w['alert_icon'] ?? 'alert-triangle';
                            $alertNote = $w['alert_note'] ?? ($w['problem_description'] ?? 'อยู่ในเกณฑ์ติดตามเฝ้าระวัง');
                            ?>
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.02] transition">
                                <td class="py-3.5 px-3 text-center font-mono text-slate-400"><?= $idx++ ?></td>
                                <td class="py-3.5 px-3 font-semibold text-slate-900 dark:text-white">
                                    <a href="<?= \App\Core\Router::url("/sub-projects/{$w['id']}") ?>" class="hover:text-blue-600 dark:hover:text-blue-400 transition">
                                        <?= htmlspecialchars($w['name']) ?>
                                    </a>
                                </td>
                                <td class="py-3.5 px-3 text-slate-500 dark:text-slate-400 font-medium whitespace-nowrap"><?= htmlspecialchars($w['department_name'] ?? 'สำนักช่าง') ?></td>
                                <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold border whitespace-nowrap <?= $badgeClass ?>">
                                        <i data-lucide="<?= $badgeIcon ?>" class="w-3 h-3"></i>
                                        <?= $badgeLabel ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-3">
                                    <div class="flex items-center gap-2.5">
                                        <span class="font-mono font-bold w-8 text-right <?= $wTier['textClass'] ?>"><?= (int)$wProg ?>%</span>
                                        <div class="flex-1 bg-slate-100 dark:bg-white/[0.06] h-2 rounded-full overflow-hidden p-0.5">
                                            <div class="bg-gradient-to-r <?= $wTier['gradient'] ?> h-1.5 rounded-full" style="width: <?= min(100, max(5, $wProg)) ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-center font-mono text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                    <?= !empty($w['end_date']) ? date('j M Y', strtotime($w['end_date'])) : '-' ?>
                                </td>
                                <td class="py-3.5 px-3 text-slate-500 dark:text-slate-400 text-xs">
                                    <?= htmlspecialchars($alertNote) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">
                                ไม่พบโครงการที่ต้องติดตามเป็นพิเศษ ทุกโครงการดำเนินงานตามแผนปกติ
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php /* ดูทั้งหมด Button */ ?>
        <div class="mt-4 pt-3 border-t border-slate-100 dark:border-white/[0.06] text-center">
            <a href="<?= \App\Core\Router::url('/projects') ?>" class="inline-flex items-center gap-1 px-4 py-1.5 rounded-xl bg-slate-50 dark:bg-white/5 text-blue-600 dark:text-blue-400 font-semibold hover:bg-blue-50 dark:hover:bg-blue-500/10 transition border border-slate-200/60 dark:border-white/10 text-xs">
                <span>ดูโครงการทั้งหมด</span>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>
    </div>

    <?php /* 6. Row 5: โครงการล่าสุด (Latest Projects Table) */ ?>
    <div class="p-4 sm:p-6 rounded-2xl bg-white dark:bg-[#161922] border border-slate-200/80 dark:border-white/[0.08] shadow-sm hover:shadow-md transition-shadow w-full max-w-full min-w-0 overflow-hidden">
        <?php /* Table Title Header */ ?>
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100 dark:border-white/[0.06]">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 rounded-lg bg-blue-500/10 text-blue-600 dark:text-blue-400 flex items-center justify-center">
                    <i data-lucide="folder-open" class="w-4 h-4"></i>
                </div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white font-heading">โครงการล่าสุด</h2>
            </div>
            <span class="text-[11px] font-mono font-semibold px-2.5 py-0.5 rounded-full bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">
                รายการอัปเดต
            </span>
        </div>

        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-left text-xs border-collapse min-w-[580px] sm:min-w-[640px]">
                <thead>
                    <tr class="border-b border-slate-100 dark:border-white/[0.06] text-slate-500 dark:text-slate-400 text-[11px] font-bold uppercase tracking-wider">
                        <th class="py-3 px-3 min-w-[200px]">ชื่อโครงการ</th>
                        <th class="py-3 px-3 whitespace-nowrap min-w-[100px]">หน่วยงาน</th>
                        <th class="py-3 px-3 text-right whitespace-nowrap min-w-[110px]">งบประมาณ</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap min-w-[120px]">สถานะ</th>
                        <th class="py-3 px-3 w-36 whitespace-nowrap">ความก้าวหน้า</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap min-w-[100px]">อัปเดตล่าสุด</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.04] text-slate-700 dark:text-slate-300">
                    <?php if (!empty($latestProjects)): ?>
                        <?php foreach ($latestProjects as $lp): ?>
                            <?php
                            $lpProg = (float)($lp['progress'] ?? 0);
                            $lpTier = \App\Services\ProgressService::getProgressTier($lpProg, $lp['status'] ?? null);
                            $lpStatus = (string)($lp['status'] ?? 'not_started');
                            $lpStatusBadge = match($lpStatus) {
                                'completed' => ['label' => 'เสร็จสิ้น', 'class' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60'],
                                'in_progress' => ['label' => 'กำลังดำเนินการ', 'class' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-600 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60'],
                                'has_problem' => ['label' => 'มีปัญหา', 'class' => 'bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60'],
                                'cancelled' => ['label' => 'ยกเลิก', 'class' => 'bg-slate-100 dark:bg-slate-900/40 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800/60'],
                                default => ['label' => 'ยังไม่เริ่ม', 'class' => 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800/60'],
                            };
                            ?>
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.02] transition">
                                <td class="py-3.5 px-3 font-semibold text-slate-900 dark:text-white">
                                    <a href="<?= \App\Core\Router::url("/sub-projects/{$lp['id']}") ?>" class="hover:text-blue-600 dark:hover:text-blue-400 transition">
                                        <?= htmlspecialchars($lp['name']) ?>
                                    </a>
                                </td>
                                <td class="py-3.5 px-3 text-slate-500 dark:text-slate-400 font-medium"><?= htmlspecialchars($lp['department_name'] ?? 'สำนักช่าง') ?></td>
                                <td class="py-3.5 px-3 text-right whitespace-nowrap"><?= \App\Core\Helper::moneyDisplay((float)$lp['budget'], 'table', 'right') ?></td>
                                <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center justify-center px-2.5 py-1 rounded-lg text-[11px] font-bold border whitespace-nowrap <?= $lpStatusBadge['class'] ?>">
                                        <?= $lpStatusBadge['label'] ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-3">
                                    <div class="flex items-center gap-2.5">
                                        <span class="font-mono font-bold w-8 text-right <?= $lpTier['textClass'] ?>"><?= (int)$lpProg ?>%</span>
                                        <div class="flex-1 bg-slate-100 dark:bg-white/[0.06] h-2 rounded-full overflow-hidden p-0.5">
                                            <div class="bg-gradient-to-r <?= $lpTier['gradient'] ?> h-1.5 rounded-full" style="width: <?= min(100, max(5, $lpProg)) ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-center font-mono text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                    <?= !empty($lp['updated_at']) ? date('j M Y', strtotime($lp['updated_at'])) : date('j M Y') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400">
                                ไม่พบข้อมูลโครงการ
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php /* ดูทั้งหมด Button */ ?>
        <div class="mt-4 pt-3 border-t border-slate-100 dark:border-white/[0.06] text-center">
            <a href="<?= \App\Core\Router::url('/projects') ?>" class="inline-flex items-center gap-1 px-4 py-1.5 rounded-xl bg-slate-50 dark:bg-white/5 text-blue-600 dark:text-blue-400 font-semibold hover:bg-blue-50 dark:hover:bg-blue-500/10 transition border border-slate-200/60 dark:border-white/10 text-xs">
                <span>ดูทั้งหมด</span>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>
    </div>

</div>

<?php /* สคริปต์ Chart.js สำหรับกราฟ Dashboard (Data-Driven + IIFE Scoped) */ ?>
<script nonce="<?= \App\Core\SecurityHeaders::nonce() ?>">
(function() {
    'use strict';

    let chartInitRetries = 0;
    let statusDonutChartInstance = null;
    let gradeDonutChartInstance = null;
    let projectSuccessChartInstance = null;
    let dashboardChartsTimer = null;

    function renderDashboardCharts(isThemeChange = false) {
        if (typeof Chart === 'undefined') {
            if (chartInitRetries < 30) {
                chartInitRetries++;
                setTimeout(() => renderDashboardCharts(isThemeChange), 100);
            } else {
                console.error('MPT: Chart.js library is not available');
            }
            return;
        }
        chartInitRetries = 0;

        const isDark = document.documentElement.classList.contains('dark');
        const gridColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.05)';
        const tickColor = isDark ? '#94a3b8' : '#64748b';
        const labelColor = isDark ? '#cbd5e1' : '#334155';
        const tooltipBg = isDark ? '#181b24' : '#ffffff';
        const tooltipTitle = isDark ? '#ffffff' : '#0f172a';
        const tooltipBody = isDark ? '#e2e8f0' : '#334155';
        const tooltipBorder = isDark ? 'rgba(255,255,255,0.12)' : 'rgba(0,0,0,0.08)';

        // กำหนด Default Border, Color และ Resize Delay เพื่อความ Smooth สูงสุด
        if (typeof Chart !== 'undefined') {
            Chart.defaults.color = tickColor;
            Chart.defaults.borderColor = 'transparent';
            Chart.defaults.resizeDelay = 150;
        }

        // A previous SPA visit may have left a chart attached to a detached canvas.
        if (window._statusDonutChartInstance) {
            try {
                window._statusDonutChartInstance.destroy();
            } catch (error) {
                console.warn('Destroy previous status chart error:', error);
            } finally {
                window._statusDonutChartInstance = null;
            }
        }
        if (window._gradeDonutChartInstance) {
            try {
                window._gradeDonutChartInstance.destroy();
            } catch (error) {
                console.warn('Destroy previous grade chart error:', error);
            } finally {
                window._gradeDonutChartInstance = null;
            }
        }

        // ทำลายกราฟเดิมเพื่อป้องกันทับซ้อนเมื่อมีการรีเฟรช SPA หรือเปลี่ยนธีม
        ['statusDonutChart', 'gradeDonutChart', 'budgetComparisonChart', 'projectSuccessChart', 'categoryBarChart'].forEach(id => {
            try {
                const canvasEl = document.getElementById(id);
                if (canvasEl) {
                    const existing = Chart.getChart(canvasEl) || Chart.getChart(id);
                    if (existing) existing.destroy();
                }
            } catch (e) {
                console.warn('Destroy chart error:', e);
            }
        });

        const emptyChartColor = isDark ? 'rgba(255, 255, 255, 0.1)' : '#e2e8f0';
        const cardBg = isDark ? '#161922' : '#ffffff';

        // Helper Currency Formatter
        const formatCurrency = (val) => {
            if (val >= 1000000) {
                return (val / 1000000).toLocaleString('th-TH', { maximumFractionDigits: 1 }) + 'M';
            }
            if (val >= 1000) {
                return (val / 1000).toLocaleString('th-TH', { maximumFractionDigits: 0 }) + 'k';
            }
            return Number(val).toLocaleString('th-TH');
        };

        // -------------------------------------------------------------
        // กราฟที่ 1: สถานะโครงการ (Rule #10.1: 5 Statuses Donut Chart - Data Driven)
        // -------------------------------------------------------------
        statusDonutChartInstance = null;
        try {
            const statusCanvas = document.getElementById('statusDonutChart');
            if (statusCanvas) {
                const statusLinks = JSON.parse(statusCanvas.dataset.statusLinks || '{}');
                function getStatusData(mode) {
                    const isMain = (mode === 'main');
                    const notStarted = isMain ? parseInt(statusCanvas.dataset.mainNotStarted || '0', 10) : parseInt(statusCanvas.dataset.subNotStarted || '0', 10);
                    const inProgress = isMain ? parseInt(statusCanvas.dataset.mainInProgress || '0', 10) : parseInt(statusCanvas.dataset.subInProgress || '0', 10);
                    const completed  = isMain ? parseInt(statusCanvas.dataset.mainCompleted || '0', 10) : parseInt(statusCanvas.dataset.subCompleted || '0', 10);
                    const hasProblem = isMain ? parseInt(statusCanvas.dataset.mainHasProblem || '0', 10) : parseInt(statusCanvas.dataset.subHasProblem || '0', 10);
                    const cancelled  = isMain ? parseInt(statusCanvas.dataset.mainCancelled || '0', 10) : parseInt(statusCanvas.dataset.subCancelled || '0', 10);

                    const rawStatuses = [
                        { key: 'not_started', label: 'ยังไม่เริ่ม', count: notStarted, color: '#6366f1', hover: '#4f46e5', href: statusLinks.not_started || '' },
                        { key: 'in_progress', label: 'กำลังดำเนินการ', count: inProgress, color: '#0ea5e9', hover: '#0284c7', href: statusLinks.in_progress || '' },
                        { key: 'completed',   label: 'เสร็จสิ้น',      count: completed,  color: '#10b981', hover: '#059669', href: statusLinks.completed || '' },
                        { key: 'has_problem', label: 'มีปัญหา/ล่าช้า', count: hasProblem, color: '#f43f5e', hover: '#e11d48', href: statusLinks.has_problem || '' },
                        { key: 'cancelled',   label: 'ยกเลิก',         count: cancelled,  color: '#64748b', hover: '#475569', href: statusLinks.cancelled || '' }
                    ];
                    const totalCount = rawStatuses.reduce((acc, s) => acc + s.count, 0);
                    const activeStatuses = rawStatuses.filter(s => s.count > 0);
                    return { rawStatuses, totalCount, activeStatuses, isMain };
                }

                let currentStatusMode = 'main';
                const initial = getStatusData(currentStatusMode);

                statusDonutChartInstance = new Chart(statusCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: initial.totalCount === 0 ? ['ไม่มีข้อมูลโครงการ'] : initial.activeStatuses.map(s => s.label),
                        datasets: [{
                            data: initial.totalCount === 0 ? [1] : initial.activeStatuses.map(s => s.count),
                            backgroundColor: initial.totalCount === 0 ? [emptyChartColor] : initial.activeStatuses.map(s => s.color),
                            hoverBackgroundColor: initial.totalCount === 0 ? [emptyChartColor] : initial.activeStatuses.map(s => s.hover),
                            borderWidth: initial.totalCount === 0 || initial.activeStatuses.length <= 1 ? 0 : 2.5,
                            borderColor: initial.totalCount === 0 ? 'transparent' : cardBg,
                            borderRadius: 0,
                            spacing: 0,
                            hoverOffset: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        layout: {
                            padding: 4
                        },
                        cutout: '64%',
                        animation: isThemeChange ? false : { duration: 350, easing: 'easeOutQuad' },
                        onHover: function(event, elements) {
                            const info = getStatusData(currentStatusMode);
                            const target = event?.native?.target || statusCanvas;
                            if (target && target.style) {
                                target.style.cursor = info.totalCount > 0 && elements && elements.length > 0 ? 'pointer' : 'default';
                            }
                        },
                        onClick: function(_event, elements) {
                            const info = getStatusData(currentStatusMode);
                            if (info.totalCount === 0 || !elements || elements.length === 0) return;
                            const idx = elements[0].index;
                            const selectedStatus = info.activeStatuses[idx];
                            if (selectedStatus && selectedStatus.href && window.location) {
                                if (typeof window.location.assign === 'function') {
                                    window.location.assign(selectedStatus.href);
                                } else {
                                    window.location.href = selectedStatus.href;
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: tooltipBg,
                                titleColor: tooltipTitle,
                                bodyColor: tooltipBody,
                                borderColor: tooltipBorder,
                                borderWidth: 1,
                                padding: 10,
                                cornerRadius: 10,
                                boxPadding: 4,
                                callbacks: {
                                    label: function(context) {
                                        const currentInfo = getStatusData(currentStatusMode);
                                        if (currentInfo.totalCount === 0) {
                                            return ' ไม่มีข้อมูลโครงการในปีงบประมาณนี้';
                                        }
                                        const val = context.raw;
                                        const denom = currentInfo.totalCount > 0 ? currentInfo.totalCount : 1;
                                        const pct = ((val / denom) * 100).toFixed(1);
                                        const unitName = currentInfo.isMain ? 'โครงการ' : 'กิจกรรม';
                                        return ` ${context.label}: ${val} ${unitName} (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
                window._statusDonutChartInstance = statusDonutChartInstance;

                window.updateStatusDonutMode = function(mode) {
                    currentStatusMode = mode;
                    const chart = statusDonutChartInstance || Chart.getChart('statusDonutChart');
                    if (!chart) return;
                    const isDarkCurrent = document.documentElement.classList.contains('dark');
                    const currentCardBg = isDarkCurrent ? '#161922' : '#ffffff';
                    const currentEmptyColor = isDarkCurrent ? 'rgba(255, 255, 255, 0.1)' : '#e2e8f0';
                    const data = getStatusData(mode);
                    if (data.totalCount === 0) {
                        chart.data.labels = ['ไม่มีข้อมูลโครงการ'];
                        chart.data.datasets[0].data = [1];
                        chart.data.datasets[0].backgroundColor = [currentEmptyColor];
                        chart.data.datasets[0].hoverBackgroundColor = [currentEmptyColor];
                        chart.data.datasets[0].borderWidth = 0;
                        chart.data.datasets[0].borderColor = 'transparent';
                        chart.data.datasets[0].borderRadius = 0;
                        chart.data.datasets[0].spacing = 0;
                        chart.data.datasets[0].hoverOffset = 0;
                    } else {
                        chart.data.labels = data.activeStatuses.map(s => s.label);
                        chart.data.datasets[0].data = data.activeStatuses.map(s => s.count);
                        chart.data.datasets[0].backgroundColor = data.activeStatuses.map(s => s.color);
                        chart.data.datasets[0].hoverBackgroundColor = data.activeStatuses.map(s => s.hover);
                        chart.data.datasets[0].borderWidth = data.activeStatuses.length > 1 ? 2.5 : 0;
                        chart.data.datasets[0].borderColor = currentCardBg;
                        chart.data.datasets[0].borderRadius = 0;
                        chart.data.datasets[0].spacing = 0;
                        chart.data.datasets[0].hoverOffset = 0;
                    }
                    chart.update();
                };
            }
        } catch (err) {
            console.error('Error creating Status Donut Chart:', err);
        }

        // -------------------------------------------------------------
        // สัดส่วนเกรดของโครงการหลัก (A+ ถึง D และยังไม่ประเมิน)
        gradeDonutChartInstance = null;
        try {
            const gradeCanvas = document.getElementById('gradeDonutChart');
            if (gradeCanvas) {
                const distribution = JSON.parse(gradeCanvas.dataset.gradeDistribution || '{}');
                const gradeMeta = JSON.parse(gradeCanvas.dataset.gradeMeta || '{}');
                const gradeLinks = JSON.parse(gradeCanvas.dataset.gradeLinks || '{}');
                const grades = Object.entries(gradeMeta).map(([key, meta]) => ({
                    key,
                    label: key === 'ungraded' ? meta.label : `เกรด ${key} · ${meta.label}`,
                    color: meta.color,
                    count: Number(distribution[key] || 0),
                    href: gradeLinks[key] || ''
                }));
                const total = grades.reduce((sum, grade) => sum + grade.count, 0);
                const activeGrades = grades.filter(grade => grade.count > 0);
                const isEmpty = total === 0;

                gradeDonutChartInstance = new Chart(gradeCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: isEmpty ? ['ไม่มีข้อมูลโครงการ'] : activeGrades.map(grade => grade.label),
                        datasets: [{
                            data: isEmpty ? [1] : activeGrades.map(grade => grade.count),
                            backgroundColor: isEmpty ? [emptyChartColor] : activeGrades.map(grade => grade.color),
                            borderColor: isEmpty ? 'transparent' : cardBg,
                            borderWidth: isEmpty || activeGrades.length === 1 ? 0 : 2.5,
                            hoverOffset: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        cutout: '64%',
                        animation: isThemeChange ? false : { duration: 350, easing: 'easeOutQuad' },
                        onHover: function(event, elements) {
                            const target = event?.native?.target || gradeCanvas;
                            if (target && target.style) {
                                target.style.cursor = !isEmpty && elements && elements.length > 0 ? 'pointer' : 'default';
                            }
                        },
                        onClick: function(_event, elements) {
                            if (isEmpty || !elements || elements.length === 0) return;
                            const idx = elements[0].index;
                            const selectedGrade = activeGrades[idx];
                            if (selectedGrade && selectedGrade.href && window.location) {
                                if (typeof window.location.assign === 'function') {
                                    window.location.assign(selectedGrade.href);
                                } else {
                                    window.location.href = selectedGrade.href;
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                enabled: !isEmpty,
                                backgroundColor: tooltipBg,
                                titleColor: tooltipTitle,
                                bodyColor: tooltipBody,
                                borderColor: tooltipBorder,
                                borderWidth: 1,
                                padding: 10,
                                cornerRadius: 10,
                                callbacks: {
                                    label: function(context) {
                                        const count = Number(context.raw || 0);
                                        return ` ${context.label}: ${count.toLocaleString('th-TH')} โครงการ (${(count / total * 100).toFixed(1)}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
                window._gradeDonutChartInstance = gradeDonutChartInstance;
            }
        } catch (err) {
            console.error('Error creating Grade Donut Chart:', err);
        }

        // -------------------------------------------------------------
        // กราฟที่ 2: เปรียบเทียบงบประมาณ (Rule #10.2: Budget Comparison Bar Chart - Data Driven)
        // -------------------------------------------------------------
        try {
            const budgetCanvas = document.getElementById('budgetComparisonChart');
            if (budgetCanvas) {
                const totalBudget = parseFloat(budgetCanvas.dataset.totalBudget || '0');
                const totalDisbursed = parseFloat(budgetCanvas.dataset.totalDisbursed || '0');
                const totalRemaining = Math.max(0, parseFloat(budgetCanvas.dataset.totalRemaining || '0'));

                const bCtx = budgetCanvas.getContext('2d');
                const totalGrad = bCtx.createLinearGradient(0, 0, 0, 200);
                totalGrad.addColorStop(0, '#6366f1');
                totalGrad.addColorStop(1, '#4f46e5');

                const disbGrad = bCtx.createLinearGradient(0, 0, 0, 200);
                disbGrad.addColorStop(0, '#34d399');
                disbGrad.addColorStop(1, '#059669');

                const remGrad = bCtx.createLinearGradient(0, 0, 0, 200);
                remGrad.addColorStop(0, '#38bdf8');
                remGrad.addColorStop(1, '#0284c7');

                new Chart(bCtx, {
                    type: 'bar',
                    data: {
                        labels: ['งบประมาณทั้งหมด', 'ยอดเบิกจ่าย', 'งบประมาณคงเหลือ'],
                        datasets: [{
                            data: [totalBudget, totalDisbursed, totalRemaining],
                            backgroundColor: [totalGrad, disbGrad, remGrad],
                            borderRadius: 8,
                            barPercentage: 0.55
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: isThemeChange ? false : { duration: 400, easing: 'easeOutQuad' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: tooltipBg,
                                titleColor: tooltipTitle,
                                bodyColor: tooltipBody,
                                borderColor: tooltipBorder,
                                borderWidth: 1,
                                padding: 12,
                                cornerRadius: 10,
                                callbacks: {
                                    label: function(context) {
                                        const val = Number(context.raw).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                        const total = totalBudget > 0 ? totalBudget : 1.0;
                                        const pct = ((Number(context.raw) / total) * 100).toFixed(1);
                                        return ` ${context.label}: ${val} บาท (${pct}%)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grace: '10%',
                                ticks: {
                                    color: tickColor,
                                    font: { family: "'Prompt', 'Sarabun', sans-serif", size: 10.5 },
                                    callback: (val) => formatCurrency(val)
                                },
                                grid: {
                                    color: gridColor,
                                    borderDash: [3, 3],
                                    drawTicks: false
                                },
                                border: { display: false }
                            },
                            x: {
                                ticks: {
                                    color: labelColor,
                                    font: { family: "'Prompt', 'Sarabun', sans-serif", size: 11, weight: '600' },
                                    padding: 6
                                },
                                grid: { display: false },
                                border: { display: false }
                            }
                        }
                    }
                });
            }
        } catch (err) {
            console.error('Error creating Budget Comparison Chart:', err);
        }

        // -------------------------------------------------------------
        // กราฟที่ 3: ความก้าวหน้าของโครงการหลัก (Rule #10.3: Top / Bottom Main Projects Horizontal Bar - Data Driven)
        // -------------------------------------------------------------
        try {
            const successCanvas = document.getElementById('projectSuccessChart');
            if (successCanvas) {
                let topProjectsData = [];
                let bottomProjectsData = [];
                try {
                    topProjectsData = JSON.parse(successCanvas.dataset.top || '[]');
                    bottomProjectsData = JSON.parse(successCanvas.dataset.bottom || '[]');
                } catch (e) {
                    console.warn('MPT: Error parsing project success data:', e);
                }

                const getBarColor = (prog) => {
                    if (prog >= 75) return '#10b981'; // Emerald
                    if (prog >= 50) return '#0ea5e9'; // Sky Blue
                    if (prog >= 25) return '#f59e0b'; // Amber
                    return '#6366f1'; // Indigo
                };

                const currentMode = window._currentProjectSuccessMode || 'top';
                const activeList = currentMode === 'top' ? topProjectsData : bottomProjectsData;

                const labels = activeList.map(p => p.short_name);
                const progresses = activeList.map(p => parseFloat(p.progress || 0));
                const colors = progresses.map(p => getBarColor(p));

                projectSuccessChartInstance = new Chart(successCanvas, {
                    type: 'bar',
                    data: {
                        labels: labels.length > 0 ? labels : ['ไม่มีโครงการหลัก'],
                        datasets: [{
                            label: 'ความก้าวหน้า (%)',
                            data: progresses.length > 0 ? progresses : [0],
                            backgroundColor: colors.length > 0 ? colors : [emptyChartColor],
                            borderRadius: 6,
                            barPercentage: 0.6
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: isThemeChange ? false : { duration: 400, easing: 'easeOutQuad' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: tooltipBg,
                                titleColor: tooltipTitle,
                                bodyColor: tooltipBody,
                                borderColor: tooltipBorder,
                                borderWidth: 1,
                                padding: 12,
                                cornerRadius: 10,
                                callbacks: {
                                    title: (items) => {
                                        const idx = items[0]?.dataIndex;
                                        const p = activeList[idx];
                                        return p ? p.name : '';
                                    },
                                    label: (context) => {
                                        const val = context.parsed.x || 0;
                                        return ` ความก้าวหน้า: ${val}%`;
                                    },
                                    afterLabel: (context) => {
                                        const idx = context.dataIndex;
                                        const p = activeList[idx];
                                        if (!p) return '';
                                        const bg = Number(p.budget || 0).toLocaleString('th-TH');
                                        return `งบประมาณ: ${bg} บาท | สถานะ: ${p.status || '-'}`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                min: 0,
                                max: 100,
                                ticks: {
                                    color: tickColor,
                                    font: { family: "'Prompt', 'Sarabun', sans-serif", size: 10.5 },
                                    callback: (val) => val + '%'
                                },
                                grid: {
                                    color: gridColor,
                                    borderDash: [3, 3],
                                    drawTicks: false
                                },
                                border: { display: false }
                            },
                            y: {
                                ticks: {
                                    color: labelColor,
                                    font: { family: "'Prompt', 'Sarabun', sans-serif", size: 10.5, weight: '500' },
                                    padding: 6
                                },
                                grid: { display: false },
                                border: { display: false }
                            }
                        }
                    }
                });

                // Expose Toggle Mode Handler
                window.toggleProjectSuccessMode = function(newMode) {
                    window._currentProjectSuccessMode = newMode;
                    if (!projectSuccessChartInstance) return;

                    const list = newMode === 'top' ? topProjectsData : bottomProjectsData;
                    projectSuccessChartInstance.data.labels = list.map(p => p.short_name);
                    const newProgs = list.map(p => parseFloat(p.progress || 0));
                    projectSuccessChartInstance.data.datasets[0].data = newProgs;
                    projectSuccessChartInstance.data.datasets[0].backgroundColor = newProgs.map(p => getBarColor(p));
                    projectSuccessChartInstance.update();
                };
            }
        } catch (err) {
            console.error('Error creating Project Success Chart:', err);
        }

        // -------------------------------------------------------------
        // กราฟที่ 4: โครงการตามประเภท/หมวดหมู่ (Rule #10.4: Projects by Category Bar Chart - Data Driven)
        // -------------------------------------------------------------
        try {
            const catCanvas = document.getElementById('categoryBarChart');
            if (catCanvas) {
                let catData = [];
                try {
                    catData = JSON.parse(catCanvas.dataset.categories || '[]');
                } catch (e) {
                    console.warn('MPT: Error parsing category data:', e);
                }

                const labels = catData.map(c => c.short_name);
                const mainCounts = catData.map(c => parseInt(c.project_count || 0, 10));

                const catCtx = catCanvas.getContext('2d');
                const catGrad = catCtx.createLinearGradient(0, 0, 0, 220);
                catGrad.addColorStop(0, isDark ? 'rgba(139, 92, 246, 0.85)' : '#8b5cf6');
                catGrad.addColorStop(1, isDark ? 'rgba(124, 58, 237, 0.4)' : '#6d28d9');

                new Chart(catCtx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'จำนวนโครงการหลัก',
                            data: mainCounts,
                            backgroundColor: catGrad,
                            borderColor: isDark ? '#a78bfa' : '#7c3aed',
                            borderWidth: 1,
                            borderRadius: 6,
                            barPercentage: 0.55
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: isThemeChange ? false : { duration: 400, easing: 'easeOutQuad' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: tooltipBg,
                                titleColor: tooltipTitle,
                                bodyColor: tooltipBody,
                                borderColor: tooltipBorder,
                                borderWidth: 1,
                                padding: 12,
                                cornerRadius: 10,
                                callbacks: {
                                    title: (items) => {
                                        const idx = items[0]?.dataIndex;
                                        const c = catData[idx];
                                        return c ? `${c.short_name}: ${c.name}` : '';
                                    },
                                    label: (context) => {
                                        const idx = context.dataIndex;
                                        const c = catData[idx];
                                        return ` โครงการหลัก: ${context.raw} โครงการ`;
                                    },
                                    afterLabel: (context) => {
                                        const idx = context.dataIndex;
                                        const c = catData[idx];
                                        if (!c) return '';
                                        const bg = Number(c.total_budget || 0).toLocaleString('th-TH');
                                        return `งบประมาณรวม: ${bg} บาท`;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0,
                                    color: tickColor,
                                    font: { family: "'Prompt', 'Sarabun', sans-serif", size: 10.5 },
                                    callback: (val) => val + ' ค.'
                                },
                                grid: {
                                    color: gridColor,
                                    borderDash: [3, 3],
                                    drawTicks: false
                                },
                                border: { display: false }
                            },
                            x: {
                                ticks: {
                                    color: labelColor,
                                    font: { family: "'Prompt', 'Sarabun', sans-serif", size: 10, weight: '500' },
                                    padding: 6
                                },
                                grid: { display: false },
                                border: { display: false }
                            }
                        }
                    }
                });
            }
        } catch (err) {
            console.error('Error creating Category Bar Chart:', err);
        }
    }

    // In-Place Reactive Theme Synchronization (Zero-Latency Standard Pattern)
    function updateChartsThemeSynchronously() {
        if (typeof Chart === 'undefined') return;

        const isDark = document.documentElement.classList.contains('dark');
        const gridColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.05)';
        const tickColor = isDark ? '#94a3b8' : '#64748b';
        const labelColor = isDark ? '#cbd5e1' : '#334155';
        const tooltipBg = isDark ? '#181b24' : '#ffffff';
        const tooltipTitle = isDark ? '#ffffff' : '#0f172a';
        const tooltipBody = isDark ? '#e2e8f0' : '#334155';
        const tooltipBorder = isDark ? 'rgba(255,255,255,0.12)' : 'rgba(0,0,0,0.08)';
        const cardBg = isDark ? '#161922' : '#ffffff';
        const emptyChartColor = isDark ? 'rgba(255, 255, 255, 0.1)' : '#e2e8f0';

        Chart.defaults.color = tickColor;
        Chart.defaults.borderColor = 'transparent';

        let hasUpdatedAny = false;

        // 1. Status Donut Chart (Zero-delay radial seam sync)
        const statusCanvas = document.getElementById('statusDonutChart');
        const donutChart = statusDonutChartInstance || (statusCanvas ? Chart.getChart(statusCanvas) : null) || Chart.getChart('statusDonutChart');
        if (donutChart && donutChart.data && donutChart.data.datasets && donutChart.data.datasets.length > 0) {
            const ds = donutChart.data.datasets[0];
            if (ds.borderColor !== 'transparent') {
                ds.borderColor = cardBg;
            } else {
                ds.backgroundColor = [emptyChartColor];
                ds.hoverBackgroundColor = [emptyChartColor];
            }
            if (donutChart.options && donutChart.options.plugins && donutChart.options.plugins.tooltip) {
                donutChart.options.plugins.tooltip.backgroundColor = tooltipBg;
                donutChart.options.plugins.tooltip.titleColor = tooltipTitle;
                donutChart.options.plugins.tooltip.bodyColor = tooltipBody;
                donutChart.options.plugins.tooltip.borderColor = tooltipBorder;
            }
            donutChart.update('none');
            hasUpdatedAny = true;
        }

        const gradeCanvas = document.getElementById('gradeDonutChart');
        const gradeChart = gradeCanvas ? Chart.getChart(gradeCanvas) : null;
        if (gradeChart && gradeChart.data && gradeChart.data.datasets && gradeChart.data.datasets[0]) {
            const gradeDataset = gradeChart.data.datasets[0];
            if (gradeDataset.borderColor !== 'transparent') {
                gradeDataset.borderColor = cardBg;
            } else {
                gradeDataset.backgroundColor = [emptyChartColor];
            }
            if (gradeChart.options && gradeChart.options.plugins && gradeChart.options.plugins.tooltip) {
                gradeChart.options.plugins.tooltip.backgroundColor = tooltipBg;
                gradeChart.options.plugins.tooltip.titleColor = tooltipTitle;
                gradeChart.options.plugins.tooltip.bodyColor = tooltipBody;
                gradeChart.options.plugins.tooltip.borderColor = tooltipBorder;
            }
            gradeChart.update('none');
            hasUpdatedAny = true;
        }

        // 2. Budget Comparison Bar Chart
        const budgetChart = Chart.getChart('budgetComparisonChart');
        if (budgetChart && budgetChart.options) {
            if (budgetChart.options.scales) {
                if (budgetChart.options.scales.y) {
                    if (budgetChart.options.scales.y.ticks) budgetChart.options.scales.y.ticks.color = tickColor;
                    if (budgetChart.options.scales.y.grid) budgetChart.options.scales.y.grid.color = gridColor;
                }
                if (budgetChart.options.scales.x && budgetChart.options.scales.x.ticks) {
                    budgetChart.options.scales.x.ticks.color = labelColor;
                }
            }
            if (budgetChart.options.plugins && budgetChart.options.plugins.tooltip) {
                budgetChart.options.plugins.tooltip.backgroundColor = tooltipBg;
                budgetChart.options.plugins.tooltip.titleColor = tooltipTitle;
                budgetChart.options.plugins.tooltip.bodyColor = tooltipBody;
                budgetChart.options.plugins.tooltip.borderColor = tooltipBorder;
            }
            budgetChart.update('none');
            hasUpdatedAny = true;
        }

        // 3. Project Success Horizontal Bar Chart
        const successChart = projectSuccessChartInstance || Chart.getChart('projectSuccessChart');
        if (successChart && successChart.options) {
            if (successChart.options.scales) {
                if (successChart.options.scales.x) {
                    if (successChart.options.scales.x.ticks) successChart.options.scales.x.ticks.color = tickColor;
                    if (successChart.options.scales.x.grid) successChart.options.scales.x.grid.color = gridColor;
                }
                if (successChart.options.scales.y && successChart.options.scales.y.ticks) {
                    successChart.options.scales.y.ticks.color = labelColor;
                }
            }
            if (successChart.options.plugins && successChart.options.plugins.tooltip) {
                successChart.options.plugins.tooltip.backgroundColor = tooltipBg;
                successChart.options.plugins.tooltip.titleColor = tooltipTitle;
                successChart.options.plugins.tooltip.bodyColor = tooltipBody;
                successChart.options.plugins.tooltip.borderColor = tooltipBorder;
            }
            successChart.update('none');
            hasUpdatedAny = true;
        }

        // 4. Category Bar Chart
        const catChart = Chart.getChart('categoryBarChart');
        if (catChart && catChart.options) {
            const catCanvas = document.getElementById('categoryBarChart');
            if (catCanvas && catChart.data && catChart.data.datasets && catChart.data.datasets[0]) {
                const catCtx = catCanvas.getContext('2d');
                const catGrad = catCtx.createLinearGradient(0, 0, 0, 220);
                catGrad.addColorStop(0, isDark ? 'rgba(139, 92, 246, 0.85)' : '#8b5cf6');
                catGrad.addColorStop(1, isDark ? 'rgba(124, 58, 237, 0.4)' : '#6d28d9');
                catChart.data.datasets[0].backgroundColor = catGrad;
                catChart.data.datasets[0].borderColor = isDark ? '#a78bfa' : '#7c3aed';
            }
            if (catChart.options.scales) {
                if (catChart.options.scales.y) {
                    if (catChart.options.scales.y.ticks) catChart.options.scales.y.ticks.color = tickColor;
                    if (catChart.options.scales.y.grid) catChart.options.scales.y.grid.color = gridColor;
                }
                if (catChart.options.scales.x && catChart.options.scales.x.ticks) {
                    catChart.options.scales.x.ticks.color = labelColor;
                }
            }
            if (catChart.options.plugins && catChart.options.plugins.tooltip) {
                catChart.options.plugins.tooltip.backgroundColor = tooltipBg;
                catChart.options.plugins.tooltip.titleColor = tooltipTitle;
                catChart.options.plugins.tooltip.bodyColor = tooltipBody;
                catChart.options.plugins.tooltip.borderColor = tooltipBorder;
            }
            catChart.update('none');
            hasUpdatedAny = true;
        }

        // Fallback: ถ้ายังไม่มี chart ตัวใดเรนเดอร์ ให้เรียก scheduleDashboardChartsInit
        if (!hasUpdatedAny) {
            scheduleDashboardChartsInit(true);
        }
    }

    function scheduleDashboardChartsInit(isThemeChange = false) {
        clearTimeout(dashboardChartsTimer);
        dashboardChartsTimer = setTimeout(() => {
            renderDashboardCharts(isThemeChange);
        }, 30);
    }

    // Expose global functions safely
    window.initDashboardCharts = scheduleDashboardChartsInit;
    window.renderDashboardCharts = renderDashboardCharts;
    window.updateChartsThemeSynchronously = updateChartsThemeSynchronously;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => scheduleDashboardChartsInit(false));
    } else {
        scheduleDashboardChartsInit(false);
    }
    window.addEventListener('load', () => scheduleDashboardChartsInit(false));

    // React dynamically when theme toggles (Dark <-> Light <-> System)
    if (!window._dashboardThemeListenerAttached) {
        window._dashboardThemeListenerAttached = true;
        window.addEventListener('theme-changed', function() {
            if (document.getElementById('statusDonutChart') || document.getElementById('gradeDonutChart') || document.getElementById('budgetComparisonChart') || document.getElementById('projectSuccessChart') || document.getElementById('categoryBarChart')) {
                updateChartsThemeSynchronously();
            }
        });
    }
})();
</script>

<?php
$content = ob_get_clean();
include dirname(__DIR__) . '/layouts/app.blade.php';
?>
