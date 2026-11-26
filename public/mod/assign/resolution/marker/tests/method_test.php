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

use mod_assign\resolution\multi_instance_calculation_method;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/tests/resolution/method_testcase.php');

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
final class method_test extends \mod_assign\resolution\method_testcase {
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
     * A marker selection follows the marker's completed mark and supports arguments.
     */
    public function test_marker_calculation(): void {
        $this->setup_resolution_requirements([40, 80]);
        $markerids = $this->get_marker_ids();
        $method = new method($this->assignment, ['marker' => $markerids[1]]);

        $result = $method->calculate_grade($this->grade, $method->get_completed_mark_records($this->grade));
        $this->assertSame(80.0, $result->value);
        $this->assertSame([$markerids[1]], $result->contributing);
        $this->assertSame(
            fullname(\core_user::get_user($markerids[1])),
            $method->get_instance_name($this->grade),
        );
        $this->assertSame(['marker' => $markerids[1]], $method->get_arguments());
        $this->assertSame(method::get_basename() . ':' . $markerids[1], method::get_instance_key($method->get_arguments()));
        $instances = method::get_available_instances($this->assignment, $this->grade);
        $this->assertSame(array_map(fn(int $markerid): array => ['marker' => $markerid], $markerids), array_map(
            fn(multi_instance_calculation_method $instance): array => $instance->get_arguments(),
            $instances,
        ));
        $this->assertContains($markerids[1], array_map(
            fn(multi_instance_calculation_method $instance) => $instance->get_arguments()['marker'],
            $instances,
        ));
    }

    /**
     * A marker selection becomes unresolved when that allocation is removed.
     */
    public function test_marker_not_allocated(): void {
        $this->setup_resolution_requirements([40, 80]);
        $markerids = $this->get_marker_ids();
        $method = new method($this->assignment, ['marker' => $markerids[1]], 2);
        $marks = $method->get_completed_mark_records($this->grade);
        $this->assertSame(
            fullname(\core_user::get_user($markerids[1])),
            $method->get_instance_name($this->grade),
        );
        $result = $method->calculate_grade($this->grade, $marks);
        $this->assertSame(80.0, $result->value);
        $this->assertSame([$markerids[1]], $result->contributing);

        // Unallocate markers.
        $flags = $this->assignment->get_user_flags($this->grade->userid, true);
        $flags->workflowstate = ASSIGN_MARKING_WORKFLOW_STATE_INMARKING;
        $this->assignment->update_user_flags($flags);
        $this->assignment->update_marker_allocations($this->grade->userid, [1 => [0], 2 => [0]]);
        $method->clear_stored_records($this->grade);
        $this->assertFalse($method->can_resolve_grade($this->grade));

        $marks = $method->get_completed_mark_records($this->grade);
        $result = $method->calculate_grade($this->grade, $marks);
        $this->assertNull($result->value);
        $this->assertSame([], $result->contributing);
    }

    /**
     * An allocated marker without a mark record is a valid but unresolved selection.
     */
    public function test_marker_without_mark_record(): void {
        global $DB;

        $this->setup_resolution_requirements([40, 80]);
        $markerids = $this->get_marker_ids();
        $DB->delete_records('assign_mark', ['gradeid' => $this->grade->id, 'marker' => $markerids[1]]);
        $method = new method($this->assignment, ['marker' => $markerids[1]]);

        $this->assertFalse($method->can_resolve_grade($this->grade));
        $marks = $method->get_completed_mark_records($this->grade);
        $result = $method->calculate_grade($this->grade, $marks);
        $this->assertNull($result->value);
        $this->assertSame([], $result->contributing);
    }
}
