<?php

namespace App\Access;

final class RoleCatalog
{
    public const LABELS = [
        'global_admin' => 'Administração global', 'regional_director' => 'Direção regional',
        'local_director' => 'Direção local', 'coordinator' => 'Coordenação',
        'teacher' => 'Professor', 'assistant' => 'Auxiliar', 'secretary' => 'Secretaria',
    ];

    public static function permissions(string $role): array
    {
        $view = ['structure.view'];
        $library = ['library.view', 'library.upload', 'library.withdraw'];
        $announcements = ['announcements.view', 'announcements.publish'];
        $topics = ['topics.view', 'topics.publish', 'topics.converse'];

        return match ($role) {
            'global_admin' => [...$view, 'organization.manage', 'curriculum.manage', 'classrooms.manage', 'assignments.manage'],
            'regional_director' => [...$view, ...$library, ...$announcements, ...$topics, 'topics.moderate', 'organization.manage', 'curriculum.manage', 'classrooms.manage', 'students.view', 'assignments.manage', 'invitations.manage', 'staff-invitations.manage'],
            'local_director' => [...$view, ...$library, ...$announcements, ...$topics, 'topics.moderate', 'classrooms.manage', 'students.view', 'assignments.manage', 'invitations.manage', 'staff-invitations.manage'],
            'teacher' => [...$view, ...$library, ...$announcements, ...$topics, 'students.view', 'activities.manage', 'attendance.manage'],
            'assistant' => [...$view, 'library.view', 'announcements.view', 'topics.view', 'students.view', 'attendance.draft'],
            'coordinator' => [...$view, ...$library, ...$announcements, ...$topics, 'topics.moderate', 'students.view'],
            'secretary' => [...$view, 'library.view', 'announcements.view', 'students.view', 'invitations.manage', 'enrollments.manage', 'profiles.admin.view', 'profiles.admin.update'],
            default => [],
        };
    }

    public static function scopes(string $role): string
    {
        return match ($role) {
            'global_admin' => 'global', 'regional_director' => 'region',
            'local_director', 'secretary' => 'unit',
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
