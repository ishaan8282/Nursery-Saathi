<?php

namespace App\Enums;

enum AccountRole: string
{
    case SuperAdmin = 'super_admin';
    case Manager = 'manager';
    case Customer = 'customer';
}
