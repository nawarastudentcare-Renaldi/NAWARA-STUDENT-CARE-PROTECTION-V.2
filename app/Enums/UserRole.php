<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case GuruBK = 'guru_bk';
    case Student = 'student';
    case Principal = 'principal';
    case AntiBullying = 'anti_bullying';
}
