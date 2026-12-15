<?php

namespace App\Services;

use App\Core\Database;
use App\Services\AuditLogService;
use Exception;

class ProgressService
{
    /**
     * Calculate and update progress for a sub-project
     */
    public static function updateSubProjectProgress(int $subProjectId, ?int $increment = null, ?float $manualProgress = null): array
    {
        $project = Database::fetch("SELECT * FROM projects WHERE id = ?", [$subProjectId]);
        if (!$project) {
            throw new Exception("ไม่พบโครงการที่ระบุ");
        }

        $mode = $project['progress_mode'] ?? 'auto';
        $planned = (int)($project['planned_activity_count'] ?? 1);
        $actual = (int)($project['actual_activity_count'] ?? 0);
        $oldProgress = (float)$project['progress'];
        $oldStatus = $project['status'];

        if ($increment !== null) {
            $newActual = $actual + $increment;
            // Rule #44 Test 6: ห้ามบันทึกกิจกรรมเกินจำนวนครั้งที่วางแผนไว้
            if ($newActual > $planned) {
                throw new Exception("ไม่สามารถเพิ่มจำนวนกิจกรรมได้ เนื่องจากดำเนินการครบตามจำนวนที่กำหนดแล้ว ({$planned}/{$planned})");
            }
            if ($newActual < 0) {
                throw new Exception("จำนวนกิจกรรมต้องไม่ติดลบ");
            }
            $actual = $newActual;

            // สำคัญมาก: กด +1 กิจกรรม จะเพิ่มเฉพาะจำนวนครั้งกิจกรรมจริงเท่านั้น
            // เปอร์เซ็นต์ความสำเร็จโครงการจะไม่ขึ้นตามการกด +1 (คงค่าเดิมไว้เสมอ ไม่เพิ่มขึ้น)
            // ให้เปอร์เซ็นต์ขึ้นตอนเปลี่ยนสถานะและความคืบหน้าโครงการอย่างเดียว
            $progress = $oldProgress;
            $status = ($oldStatus === 'not_started') ? 'in_progress' : $oldStatus;
            $mode = 'manual';
        } elseif ($manualProgress !== null) {
            if ($manualProgress < 0 || $manualProgress > 100) {
                throw new Exception("เปอร์เซ็นต์ความคืบหน้าต้องอยู่ระหว่าง 0 ถึง 100%");
            }
            $progress = round($manualProgress, 2);
            $mode = 'manual';

            // ปรับสถานะให้สัมพันธ์กับเปอร์เซ็นต์ความคืบหน้า
            if ($progress >= 100.0) {
                $status = ($oldStatus === 'cancelled') ? $oldStatus : 'completed';
            } elseif ($progress > 0.0) {
                $status = ($oldStatus === 'has_problem' || $oldStatus === 'cancelled') ? $oldStatus : 'in_progress';
            } else {
                $status = ($oldStatus === 'has_problem' || $oldStatus === 'cancelled') ? $oldStatus : 'not_started';
            }
        } else {
            $progress = $oldProgress;
            $status = $oldStatus;
            $mode = $project['progress_mode'] ?? 'manual';
        }

        // กำหนดวันที่เสร็จสิ้นเมื่อสถานะเป็นเสร็จสิ้นสมบูรณ์เท่านั้น
        $completionDate = ($status === 'completed') ? date('Y-m-d') : null;

        Database::update('projects', [
            'actual_activity_count' => $actual,
            'progress'              => $progress,
            'progress_mode'         => $mode,
            'status'                => $status,
            'completion_date'       => $completionDate,
        ], "id = ?", [$subProjectId]);

        // Sync parent project average progress
        if (!empty($project['parent_id'])) {
            self::syncParentProjectProgress((int)$project['parent_id']);
        }

        AuditLogService::log('UPDATE_PROGRESS', 'Project', $subProjectId, 
            ['progress' => $oldProgress, 'status' => $oldStatus, 'actual' => $project['actual_activity_count']], 
            ['progress' => $progress, 'status' => $status, 'actual' => $actual]
        );

        return [
            'success'  => true,
            'progress' => $progress,
            'status'   => $status,
            'actual'   => $actual,
            'planned'  => $planned,
        ];
    }

