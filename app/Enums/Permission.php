<?php

namespace App\Enums;

enum Permission: string
{
    case EditShapes = 'shapes.edit';
    case ManageRooms = 'rooms.manage';
    case ManageUsers = 'users.manage';
    case ViewChangeLog = 'change_log.view';
}
