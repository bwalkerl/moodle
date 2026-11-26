<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_assign\resolution;

use assignresolution_average\method as average;
use assignresolution_marker\method as marker;
use assignresolution_manual\method as manual;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * Tests for persistent resolution records.
 *
 * @package    mod_assign
 * @category   test
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(record::class)]
final class record_test extends \advanced_testcase {
    use helper;

    /**
     * Manual resolution and manual-grade identities are persisted as separate states.
     */
    public function test_manual_flags(): void {
        $calculation = $this->setup_calculation_requirements(average::class, [40, 80]);
        $record = record::for_grade($this->grade->id);
        $record->update_resolution(manual::get_basename(), $calculation);

        $this->assertTrue($record->is_manual_resolution());
        $this->assertFalse($record->is_manual_grade());

        $record->update_resolution(manual::get_basename(), null);
        $this->assertTrue($record->is_manual_resolution());
        $this->assertTrue($record->is_manual_grade());

        $record->update_resolution(average::get_basename(), $calculation);
        $this->assertFalse($record->is_manual_resolution());
        $this->assertFalse($record->is_manual_grade());
    }


    /**
     * Recalculating with the same method preserves the original timestamp.
     */
    public function test_update_resolution_is_idempotent(): void {
        $method = $this->setup_calculation_requirements(average::class, [40, 80]);
        $record = record::for_grade($this->grade->id);
        $before = (object) $record->to_record();

        $record->update_resolution(average::get_basename(), $method);

        $this->assertEquals($before->timecreated, $record->get('timecreated'));
        $this->assertEquals($before->timemodified, $record->get('timemodified'));
        $this->assertEquals($before->usermodified, $record->get('usermodified'));
    }

    /**
     * Calculation arguments are compared by value rather than associative key order.
     */
    public function test_argument_comparison(): void {
        $clock = $this->mock_clock_with_frozen();
        $method = $this->setup_resolution_requirements([40, 80]);
        $markerids = $this->get_marker_ids();
        $calculation = new marker($this->assignment, [
            'marker' => $markerids[0],
            'position' => 1,
        ]);
        $record = new record(0, (object) ['gradeid' => $this->grade->id]);
        $record->update_resolution($method->get_basename(), $calculation);
        $modified = $record->get('timemodified');

        // Equivalent argument ordering should not create a new update..
        $reordered = new marker($this->assignment, [
            'position' => 1,
            'marker' => $markerids[0],
        ]);
        $clock->bump(1);
        $record->update_resolution($method->get_basename(), $reordered);
        $this->assertEquals($modified, $record->get('timemodified'));

        // A changed argument value must update the transition.
        $changed = new marker($this->assignment, [
            'marker' => $markerids[1],
            'position' => 2,
        ]);
        $clock->bump(1);
        $record->update_resolution($method->get_basename(), $changed);
        $this->assertSame([
            'marker' => $markerids[1],
            'position' => 2,
        ], $record->get_calculation_arguments());
    }

    /**
     * Persisted calculation identity exposes its class and arguments without instantiation.
     */
    public function test_calculation_identity(): void {
        $calculation = $this->setup_calculation_requirements(average::class, [40, 80]);
        $record = record::for_grade($this->grade->id);
        $record->update_resolution(manual::get_basename(), $calculation);

        $this->assertSame(average::class, $record->get_calculation_class());
        $this->assertSame([], $record->get_calculation_arguments());
    }

    /**
     * Joined resolution rows are wrapped as persistent records.
     */
    public function test_for_grade_accepts_joined_row(): void {
        $calculation = $this->setup_calculation_requirements(average::class, [40, 80]);
        $record = record::for_grade($this->grade->id);
        $record->update_resolution(manual::get_basename(), $calculation);
        $joined = $record->to_record();

        $loaded = record::for_grade($this->grade->id, $joined);
        $this->assertInstanceOf(record::class, $loaded);
        $this->assertSame($record->get('id'), $loaded->get('id'));
        $this->assertSame($record->get('method'), $loaded->get('method'));
        $this->assertSame($record->get('calculation'), $loaded->get('calculation'));
    }
}
