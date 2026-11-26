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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * Tests for the shared resolution method behavior.
 *
 * @package    mod_assign
 * @category   test
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(method::class)]
final class method_test extends \advanced_testcase {
    use helper;

    /**
     * Resolution methods retain assignment context and receive grade context per operation.
     */
    public function test_method_constructor(): void {
        $constructor = new \ReflectionMethod(method::class, '__construct');
        $this->assertSame(1, $constructor->getNumberOfRequiredParameters());
        $this->assertSame(['assignment'], array_map(
            fn(\ReflectionParameter $parameter) => $parameter->getName(),
            $constructor->getParameters(),
        ));
        $property = new \ReflectionProperty(method::class, 'assignment');
        $this->assertTrue($property->isPromoted());
        $this->assertTrue($property->isReadOnly());
        $this->assertTrue($property->isProtected());
    }

    /**
     * Resolution methods can set marker flags and get markers based on flags.
     */
    public function test_marker_flags(): void {
        global $DB;

        $method = $this->setup_resolution_requirements([40, 80]);
        $this->assertSame([], $method->get_considered_markers($this->grade));
        $this->assertSame([], $method->get_contributing_markers($this->grade));

        // Test setting flags directly.
        $markerids = $this->get_marker_ids();
        $method->set_marker_flags($this->grade, [$markerids[1]], [$markerids[1]]);
        $this->assertSame([$markerids[1]], $method->get_considered_markers($this->grade));
        $this->assertSame([$markerids[1]], $method->get_contributing_markers($this->grade));

        // Marker flags should not depend on current allocations.
        $DB->delete_records('assign_allocated_marker', ['assignment' => $this->grade->assignment]);
        $method->reset_state($this->grade->id);
        $this->assertSame([$markerids[1]], $method->get_considered_markers($this->grade));
        $this->assertSame([$markerids[1]], $method->get_contributing_markers($this->grade));

        // Flags can be cleared.
        $method->set_marker_flags($this->grade, [$markerids[1]], []);
        $this->assertSame([$markerids[1]], $method->get_considered_markers($this->grade));
        $this->assertSame([], $method->get_contributing_markers($this->grade));
    }

    /**
     * Grade resolution is controlled by the shared final implementation.
     */
    public function test_resolve_grade_is_final(): void {
        $this->assertTrue((new \ReflectionMethod(method::class, 'resolve_grade'))->isFinal());
    }

    /**
     * Tests stale grade clearing and preservation conditions.
     */
    public function test_resolve_grade_clears_stale_grades(): void {
        // Create a resolution that doesn't meet resolution requirements.
        $method = $this->setup_resolution_requirements();

        // Clear an existing positive stale grade.
        $this->set_current_grade(75);
        $this->assertTrue($method->resolve_grade($this->grade, true));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // Clear a stale grade of zero.
        $this->set_current_grade(0);
        $this->assertTrue($method->resolve_grade($this->grade, true));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // Preserve an existing grade when flag is false.
        $this->set_current_grade(75);
        $this->assertFalse($method->resolve_grade($this->grade, false));
        $this->assertEquals(75, $this->get_current_grade()->grade);

        // Do not clear a grade that is already unset.
        $this->set_current_grade(ASSIGN_GRADE_NOT_SET);
        $this->assertFalse($method->resolve_grade($this->grade, true));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // Do not clear when no grade record value exists.
        $this->set_current_grade(null);
        $this->assertFalse($method->resolve_grade($this->grade, true));
        $this->assertNull($this->get_current_grade()->grade);
    }

    /**
     * Tests that resolve grade uses the correct can resolve grade method to check readiness.
     */
    public function test_resolve_grade_readiness(): void {
        $method = $this->setup_calculation_requirements(\assignresolution_average\method::class, [40]);
        $arguments = ['marker' => $this->get_marker_ids()[0]];
        $markermethod = new \assignresolution_marker\method($this->assignment);

        $this->assertFalse($markermethod->can_resolve_grade($this->grade));
        $this->assertFalse($method->can_resolve_grade($this->grade));
        $this->assertFalse($method->resolve_grade($this->grade, false));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // When a calculation method is manually selected that should be preferred by default.
        $method->save_select($this->grade, $markermethod->get_instance_key($arguments));
        $this->assertTrue($method->can_resolve_grade($this->grade));
        $this->assertTrue($method->resolve_grade($this->grade, false));
        $this->assertEquals(40, $this->get_current_grade()->grade);

        // Manual modifications should use the default resolution method can resolve grade..
        $this->grade->grade = 55;
        $method->save_manual_grade($this->grade);
        $this->assertFalse($method->can_resolve_grade($this->grade));
    }
}
