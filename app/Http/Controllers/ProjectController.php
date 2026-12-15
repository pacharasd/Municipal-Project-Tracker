<?php

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Session;
use App\Core\View;
use App\Core\Router;
use App\Core\Validator;
use App\Services\ProjectService;
use App\Services\ProjectEvaluationService;
use App\Services\AuditLogService;
use Exception;

class ProjectController
{
    public function index(): void
    {
        $rawEvaluation = $_GET['evaluation'] ?? '';
        $validEvaluations = ['evaluated', 'ungraded', 'A+', 'A', 'B', 'C', 'D'];

        // Default to the current fiscal year (like the dashboard) so the page does not load every
        // year's projects at once; ?fiscal_year_id=all shows all years.
        $rawYear = $_GET['fiscal_year_id'] ?? null;
        if ($rawYear === 'all') {
            $yearFilter = '';
        } elseif ($rawYear === null || $rawYear === '') {
            $activeYear = \App\Services\FiscalYearService::getActiveYear();
            $yearFilter = !empty($activeYear['id']) ? (string)(int)$activeYear['id'] : '';
        } else {
            $yearFilter = $rawYear;
        }

        $filters = [
            'fiscal_year_id' => $yearFilter,
            'department_id'  => $_GET['department_id'] ?? '',
            'category_id'    => $_GET['category_id'] ?? '',
            'status'         => $_GET['status'] ?? '',
            'search'         => is_string($_GET['search'] ?? '') ? trim($_GET['search'] ?? '') : '',
            'evaluation'     => is_string($rawEvaluation) && in_array($rawEvaluation, $validEvaluations, true) ? $rawEvaluation : '',
        ];

        // These scopes determine the loaded project set. Search, status and evaluation
        // share that same set in Alpine so changing or clearing one never hides rows permanently.
        $projects = ProjectService::getMainProjects([
            'fiscal_year_id' => $filters['fiscal_year_id'],
            'department_id'  => $filters['department_id'],
            'category_id'    => $filters['category_id'],
        ]);
        $fiscalYears = \App\Services\FiscalYearService::getAll();
        $departments = Database::query("SELECT * FROM departments ORDER BY id ASC");
        $categories = Database::query("SELECT * FROM project_categories ORDER BY id ASC");

        View::render('projects.index', [
            'projects'    => $projects,
            'filters'     => $filters,
            'fiscalYears' => $fiscalYears,
            'departments' => $departments,
            'categories'  => $categories,
        ]);
    }

    public function show(string $id): void
    {
        $project = ProjectService::getProjectById((int)$id);
        if (!$project) {
            Session::flash('error', 'ไม่พบโครงการที่ระบุ');
            header('Location: ' . Router::url('/projects'));
            exit;
        }

        $departments = Database::query("SELECT * FROM departments ORDER BY id ASC");
        $categories = Database::query("SELECT * FROM project_categories ORDER BY id ASC");
        $users = Database::query("SELECT u.id, u.name, u.position FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name != 'executive' ORDER BY u.name ASC");

        View::render('projects.show', [
            'project'     => $project,
            'departments' => $departments,
            'categories'  => $categories,
            'users'       => $users,
        ]);
    }

    public function store(): void
    {
        if (!Auth::canManageParentProjects()) {
            Session::flash('error', 'คุณไม่มีสิทธิ์สร้างโครงการหลัก (เฉพาะผู้ดูแลระบบ)');
            header('Location: ' . Router::url('/projects'));
            exit;
        }

        $rules = [
            'name'           => 'required|min:3|max:255',
            'fiscal_year_id' => 'required|numeric',
            'category_id'    => 'required|numeric',
            'budget'         => 'required|numeric|min:0',
            'start_date'     => 'required|date',
            'end_date'       => 'required|date',
        ];

        if (!empty($_POST['department_id'])) {
            $rules['department_id'] = 'required|numeric';
        } else {
            $rules['responsible_person'] = 'required|min:2|max:255';
        }

        $v = Validator::make($_POST, $rules);

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            header('Location: ' . Router::url('/projects'));
            exit;
        }

