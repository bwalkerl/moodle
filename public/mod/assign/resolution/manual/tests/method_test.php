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

namespace assignresolution_manual;

use assignresolution_average\method as average;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/tests/resolution/helper.php');

/**
 * Tests for manual agreement method.
 *
 * @package    assignresolution_manual
 * @category   test
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(method::class)]
final class method_test extends \advanced_testcase {
    use \mod_assign\resolution\helper;

    /**
     * Manual resolution has no calculation method.
     */
    public function test_calculation(): void {
        $resolution = $this->setup_resolution_requirements([40, 80], ['multimarkmethod' => method::get_basename()]);
        $this->assertNull($resolution->determine_calculation_method($this->grade));
        $this->assertFalse($resolution->resolve_grade($this->grade, false));
    }

    /**
     * Choose remains available after a calculation selection and clears its calculated grade when restored.
     */
    public function test_choose_clears_selected_calculation(): void {
        $resolution = $this->setup_resolution_requirements([40, 80], ['multimarkmethod' => method::get_basename()]);
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
        $this->assertNull($resolution->get_resolution_record($this->grade->id));
        $this->assertSame('', $resolution->get_current_select_key($this->grade));
        $this->assertSame('', $resolution->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $resolution->get_select_options($this->grade));
        $this->assertArrayNotHasKey(method::get_basename(), $resolution->get_select_options($this->grade));

        $this->assertTrue($resolution->save_select($this->grade, average::get_basename()));
        $this->assertEquals(60.0, $this->get_current_grade()->grade);
        $this->assertSame(average::get_basename(), $resolution->get_current_select_key($this->grade));
        $this->assertSame(average::get_name(), $resolution->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $resolution->get_select_options($this->grade));
        $this->assertArrayNotHasKey(method::get_basename(), $resolution->get_select_options($this->grade));

        $this->assertTrue($resolution->save_select($this->grade, ''));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
        $this->assertSame('', $resolution->get_current_select_key($this->grade));
        $this->assertSame('', $resolution->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $resolution->get_select_options($this->grade));
        $this->assertArrayNotHasKey(method::get_basename(), $resolution->get_select_options($this->grade));
    }
}
