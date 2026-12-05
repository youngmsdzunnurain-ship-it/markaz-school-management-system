<?php
declare(strict_types=1);

function dashboardRoleAccessCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$dashboardJs = file_get_contents($root . '/public/js/dashboard.js');

dashboardRoleAccessCheck(is_string($dashboardJs), 'dashboard JavaScript exists');
dashboardRoleAccessCheck(
    !str_contains($dashboardJs, 'permissions.management_permissions?.calendar === true);\\n'),
    'management calendar permission block uses a real line break, not an escaped newline'
);
dashboardRoleAccessCheck(
    str_contains($dashboardJs, 'document.body.classList.add("role-access-ready");'),
    'dashboard completes role-based navigation initialisation'
);
dashboardRoleAccessCheck(
    str_contains($dashboardJs, 'statCards[0].textContent = data.stats.students;'),
    'dashboard statistics are populated from the authenticated statistics response'
);

echo "PASS: dashboard role access source and live statistics contracts\n";
