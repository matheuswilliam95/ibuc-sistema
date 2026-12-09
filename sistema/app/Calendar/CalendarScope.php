<?php

namespace App\Calendar;

final readonly class CalendarScope
{
    public const DEFAULT_TIMEZONE = 'America/Sao_Paulo';

    public function __construct(
        public string $label = 'Agenda global',
        public string $timezone = self::DEFAULT_TIMEZONE,
        public ?int $regionId = null,
        public ?int $unitId = null,
        public ?int $classroomId = null,
    ) {}

    public function ancestors(): array
    {
        return array_values(array_filter(['global', $this->regionId ? 'region:'.$this->regionId : null,
            $this->unitId ? 'unit:'.$this->unitId : null, $this->classroomId ? 'classroom:'.$this->classroomId : null]));
    }

    public function key(): string
    {
        $keys = $this->ancestors();

        return end($keys);
    }

    public function columns(): array
    {
        return ['scope_key' => $this->key(), 'scope_label' => $this->label, 'region_id' => $this->regionId,
            'local_unit_id' => $this->unitId, 'classroom_id' => $this->classroomId];
    }
}
