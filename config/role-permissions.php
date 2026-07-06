<?php

return [
    'superadmin' => [
        'dashboard',
        'users',
        'roles',
        'permissions',
        'companies',
        'plans',
        'plan_requests',
        'plan_orders',
        'currencies',
        'referral',
        'coupons',
        'settings'
    ],
    
    // Modules a company/owner admin may view and assign when building sub-roles.
    // These MUST match the `module` values on rows in the `permissions` table
    // (they are singular in this app: `user`, `role`, `invoice`, ... not the
    // plurals the old list used, which is why the create-role form only showed
    // 5 modules). This list mirrors the modules the seeded `owner` role covers.
    'company' => [
        'dashboards',
        'user',
        'role',
        'permission',
        'workspace',
        'projects',
        'project_report',
        'tasks',
        'task_calendar',
        'todos',
        'bugs',
        'timesheet',
        'budget',
        'expense',
        'expense_approval',
        'invoice',
        'tax',
        'report',
        'notes',
        'media',
        'contacts',
        'contact',
        'contracts',
        'contract_types',
        'contract_notes',
        'contract_comments',
        'contract_attachments',
        'contracts_signature',
        'calendar',
        'zoom_meeting',
        'google_meeting',
        'notification_template',
        'email_template',
        'webhook',
        'referral',
        'newsletter',
        'currency',
        'language',
        'landing_page',
        'custom_page',
        'settings',
    ],
];