<?php

/*
 * Settings → Access & Users: one row per menu section. Each row's key is what's stored in
 * users.permissions ("cases" = View, "cases:edit", "cases:delete"); "levels" are the boxes shown.
 * Dashboard is always shown; System Settings is for Super Admins only.
 */
return [
    'sections' => [
        'cases' => ['label' => 'Medical Cases', 'covers' => 'Overview · New Instructions · case pages', 'levels' => ['view', 'edit', 'delete']],
        'assignments' => ['label' => 'Expert Assignments', 'covers' => 'Expert tab of a case', 'levels' => ['view', 'edit', 'delete']],
        'appointments' => ['label' => 'Appointments', 'covers' => '', 'levels' => ['view', 'edit', 'delete']],
        'reports' => ['label' => 'Reports', 'covers' => 'Report tracking', 'levels' => ['view', 'edit', 'delete']],
        'diagnostics' => ['label' => 'Diagnostics', 'covers' => 'DX records', 'levels' => ['view', 'edit', 'delete']],
        'rehab' => ['label' => 'Rehabilitation', 'covers' => 'RX records', 'levels' => ['view', 'edit', 'delete']],
        'invoices' => ['label' => 'Financials', 'covers' => 'Invoices · Xero invoice sending and payments', 'levels' => ['view', 'edit', 'delete']],
        'company_financials' => ['label' => 'Company Financials', 'covers' => 'Totals, costs, overheads · Xero connection and sync', 'levels' => ['view', 'edit']],
        'experts' => ['label' => 'Medical Experts', 'covers' => 'Expert directory', 'levels' => ['view', 'edit', 'delete']],
        'clients' => ['label' => 'Clients', 'covers' => 'Instructing parties (IPs)', 'levels' => ['view', 'edit', 'delete']],
        'directories' => ['label' => 'Master Directories', 'covers' => 'Diagnostic and rehab companies, insurers, clinics, other', 'levels' => ['view', 'edit', 'delete']],
        'tasks' => ['label' => 'Tasks', 'covers' => '', 'levels' => ['view', 'edit', 'delete']],
        'mi_reports' => ['label' => 'MI Reports', 'covers' => '', 'levels' => ['view']],
        'calendar' => ['label' => 'Calendar', 'covers' => '', 'levels' => ['view']],
    ],

    // Ticked on the Create login form: everyday work, but not money or deleting.
    'new_user_defaults' => ['cases', 'cases:edit', 'assignments', 'assignments:edit', 'appointments', 'appointments:edit', 'reports', 'reports:edit',
        'diagnostics', 'diagnostics:edit', 'rehab', 'rehab:edit', 'experts', 'experts:edit', 'clients', 'clients:edit', 'directories', 'directories:edit', 'tasks', 'tasks:edit', 'mi_reports', 'calendar'],
];
