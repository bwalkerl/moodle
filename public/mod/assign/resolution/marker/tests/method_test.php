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

namespace assignresolution_marker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/tests/resolution/helper.php');

/**
 * Tests for marker-based calculation instances.
 *
 * @package    assignresolution_marker
 * @category   test
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(method::class)]
final class method_test extends \advanced_testcase {
    use \mod_assign\resolution\helper;

    /**
    * Selector keys identify marker instances.
     *
     * @param array $arguments Persisted calculation arguments.
     * @param string $expected Expected selector key.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_instance_key_provider')]
    public function test_get_instance_key(array $arguments, string $expected): void {
        $this->assertSame($expected, method::get_instance_key($arguments));
    }

    /**
     * Selector key cases.
     *
     * @return array
     */
    public static function get_instance_key_provider(): array {
        return [
            'marker argument' => [
                ['marker' => 123],
                method::get_basename() . ':123',
            ],
            'numeric string marker' => [
                ['marker' => '123'],
                method::get_basename() . ':123',
            ],
            'unsupported argument' => [
                ['position' => 2],
                method::get_basename(),
            ],
            'invalid marker' => [['marker' => 'A/B'], method::get_basename()],
            'missing selector' => [['nested' => 'value'], method::get_basename()],
        ];
    }

    /**
     * Selector keys are decoded into instance arguments.
     */
    public function test_get_arguments_from_key(): void {
        $this->setup_resolution_requirements();
        $this->assertSame(['marker' => 123], method::get_arguments_from_key(method::get_basename() . ':123'));
        $this->assertNull(method::get_arguments_from_key(method::get_basename() . ':invalid'));
        $this->assertNull(method::get_arguments_from_key('maximum:123'));
    }

    /**
     * A marker selection follows the marker's completed mark and supports arguments.
     */
    public function test_marker_calculation(): void {
        $resolution = $this->setup_resolution_requirements([40, 80]);
        $markerids = $this->get_marker_ids();
        $arguments = ['marker' => $markerids[1]];
        $this->assertTrue($resolution->save_select($this->grade, method::get_instance_key($arguments)));
        $method = $resolution->get_current_calculation_method($this->grade->id);
        $this->assertInstanceOf(method::class, $method);

        $result = $method->calculate_grade($this->grade, $method->get_completed_mark_records($this->grade));
        $this->assertSame(80.0, $result->value);
        $this->assertSame([$markerids[1]], $result->contributing);
        $this->assertSame(
            fullname(\core_user::get_user($markerids[1])),
            $method::get_instance_name($this->assignment, $this->grade, $arguments),
        );
        $instances = method::get_available_instance_arguments($this->assignment, $this->grade);
        $this->assertSame([
            method::get_instance_key(['marker' => $markerids[0]]) => ['marker' => $markerids[0]],
            method::get_instance_key(['marker' => $markerids[1]]) => ['marker' => $markerids[1]],
        ], $instances);
        $this->assertContains($markerids[1], array_map(
            fn(array $instance) => $instance['marker'],
            $instances,
        ));
    }

    /**
     * A marker selection becomes invalid when that allocation is removed.
     */
    public function test_marker_unallocated(): void {
        $method = $this->setup_resolution_requirements([40, 80]);
        $markerids = $this->get_marker_ids();
        $arguments = ['marker' => $markerids[1]];
        $this->assertTrue($method->save_select($this->grade, method::get_instance_key($arguments)));
        $calculation = $method->get_current_calculation_method($this->grade->id);
        $this->assertInstanceOf(method::class, $calculation);
        $marks = $method->get_completed_mark_records($this->grade);
        $this->assertSame(
            fullname(\core_user::get_user($markerids[1])),
            $calculation::get_instance_name($this->assignment, $this->grade, $arguments),
        );
        $result = $calculation->calculate_grade($this->grade, $marks);
        $this->assertEquals(80, $result->value);
        $this->assertSame([$markerids[1]], $result->contributing);
        $this->assertEquals(80, $this->get_current_grade()->grade);

        // Unallocate markers.
        $flags = $this->assignment->get_user_flags($this->grade->userid, true);
        $flags->workflowstate = ASSIGN_MARKING_WORKFLOW_STATE_INMARKING;
        $this->assignment->update_user_flags($flags);
        $this->assignment->update_marker_allocations($this->grade->userid, [2 => [0]]);

        // The selected calculation can no longer resolve, so the grade and calculation selection are cleared.
        $this->assertFalse($calculation->can_resolve_grade($this->grade));
        $this->assertFalse($method->can_resolve_grade($this->grade));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
        $this->assertTrue($method->is_waiting_selection($this->get_current_grade()));
    }

    /**
     * An allocated marker without a mark record is a valid but unresolved selection.
     */
    public function test_marker_without_mark_record(): void {
        global $DB;

        $resolution = $this->setup_resolution_requirements([40, 80]);
        $markerids = $this->get_marker_ids();
        $arguments = ['marker' => $markerids[1]];
        $this->assertTrue($resolution->save_select($this->grade, method::get_instance_key($arguments)));
        $calculation = $resolution->get_current_calculation_method($this->grade->id);
        $this->assertInstanceOf(method::class, $calculation);
        $DB->delete_records('assign_mark', ['gradeid' => $this->grade->id, 'marker' => $markerids[1]]);
        $resolution->reset_state($this->grade->id);

        $this->assertInstanceOf(method::class, $resolution->get_current_calculation_method($this->grade->id));
        $this->assertFalse($calculation->can_resolve_grade($this->grade));
        $marks = $calculation->get_completed_mark_records($this->grade);
        $result = $calculation->calculate_grade($this->grade, $marks);
        $this->assertNull($result->value);
        $this->assertSame([], $result->contributing);
    }
}
