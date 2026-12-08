<?php

namespace App\Access;

final readonly class AccessContext
{
    public function __construct(public int $userId, public string $kind, public int $id)
    {
        if (! in_array($kind, ['assignment', 'family'], true) || $userId < 1 || $id < 1) {
            throw new \InvalidArgumentException('Contexto inválido.');
        }
    }

    public function key(): string
    {
        return $this->userId.':'.$this->kind.':'.$this->id;
    }

    public function toArray(): array
    {
        return ['user_id' => $this->userId, 'kind' => $this->kind, 'id' => $this->id];
    }
}
