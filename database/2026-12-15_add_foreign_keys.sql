-- =====================================================================
-- Add foreign keys (data integrity) — run MANUALLY, the app never runs this file.
--
-- What it does: adds 12 foreign keys so the database itself refuses rows that point
-- at a project / budget / user / role / fiscal year / category that does not exist.
-- It changes NO data and NO column. Tested on a copy of the production data (15 Dec 2026).
--
-- Before running:
--   1. Back up:   mysqldump -u <user> -p <db> > backup_before_fk.sql
--   2. Run STEP 1 below. Every row must show 0. If not, stop: the ALTERs would fail.
--   3. Run STEP 2.
--
-- Left out on purpose (would need data changes or change how deletes behave today):
--   - projects.department_id / users.department_id : existing rows point at departments
--     that do not exist (all projects on 15 Dec 2026).
--   - UNIQUE(project_code) : real codes are shared (e.g. one code used by 23 projects).
--   - audit_logs.user_id, budget_disbursements.created_by, notifications.*,
--     attachments.activity_id : the app deletes users/activities without touching these.
--
-- Delete behaviour stays as it is today:
--   - Deleting a project already deletes its activities/budgets/disbursements/attachments/
--     sub-projects first in the app; CASCADE here is only a safety net.
--   - Users responsible for projects/activities and categories in use are already refused
--     by the app before delete; RESTRICT here enforces the same rule in the database.
-- =====================================================================

-- ---------- STEP 1: check (read-only). Every orphans value must be 0. ----------
SELECT 'activities.project_id' AS rel, COUNT(*) AS orphans FROM activities c LEFT JOIN projects p ON p.id = c.project_id WHERE p.id IS NULL
UNION ALL SELECT 'activities.responsible_user_id', COUNT(*) FROM activities c LEFT JOIN users u ON u.id = c.responsible_user_id WHERE c.responsible_user_id IS NOT NULL AND u.id IS NULL
UNION ALL SELECT 'budgets.project_id', COUNT(*) FROM budgets c LEFT JOIN projects p ON p.id = c.project_id WHERE p.id IS NULL
UNION ALL SELECT 'budget_disbursements.project_id', COUNT(*) FROM budget_disbursements c LEFT JOIN projects p ON p.id = c.project_id WHERE p.id IS NULL
UNION ALL SELECT 'budget_disbursements.budget_id', COUNT(*) FROM budget_disbursements c LEFT JOIN budgets b ON b.id = c.budget_id WHERE b.id IS NULL
UNION ALL SELECT 'attachments.project_id', COUNT(*) FROM attachments c LEFT JOIN projects p ON p.id = c.project_id WHERE p.id IS NULL
UNION ALL SELECT 'projects.parent_id', COUNT(*) FROM projects c LEFT JOIN projects p ON p.id = c.parent_id WHERE c.parent_id IS NOT NULL AND p.id IS NULL
UNION ALL SELECT 'projects.fiscal_year_id', COUNT(*) FROM projects c LEFT JOIN fiscal_years f ON f.id = c.fiscal_year_id WHERE f.id IS NULL
UNION ALL SELECT 'projects.category_id', COUNT(*) FROM projects c LEFT JOIN project_categories k ON k.id = c.category_id WHERE k.id IS NULL
UNION ALL SELECT 'projects.responsible_user_id', COUNT(*) FROM projects c LEFT JOIN users u ON u.id = c.responsible_user_id WHERE c.responsible_user_id IS NOT NULL AND u.id IS NULL
UNION ALL SELECT 'projects.evaluated_by', COUNT(*) FROM projects c LEFT JOIN users u ON u.id = c.evaluated_by WHERE c.evaluated_by IS NOT NULL AND u.id IS NULL
UNION ALL SELECT 'users.role_id', COUNT(*) FROM users c LEFT JOIN roles r ON r.id = c.role_id WHERE r.id IS NULL;

-- ---------- STEP 2: add the foreign keys (safe to re-run: IF NOT EXISTS). ----------
ALTER TABLE `projects`
    ADD CONSTRAINT `fk_projects_parent`      FOREIGN KEY IF NOT EXISTS (`parent_id`)           REFERENCES `projects` (`id`)           ON DELETE CASCADE  ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_projects_fiscal_year` FOREIGN KEY IF NOT EXISTS (`fiscal_year_id`)      REFERENCES `fiscal_years` (`id`)       ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_projects_category`    FOREIGN KEY IF NOT EXISTS (`category_id`)         REFERENCES `project_categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_projects_responsible` FOREIGN KEY IF NOT EXISTS (`responsible_user_id`) REFERENCES `users` (`id`)              ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_projects_evaluated_by` FOREIGN KEY IF NOT EXISTS (`evaluated_by`)       REFERENCES `users` (`id`)              ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `activities`
    ADD CONSTRAINT `fk_activities_project`     FOREIGN KEY IF NOT EXISTS (`project_id`)          REFERENCES `projects` (`id`) ON DELETE CASCADE  ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_activities_responsible` FOREIGN KEY IF NOT EXISTS (`responsible_user_id`) REFERENCES `users` (`id`)    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE `budgets`
    ADD CONSTRAINT `fk_budgets_project` FOREIGN KEY IF NOT EXISTS (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `budget_disbursements`
    ADD CONSTRAINT `fk_disb_project` FOREIGN KEY IF NOT EXISTS (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_disb_budget`  FOREIGN KEY IF NOT EXISTS (`budget_id`)  REFERENCES `budgets` (`id`)  ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `attachments`
    ADD CONSTRAINT `fk_attachments_project` FOREIGN KEY IF NOT EXISTS (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `users`
    ADD CONSTRAINT `fk_users_role` FOREIGN KEY IF NOT EXISTS (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

-- ---------- ROLLBACK (only if needed): ----------
-- ALTER TABLE `projects` DROP FOREIGN KEY `fk_projects_parent`, DROP FOREIGN KEY `fk_projects_fiscal_year`, DROP FOREIGN KEY `fk_projects_category`, DROP FOREIGN KEY `fk_projects_responsible`, DROP FOREIGN KEY `fk_projects_evaluated_by`;
-- ALTER TABLE `activities` DROP FOREIGN KEY `fk_activities_project`, DROP FOREIGN KEY `fk_activities_responsible`;
-- ALTER TABLE `budgets` DROP FOREIGN KEY `fk_budgets_project`;
-- ALTER TABLE `budget_disbursements` DROP FOREIGN KEY `fk_disb_project`, DROP FOREIGN KEY `fk_disb_budget`;
-- ALTER TABLE `attachments` DROP FOREIGN KEY `fk_attachments_project`;
-- ALTER TABLE `users` DROP FOREIGN KEY `fk_users_role`;
