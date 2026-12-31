<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'Super Admin';
    case Admin = 'Admin';
    case Manager = 'Manager';
    case Warehouse = 'Warehouse';
    case Salesman = 'SalesMen';
    case Director = 'Director';

    /**
     * Roles assignable from the Users admin page.
     * SalesMen are managed only via the dedicated Salesmen section.
     */
    public static function assignableRoles(): array
    {
        return [
            self::Admin->value,
            self::Manager->value,
            self::Warehouse->value,
            self::Director->value,
        ];
    }
}
