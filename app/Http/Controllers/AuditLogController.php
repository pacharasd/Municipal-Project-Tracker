<?php

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Router;
use App\Core\Session;

class AuditLogController
{
    public function index(): void
    {
        if (!Auth::isAdmin()) {
            Session::flash('error', 'เฉพาะผู้ดูแลระบบ (Administrator) เท่านั้นที่สามารถดู Audit Log ได้');
            header('Location: ' . Router::url('/dashboard'));
            exit;
        }

        // The page searches/pages in the browser, so load the log in batches of 500 (newest first)
        $batchSize = 500;
        $totalLogs = (int)Database::fetchColumn("SELECT COUNT(*) FROM audit_logs");
        $totalBatches = max(1, (int)ceil($totalLogs / $batchSize));
        $batch = min($totalBatches, max(1, (int)($_GET['batch'] ?? 1)));
        $offset = ($batch - 1) * $batchSize; // int-cast above, safe to inline

        $logs = Database::query(
            "SELECT a.*, u.name as user_name, u.email as user_email, r.display_name as role_label
             FROM audit_logs a
             LEFT JOIN users u ON a.user_id = u.id
             LEFT JOIN roles r ON u.role_id = r.id
             ORDER BY a.id DESC LIMIT {$batchSize} OFFSET {$offset}"
        );

        View::render('audit_logs.index', [
            'logs'         => $logs,
            'batch'        => $batch,
            'totalBatches' => $totalBatches,
            'totalLogs'    => $totalLogs,
        ]);
    }
}
