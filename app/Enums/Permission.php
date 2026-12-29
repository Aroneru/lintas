<?php

namespace App\Enums;

enum Permission: string
{
    case EditShapes = 'shapes.edit';
    case ManageRooms = 'rooms.manage';
    case ManageRules = 'rules.manage';
    case ManageSchedules = 'schedules.manage';
    case ManageTravel = 'travel.manage';
    case ManageUsers = 'users.manage';
    case ViewChangeLog = 'change_log.view';
}
