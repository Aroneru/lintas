<?php

namespace App\Enums;

/**
 * The roles and what each one may do. This is the only place where rights are
 * decided. SyncRoles copies it to the database, and super admins only choose
 * who has which role.
 */
enum Role: string
{
    case Student = 'student';
    case Lecturer = 'lecturer';
    case DepartmentAdmin = 'department_admin';
    case Scheduler = 'scheduler';
    case RoomManager = 'room_manager';
    case SuperAdmin = 'super_admin';

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Student, self::Lecturer, self::DepartmentAdmin => [],
            self::Scheduler => [Permission::EditShapes, Permission::ManageRules, Permission::ManageSchedules, Permission::ManageTravel],
            self::RoomManager => [Permission::EditShapes, Permission::ManageRooms],
            self::SuperAdmin => [Permission::EditShapes, Permission::ManageRules, Permission::ManageTravel, Permission::ManageUsers, Permission::ViewChangeLog],
        };
    }

    public function label(): string
    {
        return __('roles.'.$this->value);
    }
}