    /**
     * Update Status of a Sub-project by Admin or Project Manager
     * Now automatically recalculates and syncs from activities (100% activity-driven)
     */
    public static function updateStatusAndProgress(int $subProjectId, ?string $newStatus = null, ?float $newProgress = null, ?string $note = null): array
    {
        $project = Database::fetch("SELECT * FROM projects WHERE id = ?", [$subProjectId]);
        if (!$project) {
            throw new Exception("ไม่พบโครงการที่ระบุ");
        }

        $oldProgress = (float)$project['progress'];
        $oldStatus = $project['status'];

        if ($newProgress !== null || $newStatus !== null) {
            $progress = $newProgress !== null ? round($newProgress, 2) : $oldProgress;
            if ($progress < 0 || $progress > 100) {
                throw new Exception("เปอร์เซ็นต์ความคืบหน้าต้องอยู่ระหว่าง 0 ถึง 100%");
            }
            $status = $newStatus ?? $oldStatus;
            $mode = ($newProgress !== null) ? 'manual' : ($project['progress_mode'] ?? 'auto');

            Database::update('projects', [
                'status'        => $status,
                'progress'      => $progress,
                'progress_mode' => $mode,
                'updated_at'    => date('Y-m-d H:i:s'),
            ], 'id = ?', [$subProjectId]);

            AuditLogService::log('UPDATE_STATUS', 'Project', $subProjectId,
                ['status' => $oldStatus, 'progress' => $oldProgress],
                ['status' => $status, 'progress' => $progress, 'note' => $note]
            );

            // ซิงค์ไปยังโครงการหลัก
            if (!empty($project['parent_id'])) {
                self::syncParentProjectProgress((int)$project['parent_id']);
            }
        } else {
            // สถานะโครงการถูกขับเคลื่อนด้วยกิจกรรมย่อย (Pure Activity-Driven)
            self::syncFromActivities($subProjectId);
        }

        $updated = Database::fetch("SELECT * FROM projects WHERE id = ?", [$subProjectId]);

        return [
            'success'  => true,
            'status'   => $updated['status'] ?? 'not_started',
            'progress' => (float)($updated['progress'] ?? 0),
            'actual'   => (int)($updated['actual_activity_count'] ?? 0),
            'planned'  => (int)($updated['planned_activity_count'] ?? 1),
        ];
    }

    /**
     * Rule #47: ความสำเร็จรวมของโครงการหลัก = ค่าเฉลี่ยของเปอร์เซ็นต์กิจกรรมหลักทั้งหมด
     * สถานะคำนวณจากกิจกรรมหลักเฉพาะก่อนมีผลประเมิน
     */
    public static function syncParentProjectProgress(int $parentId): void
    {
        $subs = Database::query("SELECT progress, status FROM projects WHERE parent_id = ?", [$parentId]);
        if (empty($subs)) {
            return;
        }

        // Cancelled sub-projects are out of the plan: they do not count in the average or block completion.
        // Only when every sub-project is cancelled does the parent use them all (and become cancelled).
        $active = array_values(array_filter($subs, fn($s) => $s['status'] !== 'cancelled'));
        if (!empty($active)) {
            $subs = $active;
        }

        $totalProgress = 0.0;
        $count = count($subs);
        $allCompleted = true;
        $hasAnyProblem = false;
        $hasAnyInProgress = false;
        $allCancelled = empty($active);

        foreach ($subs as $s) {
            $totalProgress += (float)$s['progress'];
            if ($s['status'] !== 'completed') {
                $allCompleted = false;
            }
            if ($s['status'] === 'has_problem') {
                $hasAnyProblem = true;
            }
            if ($s['status'] === 'in_progress' || (float)$s['progress'] > 0) {
                $hasAnyInProgress = true;
            }
            if ($s['status'] !== 'cancelled') {
                $allCancelled = false;
            }
        }

        $avgProgress = round($totalProgress / $count, 2);

        $parentStatus = 'not_started';
        if ($hasAnyProblem) {
            $parentStatus = 'has_problem';
        } elseif ($allCompleted && $count > 0 && $avgProgress >= 100.0) {
            $parentStatus = 'completed';
        } elseif ($hasAnyInProgress || $avgProgress > 0) {
            $parentStatus = 'in_progress';
        } elseif ($allCancelled && $count > 0) {
            $parentStatus = 'cancelled';
        } else {
            $parentStatus = 'not_started';
        }

        // Keep the average current, but preserve an evaluated project's status,
        // including an explicit status change made later by an administrator.
        Database::execute(
            'UPDATE projects SET progress = ?, status = CASE WHEN evaluation_score IS NULL THEN ? ELSE status END WHERE id = ? AND parent_id IS NULL',
            [$avgProgress, $parentStatus, $parentId]
        );
    }