        $responsiblePerson = trim($_POST['responsible_person'] ?? '');
        $deptId = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : 1;
        $responsibleUserId = !empty($_POST['responsible_user_id']) ? (int)$_POST['responsible_user_id'] : null;
        $explicitlySelected = !empty($_POST['responsible_user_id']);

        if (!$responsibleUserId && $responsiblePerson) {
            $matchedUser = Database::fetch("SELECT id FROM users WHERE name LIKE ? LIMIT 1", ["%{$responsiblePerson}%"]);
            if ($matchedUser) {
                $responsibleUserId = (int)$matchedUser['id'];
                $explicitlySelected = true;
            }
        }
        if (!$responsibleUserId) {
            $currentUserId = Auth::id();
            $currentUserRole = Auth::role();
            if ($currentUserId && $currentUserRole !== 'executive') {
                $responsibleUserId = $currentUserId;
            } else {
                $firstAdmin = Database::fetch("SELECT u.id FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = 'admin' LIMIT 1");
                $responsibleUserId = $firstAdmin ? (int)$firstAdmin['id'] : null;
            }
        }

        // ป้องกันการมอบหมายโครงการให้ผู้บริหาร (Role Segregation & Least Privilege)
        if ($responsibleUserId) {
            $userRoleCheck = Database::fetch("SELECT r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.id = ?", [$responsibleUserId]);
            if ($userRoleCheck && $userRoleCheck['role_name'] === 'executive') {
                if ($explicitlySelected) {
                    Session::flash('error', 'ไม่สามารถมอบหมายโครงการให้ผู้ใช้งานในบทบาท "ผู้บริหาร" ได้ (ผู้บริหารมีหน้าที่กำกับดูแลภาพรวม)');
                    header('Location: ' . Router::url('/projects'));
                    exit;
                }
                $firstAdmin = Database::fetch("SELECT u.id FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = 'admin' LIMIT 1");
                $responsibleUserId = $firstAdmin ? (int)$firstAdmin['id'] : null;
            }
        }

