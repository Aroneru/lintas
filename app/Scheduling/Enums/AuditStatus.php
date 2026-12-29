<?php

namespace App\Scheduling\Enums;

enum AuditStatus: string
{
    case Waiting = 'waiting';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
}
