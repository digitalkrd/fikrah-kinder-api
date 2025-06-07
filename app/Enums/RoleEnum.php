<?php

namespace App\Enums;

enum RoleEnum: int
{
    case ADMIN = 1;
    case TEACHER = 2;
    case STUDENT = 3;
    case MANAGEMENT = 4;
    case ACCOUNTANT = 5;
    case HR = 6;
}