    /**
     * ซิงค์ความก้าวหน้าและสถานะจากกิจกรรมย่อยในตาราง activities (100% Activity-Driven)
     * สถานะและเปอร์เซ็นต์ของโครงการย่อยคำนวณจากสถานะของกิจกรรมย่อยทั้งหมดโดยตรง
     */
    public static function syncFromActivities(int $subProjectId): void
    {
        $project = Database::fetch("SELECT * FROM projects WHERE id = ?", [$subProjectId]);
        if (!$project) return;

        $actStats = Database::fetch(
            "SELECT COUNT(*) as total_count,
                    COALESCE(SUM(progress), 0) as sum_progress,
                    COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) as completed_count,
                    COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_count,
                    COALESCE(SUM(CASE WHEN status = 'has_problem' THEN 1 ELSE 0 END), 0) as has_problem_count,
                    COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) as cancelled_count,
                    COALESCE(SUM(CASE WHEN status = 'not_started' THEN 1 ELSE 0 END), 0) as not_started_count
             FROM activities WHERE project_id = ?",
            [$subProjectId]
        ) ?: [];

        $totalActivities      = (int)($actStats['total_count'] ?? 0);
        $completedActivities  = (int)($actStats['completed_count'] ?? 0);
        $inProgressActivities = (int)($actStats['in_progress_count'] ?? 0);
        $hasProblemActivities = (int)($actStats['has_problem_count'] ?? 0);
        $cancelledActivities  = (int)($actStats['cancelled_count'] ?? 0);
        $notStartedActivities = (int)($actStats['not_started_count'] ?? 0);

        $activeTotal = $totalActivities;
        $planned = max((int)($project['planned_activity_count'] ?? 1), $totalActivities, 1);

        // 1. คำนวณเปอร์เซ็นต์ความสำเร็จโครงการย่อยจากกิจกรรมทั้งหมดตามแผนงาน
        // กิจกรรมที่ถูกยกเลิก หรือยังไม่เริ่ม นับความสำเร็จเป็น 0% (ไม่หักออกจากตัวหาร เพื่อสะท้อนความสำเร็จจริงตามแผน)
        if ($totalActivities > 0) {
            $sumProgress = (float)($actStats['sum_progress'] ?? 0);
            $progress = min(100.0, max(0.0, round($sumProgress / $planned, 2)));
        } else {
            $progress = 0.0;
        }

        // 2. กำหนดสถานะโครงการย่อยตามสถานะกิจกรรมย่อย (Deterministic Status Derivation)
        $newStatus = 'not_started';
        $problemDescription = null;

        if ($hasProblemActivities > 0) {
            // หากมีกิจกรรมย่อยที่ 'มีปัญหา' อย่างน้อย 1 กิจกรรม -> สถานะโครงการย่อยจะกลายเป็น 'มีปัญหา' ทันที
            $newStatus = 'has_problem';
            $problemNotes = Database::fetchColumn(
                "SELECT GROUP_CONCAT(CONCAT(name, IF(notes != '', CONCAT(' (', notes, ')'), '')) SEPARATOR '; ') 
                 FROM activities 
                 WHERE project_id = ? AND status = 'has_problem'", 
                [$subProjectId]
            );
            $problemDescription = !empty($problemNotes) ? "พบปัญหาในกิจกรรมย่อย: " . $problemNotes : ($project['problem_description'] ?: 'พบปัญหาในการดำเนินกิจกรรมย่อย');
        } elseif ($totalActivities > 0 && $cancelledActivities >= $totalActivities) {
            // ทุกกิจกรรมย่อยถูกยกเลิกทั้งหมด -> สถานะ 'ยกเลิก'
            $newStatus = 'cancelled';
        } elseif ($totalActivities > 0 && $completedActivities >= $planned && $progress >= 100.0) {
            // ทุกกิจกรรมย่อยเสร็จสิ้นครบถ้วนตามแผน 100% โดยไม่มีกิจกรรมใดถูกยกเลิก -> สถานะ 'เสร็จสิ้น'
            $newStatus = 'completed';
        } elseif ($inProgressActivities > 0 || $completedActivities > 0 || $progress > 0) {
            // มีกิจกรรมย่อยกำลังดำเนินการ หรือเสร็จแล้วบางส่วน (รวมถึงกรณีมีกิจกรรมถูกยกเลิก ทำให้เสร็จไม่ครบ 100%) -> สถานะ 'กำลังดำเนินการ'
            $newStatus = 'in_progress';
        } else {
            // ยังไม่มีกิจกรรมย่อย หรือทุกกิจกรรมย่อยยังไม่เริ่ม -> สถานะ 'ยังไม่เริ่มดำเนินการ'
            $newStatus = 'not_started';
        }

        $completionDate = ($newStatus === 'completed') ? ($project['completion_date'] ?: date('Y-m-d')) : null;

        Database::update('projects', [
            'planned_activity_count' => $planned,
            'actual_activity_count'  => $completedActivities,
            'progress'               => $progress,
            'progress_mode'          => 'auto',
            'status'                 => $newStatus,
            'problem_description'    => $problemDescription,
            'completion_date'        => $completionDate,
        ], "id = ?", [$subProjectId]);

        // ซิงค์ต่อไปยังโครงการหลัก (Parent Project)
        if (!empty($project['parent_id'])) {
            self::syncParentProjectProgress((int)$project['parent_id']);
        }
    }

    /**
     * คืนค่าเกณฑ์ชุดสี 5 ระดับของความก้าวหน้าโครงการ (Progress Tiers)
     * ตามมาตรฐานการ์ดความก้าวหน้าโครงการ:
     * Tier 1: > 75% -> Emerald (#10b981)
     * Tier 2: 50% - 75% -> Blue (#3b82f6)
     * Tier 3: 25% - 50% -> Amber (#f59e0b)
     * Tier 4: < 25% (และ > 0%) -> Orange (#f97316)
     * Tier 5: 0% หรือสถานะ has_problem -> Rose (#f43f5e)
     */
    public static function getProgressTier(float $progress, ?string $status = null): array
    {
        if ($status === 'has_problem') {
            return [
                'key'        => 'has_problem',
                'label'      => 'มีปัญหา',
                'colorHex'   => '#f43f5e',
                'gradient'   => 'from-rose-500 to-red-500',
                'bgSolid'    => 'bg-rose-500',
                'textClass'  => 'text-rose-600 dark:text-rose-400',
                'bgDot'      => 'bg-[#f43f5e]',
                'shadow'     => 'shadow-rose-500/50',
                'badgeClass' => 'bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60',
            ];
        }

        if ($status === 'cancelled') {
            return [
                'key'        => 'cancelled',
                'label'      => 'ยกเลิก',
                'colorHex'   => '#64748b',
                'gradient'   => 'from-slate-400 to-slate-500',
                'bgSolid'    => 'bg-slate-500',
                'textClass'  => 'text-slate-600 dark:text-slate-400',
                'bgDot'      => 'bg-[#64748b]',
                'shadow'     => 'shadow-slate-500/50',
                'badgeClass' => 'bg-slate-100 dark:bg-slate-900/40 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800/60',
            ];
        }

        if ($progress > 75.0) {
            return [
                'key'        => 'over_75',
                'label'      => 'มากกว่า 75%',
                'colorHex'   => '#10b981',
                'gradient'   => 'from-emerald-400 to-teal-500',
                'bgSolid'    => 'bg-emerald-500',
                'textClass'  => 'text-emerald-600 dark:text-emerald-400',
                'bgDot'      => 'bg-[#10b981]',
                'shadow'     => 'shadow-emerald-500/50',
                'badgeClass' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60',
            ];
        }

        if ($progress >= 50.0) {
            return [
                'key'        => '50_to_75',
                'label'      => '50% - 75%',
                'colorHex'   => '#0ea5e9',
                'gradient'   => 'from-sky-400 to-blue-500',
                'bgSolid'    => 'bg-sky-500',
                'textClass'  => 'text-sky-600 dark:text-sky-400',
                'bgDot'      => 'bg-[#0ea5e9]',
                'shadow'     => 'shadow-sky-500/50',
                'badgeClass' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-600 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60',
            ];
        }

        if ($progress >= 25.0) {
            return [
                'key'        => '25_to_50',
                'label'      => '25% - 50%',
                'colorHex'   => '#38bdf8',
                'gradient'   => 'from-sky-300 to-cyan-500',
                'bgSolid'    => 'bg-sky-400',
                'textClass'  => 'text-sky-600 dark:text-sky-400',
                'bgDot'      => 'bg-[#38bdf8]',
                'shadow'     => 'shadow-sky-400/50',
                'badgeClass' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-600 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60',
            ];
        }

        if ($progress > 0.0) {
            return [
                'key'        => 'under_25',
                'label'      => 'น้อยกว่า 25%',
                'colorHex'   => '#60a5fa',
                'gradient'   => 'from-blue-300 to-sky-500',
                'bgSolid'    => 'bg-blue-400',
                'textClass'  => 'text-blue-600 dark:text-blue-400',
                'bgDot'      => 'bg-[#60a5fa]',
                'shadow'     => 'shadow-blue-400/50',
                'badgeClass' => 'bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-300 border border-blue-200 dark:border-blue-800/60',
            ];
        }

        // ยังไม่เริ่ม (0%)
        return [
            'key'        => 'not_started',
            'label'      => 'ยังไม่เริ่ม',
            'colorHex'   => '#6366f1',
            'gradient'   => 'from-indigo-500 to-indigo-600',
            'bgSolid'    => 'bg-indigo-500',
            'textClass'  => 'text-indigo-600 dark:text-indigo-400',
            'bgDot'      => 'bg-[#6366f1]',
            'shadow'     => 'shadow-indigo-500/50',
            'badgeClass' => 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800/60',
        ];
    }
}
