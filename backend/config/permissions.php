<?php

use App\Enums\UserRole;

$platform = [
    'platform.dashboard.view',
    'platform.companies.view', 'platform.companies.approve', 'platform.companies.reject',
    'platform.companies.suspend', 'platform.companies.reactivate',
    'platform.users.view', 'platform.users.manage',
    'platform.plans.view', 'platform.plans.manage',
    'platform.subscriptions.view', 'platform.subscriptions.manage',
    'platform.payments.view', 'platform.notifications.view', 'platform.profile.manage',
];

$company = [
    'company.dashboard.view',
    'company.employees.view', 'company.employees.manage', 'company.permissions.manage',
    'company.warehouses.view', 'company.warehouses.manage',
    'company.categories.view', 'company.categories.manage',
    'company.parts.view', 'company.parts.manage',
    'company.suppliers.view', 'company.suppliers.manage',
    'company.inventory.view', 'company.inventory.receive', 'company.inventory.issue',
    'company.inventory.transfer', 'company.inventory.adjust',
    'company.purchase_orders.view', 'company.purchase_orders.create',
    'company.purchase_orders.approve', 'company.purchase_orders.manage',
    'company.shipments.view', 'company.shipments.receive', 'company.shipments.confirm',
    'company.reports.view', 'company.forecasting.view', 'company.ai.use',
    'company.notifications.view',
    'company.subscription.view', 'company.subscription.manage', 'company.settings.manage',
];

$nonDelegable = [
    'company.employees.view', 'company.employees.manage', 'company.permissions.manage',
    'company.categories.manage', 'company.parts.manage', 'company.purchase_orders.approve',
    'company.subscription.view', 'company.subscription.manage', 'company.settings.manage',
];

$common = [
    'company.dashboard.view', 'company.warehouses.view', 'company.categories.view',
    'company.parts.view', 'company.inventory.view', 'company.notifications.view',
];

$manager = [
    ...$common,
    'company.warehouses.manage', 'company.inventory.receive', 'company.inventory.issue',
    'company.inventory.transfer', 'company.inventory.adjust', 'company.purchase_orders.view',
    'company.shipments.view', 'company.shipments.receive', 'company.shipments.confirm',
    'company.reports.view',
];

$employee = [
    ...$common,
    'company.inventory.receive', 'company.inventory.issue',
    'company.shipments.view', 'company.shipments.receive',
];

$purchasing = [
    ...$common,
    'company.suppliers.view', 'company.suppliers.manage',
    'company.purchase_orders.view', 'company.purchase_orders.create',
    'company.shipments.view', 'company.forecasting.view',
];

$ceilings = [
    UserRole::WarehouseManager->value => [...$manager, 'company.forecasting.view', 'company.ai.use'],
    UserRole::WarehouseEmployee->value => [...$employee, 'company.reports.view'],
    UserRole::PurchasingOfficer->value => [...$purchasing, 'company.purchase_orders.manage', 'company.reports.view'],
];

return [
    'platform' => $platform,
    'company' => $company,
    'defaults' => [
        UserRole::SuperAdmin->value => $platform,
        UserRole::CompanyAdmin->value => $company,
        UserRole::WarehouseManager->value => $manager,
        UserRole::WarehouseEmployee->value => $employee,
        UserRole::PurchasingOfficer->value => $purchasing,
    ],
    'ceilings' => $ceilings,
    'non_delegable' => $nonDelegable,
    'entitlements' => [
        'company.forecasting.view' => 'has_forecasting',
        'company.ai.use' => 'has_ai_chatbot',
    ],
];