        try {
            $fiscalYearId = (int)$_POST['fiscal_year_id'];
            $projectCode = trim($_POST['project_code'] ?? '');
            if (empty($projectCode)) {
                $projectCode = ProjectService::generateNextProjectCode($fiscalYearId);
            } else {
                $projectCode = mb_substr($projectCode, 0, 50, 'UTF-8');
            }

            $insertData = [
                'parent_id'           => null,
                'project_code'        => $projectCode,
                'name'                => trim($_POST['name']),
                'description'         => trim($_POST['description'] ?? ''),
                'objective'           => trim($_POST['objective'] ?? ''),
                'fiscal_year_id'      => $fiscalYearId,
                'category_id'         => (int)$_POST['category_id'],
                'department_id'       => $deptId,
                'responsible_user_id' => $responsibleUserId,
                'start_date'          => $_POST['start_date'],
                'end_date'            => $_POST['end_date'],
                'budget'              => (float)$_POST['budget'],
                'disbursed_amount'    => 0.00,
                'status'              => 'not_started',
                'progress'            => 0.00,
                'progress_mode'       => 'auto',
            ];
            if (ProjectService::hasResponsiblePersonColumn()) {
                $insertData['responsible_person'] = $responsiblePerson ?: null;
            }
            $projectId = Database::insert('projects', $insertData);

            // Create initial budget record
            Database::insert('budgets', [
                'project_id'       => $projectId,
                'received_amount'  => (float)$_POST['budget'],
                'allocated_amount' => (float)$_POST['budget'],
                'disbursed_amount' => 0.00,
            ]);

            AuditLogService::log('CREATE', 'Project', $projectId, null, ['name' => $_POST['name']]);
            Session::flash('success', "บันทึกโครงการหลัก '{$_POST['name']}' เรียบร้อยแล้ว");
            header('Location: ' . Router::url("/projects/{$projectId}"));
            exit;
        } catch (Exception $e) {
            Session::flash('error', 'เกิดข้อผิดพลาดในการบันทึก: ' . $e->getMessage());
            header('Location: ' . Router::url('/projects'));
            exit;
        }
    }

    public function update(string $id): void
    {
        if (!Auth::canManageParentProjects()) {
            Session::flash('error', 'คุณไม่มีสิทธิ์แก้ไขโครงการหลัก (เฉพาะผู้ดูแลระบบ)');
            header('Location: ' . Router::url("/projects/{$id}"));
            exit;
        }

        $projectId = (int)$id;
        $project = Database::fetch("SELECT * FROM projects WHERE id = ?", [$projectId]);
        if (!$project) {
            Session::flash('error', 'ไม่พบโครงการ');
            header('Location: ' . Router::url('/projects'));
            exit;
        }

        $validationRules = [
            'name'       => 'required|min:3|max:255',
            'start_date' => 'required|date',
            'end_date'   => 'required|date',
        ];
        if (isset($_POST['category_id'])) {
            $validationRules['category_id'] = 'required|numeric';
        }

        $v = Validator::make($_POST, $validationRules);

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            header('Location: ' . Router::url("/projects/{$projectId}"));
            exit;
        }

        $responsiblePerson = trim($_POST['responsible_person'] ?? '');
        if (empty($responsiblePerson)) {
            Session::flash('error', 'กรุณาระบุผู้รับผิดชอบโครงการ');
            header('Location: ' . Router::url("/projects/{$projectId}"));
            exit;
        }

        $newStartDate = trim($_POST['start_date']);
        $newEndDate = trim($_POST['end_date']);

        if ($newStartDate > $newEndDate) {
            Session::flash('error', 'วันที่เริ่มต้นต้องไม่มากกว่าวันที่สิ้นสุดของโครงการ');
            header('Location: ' . Router::url("/projects/{$projectId}"));
            exit;
        }

        // Check if any subproject starts earlier than new start_date
        $earliestSub = Database::fetch("SELECT id, name, start_date FROM projects WHERE parent_id = ? AND start_date < ? ORDER BY start_date ASC LIMIT 1", [$projectId, $newStartDate]);
        if ($earliestSub) {
            $subStartThai = date('d/m/', strtotime($earliestSub['start_date'])) . (date('Y', strtotime($earliestSub['start_date'])) + 543);
            Session::flash('error', "ไม่สามารถเปลี่ยนวันเริ่มต้นโครงการหลักเป็นวันที่หลังกิจกรรมหลักได้ เนื่องจากมีกิจกรรมหลัก '{$earliestSub['name']}' เริ่มต้นตั้งแต่วันที่ {$subStartThai}");
            header('Location: ' . Router::url("/projects/{$projectId}"));
            exit;
        }

        // Check if any subproject ends later than new end_date
        $latestSub = Database::fetch("SELECT id, name, end_date FROM projects WHERE parent_id = ? AND end_date > ? ORDER BY end_date DESC LIMIT 1", [$projectId, $newEndDate]);
        if ($latestSub) {
            $subEndThai = date('d/m/', strtotime($latestSub['end_date'])) . (date('Y', strtotime($latestSub['end_date'])) + 543);
            Session::flash('error', "ไม่สามารถเปลี่ยนวันสิ้นสุดโครงการหลักเป็นวันก่อนหน้ากิจกรรมหลักได้ เนื่องจากมีกิจกรรมหลัก '{$latestSub['name']}' สิ้นสุดวันที่ {$subEndThai}");
            header('Location: ' . Router::url("/projects/{$projectId}"));
            exit;
        }

        $responsibleUserId = !empty($_POST['responsible_user_id']) ? (int)$_POST['responsible_user_id'] : $project['responsible_user_id'];
        $explicitlySelected = !empty($_POST['responsible_user_id']);

        if ($responsiblePerson !== '') {
            $matchedUser = Database::fetch("SELECT id FROM users WHERE name LIKE ? LIMIT 1", ["%{$responsiblePerson}%"]);
            if ($matchedUser) {
                $responsibleUserId = (int)$matchedUser['id'];
                $explicitlySelected = true;
            }
        }

        // ป้องกันการมอบหมายโครงการให้ผู้บริหาร (Role Segregation & Least Privilege)
        if ($responsibleUserId) {
            $userRoleCheck = Database::fetch("SELECT r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.id = ?", [$responsibleUserId]);
            if ($userRoleCheck && $userRoleCheck['role_name'] === 'executive') {
                if ($explicitlySelected) {
                    Session::flash('error', 'ไม่สามารถมอบหมายโครงการให้ผู้ใช้งานในบทบาท "ผู้บริหาร" ได้ (ผู้บริหารมีหน้าที่กำกับดูแลภาพรวม)');
                    header('Location: ' . Router::url("/projects/{$projectId}"));
                    exit;
                }
                // หากไม่ได้เจาะจงเลือก (เช่น ข้อมูลเดิมเป็นผู้บริหาร หรือระบุชื่อหน่วยงาน/คณะทำงานที่ไม่ใช่ User)
                // ให้ปรับปรุงไปเป็นบัญชีปัจจุบันของผู้แก้ไข (Admin/Staff) หรือ Admin คนแรกอัตโนมัติ (Self-Healing)
                $currentUserId = Auth::id();
                $currentUserRole = Auth::role();
                if ($currentUserId && $currentUserRole !== 'executive') {
                    $responsibleUserId = $currentUserId;
                } else {
                    $firstAdmin = Database::fetch("SELECT u.id FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = 'admin' LIMIT 1");
                    $responsibleUserId = $firstAdmin ? (int)$firstAdmin['id'] : null;
                }
            }
        }

        $updateData = [
            'name'                => trim($_POST['name']),
            'description'         => trim($_POST['description'] ?? ''),
            'responsible_user_id' => $responsibleUserId,
            'start_date'          => $_POST['start_date'],
            'end_date'            => $_POST['end_date'],
            'notes'               => trim($_POST['notes'] ?? ''),
        ];

        $newCategoryId = null;
        $oldCategoryRow = null;
        $newCategoryRow = null;

        if (!empty($_POST['category_id'])) {
            $catIdInput = (int)$_POST['category_id'];
            $catCheck = Database::fetch("SELECT id, name FROM project_categories WHERE id = ?", [$catIdInput]);
            if ($catCheck) {
                $newCategoryId = (int)$catCheck['id'];
                $updateData['category_id'] = $newCategoryId;
                if ($newCategoryId !== (int)($project['category_id'] ?? 0)) {
                    $oldCategoryRow = Database::fetch("SELECT name FROM project_categories WHERE id = ?", [(int)($project['category_id'] ?? 0)]);
                    $newCategoryRow = $catCheck;
                }
            } else {
                Session::flash('error', 'ประเภทโครงการที่ระบุไม่ถูกต้อง');
                header('Location: ' . Router::url("/projects/{$projectId}"));
                exit;
            }
        }

        if (isset($_POST['status']) && in_array($_POST['status'], ['not_started', 'in_progress', 'completed', 'has_problem', 'cancelled'])) {
            $updateData['status'] = $_POST['status'];
        }
        if (isset($_POST['budget']) && is_numeric($_POST['budget'])) {
            $updateData['budget'] = (float)$_POST['budget'];
        }
        if (!empty($_POST['fiscal_year'])) {
            $fyYear = (int)$_POST['fiscal_year'];
            $fy = Database::fetch("SELECT id FROM fiscal_years WHERE year = ?", [$fyYear]);
            if ($fy) {
                $updateData['fiscal_year_id'] = $fy['id'];
            }
        }
        if (isset($_POST['objective'])) {
            $updateData['objective'] = trim($_POST['objective']);
        }
        if (isset($_POST['project_code'])) {
            $pCode = trim($_POST['project_code']);
            if (!empty($pCode)) {
                $updateData['project_code'] = mb_substr($pCode, 0, 50, 'UTF-8');
            }
        }
        if (ProjectService::hasResponsiblePersonColumn()) {
            $updateData['responsible_person'] = $responsiblePerson;
        }

        Database::transaction(function () use ($projectId, $updateData, $newCategoryId) {
            Database::update('projects', $updateData, "id = ?", [$projectId]);

            // Sync category_id to all child sub-projects if category was updated
            if ($newCategoryId !== null) {
                Database::update('projects', ['category_id' => $newCategoryId], "parent_id = ?", [$projectId]);
            }
        });

        $oldAudit = [
            'name'               => $project['name'],
            'responsible_person' => $project['responsible_person'] ?? '',
        ];
        $newAudit = [
            'name'               => $updateData['name'],
            'responsible_person' => $responsiblePerson,
        ];
        if (isset($updateData['status']) && $updateData['status'] !== $project['status']) {
            $oldAudit['status'] = $project['status'];
            $newAudit['status'] = $updateData['status'];
        }
        if ($newCategoryRow !== null) {
            $oldAudit['category'] = $oldCategoryRow['name'] ?? "ID: {$project['category_id']}";
            $newAudit['category'] = $newCategoryRow['name'];
        }

        AuditLogService::log('UPDATE', 'Project', $projectId, $oldAudit, $newAudit);
        Session::flash('success', 'อัปเดตข้อมูลโครงการเรียบร้อยแล้ว');
        header('Location: ' . Router::url("/projects/{$projectId}"));
        exit;
    }

    public function evaluate(string $id): void
    {
        if (!Auth::canManageParentProjects()) {
            Session::flash('error', 'คุณไม่มีสิทธิ์ประเมินผลโครงการหลัก (เฉพาะผู้ดูแลระบบ)');
            header('Location: ' . Router::url("/projects/{$id}"));
            exit;
        }

        $projectId = (int)$id;
        $rawScore = $_POST['evaluation_score'] ?? null;
        if (!is_scalar($rawScore) || !is_numeric($rawScore)) {
            Session::flash('error', 'กรุณาระบุคะแนนการประเมินเป็นตัวเลข');
            header('Location: ' . Router::url("/projects/{$projectId}"));
            exit;
        }

        try {
            $result = ProjectEvaluationService::evaluate(
                $projectId,
                (float)$rawScore,
                is_string($_POST['evaluation_notes'] ?? null) ? $_POST['evaluation_notes'] : null,
                (int)Auth::id()
            );
            Session::flash('success', "บันทึกผลการประเมินโครงการสำเร็จ: {$result['score']} คะแนน (เกรด {$result['grade']})");
        } catch (Exception $e) {
            Session::flash('error', $e->getMessage());
        }
        header('Location: ' . Router::url("/projects/{$projectId}"));
        exit;
    }

    public function delete(string $id): void
    {
        if (!Auth::isAdmin()) {
            Session::flash('error', 'เฉพาะผู้ดูแลระบบ (Administrator) เท่านั้นที่มีสิทธิ์ลบโครงการ');
            header('Location: ' . Router::url("/projects/{$id}"));
            exit;
        }

        $projectId = (int)$id;
        $project = Database::fetch("SELECT * FROM projects WHERE id = ?", [$projectId]);
        if (!$project) {
            Session::flash('error', 'ไม่พบโครงการ');
            header('Location: ' . Router::url('/projects'));
            exit;
        }

        $name = $project['name'];
        Database::transaction(function () use ($projectId) {
            // Find all sub-project IDs
            $subs = Database::query("SELECT id FROM projects WHERE parent_id = ?", [$projectId]);
            $subIds = array_column($subs, 'id');
            $allIds = array_merge([$projectId], $subIds);

            if (!empty($allIds)) {
                $placeholders = implode(',', array_fill(0, count($allIds), '?'));
                Database::execute("DELETE FROM activities WHERE project_id IN ({$placeholders})", $allIds);
                Database::execute("DELETE FROM budget_disbursements WHERE project_id IN ({$placeholders})", $allIds);
                Database::execute("DELETE FROM attachments WHERE project_id IN ({$placeholders})", $allIds);
                Database::execute("DELETE FROM budgets WHERE project_id IN ({$placeholders})", $allIds);
            }

            // Delete sub-projects and main project
            Database::execute("DELETE FROM projects WHERE parent_id = ?", [$projectId]);
            Database::execute("DELETE FROM projects WHERE id = ?", [$projectId]);
        });

        AuditLogService::log('DELETE', 'Project', $projectId, ['name' => $name]);

        Session::flash('success', "ลบโครงการ '{$name}' และกิจกรรมหลักทั้งหมดเรียบร้อยแล้ว");
        header('Location: ' . Router::url('/projects'));
        exit;
    }
}
