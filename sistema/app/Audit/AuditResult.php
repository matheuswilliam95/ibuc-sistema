<?php

namespace App\Audit;

enum AuditResult: string
{
    case Succeeded = 'succeeded';
    case Denied = 'denied';
    case Invalid = 'invalid';
    case Conflict = 'conflict';
}
