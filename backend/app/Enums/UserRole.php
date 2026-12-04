<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case CompanyAdmin = 'company_admin';
    case WarehouseManager = 'warehouse_manager';
    case WarehouseEmployee = 'warehouse_employee';
    case PurchasingOfficer = 'purchasing_officer';
}
