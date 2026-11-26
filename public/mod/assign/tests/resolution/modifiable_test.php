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
use assignresolution_manual\method as manual;
use assignresolution_maximum\method as maximum;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * Tests for resolution method modifications.
 *
 * @package    mod_assign
 * @category   test
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(method::class)]
final class modifiable_test extends \advanced_testcase {
    use helper;

    /**
     * Tests expected handling for checking whether the current resolution is manual.
     */
    public function test_is_current_resolution_manual(): void {
        $method = $this->setup_resolution_requirements([40, 80]);

        // Should return false when a resolution method isn't stored.
        $this->assertNull($method->get_resolution_record($this->grade->id));
        $this->assertFalse($method->is_current_resolution_manual($this->grade->id));

        // Should be true for direct manual edits.
        $this->grade->grade = 50;
        $method->save_manual_grade($this->grade);
        $this->assertEquals(50, $this->get_current_grade()->grade);
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertEquals(manual::get_basename(), $record->get('method'));
        $this->assertNull($record->get('calculation'));
        $this->assertTrue($method->is_current_resolution_manual($this->grade->id));

        // Should be true for manual selections.
        $method->save_select($this->grade, average::get_basename());
        $this->assertEquals(60, $this->get_current_grade()->grade);
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertEquals(manual::get_basename(), $record->get('method'));
        $this->assertEquals(average::get_basename(), $record->get('calculation'));
        $this->assertTrue($method->is_current_resolution_manual($this->grade->id));

        // Update assignment instance to average.
        $instance = clone $this->assignment->get_instance();
        $instance->instance = $instance->id;
        $instance->advancedgradingmethod_submissions = '';
        $instance->multimarkmethod = average::get_basename();
        $this->assignment->update_instance($instance);
        $method = $this->assignment->get_resolution_method();
        $this->assertSame(average::get_basename(), $method->get_basename());

        // Should still be considered manual if the assign resolution method changes.
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertEquals(manual::get_basename(), $record->get('method'));
        $this->assertEquals(average::get_basename(), $record->get('calculation'));
        $this->assertTrue($method->is_current_resolution_manual($this->grade->id));

        // Should not be considered manual if the assign default is explicitly selected again (going back to default).
        $method->save_select($this->grade, average::get_basename());
        $this->assertEquals(average::get_basename(), $record->get('method'));
        $this->assertEquals(average::get_basename(), $record->get('calculation'));
        $this->assertFalse($method->is_current_resolution_manual($this->grade->id));
    }

