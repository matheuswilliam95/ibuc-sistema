<?php

namespace App\Access;

final class RoleCatalog
{
    public const LABELS = [
        'global_admin' => 'Administração global', 'regional_director' => 'Direção regional',
        'local_director' => 'Direção local', 'coordinator' => 'Coordenação',
        'teacher' => 'Professor', 'assistant' => 'Auxiliar', 'secretary' => 'Secretaria', 'unit_team' => 'Equipe do núcleo',
    ];

    public static function permissions(string $role): array
    {
        $view = ['structure.view'];
        $library = ['library.view', 'library.upload', 'library.withdraw'];
        $announcements = ['announcements.view', 'announcements.publish'];
        $topics = ['topics.view', 'topics.publish', 'topics.converse'];
        $calendar = ['calendar.view', 'calendar.publish'];

        return match ($role) {
            'global_admin' => [...$view, ...$calendar, 'organization.manage', 'curriculum.manage', 'offerings.create', 'classrooms.manage', 'assignments.manage'],
            'regional_director' => [...$view, ...$library, ...$announcements, ...$topics, ...$calendar, 'calendar.configure', 'topics.moderate', 'organization.manage', 'curriculum.manage', 'offerings.create', 'classrooms.manage', 'students.view', 'assignments.manage', 'invitations.manage', 'staff-invitations.manage'],
            'local_director' => [...$view, ...$library, ...$announcements, ...$topics, ...$calendar, 'calendar.complement', 'topics.moderate', 'offerings.create', 'classrooms.manage', 'students.view', 'assignments.manage', 'invitations.manage', 'staff-invitations.manage', 'orders.request'],
            'teacher' => [...$view, ...$library, ...$announcements, ...$topics, ...$calendar, 'students.view', 'activities.manage', 'attendance.manage', 'followups.manage', 'orders.request'],
            'assistant' => [...$view, 'library.view', 'announcements.view', 'topics.view', 'calendar.view', 'students.view', 'attendance.draft', 'orders.request'],
            'coordinator' => [...$view, ...$library, ...$announcements, ...$topics, ...$calendar, 'topics.moderate', 'students.view', 'attendance.view', 'followups.manage', 'orders.request'],
            'secretary' => [...$view, 'library.view', 'announcements.view', 'calendar.view', 'students.view', 'invitations.manage', 'enrollments.manage', 'profiles.admin.view', 'profiles.admin.update', 'orders.request', 'orders.fulfill'],
            'unit_team' => ['responsibilities.own'],
            default => [],
        };
    }

    public static function scopes(string $role): string
    {
        return match ($role) {
            'global_admin' => 'global', 'regional_director' => 'region',
            'local_director', 'secretary', 'unit_team' => 'unit',
            'coordinator', 'teacher', 'assistant' => 'classroom',
            default => '',
        };
    }

    public static function delegates(string $role): array
    {
        return match ($role) {
            'global_admin' => ['global_admin', 'regional_director'],
            'regional_director' => ['local_director', 'coordinator', 'teacher', 'assistant', 'secretary'],
            'local_director' => ['coordinator', 'teacher', 'assistant', 'secretary'],
            default => [],
        };
    }
}
