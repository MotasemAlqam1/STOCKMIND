<?php

namespace App\Enums;

enum PermissionEffect: string
{
    case Grant = 'grant';
    case Revoke = 'revoke';
}
