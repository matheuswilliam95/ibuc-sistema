<?php

namespace App\Topics;

use App\Audit\AuditAction;

enum TopicChange: string
{
    case Close = 'close';
    case Reopen = 'reopen';
    case Hide = 'hide';
    case Restore = 'restore';

    public function label(): string
    {
        return match ($this) {
            self::Close => 'Encerrar respostas',
            self::Reopen => 'Reabrir respostas',
            self::Hide => 'Ocultar tópico',
            self::Restore => 'Restaurar tópico',
        };
    }

    public function auditAction(): AuditAction
    {
        return match ($this) {
            self::Close => AuditAction::TopicClosed,
            self::Reopen => AuditAction::TopicReopened,
            self::Hide => AuditAction::TopicHidden,
            self::Restore => AuditAction::TopicRestored,
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::Close, self::Reopen => 'closed_at',
            self::Hide, self::Restore => 'hidden_at',
        };
    }

    public function setsTimestamp(): bool
    {
        return $this === self::Close || $this === self::Hide;
    }
}
