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
use assignresolution_maximum\method as maximum;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * Tests for resolution calculation methods.
 *
 * @package    mod_assign
 * @category   test
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(calculation_method::class)]
final class calculation_method_test extends \advanced_testcase {
    use helper;

    /**
     * Test the resolve grade process, including that calculations apply rounding.
     *
     * @param string $classname Calculation class.
     * @param array $values Mark values.
     * @param float|null $expectedcalculation Expected calculated grade value.
     * @param float|null $expectedgrade Expected calculated grade value.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resolve_grade_provider')]
    public function test_resolve_grade(
        string $classname,
        array $values,
        ?float $expectedcalculation,
        ?float $expectedgrade,
    ): void {
        $calculation = $this->setup_calculation_requirements($classname, $values, [
            'multimarkrounding' => rounding::NATURAL->value,
        ]);
        $this->assignment->clear_agreed_grade($this->grade);
        $marks = $calculation->get_completed_mark_records($this->grade);

        // Confirm rounding is automatically applied for methods that support rounding.
        $result = $calculation->calculate_grade($this->grade, $marks);
        $this->assertSame($expectedcalculation, $result->value);

        // The resolved grade should match the calculated grade.
        $resolved = $calculation->resolve_grade($this->grade, false);
        $this->assertEquals(count($values) >= 2, $resolved);
        $this->assertEquals($expectedgrade, $this->get_current_grade()->grade);

        // Confirm marker flags are updated.
        $expectedconsidered = $resolved ? $this->get_marker_ids() : [];
        $this->assertSame($expectedconsidered, $calculation->get_considered_markers($this->grade->id));
        $expectedcontributing = $resolved ? $result->contributing : [];
        $this->assertSame($expectedcontributing, $calculation->get_contributing_markers($this->grade->id));
    }

    /**
     * Provider for testing resolve grade behavior.
     *
     * @return array
     */
    public static function resolve_grade_provider(): array {
        return [
            'calculation method with rounding' => [average::class, [40, 81], 61.0, 61.0],
            'calculation method without rounding' => [maximum::class, [40, 81.5], 81.5, 81.5],
            'calculation method with no marks' => [average::class, [], null, ASSIGN_GRADE_NOT_SET],
            'calculation method with one mark' => [average::class, [40], 40, ASSIGN_GRADE_NOT_SET],
        ];
    }
}
