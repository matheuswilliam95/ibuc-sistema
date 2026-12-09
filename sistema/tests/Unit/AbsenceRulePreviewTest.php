<?php

namespace Tests\Unit;

use App\Attendance\AbsenceRulePreview;
use App\Attendance\AttendanceStatus;
use PHPUnit\Framework\TestCase;

class AbsenceRulePreviewTest extends TestCase
{
    public function test_thresholds_are_distinct_and_the_alert_is_unique_in_each_period(): void
    {
        $preview = new AbsenceRulePreview;
        $lessons = $preview->scenario('thresholds');
        $module = $preview->evaluate($lessons, 12, false, false, false);
        $this->assertSame([1 => 6], $module['alerts']);
        $this->assertFalse($module['checkpoints'][0]['review']);
        $this->assertTrue($module['checkpoints'][1]['review']);
        $this->assertTrue($module['checkpoints'][1]['final']);

        $blocks = $preview->evaluate($lessons, 12, true, false, false);
        $this->assertSame([1 => 6], $blocks['alerts']);
        $this->assertSame(7, $blocks['checkpoints'][1]['start']);
        $this->assertFalse($blocks['checkpoints'][1]['review']);
    }

    public function test_justified_absence_is_an_independent_choice_for_each_result(): void
    {
        $preview = new AbsenceRulePreview;
        $lessons = $preview->scenario('mixed');
        $alertOnly = $preview->evaluate($lessons, 12, false, true, false);
        $this->assertSame([1 => 3], $alertOnly['alerts']);
        $this->assertFalse($alertOnly['checkpoints'][0]['review']);
        $reviewOnly = $preview->evaluate($lessons, 12, false, false, true);
        $this->assertSame([], $reviewOnly['alerts']);
        $this->assertTrue($reviewOnly['checkpoints'][0]['review']);
    }

    public function test_partial_coverage_waits_and_corrections_recompute_the_indicator(): void
    {
        $preview = new AbsenceRulePreview;
        $lessons = $preview->scenario('pending');
        unset($lessons[3]);
        $pending = $preview->evaluate($lessons, 12, false, false, false);
        $this->assertSame([], $pending['alerts']);
        $this->assertFalse($pending['checkpoints'][0]['review']);
        $this->assertSame(1, $pending['checkpoints'][0]['pending']);

        $lessons[3] = AttendanceStatus::Present;
        $corrected = $preview->evaluate($lessons, 10, false, false, false);
        $this->assertSame([1 => 4], $corrected['alerts']);
        $this->assertTrue($corrected['checkpoints'][0]['review']);
        $this->assertSame(10, $corrected['checkpoints'][1]['number']);
        $this->assertTrue($corrected['checkpoints'][1]['final']);

        $lessons[5] = AttendanceStatus::Present;
        $revised = $preview->evaluate($lessons, 10, false, false, false);
        $this->assertSame([1 => 4], $revised['alerts']);
        $this->assertFalse($revised['checkpoints'][0]['review']);
    }
}
