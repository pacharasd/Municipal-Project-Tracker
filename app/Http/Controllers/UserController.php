<?php

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Router;
use App\Core\Session;

class UserController
{
    public function index(): void
    {
        if (!Auth::isAdmin()) {
            Session::flash('error', 'เฉพาะผู้ดูแลระบบ (Administrator) เท่านั้นที่สามารถเข้าถึงระบบจัดการผู้ใช้งานได้');
            header('Location: ' . Router::url('/dashboard'));
            exit;
        }

        $users = Database::query(
            "SELECT u.*, r.display_name as role_label, r.name as role_name 
             FROM users u 
             LEFT JOIN roles r ON u.role_id = r.id 
             ORDER BY u.id ASC"
        );

        $roles = Database::query("SELECT * FROM roles ORDER BY id ASC");

        View::render('users.index', [
            'users' => $users,
            'roles' => $roles,
        ]);
    }

    public function store(): void
    {
        if (!Auth::isAdmin()) {
            Session::flash('error', 'เฉพาะผู้ดูแลระบบเท่านั้นที่สามารถเพิ่มผู้ใช้งานได้');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        $name = trim($_POST['name'] ?? '');
        $fullName = !empty($_POST['full_name']) ? trim($_POST['full_name']) : null;
        $email = !empty($_POST['email']) ? trim($_POST['email']) : null;
        $password = trim($_POST['password'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $phone = !empty($_POST['phone']) ? trim($_POST['phone']) : null;

        if (empty($name)) {
            Session::flash('error', 'กรุณาระบุชื่อผู้ใช้งาน (Username)');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        if (empty($password)) {
            Session::flash('error', 'กรุณากำหนดรหัสผ่านสำหรับผู้ใช้งานใหม่');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        // Check duplicate name
        $existsName = Database::fetchColumn("SELECT COUNT(*) FROM users WHERE name = ? OR email = ?", [$name, $name]); // email too: login matches name or email
        if ($existsName > 0) {
            Session::flash('error', "ชื่อผู้ใช้งาน (Username) '{$name}' มีอยู่ในระบบแล้ว กรุณาใช้ชื่ออื่น");
            header('Location: ' . Router::url('/users'));
            exit;
        }

        // Check duplicate email only if provided
        if ($email !== null) {
            $exists = Database::fetchColumn("SELECT COUNT(*) FROM users WHERE email = ?", [$email]);
            if ($exists > 0) {
                Session::flash('error', "อีเมล '{$email}' มีอยู่ในระบบแล้ว กรุณาใช้อีเมลอื่น");
                header('Location: ' . Router::url('/users'));
                exit;
            }
        } else {
            // Defensive: Check if column allows null on the current host database
            try {
                $col = Database::fetch("SHOW COLUMNS FROM `users` LIKE 'email'");
                if ($col && strtolower($col['Null'] ?? '') === 'no') {
                    $slug = preg_replace('/[^a-zA-Z0-9]/', '', $name) ?: 'user';
                    $email = strtolower($slug) . '_' . time() . '_' . mt_rand(100, 999) . '@mpt.local';
                }
            } catch (\Throwable $e) {
                // Ignore check failure
            }
        }

        $roleId = !empty($_POST['role_id']) ? (int)$_POST['role_id'] : 1; // Default to Admin
        if (!self::roleExists($roleId)) {
            Session::flash('error', 'บทบาทผู้ใช้งานที่เลือกไม่ถูกต้อง');
            header('Location: ' . Router::url('/users'));
            exit;
        }
        $hash = password_hash($password, PASSWORD_BCRYPT);

        try {
            $userId = Database::insert('users', [
                'name'      => $name,
                'full_name' => $fullName,
                'email'     => $email,
                'password'  => $hash,
                'role_id'   => $roleId,
                'position'  => $position,
                'phone'     => $phone,
            ]);

            \App\Services\AuditLogService::log('CREATE_USER', 'User', $userId, null, ['name' => $name, 'full_name' => $fullName, 'role_id' => $roleId]);
            Session::flash('success', "เพิ่มผู้ใช้งาน '{$name}' เรียบร้อยแล้ว (รหัสผ่านเริ่มต้น: {$password})");
        } catch (\Throwable $e) {
            error_log("Failed to create user: " . $e->getMessage());
            
            // Auto-recovery: If host DB still enforces NOT NULL on email, retry with safe internal identifier
            if (str_contains($e->getMessage(), 'email') || str_contains($e->getMessage(), '1048')) {
                try {
                    $fallbackEmail = 'user_' . time() . '_' . mt_rand(1000, 9999) . '@mpt.local';
                    $userId = Database::insert('users', [
                        'name'      => $name,
                        'full_name' => $fullName,
                        'email'     => $fallbackEmail,
                        'password'  => $hash,
                        'role_id'   => $roleId,
                        'position'  => $position,
                        'phone'     => $phone,
                    ]);
                    \App\Services\AuditLogService::log('CREATE_USER', 'User', $userId, null, ['name' => $name, 'full_name' => $fullName, 'role_id' => $roleId]);
                    Session::flash('success', "เพิ่มผู้ใช้งาน '{$name}' เรียบร้อยแล้ว (รหัสผ่านเริ่มต้น: {$password})");
                    header('Location: ' . Router::url('/users'));
                    exit;
                } catch (\Throwable $retryE) {
                    error_log("Auto-recovery create user failed: " . $retryE->getMessage());
                }
            }

            Session::flash('error', "ไม่สามารถเพิ่มผู้ใช้งานได้: " . $e->getMessage());
        }

        header('Location: ' . Router::url('/users'));
        exit;
    }

    public function update(string $id): void
    {
        if (!Auth::isAdmin()) {
            Session::flash('error', 'เฉพาะผู้ดูแลระบบเท่านั้นที่สามารถแก้ไขข้อมูลผู้ใช้ได้');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        $userId = (int)$id;
        $user = Database::fetch("SELECT * FROM users WHERE id = ?", [$userId]);
        if (!$user) {
            Session::flash('error', 'ไม่พบผู้ใช้งาน');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        $name = trim($_POST['name'] ?? '');
        $fullName = isset($_POST['full_name']) ? (trim($_POST['full_name']) !== '' ? trim($_POST['full_name']) : null) : ($user['full_name'] ?? null);
        $position = trim($_POST['position'] ?? '');
        $newPassword = $_POST['password'] ?? '';

        if (empty($name)) {
            Session::flash('error', 'กรุณาระบุชื่อผู้ใช้งาน (Username)');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        // Check duplicate name for another user
        $existsName = Database::fetchColumn("SELECT COUNT(*) FROM users WHERE (name = ? OR email = ?) AND id != ?", [$name, $name, $userId]); // email too: login matches name or email
        if ($existsName > 0) {
            Session::flash('error', "ชื่อผู้ใช้งาน (Username) '{$name}' ถูกใช้งานโดยผู้ใช้อื่นแล้ว");
            header('Location: ' . Router::url('/users'));
            exit;
        }

        $updateData = [
            'name'      => $name,
            'full_name' => $fullName,
            'position'  => $position,
        ];

        // If email or phone was explicitly passed in POST, update it; otherwise keep existing or null
        if (isset($_POST['email'])) {
            $email = trim($_POST['email']);
            if (!empty($email)) {
                $exists = Database::fetchColumn("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?", [$email, $userId]);
                if ($exists > 0) {
                    Session::flash('error', "อีเมล '{$email}' ถูกใช้งานโดยผู้ใช้อื่นแล้ว");
                    header('Location: ' . Router::url('/users'));
                    exit;
                }
                $updateData['email'] = $email;
            } else {
                // If column allows null, set null; otherwise keep existing
                try {
                    $col = Database::fetch("SHOW COLUMNS FROM `users` LIKE 'email'");
                    if ($col && strtolower($col['Null'] ?? '') === 'yes') {
                        $updateData['email'] = null;
                    }
                } catch (\Throwable $e) {}
            }
        }

        if (isset($_POST['phone'])) {
            $phone = trim($_POST['phone']);
            $updateData['phone'] = !empty($phone) ? $phone : null;
        }

        if (!empty($_POST['role_id'])) {
            $newRoleId = (int)$_POST['role_id'];
            if (!self::roleExists($newRoleId)) {
                Session::flash('error', 'บทบาทผู้ใช้งานที่เลือกไม่ถูกต้อง');
                header('Location: ' . Router::url('/users'));
                exit;
            }
            // Never demote the last administrator (nobody could manage users afterwards)
            if (self::isAdminRole((int)$user['role_id']) && !self::isAdminRole($newRoleId) && self::countAdmins() <= 1) {
                Session::flash('error', 'ไม่สามารถเปลี่ยนบทบาทได้ เนื่องจากเป็นผู้ดูแลระบบคนสุดท้าย กรุณาเพิ่มผู้ดูแลระบบคนอื่นก่อน');
                header('Location: ' . Router::url('/users'));
                exit;
            }
            $updateData['role_id'] = $newRoleId;
        }

        if (!empty($newPassword)) {
            $updateData['password'] = password_hash($newPassword, PASSWORD_BCRYPT);
        }

        try {
            Database::update('users', $updateData, "id = ?", [$userId]);

            \App\Services\AuditLogService::log('UPDATE_USER', 'User', $userId, 
                ['name' => $user['name'], 'role_id' => $user['role_id']], 
                ['name' => $name, 'role_id' => $updateData['role_id'] ?? $user['role_id']]
            );
            Session::flash('success', "อัปเดตข้อมูลผู้ใช้ '{$name}' เรียบร้อยแล้ว");
        } catch (\Throwable $e) {
            error_log("Failed to update user: " . $e->getMessage());
            Session::flash('error', "ไม่สามารถอัปเดตข้อมูลผู้ใช้ได้: " . $e->getMessage());
        }

        header('Location: ' . Router::url('/users'));
        exit;
    }

    public function delete(string $id): void
    {
        if (!Auth::isAdmin()) {
            Session::flash('error', 'เฉพาะผู้ดูแลระบบเท่านั้นที่สามารถลบผู้ใช้งานได้');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        $userId = (int)$id;
        if ($userId === Auth::id()) {
            Session::flash('error', 'ไม่สามารถลบบัญชีของตนเองที่กำลังใช้งานอยู่ได้');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        $user = Database::fetch("SELECT * FROM users WHERE id = ?", [$userId]);
        if (!$user) {
            Session::flash('error', 'ไม่พบผู้ใช้งาน');
            header('Location: ' . Router::url('/users'));
            exit;
        }

        // ป้องกัน Data Integrity (Rule #18): ตรวจสอบว่าผู้ใช้มีภาระผูกพันเป็นผู้รับผิดชอบโครงการหรือกิจกรรมหรือไม่
        $assignedProjects = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM projects WHERE responsible_user_id = ?",
            [$userId]
        );
        $assignedActivities = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM activities WHERE responsible_user_id = ?",
            [$userId]
        );

        if ($assignedProjects > 0 || $assignedActivities > 0) {
            $details = [];
            if ($assignedProjects > 0) {
                $details[] = "โครงการ/กิจกรรมหลัก {$assignedProjects} รายการ";
            }
            if ($assignedActivities > 0) {
                $details[] = "กิจกรรมย่อย {$assignedActivities} รายการ";
            }
            $detailStr = implode(' และ ', $details);
            Session::flash('error', "ไม่สามารถลบผู้ใช้งาน '{$user['name']}' ได้ เนื่องจากมีชื่อเป็นผู้รับผิดชอบ{$detailStr} กรุณามอบหมายผู้รับผิดชอบใหม่ให้เรียบร้อยก่อนทำการลบ");
            header('Location: ' . Router::url('/users'));
            exit;
        }

        // หากมีประวัติการประเมินโครงการ ให้เคลียร์ foreign key ป้องกันประวัติเสียหาย
        try {
            Database::execute("UPDATE projects SET evaluated_by = NULL WHERE evaluated_by = ?", [$userId]);
        } catch (\Throwable $e) {}

        Database::execute("DELETE FROM users WHERE id = ?", [$userId]);
        \App\Services\AuditLogService::log('DELETE_USER', 'User', $userId, ['name' => $user['name'], 'email' => $user['email']]);

        Session::flash('success', "ลบผู้ใช้ '{$user['name']}' ออกจากระบบเรียบร้อยแล้ว");
        header('Location: ' . Router::url('/users'));
        exit;
    }

    private static function roleExists(int $roleId): bool
    {
        return (int)Database::fetchColumn("SELECT COUNT(*) FROM roles WHERE id = ?", [$roleId]) > 0;
    }

    /** Same rule as Auth::isAdmin(): role name admin/administrator, or role id 1. */
    private static function isAdminRole(int $roleId): bool
    {
        if ($roleId === 1) {
            return true;
        }
        $name = strtolower((string)Database::fetchColumn("SELECT name FROM roles WHERE id = ?", [$roleId]));
        return in_array($name, ['admin', 'administrator'], true);
    }

    private static function countAdmins(): int
    {
        return (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM users u LEFT JOIN roles r ON u.role_id = r.id
             WHERE u.role_id = 1 OR LOWER(r.name) IN ('admin', 'administrator')"
        );
    }
}