    /**
     * Test saving manual grades requires appropriate permissions and updates required fields.
     */
    public function test_save_manual_grade(): void {
        global $DB;

        $method = $this->setup_resolution_requirements([40]);
        $editingteacher = $this->users[1];
        $this->setUser($editingteacher);

        // Users require an explicit capability to manually edit grades, which is not provided by default.
        $this->assertFalse($method->can_grade_manually());
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/assign:editresolvedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $this->assertTrue($method->can_grade_manually());

        // That manage restricted grades capability is still required when a grade cannot be resolved.
        $this->grade->grade = 75;
        $this->assertFalse($method->can_resolve_grade($this->grade));
        $this->assertFalse($method->save_manual_grade($this->grade));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // Having both capabilities allows modifications.
        assign_capability('mod/assign:managerestrictedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $this->assertTrue($method->save_manual_grade($this->grade));
        $this->assertEquals(75, $this->get_current_grade()->grade);
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertSame(manual::get_basename(), $record->get('method'));
        $this->assertNull($record->get('calculation'));
        $this->assertEquals($editingteacher->id, $record->get('usermodified'));
        $this->assertSame(manual::get_basename(), $method->get_current_select_key($this->grade));
        $this->assertArrayHasKey(manual::get_basename(), $method->get_select_options($this->grade));
    }

    /**
     * Tests quick grading table and grading panel call save manual grade for manual modifications.
     */
    public function test_save_manual_grade_interfaces(): void {
        global $USER;

        $method = $this->setup_resolution_requirements([40, 80]);
        $student = $this->users[0];
        $this->setAdminUser();
        $USER->ignoresesskey = true;

        // Grading panel.
        $this->assignment->testable_apply_grade_to_user((object) ['grade' => 75], $student->id, 0);
        $this->assertEquals(75, $this->get_current_grade()->grade);
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertSame(manual::get_basename(), $record->get('method'));
        $this->assertNull($record->get('calculation'));

        // Clear between tests.
        $record->delete();
        $method->clear_stored_records($this->grade);
        $this->assertNull($method->get_resolution_record($this->grade->id));

        // Quick grading table.
        $time = \core\di::get(\core\clock::class)->time();
        $this->assignment->testable_process_save_quick_grades([
            'grademodified_' . $student->id => $time,
            'gradeattempt_' . $student->id => '',
            'quickgrade_' . $student->id => '60.0',
        ]);
        $this->assertEquals(60, $this->get_current_grade()->grade);
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertSame(manual::get_basename(), $record->get('method'));
        $this->assertNull($record->get('calculation'));
    }

    /**
     * Test that select changes store selections as a manual resolution and calculate grades.
     */
    public function test_save_select(): void {
        $method = $this->setup_calculation_requirements(average::class, [40, 80]);

        // Cannot select what is already used.
        $this->assertFalse($method->save_select($this->grade, average::get_basename()));

        // Manual cannot be selected directly, it is only displayed for manual modifications.
        try {
            $method->save_select($this->grade, manual::get_basename());
            $this->fail('Expected a manual resolution to be rejected.');
        } catch (\invalid_parameter_exception) {
            $this->addToAssertionCount(1);
        }

        // Invalid calculation methods are rejected.
        try {
            $method->save_select($this->grade, 'invalidcalculation');
            $this->fail('Expected an invalid calculation to be rejected.');
        } catch (\invalid_parameter_exception) {
            $this->addToAssertionCount(1);
        }

        // A valid calculation selection is manual and recalculates the grade.
        $this->assertTrue($method->save_select($this->grade, maximum::get_basename()));
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertSame(manual::get_basename(), $record->get('method'));
        $this->assertSame(maximum::get_basename(), $record->get('calculation'));
        $this->assertEquals(80.0, $this->get_current_grade()->grade);

        // Selecting the assignment default removes the modification.
        $this->assertTrue($method->save_select($this->grade, average::get_basename()));
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertSame(average::get_basename(), $record->get('method'));
        $this->assertSame(average::get_basename(), $record->get('calculation'));
        $this->assertFalse($method->is_current_resolution_manual($this->grade->id));
        $this->assertEquals(60.0, $this->get_current_grade()->grade);
    }

    /**
     * Confirm save select validates all required permissions.
     */
    public function test_save_select_permissions(): void {
        global $DB;

        $method = $this->setup_resolution_requirements([40]);
        $this->assertFalse($method->can_resolve_grade($this->grade));
        $editingteacher = $this->users[1];
        $this->setUser($editingteacher);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);

        // Test handling when a grade cannot be resolved
        // When the user doesn't have permission, there should be no change.
        $this->assertFalse($method->can_select($this->grade));
        $this->assertFalse($method->save_select($this->grade, average::get_basename()));
        $this->assertNull($method->get_resolution_record($this->grade->id));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // Having an existing grade (set by someone who can modify grades) is not enough to be able to select.
        $this->set_current_grade(75);
        $this->assertFalse($method->can_select($this->grade));
        $this->assertFalse($method->save_select($this->grade, average::get_basename()));
        $this->assertNull($method->get_resolution_record($this->grade->id));
        $this->assertEquals(75, $this->get_current_grade()->grade);

        // Having the manage capability allows selection, but will not calculate until it can be resolved.
        assign_capability('mod/assign:managerestrictedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $this->assertTrue($method->can_select($this->grade));
        $this->assertTrue($method->save_select($this->grade, average::get_basename()));
        $record = $method->get_resolution_record($this->grade->id);
        $this->assertSame(manual::get_basename(), $record->get('method'));
        $this->assertSame(average::get_basename(), $record->get('calculation'));
        // The previous grade should be cleared as the method is explicitly selected.
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
    }

    /**
     * Selection options are capability filtered and preserve default ordering.
     */
    public function test_get_select_options(): void {
        $method = $this->setup_calculation_requirements(average::class, [40, 80]);

        // Options are capability filtered.
        $this->setUser($this->users[0]);
        $options = $method->get_select_options($this->grade);
        $this->assertFalse($method->can_select($this->grade));
        $this->assertFalse($method->can_select($this->grade, true, false));
        $this->assertSame([average::get_basename()], array_keys($options));

        $this->setUser($this->users[1]);
        $options = $method->get_select_options($this->grade);

        // The assignment default is unique and always appears first.
        $this->assertSame(average::get_basename(), array_key_first($options));
        $this->assertSame(1, count(array_filter(
            $options,
            fn(string $label) => $label === average::get_name(),
        )));
        $this->assertArrayHasKey(maximum::get_basename(), $options);
    }

    /**
     * Confirms graceful handling of missing resolution records (legacy data).
     */
    public function test_missing_resolution_record(): void {
        $method = $this->setup_calculation_requirements(average::class, [40, 80]);
        $method->get_resolution_record($this->grade->id)->delete();
        $method->clear_stored_records($this->grade);

        $this->assertEquals(60.0, $this->grade->grade);
        $this->assertNull($method->get_resolution_record($this->grade->id));

        // There is no record, so we asume it's a legacy grade.
        $this->assertSame('', $method->get_current_select_key($this->grade));
        $this->assertSame('', $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey(average::get_basename(), $method->get_select_options($this->grade));
    }

    /**
     * Missing stored resolution methods remain visible without being resolved automatically.
     */
    public function test_missing_resolution_method(): void {
        $method = $this->setup_resolution_requirements([40, 80]);
        $this->set_current_grade(75);

        // A valid calculation identity remains visible if its resolution process is unavailable.
        $method->set_resolution_record($this->grade->id, (object) [
            'id' => $this->grade->id,
            'gradeid' => $this->grade->id,
            'method' => 'missing',
            'calculation' => average::get_basename(),
        ]);
        $this->assertSame(average::get_basename(), $method->get_current_select_key($this->grade));
        $this->assertSame(average::get_name(), $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $method->get_select_options($this->grade));
        $this->assertFalse($method->resolve_grade($this->grade, false));
        $this->assertEquals(75, $this->get_current_grade()->grade);

        // An unavailable calculation is retained as a selectable-looking display value.
        $method->set_resolution_record($this->grade->id, (object) [
            'id' => $this->grade->id,
            'gradeid' => $this->grade->id,
            'method' => manual::get_basename(),
            'calculation' => 'missing',
        ]);
        $key = $method->get_current_select_key($this->grade);
        $this->assertStringStartsWith('unavailable:missing:', $key);
        $this->assertSame('Missing', $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey($key, $method->get_select_options($this->grade));
        $this->assertFalse($method->resolve_grade($this->grade, false));
        $this->assertEquals(75, $this->get_current_grade()->grade);

        // The same fallback applies when neither persisted plugin is available.
        $method->set_resolution_record($this->grade->id, (object) [
            'id' => $this->grade->id,
            'gradeid' => $this->grade->id,
            'method' => 'missing',
            'calculation' => 'missing',
        ]);
        $this->assertStringStartsWith('unavailable:missing:', $method->get_current_select_key($this->grade));
        $this->assertSame('Missing', $method->get_current_resolution_label($this->grade));
        $this->assertFalse($method->resolve_grade($this->grade, false));
        $this->assertEquals(75, $this->get_current_grade()->grade);
    }

    /**
     * Agreement method defaults are represented by the resolution method, not its calculation.
     */
    public function test_agreement_method_default_uses_resolution_key(): void {
        $this->setup_resolution_requirements([40, 80]);
        $agreement = $this->getMockBuilder(agreement_method::class)
            ->setConstructorArgs([$this->assignment])
            ->onlyMethods(['select_agreement_rule'])
            ->getMock();
        $agreement->method('select_agreement_rule')->willReturn(average::class);

        $this->assertInstanceOf(average::class, $agreement->get_calculation_method($this->grade));
        $this->assertSame('test', $agreement->get_current_select_key($this->grade));
        $this->assertSame('', $agreement->get_current_resolution_label($this->grade));
    }

    /**
     * Resolution methods should be able to control the calculation methods visible in the selector.
     */
    public function test_supports_calculation_selection(): void {
        $this->setup_resolution_requirements();
        $resolution = $this->getMockBuilder(manual::class)
            ->setConstructorArgs([$this->assignment])
            ->onlyMethods(['supports_calculation_selection'])
            ->getMock();
        $resolution->method('supports_calculation_selection')->willReturn(false);
        $this->assertSame([''], array_keys($resolution->get_select_options($this->grade)));
    }
}
