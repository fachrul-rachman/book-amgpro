<?php

namespace App\Enums;

enum Role: string
{
    case MainAdmin = 'main_admin';
    case EventAdmin = 'event_admin';

    /** Name of the route a user of this role lands on after login. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::MainAdmin => 'admin.dashboard',
            self::EventAdmin => 'checkin.index',
        };
    }
}
