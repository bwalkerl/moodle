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
use assignresolution_marker\method as marker;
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
    public function test_has_manual_resolution(): void {
        $method = $this->setup_resolution_requirements([40, 80]);

        // Should return false when a resolution method isn't stored.
        $this->assertFalse($method->has_manual_resolution($this->grade->id));
        $this->assertFalse($method->has_calculation_method($this->grade->id));
        $this->assertFalse($method->is_waiting_selection($this->get_current_grade()));
        $this->assertFalse($method->has_manual_grade($this->get_current_grade()));

        // Should be true for direct manual edits.
        $this->grade->grade = 50;
        $this->assertTrue($method->save_manual_grade($this->grade));
        $this->assertEquals(50, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertFalse($method->has_calculation_method($this->grade->id));
        $this->assertFalse($method->is_waiting_selection($this->get_current_grade()));
        $this->assertTrue($method->has_manual_grade($this->get_current_grade()));

        // Should be true for manual selections.
        $method->save_select($this->grade, average::get_basename());
        $this->assertEquals(60, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($this->grade->id));
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertTrue($method->has_calculation_method($this->grade->id));
        $this->assertFalse($method->is_waiting_selection($this->get_current_grade()));
        $this->assertFalse($method->has_manual_grade($this->get_current_grade()));

        // Update assignment instance to average.
        $instance = clone $this->assignment->get_instance();
        $instance->instance = $instance->id;
        $instance->advancedgradingmethod_submissions = '';
        $instance->multimarkmethod = average::get_basename();
        $this->assignment->update_instance($instance);
        $method = $this->assignment->get_resolution_method();
        $this->assertSame(average::get_basename(), $method::get_basename());

        // Should still be considered manual if the assign resolution method changes.
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($this->grade->id));

        // Should not be considered manual if the assign default is explicitly selected again (going back to default).
        $method->save_select($this->grade, average::get_basename());
        $this->assertFalse($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($this->grade->id));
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
        $this->assertFalse($method->can_modify_directly());
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/assign:editresolvedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $this->assertTrue($method->can_modify_directly());

        // That manage restricted grades capability is still required when a grade cannot be resolved.
        $this->grade->grade = 75;
        $this->assertFalse($method->can_resolve_grade($this->grade));
        $this->assertFalse($method->save_manual_grade($this->grade));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // Having both capabilities allows modifications.
        assign_capability('mod/assign:managerestrictedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $this->assertTrue($method->save_manual_grade($this->grade));
        $grade = $this->get_current_grade();
        $this->assertEquals(75, $grade->grade);
        $this->assertTrue($method->has_manual_grade($grade));
        $this->assertEquals($editingteacher->id, $method->get_resolution_record($grade->id)->get('usermodified'));
        $this->assertSame($method->get_manual_select_key(), $method->get_current_select_key($grade));
    }

    /**
     * Test that select changes store selections as a manual resolution and calculate grades.
     */
    public function test_save_select(): void {
        $method = $this->setup_calculation_requirements(average::class, [40, 80]);

        // Cannot select what is already used.
        $this->assertFalse($method->save_select($this->grade, average::get_basename()));

        // Manual can be selected directly.
        $this->assertTrue($method->save_select($this->grade, $method->get_manual_select_key()));
        $this->assertEquals(60.0, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_grade($this->get_current_grade()));
        $this->assertFalse($method->has_calculation_method($this->grade->id));

        // Invalid calculation methods are rejected.
        try {
            $method->save_select($this->grade, 'invalidcalculation');
            $this->fail('Expected an invalid calculation to be rejected.');
        } catch (\invalid_parameter_exception) {
            $this->addToAssertionCount(1);
        }

        // A valid calculation selection is manual and recalculates the grade.
        $this->assertTrue($method->save_select($this->grade, maximum::get_basename()));
        $this->assertEquals(80.0, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(maximum::class, $method->get_current_calculation_method($this->grade->id));

        // Selecting the assignment default removes the modification.
        $this->assertTrue($method->save_select($this->grade, average::get_basename()));
        $this->assertEquals(60.0, $this->get_current_grade()->grade);
        $this->assertFalse($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($this->grade->id));
    }

    /**
     * Manual can be selected from a calculation when it is the assignment default.
     */
    public function test_save_select_manual_default(): void {
        $method = $this->setup_resolution_requirements([40, 80]);
        $this->assertTrue($method->save_select($this->grade, average::get_basename()));
        $this->assertEquals(60, $this->get_current_grade()->grade);

        $this->assertTrue($method->save_select($this->grade, $method->get_manual_select_key()));
        $this->assertEquals(60, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_grade($this->get_current_grade()));
    }

    /**
     * Choose remains available after a calculation selection and clears its calculated grade when restored.
     */
    public function test_choose_clears_selected_calculation(): void {
        $method = $this->setup_resolution_requirements([40, 80]);
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
        $this->assertNull($method->get_resolution_record($this->grade->id));
        $this->assertSame('', $method->get_current_select_key($this->grade));
        $this->assertSame('', $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $method->get_select_options($this->grade));
        $this->assertSame($method->get_manual_select_key(), array_key_last($method->get_select_options($this->grade)));

        $this->set_current_grade(75);
        $this->set_current_grade(ASSIGN_GRADE_NOT_SET);
        $this->assertTrue($method->save_select($this->grade, average::get_basename()));
        $this->assertEquals(60.0, $this->get_current_grade()->grade);
        $this->assertSame(average::get_basename(), $method->get_current_select_key($this->grade));
        $this->assertSame(average::get_name(), $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $method->get_select_options($this->grade));
        $this->assertSame($method->get_manual_select_key(), array_key_last($method->get_select_options($this->grade)));

        $this->assertNull($method->resolve_grade_preview($this->grade, ''));
        $this->assertTrue($method->save_select($this->grade, ''));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
        $this->assertSame('', $method->get_current_select_key($this->grade));
        $this->assertSame('', $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $method->get_select_options($this->grade));
        $this->assertSame($method->get_manual_select_key(), array_key_last($method->get_select_options($this->grade)));
    }

    /**
     * Clearing an agreed grade clears its stored resolution.
     */
    public function test_clear_agreed_grade_clears_resolution(): void {
        $method = $this->setup_resolution_requirements([40, 80]);
        $this->assertTrue($method->save_select($this->grade, average::get_basename()));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($this->grade->id));

        // Clearing without record removal forces a manual selection.
        $this->assertTrue($method->clear_grade($this->grade, false));
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertTrue($method->is_waiting_selection($this->get_current_grade()));
        $this->assertFalse($method->has_calculation_method($this->grade->id));

        // Clearing with record removal returns to the default resolution.
        $this->assertTrue($method->clear_grade($this->grade, true));
        $this->assertFalse($method->has_manual_resolution($this->grade->id));
        $this->assertFalse($method->is_waiting_selection($this->get_current_grade()));
        $this->assertFalse($method->has_calculation_method($this->grade->id));

        // Confirm this is still true when not stored.
        $method->reset_state($this->grade->id);
        $this->assertFalse($method->has_manual_resolution($this->grade->id));
    }

    /**
     * Enabling an optional marker clears selected resolutions and requires selection.
     */
    public function test_enable_optional_marker_with_manual_selection(): void {
        $method = $this->setup_calculation_requirements(average::class, [40, 80], ['optionalmarkercount' => 1]);
        $this->assertTrue($method->save_select($this->grade, maximum::get_basename()));
        $this->assertEquals(80, $this->get_current_grade()->grade);

        // Enable optional marker.
        $this->assignment->update_marker_allocations($this->grade->userid, [
            3 => [0, 1],
        ]);
        $grade = $this->get_current_grade();
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $grade->grade);
        $this->assertTrue($method->is_waiting_selection($grade));
    }

    /**
     * Enabling an optional marker clears a selection even when it can still resolve the grade.
     */
    public function test_enable_optional_marker_with_resolvable_selection(): void {
        $method = $this->setup_resolution_requirements([40, 80], ['optionalmarkercount' => 1]);
        $markerids = $this->get_marker_ids();
        $key = marker::get_instance_key(['marker' => $markerids[1]]);
        $this->assertTrue($method->save_select($this->grade, $key));
        $this->assertEquals(80, $this->get_current_grade()->grade);

        // Removing a marker should not clear resolvable selections when resolution requirements are still met.
        $flags = $this->assignment->get_user_flags($this->grade->userid, true);
        $flags->workflowstate = ASSIGN_MARKING_WORKFLOW_STATE_INMARKING;
        $this->assignment->update_user_flags($flags);
        $this->assignment->update_marker_allocations($this->grade->userid, [
            1 => [0],
        ]);
        $this->assertEquals(80, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(marker::class, $method->get_current_calculation_method($this->grade->id));
        $this->assertFalse($method->is_waiting_selection($this->get_current_grade()));

        // Enabling an optional marker should clear resolvable selections.
        $this->assignment->update_marker_allocations($this->grade->userid, [
            3 => [0, 1],
        ]);
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertNull($method->get_current_calculation_method($this->grade->id));
        $this->assertTrue($method->is_waiting_selection($this->get_current_grade()));
    }

    /**
     * Enabling an optional marker with an existing completed mark recalculates the selected resolution.
     */
    public function test_enable_marked_optional_marker_with_resolvable_selection(): void {
        $method = $this->setup_resolution_requirements([40, 80], ['optionalmarkercount' => 1]);
        $markerids = $this->get_marker_ids();

        // Add an optional marker who will retain a completed mark after being disabled.
        $optionalmarker = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user(
            $optionalmarker->id,
            $this->assignment->get_course()->id,
            'editingteacher',
        );

        $key = marker::get_instance_key(['marker' => $markerids[1]]);
        $this->assertTrue($method->save_select($this->grade, $key));

        // Mark the optional marker, then disable it while leaving its mark stored.
        $this->assignment->update_marker_allocations($this->grade->userid, [
            3 => [$optionalmarker->id, 1],
        ]);
        $this->grade->grader = $optionalmarker->id;
        $this->assignment->update_mark($this->grade, 60, ASSIGN_MARKING_WORKFLOW_STATE_READYFORREVIEW);
        $this->assignment->update_marker_allocations($this->grade->userid, [
            3 => [0, 0],
        ]);
        $this->assertTrue($method->save_select($this->grade, $key));

        // Re-enable the optional marker with its completed mark still available.
        $this->assignment->update_marker_allocations($this->grade->userid, [
            3 => [$optionalmarker->id, 1],
        ]);

        // The selected resolution remains intact because all required markers have marked.
        $this->assertEquals(80, $this->get_current_grade()->grade);
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(marker::class, $method->get_current_calculation_method($this->grade->id));
        $this->assertFalse($method->is_waiting_selection($this->get_current_grade()));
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
        $this->assertFalse($method->has_manual_resolution($this->grade->id));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);

        // Having an existing grade (set by someone who can modify grades) with no resolution is not enough to be able to select.
        $this->set_current_grade(75);
        $this->assertFalse($method->can_select($this->grade));
        $this->assertFalse($method->save_select($this->grade, average::get_basename()));
        $this->assertFalse($method->has_manual_resolution($this->grade->id));
        $this->assertEquals(75, $this->get_current_grade()->grade);

        // Having the manage capability allows selection using the calculation's own requirements.
        assign_capability('mod/assign:managerestrictedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $this->assertTrue($method->can_select($this->grade));
        $this->assertTrue($method->save_select($this->grade, average::get_basename()));
        $this->assertTrue($method->has_manual_resolution($this->grade->id));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($this->grade->id));
        $this->assertEquals(40, $this->get_current_grade()->grade);
    }

    /**
     * Selection options are capability filtered and preserve default ordering.
     */
    public function test_get_select_options(): void {
        global $DB;

        $method = $this->setup_calculation_requirements(average::class, [40, 80]);

        // Options are capability filtered.
        $this->setUser($this->users[0]);
        $options = $method->get_select_options($this->grade);
        $this->assertFalse($method->can_select($this->grade));
        $this->assertFalse($method->can_select($this->grade, true, false));
        $this->assertSame([average::get_basename()], array_keys($options));

        $this->setUser($this->users[1]);
        $options = $method->get_select_options($this->grade);
        $this->assertArrayNotHasKey($method->get_manual_select_key(), $options);

        // The assignment default is unique and always appears first.
        $this->assertSame(average::get_basename(), array_key_first($options));
        $this->assertSame(1, count(array_filter(
            $options,
            fn(string $label) => $label === average::get_name(),
        )));
        $this->assertArrayHasKey(maximum::get_basename(), $options);

        // A current calculation remains in its normal option position.
        $markerkey = marker::get_instance_key(['marker' => $this->get_marker_ids()[0]]);
        $method->save_select($this->grade, $markerkey);
        $options = $method->get_select_options($this->get_current_grade());
        $this->assertLessThan(
            array_search($markerkey, array_keys($options)),
            array_search(maximum::get_basename(), array_keys($options)),
        );

        // Manual should appear as an option with the appropriate capability.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/assign:editresolvedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $options = $method->get_select_options($this->grade);
        $this->assertSame($method->get_manual_select_key(), array_key_last($options));
        $this->assertSame($method->get_manual_select_name(), $options[$method->get_manual_select_key()]);
    }

    /**
     * Users without calculation selection permission retain only the current state.
     */
    public function test_get_select_options_without_selection_permission(): void {
        global $DB;

        $method = $this->setup_resolution_requirements();
        $this->setUser($this->users[0]);

        // The current selected option should always be visible even without permissions.
        $this->assertSame(
            [''],
            array_keys($method->get_select_options($this->grade)),
        );

        // The default should not be shown if something else is selected and the user does not have permission.
        $method->set_resolution_record($this->grade->id, (object) [
            'id' => $this->grade->id,
            'gradeid' => $this->grade->id,
            'resolution' => manual::get_basename(),
            'calculation' => maximum::get_basename(),
        ]);
        $this->assertSame(
            [maximum::get_basename()],
            array_keys($method->get_select_options($this->grade)),
        );

        // Manual should be placed after the current selection when capabilities allow it.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/assign:grade', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        assign_capability('mod/assign:editresolvedgrades', CAP_ALLOW, $roleid, $this->assignment->get_context()->id);
        $this->assertSame(
            [maximum::get_basename(), $method->get_manual_select_key()],
            array_keys($method->get_select_options($this->grade)),
        );

        // The previous options disappear when manual is the current selection.
        $this->grade->grade = 75;
        $method->set_resolution_record($this->grade->id, (object) [
            'id' => $this->grade->id,
            'gradeid' => $this->grade->id,
            'resolution' => manual::get_basename(),
            'calculation' => null,
        ]);
        $this->assertSame(
            [$method->get_manual_select_key()],
            array_keys($method->get_select_options($this->grade)),
        );

        // Manual remains visible as the current selection without permission.This doesn't imply the user can modify the grade.
        assign_capability('mod/assign:editresolvedgrades', CAP_INHERIT, $roleid, $this->assignment->get_context()->id);
        $this->assertFalse($method->can_modify_directly());
        $this->assertSame(
            [$method->get_manual_select_key()],
            array_keys($method->get_select_options($this->grade)),
        );
    }

    /**
     * Confirms graceful handling of missing resolution records (legacy data).
     */
    public function test_missing_resolution_record(): void {
        $method = $this->setup_calculation_requirements(average::class, [40, 80]);
        (new \ReflectionMethod($method, 'clear_resolution_record'))->invoke($method, $this->grade->id, true);
        $this->assertEquals(60.0, $this->grade->grade);
        $this->assertFalse($method->has_calculation_method($this->grade->id));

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
            'resolution' => 'missing',
            'calculation' => average::get_basename(),
        ]);
        $this->assertSame(average::get_basename(), $method->get_current_select_key($this->grade));
        $this->assertSame(average::get_name(), $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey('', $method->get_select_options($this->grade));
        $this->assertFalse($method->resolve_grade($this->grade));
        $this->assertEquals(75, $this->get_current_grade()->grade);

        // An unavailable calculation is retained as a selectable-looking display value.
        $method->set_resolution_record($this->grade->id, (object) [
            'id' => $this->grade->id,
            'gradeid' => $this->grade->id,
            'resolution' => manual::get_basename(),
            'calculation' => 'missing',
        ]);
        $key = $method->get_current_select_key($this->grade);
        $this->assertSame('unavailable:missing', $key);
        $this->assertSame('Missing', $method->get_current_resolution_label($this->grade));
        $this->assertArrayHasKey($key, $method->get_select_options($this->grade));
        $this->assertEquals(75, $method->resolve_grade_preview($this->grade, $key));
        $this->assertFalse($method->resolve_grade($this->grade));
        $this->assertEquals(75, $this->get_current_grade()->grade);

        // The same fallback applies when neither persisted plugin is available.
        $method->set_resolution_record($this->grade->id, (object) [
            'id' => $this->grade->id,
            'gradeid' => $this->grade->id,
            'resolution' => 'missing',
            'calculation' => 'missing',
        ]);
        $this->assertSame('unavailable:missing', $method->get_current_select_key($this->grade));
        $this->assertSame('Missing', $method->get_current_resolution_label($this->grade));
        $this->assertFalse($method->resolve_grade($this->grade));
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

        $this->assertInstanceOf(average::class, $agreement->determine_calculation_method($this->grade));
        $this->assertSame($agreement->get_default_select_key(), $agreement->get_current_select_key($this->grade));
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
        $this->assertSame(
            ['', $resolution->get_manual_select_key()],
            array_keys($resolution->get_select_options($this->grade)),
        );
    }

    /**
     * Test calculating selectable resolution grades without saving a change.
     */
    public function test_resolve_grade_preview(): void {
        $this->setup_resolution_requirements([40, 80]);
        $instance = clone $this->assignment->get_instance();
        $instance->instance = $instance->id;
        $instance->advancedgradingmethod_submissions = '';
        $instance->multimarkmethod = average::get_basename();
        $this->assignment->update_instance($instance);
        $method = $this->assignment->get_resolution_method();
        $grade = $this->get_current_grade();
        $currentkey = $method->get_current_select_key($grade);
        $markerid = $this->get_marker_ids()[0];

        $this->assertCount(2, $method->get_completed_mark_records($grade));
        $this->assertInstanceOf(average::class, $method->determine_calculation_method($grade));
        $this->assertNull($method->resolve_grade_preview($grade, ''));
        $this->assertNull($method->resolve_grade_preview($grade, $method->get_manual_select_key()));
        $this->assertEquals(60, $method->resolve_grade_preview($grade, $method->get_default_select_key()));
        $this->assertEquals(80, $method->resolve_grade_preview($grade, maximum::get_basename()));
        $this->assertEquals(40, $method->resolve_grade_preview(
            $grade,
            marker::get_instance_key(['marker' => $markerid]),
        ));
        $this->assertSame($currentkey, $method->get_current_select_key($grade));

        $method->save_select($grade, marker::get_instance_key(['marker' => $markerid]));
        $grade->grader = $this->get_marker_ids()[1];
        $this->assignment->update_mark($grade, null, ASSIGN_MARKING_WORKFLOW_STATE_NOTMARKED);
        $this->assertNull($method->resolve_grade_preview($grade, $method->get_default_select_key()));
        $this->assertEquals(40, $method->resolve_grade_preview($grade, maximum::get_basename()));
        $this->assertEquals(40, $method->resolve_grade_preview(
            $grade,
            marker::get_instance_key(['marker' => $markerid]),
        ));
        $grade = $this->get_current_grade();
        $this->assertTrue($method->save_select($grade, $method->get_default_select_key()));
        $this->assertSame($method->get_default_select_key(), $method->get_current_select_key($grade));
        $this->assertEquals(ASSIGN_GRADE_NOT_SET, $this->get_current_grade()->grade);
    }

    /**
     * Tests quick grading table and grading panel call save manual grade for manual modifications.
     */
    public function test_save_manual_grade_interface(): void {
        global $USER;

        $method = $this->setup_resolution_requirements([40, 80]);
        $student = $this->users[0];
        $this->setAdminUser();
        $USER->ignoresesskey = true;

        // Grading panel.
        $this->assignment->testable_apply_grade_to_user((object) [
            'grade' => 75,
            'resolutionmethod' => $method->get_manual_select_key(),
        ], $student->id, 0);
        $grade = $this->get_current_grade();
        $this->assertEquals(75, $grade->grade);
        $this->assertTrue($method->has_manual_grade($grade));

        // Clear between tests.
        $method->clear_grade($grade, true);
        $method->reset_state($grade->id);
        $this->assertFalse($method->has_manual_resolution($grade->id));

        // Quick grading table.
        $time = \core\di::get(\core\clock::class)->time();
        $this->assignment->testable_process_save_quick_grades([
            'grademodified_' . $student->id => $time,
            'gradeattempt_' . $student->id => '',
            'quickgrade_' . $student->id => '60.0',
            'quickgrade_' . $student->id . '_resolution' => $method->get_manual_select_key(),
        ]);
        $grade = $this->get_current_grade();
        $this->assertEquals(60, $grade->grade);
        $this->assertTrue($method->has_manual_grade($grade));
    }

    /**
     * Tests quick grading table and grading panel call save select.
     */
    public function test_save_select_interface(): void {
        global $USER;

        $method = $this->setup_resolution_requirements([40, 80]);
        $student = $this->users[0];
        $this->setAdminUser();
        $USER->ignoresesskey = true;

        // Grading panel.
        $this->assignment->testable_apply_grade_to_user((object) ['resolutionmethod' => average::get_basename()], $student->id, 0);
        $grade = $this->get_current_grade();
        $this->assertTrue($method->has_manual_resolution($grade->id));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($grade->id));
        $this->assertEquals(60, $grade->grade);

        // Clear between tests.
        $method->clear_grade($grade, true);
        $method->reset_state($grade->id);
        $this->assertFalse($method->has_manual_resolution($grade->id));

        // Quick grading table.
        $time = \core\di::get(\core\clock::class)->time();
        $this->assignment->testable_process_save_quick_grades([
            'grademodified_' . $student->id => $time,
            'gradeattempt_' . $student->id => '',
            'quickgrade_' . $student->id => '60.0',
            'quickgrade_' . $student->id . '_resolution' => average::get_basename(),
        ]);
        $grade = $this->get_current_grade();
        $this->assertTrue($method->has_manual_resolution($grade->id));
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($grade->id));
        $this->assertEquals(60, $grade->grade);
    }

    /**
     * Quick grading can save a calculation selection before a grade exists.
     */
    public function test_quick_grade_select_without_grade_record(): void {
        global $DB, $USER;

        $method = $this->setup_resolution_requirements();
        $student = $this->users[0];
        $USER->ignoresesskey = true;

        // Remove record.
        $method->clear_grade($this->grade, true);
        $assignmentid = $this->assignment->get_instance()->id;
        $DB->delete_records('assign_grades', ['id' => $this->grade->id]);
        $this->assertFalse($DB->record_exists('assign_grades', ['assignment' => $assignmentid]));

        // Confirm options are available for mocked grade records without an id.
        $grade = (object) [
            'id' => 0,
            'userid' => $this->grade->userid,
            'attemptnumber' => $this->grade->attemptnumber,
            'grade' => ASSIGN_GRADE_NOT_SET,
        ];
        $options = $method->get_select_options($grade);
        $this->assertEmpty($method->get_current_select_key($grade));
        $this->assertGreaterThan(1, count($options));

        // Confirm save updates the resolution method.
        $this->assignment->testable_process_save_quick_grades([
            'grademodified_' . $student->id => \core\di::get(\core\clock::class)->time(),
            'gradeattempt_' . $student->id => '',
            'quickgrade_' . $student->id => '-1',
            'quickgrade_' . $student->id . '_resolution' => maximum::get_basename(),
        ]);

        $grade = $this->assignment->get_user_grade($student->id, true);
        $this->assertTrue($method->has_manual_resolution($grade->id));
        $this->assertInstanceOf(maximum::class, $method->get_current_calculation_method($grade->id));
    }

    /**
     * Tests the grading panel and quick grading table release unchanged calculated grades.
     */
    public function test_release_calculated_grade(): void {
        global $USER;

        $method = $this->setup_calculation_requirements(average::class, [40, 80]);
        $courseid = $this->assignment->get_course()->id;
        $instanceid = $this->assignment->get_instance()->id;
        $student = $this->users[0];
        $USER->ignoresesskey = true;

        $grade = $this->grade;
        $resolution = $method->get_resolution_record($grade->id)->to_record();
        $this->assertInstanceOf(average::class, $method->get_current_calculation_method($grade->id));
        $gradinginfo = grade_get_grades($courseid, 'mod', 'assign', $instanceid, $student->id);
        $this->assertNull($gradinginfo->items[0]->grades[$student->id]->grade);

        // Grading panel.
        $this->assignment->testable_apply_grade_to_user((object) [
            'attemptnumber' => $grade->attemptnumber,
            'workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_RELEASED,
            'sendstudentnotifications' => false,
        ], $student->id, $grade->attemptnumber);
        $this->assertEquals($resolution, $method->get_resolution_record($grade->id)->to_record());
        $gradinginfo = grade_get_grades($courseid, 'mod', 'assign', $instanceid, $student->id);
        $this->assertEquals($grade->grade, $gradinginfo->items[0]->grades[$student->id]->grade);

        // Grading panel can move the same calculation back to review without changing it.
        $this->assignment->testable_apply_grade_to_user((object) [
            'attemptnumber' => $grade->attemptnumber,
            'workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_READYFORREVIEW,
            'sendstudentnotifications' => false,
        ], $student->id, $grade->attemptnumber);
        $this->assertEquals($resolution, $method->get_resolution_record($grade->id)->to_record());
        $gradinginfo = grade_get_grades($courseid, 'mod', 'assign', $instanceid, $student->id);
        $this->assertNull($gradinginfo->items[0]->grades[$student->id]->grade);

        // Quick grading table.
        $this->assignment->testable_process_save_quick_grades([
            'grademodified_' . $student->id => $grade->timemodified,
            'gradeattempt_' . $student->id => $grade->attemptnumber,
            'quickgrade_' . $student->id . '_workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_RELEASED,
        ]);
        $this->assertEquals($resolution, $method->get_resolution_record($grade->id)->to_record());
        $gradinginfo = grade_get_grades($courseid, 'mod', 'assign', $instanceid, $student->id);
        $this->assertEquals($grade->grade, $gradinginfo->items[0]->grades[$student->id]->grade);

        // Quick grading can move the same calculation back to review without changing it.
        $this->assignment->testable_process_save_quick_grades([
            'grademodified_' . $student->id => $grade->timemodified,
            'gradeattempt_' . $student->id => $grade->attemptnumber,
            'quickgrade_' . $student->id . '_workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_INREVIEW,
        ]);
        $this->assertEquals($resolution, $method->get_resolution_record($grade->id)->to_record());
        $gradinginfo = grade_get_grades($courseid, 'mod', 'assign', $instanceid, $student->id);
        $this->assertNull($gradinginfo->items[0]->grades[$student->id]->grade);
    }
}
