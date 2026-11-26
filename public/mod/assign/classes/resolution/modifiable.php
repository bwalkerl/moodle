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

use assignresolution_manual\method as manual;
use mod_assign\plugininfo\assignresolution;

/**
 * Adds per grade selectable resolution options to a resolution method.
 *
 * This trait owns modifications and interprets the UI command while enforcing
 * capability, attempt, workflow, and resolution-policy constraints.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait modifiable {
    /** @var (record|null)[] Resolution records keyed by grade ID. */
    private array $resolutionrecords = [];

    /** @var bool[] Grade IDs whose resolution records have been loaded. */
    private array $resolutionrecordsloaded = [];

    /** @var bool Flag to control whether resolution records can be cleared */
    private bool $canclearrecord = true;

    /**
     * Set a preloaded resolution record, including a completed lookup miss.
     *
     * @param int $gradeid Grade ID for this attempt.
     * @param record|\stdClass|null $record Persisted selection or joined row.
     */
    final public function set_resolution_record(int $gradeid, record|\stdClass|null $record): void {
        $this->resolutionrecords[$gradeid] = $record instanceof record
            ? $record
            : (isset($record) ? record::for_grade($gradeid, $record) : null);
        $this->resolutionrecordsloaded[$gradeid] = true;
    }

    /**
     * Get the resolution record for this grade.
     *
     * @param int $gradeid Grade ID for this attempt.
     * @return record|null
     */
    final public function get_resolution_record(int $gradeid): ?record {
        if (!$this->is_assignment_resolution_method()) {
            return $this->assignment->get_resolution_method()->get_resolution_record($gradeid);
        }
        if (empty($this->resolutionrecordsloaded[$gradeid])) {
            $this->resolutionrecords[$gradeid] = record::for_grade($gradeid);
            $this->resolutionrecordsloaded[$gradeid] = true;
        }
        return $this->resolutionrecords[$gradeid];
    }

    /**
     * Update the resolution record for this grade and refresh the local storage.
     *
     * @param int $gradeid Grade ID for this attempt.
     * @param string $resolutionname Resolution process identity.
     * @param string|null $calculationname Calculation identity.
     * @param array $arguments Arguments identifying the calculation instance.
     * @return record Stored resolution record.
     */
    protected function update_resolution_record(
        int $gradeid,
        string $resolutionname,
        ?string $calculationname,
        array $arguments = [],
    ): record {
        $record = $this->get_resolution_record($gradeid) ?? new record(0, (object) ['gradeid' => $gradeid]);
        $record->update_resolution($resolutionname, $calculationname, $arguments);
        $this->set_resolution_record($gradeid, $record);
        return $record;
    }

    /**
     * Clear a stored resolution record by either removing it and going back to the default or forcing a decision.
     * Automatic resolutions are always removed.
     *
     * @param int $gradeid Grade ID for this attempt.
     * @param bool $removerecord Whether to delete the record. If false, it is changed to a manual choice with no calculation.
     */
    protected function clear_resolution_record(int $gradeid, bool $removerecord): void {
        $record = $this->get_resolution_record($gradeid);
        if (!isset($record) || !$this->canclearrecord) {
            return;
        }
        if ($removerecord || !$this->has_manual_resolution($gradeid)) {
            $record->delete();
            $this->resolutionrecords[$gradeid] = null;
        } else {
            $this->update_resolution_record($gradeid, manual::get_basename(), null);
        }
    }

    /**
     * Whether this resolution method permits a specific calculation instance as an select option.
     *
     * Plugins may return false to reject individual calculation methods or instances.
     * Class-level availability is handled by calculation_method::supports_manual_selection().
     *
     * @param calculation_method $calculation Candidate calculation instance.
     * @return bool
     */
    public function supports_calculation_selection(calculation_method $calculation): bool {
        return true;
    }

    /**
     * Whether the current resolution has a manual resolution.
     *
     * @param int $gradeid Grade ID for this attempt.
     * @return bool
     */
    public function has_manual_resolution(int $gradeid): bool {
        $record = $this->get_resolution_record($gradeid);
        return isset($record) && $record->get('resolution') === manual::get_basename();
    }

    /**
     * Whether the current resolution has a calculation method.
     *
     * @param int $gradeid Grade ID for this attempt.
     * @return bool
     */
    public function has_calculation_method(int $gradeid): bool {
        $record = $this->get_resolution_record($gradeid);
        return isset($record) && $record->get('calculation') !== null;
    }

    /**
     * Get the current calculation method.
     *
     * @param int $gradeid Grade ID for this attempt.
     * @return calculation_method|null
     */
    public function get_current_calculation_method(int $gradeid): ?calculation_method {
        $calculation = $this->get_resolution_record($gradeid)?->get('calculation');
        return isset($calculation) ? $this->get_calculation_method($calculation) : null;
    }

    /**
     * Whether the current resolution is a directly entered manual grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    public function has_manual_grade(\stdClass $grade): bool {
        return $this->has_grade_value($grade) &&
            $this->has_manual_resolution($grade->id) &&
            !$this->has_calculation_method($grade->id);
    }

    /**
     * Whether the current resolution is waiting for a selection.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    public function is_waiting_selection(\stdClass $grade): bool {
        return !$this->has_grade_value($grade) &&
            $this->has_manual_resolution($grade->id) &&
            !$this->has_calculation_method($grade->id);
    }

    /**
     * Whether a grade value is currently stored. Often used to determine if a grade was
     * calculated before resolution methods were implemented.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    protected function has_grade_value(\stdClass $grade): bool {
        return isset($grade->grade) && $grade->grade != ASSIGN_GRADE_NOT_SET;
    }

    /**
     * Whether this method permits direct editing of the resolved grade.
     *
     * This can be overridden to disallow manual edits or customise required capabilities.
     *
     * @return bool
     */
    public function can_modify_directly(): bool {
        return has_all_capabilities(['mod/assign:grade', 'mod/assign:editresolvedgrades'], $this->assignment->get_context()) &&
            !$this->assignment->is_using_advanced_grading();
    }

    /**
     * Save a grade and record a directly changed value as an individual manual resolution.
     *
     * @param \stdClass $grade Submitted grade record.
     * @param bool $newattempt Whether this is a new attempt.
     * @return bool Whether the grade was saved.
     */
    final public function save_manual_grade(\stdClass $grade, bool $newattempt = false): bool {
        global $DB;

        $previousgrade = $DB->get_field('assign_grades', 'grade', ['id' => $grade->id]);
        $manualchange = grade_floats_different($previousgrade, $grade->grade);
        if ($manualchange && !$this->can_modify_directly()) {
            return false;
        }

        if (
            $this->assignment->grading_disabled($grade->userid) ||
            $this->assignment->grading_locked($grade->userid) ||
            $this->assignment->grading_restricted($grade->id, $grade->userid)
        ) {
            return false;
        }

        $transaction = $DB->start_delegated_transaction();
        $updated = $this->assignment->update_grade(clone $grade, $newattempt);
        if ($updated && $manualchange) {
            $this->update_resolution_record($grade->id, manual::get_basename(), null);
            $markerids = array_keys($this->get_completed_mark_records($grade));
            $this->set_marker_flags($grade->id, $markerids, $markerids);
        }
        $transaction->allow_commit();
        return $updated;
    }

    /**
     * Whether the user can change this grade's calculation method.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param bool|null $gradingenabled Whether the grade can be modified.
     * @param bool|null $latest Whether the table already established this is the latest grade.
     * @return bool
     */
    public function can_select(\stdClass $grade, ?bool $gradingenabled = null, ?bool $latest = null): bool {
        if (
            $gradingenabled === false ||
            !$this->assignment->is_using_multiple_marking() ||
            !$this->assignment->can_grade()
        ) {
            return false;
        }

        if (
            !isset($gradingenabled) &&
            ($this->assignment->grading_disabled($grade->userid) ||
            $this->assignment->grading_locked($grade->userid) ||
            $this->assignment->grading_restricted($grade->id, $grade->userid))
        ) {
            return false;
        }

        // Select is limited to the latest grade as calculations are limited to the latest.
        if ($latest) {
            return true;
        }

        $latestgrade = $this->assignment->get_user_grade($grade->userid, false);
        return isset($latestgrade) && (int) $latestgrade->attemptnumber === (int) $grade->attemptnumber;
    }

    /**
     * Get the key used for direct grade entry.
     *
     * @return string
     */
    public function get_manual_select_key(): string {
        return 'manual';
    }

    /**
     * Get the name used for direct grade entry.
     *
     * @return string
     */
    public function get_manual_select_name(): string {
        return get_string('manualgrade', 'mod_assign');
    }

    /**
     * Get the key owned by the assignment's resolution method.
     *
     * @return string
     */
    public function get_default_select_key(): string {
        return static::get_basename();
    }

    /**
     * Key represented by the stored state.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string
     */
    public function get_current_select_key(\stdClass $grade): string {
        if (!$record = $this->get_resolution_record($grade->id)) {
            // When there's no record, this should be using the assign default unless it's a legacy calculation.
            // We can't assume legacy calculations are the default.
            return $this->has_grade_value($grade) ? '' : $this->get_default_select_key();
        }
        if ($this->has_manual_grade($grade)) {
            return $this->get_manual_select_key();
        }
        if ($this->is_waiting_selection($grade)) {
            return '';
        }
        if (!$this->has_calculation_method($grade->id)) {
            // If there's still no calculation method, we must be using the assign default (regardless of what is set as the method).
            return static::get_basename();
        }
        $calculation = $this->get_current_calculation_method($grade->id);
        if (!isset($calculation)) {
            // Handle unavailable calculation methods.
            return 'unavailable:' . $record->get('calculation') . ':' . sha1($record->get('arguments') ?? '');
        }
        // Get the key using the record arguments for multi-instance calculations.
        return $calculation instanceof multi_instance_calculation_method
            ? $calculation::get_instance_key($record->get_calculation_arguments())
            : $calculation::get_basename();
    }

    /**
     * Returns whether the current select key is manual.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    public function is_current_key_manual(\stdClass $grade): bool {
        return $this->get_current_select_key($grade) === $this->get_manual_select_key();
    }

    /**
     * Build display choices while retaining the active unavailable choice.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string[] Display names keyed by selector.
     */
    final public function get_select_options(\stdClass $grade): array {
        $current = $this->get_current_select_key($grade);
        $calculationoptions = $this->get_calculation_options($grade);

        // Display a choose option first when there is no current key or a choice is expected.
        $options = [];
        if ($current === '') {
            $options[''] = get_string('choosedots');
        }

        // Show the assignment default first when selectable or already current.
        $defaultkey = $this->get_default_select_key();
        if (has_capability('mod/assign:manageresolutionmethod', $this->assignment->get_context()) || $current === $defaultkey) {
            $options[$defaultkey] = $defaultkey === '' ? get_string('choosedots') : static::get_name();
        }

        // Retain a current calculation before other selectable calculation instances.
        $manualkey = $this->get_manual_select_key();
        if ($current !== '' && $current !== $manualkey && !isset($options[$current])) {
            $options[$current] = $this->get_current_select_name($grade);
        }

        // Add other calculation methods and marks, without duplicating the assignment default.
        if ($calculationoptions) {
            foreach ($calculationoptions as $key => $name) {
                if ($key === $defaultkey || $key === '') {
                    continue;
                }
                $options[$key] = $name;
            }
        }

        // Retain the current resolution when it is not a selectable option.
        if ($current !== '' && !isset($options[$current])) {
            $options[$current] = $this->get_current_select_name($grade);
        }

        // Direct manual entry should be last and requires permission. Existing selection is retained above.
        if ($this->can_modify_directly() && !isset($options[$manualkey])) {
            $options[$manualkey] = $this->get_manual_select_name();
        }
        return $options;
    }

    /**
     * Get calculation instances that should be available as selection options.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string[] Display names keyed by selector.
     */
    protected function get_calculation_options(\stdClass $grade): array {
        $context = $this->assignment->get_context();
        $options = [];
        foreach (assignresolution::get_calculation_method_classes(true) as $basename => $class) {
            if (!$class::supports_manual_selection($context)) {
                continue;
            }

            $method = $this->get_calculation_method($basename);
            if (!isset($method) || !$this->supports_calculation_selection($method)) {
                continue;
            }

            if (!$method instanceof multi_instance_calculation_method) {
                $options[$method::get_basename()] = $method::get_name();
                continue;
            }

            foreach ($method::get_available_instance_arguments($this->assignment, $grade) as $key => $arguments) {
                $options[$key] = $method::get_instance_name($this->assignment, $grade, $arguments);
            }
        }
        return $options;
    }

    /**
     * Label to display when this selection cannot be changed.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string
     */
    public function get_current_resolution_label(\stdClass $grade): string {
        $current = $this->get_current_select_key($grade);
        if ($current === '') {
            return '';
        }
        return $this->get_current_select_name($grade);
    }

    /**
     * Get the select display name for the current resolution record.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string
     */
    protected function get_current_select_name(\stdClass $grade): string {
        if ($this->has_manual_grade($grade)) {
            return $this->get_manual_select_name();
        }

        if ($this->is_waiting_selection($grade)) {
            return get_string('choosedots');
        }

        if (!$this->has_calculation_method($grade->id)) {
            // This should be using the assign default.
            return static::get_name();
        }

        // When the class is missingjust  use the recorded value.
        $method = $this->get_current_calculation_method($grade->id);
        if (!isset($method)) {
            return ucfirst($this->get_resolution_record($grade->id)->get('calculation'));
        }

        // Get instance name from plugins that support multiple instances.
        if ($method instanceof multi_instance_calculation_method) {
            return $method::get_instance_name(
                $this->assignment,
                $grade,
                $this->get_resolution_record($grade->id)->get_calculation_arguments()
            );
        }

        return $method::get_name();
    }

    /**
     * Apply an allowed choice and recalculate the attempt.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param string $key Submitted key.
     * @return bool Whether a transition was submitted.
     */
    final public function save_select(\stdClass $grade, string $key): bool {
        global $DB;

        if (!$this->can_select($grade)) {
            return false;
        }

        // If this is already the default, only proceed if there is an existing modification.
        $isdefault = $key === $this->get_default_select_key();
        if ($isdefault && !$this->has_manual_resolution($grade->id)) {
            return false;
        }

        // Selecting 'Choose' represents clearing the current calculation and awaiting selection.
        if ($key === '') {
            $this->clear_grade($grade, false);
            return true;
        }

        if ($key === $this->get_manual_select_key()) {
            if (!$this->can_modify_directly()) {
                return false;
            }
            $this->update_resolution_record($grade->id, manual::get_basename(), null);
            return true;
        }

        // Changing back to the default represents clearing the current resolution and recalculating.
        if ($isdefault) {
            $this->clear_resolution_record($grade->id, true);
            return $this->resolve_grade($grade, true);
        }

        // A calculation method has been selected.
        [$calculation] = explode(multi_instance_calculation_method::SEPARATOR, $key, 2);
        $method = $this->get_calculation_method($calculation);
        $arguments = $method instanceof multi_instance_calculation_method
            ? $method::get_arguments_from_key($key)
            : [];

        if (
            !isset($method) ||
            !isset($arguments) ||
            !$method::is_visible() ||
            !$method->supports_manual_selection($this->assignment->get_context()) ||
            !$this->supports_calculation_selection($method)
        ) {
            throw new \invalid_parameter_exception('The selected calculation is not available.');
        }

        $this->canclearrecord = false;
        try {
            $transaction = $DB->start_delegated_transaction();
            $this->update_resolution_record($grade->id, manual::get_basename(), $calculation, $arguments);
            $this->resolve_grade($grade, true);
            $transaction->allow_commit();
        } finally {
            $this->canclearrecord = true;
        }
        return true;
    }
}
