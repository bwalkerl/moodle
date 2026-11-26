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
     * @param string $resolutionmethod Resolution process identity.
     * @param calculation_method|null $calculation Concrete calculation identity.
     * @return record Stored resolution record.
     */
    protected function update_resolution_record(
        int $gradeid,
        string $resolutionmethod,
        ?calculation_method $calculation,
    ): record {
        $record = $this->get_resolution_record($gradeid) ?? new record(0, (object) ['gradeid' => $gradeid]);
        $record->update_resolution($resolutionmethod, $calculation);
        $this->set_resolution_record($gradeid, $record);
        return $record;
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
    public function is_current_resolution_manual(int $gradeid): bool {
        $record = $this->get_resolution_record($gradeid);
        return isset($record) && $record->is_manual_resolution();
    }

    /**
     * Whether this method permits direct editing of the resolved grade.
     *
     * This can be overridden to disallow manual edits or customise required capabilities.
     *
     * @return bool
     */
    public function can_grade_manually(): bool {
        return has_all_capabilities(['mod/assign:grade', 'mod/assign:editresolvedgrades'], $this->assignment->get_context());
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
        if ($manualchange && !$this->can_grade_manually()) {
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
            $this->set_marker_flags($grade, $markerids, $markerids);
        }
        $transaction->allow_commit();
        return $updated;
    }

    /**
     * Whether the request can change this grade's strategy.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param bool|null $latest Whether the table already established this is the latest grade.
     * @param bool $gradingenabled Whether the surrounding grading UI allows changes.
     * @return bool
     */
    public function can_select(\stdClass $grade, ?bool $latest = null, bool $gradingenabled = true): bool {
        if (!$gradingenabled || !$this->assignment->is_using_multiple_marking()) {
            return false;
        }
        $context = $this->assignment->get_context();
        $requiredcapabilities = ['mod/assign:grade'];
        // TODO: This is probably causing extra calls to loading marks.
        if (!$this->get_resolution_record($grade->id) && !$this->can_resolve_grade($grade)) {
            $requiredcapabilities[] = 'mod/assign:managerestrictedgrades';
        }
        if (
            // TODO: Should this be open to plugins to set custom capabilities? $this->get_available_methods()?
            !has_all_capabilities($requiredcapabilities, $context) ||
            !has_any_capability(['mod/assign:manageresolutionmethod', 'mod/assign:manageresolutionmarker'],  $context)
        ) {
            return false;
        }
        if ($latest) {
            return true;
        }
        $latestgrade = $this->assignment->get_user_grade($grade->userid, false);
        return isset($latestgrade) && (int) $latestgrade->attemptnumber === (int) $grade->attemptnumber;
    }

    /**
     * Get the key owned by the assignment's resolution method.
     *
     * @return string
     */
    protected function get_default_select_key(): string {
        return static::get_basename();
    }

    /**
     * Key represented by the stored state.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string
     */
    public function get_current_select_key(\stdClass $grade): string {
        $record = $this->get_resolution_record($grade->id);
        if (!isset($record)) {
            // When there's no record, this should be using the assign default unless it's a legacy calculation.
            // We can't assume legacy calculations are the default.
            $hasgrade = isset($grade->grade) && $grade->grade != ASSIGN_GRADE_NOT_SET;
            return $hasgrade ? '' : $this->get_default_select_key();
        }
        if ($record->is_manual_grade()) {
            // Only use manual as the key for explicit manual modifications.
            $hasgrade = isset($grade->grade) && $grade->grade != ASSIGN_GRADE_NOT_SET;
            return $hasgrade ? $record->get('method') : '';
        }
        $calculationname = $record->get('calculation');
        if (!isset($calculationname)) {
            // If there's no calculation method, we must be using the assign default (regardless of what is set as the method).
            return static::get_basename();
        }
        $calculationclass = $record->get_calculation_class();
        if (!isset($calculationclass)) {
            // Handle unavailable calculation methods.
            return 'unavailable:' . $calculationname . ':' . sha1($record->get('arguments') ?? '');
        }
        // Get the key using the record arguments for multi-instance calculations.
        return is_subclass_of($calculationclass, multi_instance_calculation_method::class)
            ? $calculationclass::get_instance_key($record->get_calculation_arguments())
            : $calculationclass::get_basename();
    }

    /**
     * Build display choices while retaining the active unavailable choice.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return array<string, string>
     */
    final public function get_select_options(\stdClass $grade): array {
        $record = $this->get_resolution_record($grade->id);
        $current = $this->get_current_select_key($grade);
        $defaultkey = $this->get_default_select_key();

        // Display a choose option when there is no current key or a choice is expected.
        $options = [];
        if ($current === '' || $defaultkey === '') {
            $options[''] = get_string('choosedots');
        }

        // Always display the assignment resolution method's owned option.
        if ($defaultkey) {
            $options[$defaultkey] = static::get_name();
        }

        // Add other calculation methods and marks, without duplicating the assignment default.
        foreach ($this->get_available_methods($grade) as $key => $candidate) {
            if ($key === $defaultkey || $key === '') {
                continue;
            }
            $options[$key] = $candidate instanceof multi_instance_calculation_method
                ? $candidate->get_instance_name($grade)
                : $candidate::get_name();
        }

        // Retain the current resolution when it is not a selectable option.
        if ($current && !isset($options[$current]) && isset($record)) {
            $options[$current] = $this->get_current_select_name($grade, $record);
        }
        return $options;
    }

    /**
     * Get calculation instances that should be available as selection options.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return calculation_method[]
     */
    protected function get_available_methods(\stdClass $grade): array {
        $context = $this->assignment->get_context();
        $candidates = [];
        foreach (assignresolution::get_calculation_methods(true) as $class) {
            if (!$class::supports_manual_selection($context)) {
                continue;
            }
            $instances = is_subclass_of($class, multi_instance_calculation_method::class)
                ? $class::get_available_instances($this->assignment, $grade)
                : [new $class($this->assignment)];

            foreach ($instances as $instance) {
                $key = $instance instanceof multi_instance_calculation_method
                    ? $instance::get_instance_key($instance->get_arguments())
                    : $instance::get_basename();

                // Check if the resolution method supports selections of this type.
                if ($this->supports_calculation_selection($instance)) {
                    $candidates[$key] = $instance;
                }
            }
        }
        return $candidates;
    }

    /**
     * Label to display when this selection cannot be changed.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string
     */
    public function get_current_resolution_label(\stdClass $grade): string {
        $record = $this->get_resolution_record($grade->id);
        $current = $this->get_current_select_key($grade);
        if ($current === '' || !isset($record)) {
            return '';
        }
        return $this->get_current_select_name($grade, $record);
    }

    /**
     * Get the select display name for the current resolution record.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param record $record Persisted selection.
     * @return string
     */
    protected function get_current_select_name(\stdClass $grade, record $record): string {
        if ($record->is_manual_grade()) {
            return manual::get_name();
        }

        $calculationname = $record->get('calculation');
        if (!isset($calculationname)) {
            // This should be using the assign default.
            return static::get_name();
        }

        $class = $record->get_calculation_class();
        if (!isset($class)) {
            // Class missing, just use the recorded value.
            return ucfirst($calculationname);
        }

        // Get calculation method name.
        if (!is_subclass_of($class, multi_instance_calculation_method::class)) {
            return $class::get_name();
        }

        // Get instance name from plugins that support multiple instances.
        try {
            $calculation = new $class($this->assignment, $record->get_calculation_arguments());
            return $calculation->get_instance_name($grade);
        } catch (\invalid_parameter_exception) {
            return $class::get_name();
        }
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

        if (
            !$this->can_select($grade) ||
            $this->assignment->grading_disabled($grade->userid) ||
            $this->assignment->grading_locked($grade->userid) ||
            $this->assignment->grading_restricted($grade->id, $grade->userid)
        ) {
            return false;
        }

        // If this is already the default, only proceed if there is an existing modification.
        $isdefault = $key === $this->get_default_select_key();
        if ($isdefault && !$this->is_current_resolution_manual($grade->id)) {
            return false;
        }

        if ($isdefault) {
            // Changing back to default resolution method. Just set this to default and let calculate handle the update.
            $resolutionmethod = static::get_basename();
            $calculation = null;
        } else {
            // Apply manual resolution with the selected method.
            $resolutionmethod = manual::get_basename();
            if ($key === '') {
                $calculation = null;
            } else {
                $calculation = $this->get_available_methods($grade)[$key] ?? null;
                if (!isset($calculation)) {
                    throw new \invalid_parameter_exception('The selected calculation is not available.');
                }
            }
        }

        $transaction = $DB->start_delegated_transaction();
        $this->update_resolution_record($grade->id, $resolutionmethod, $calculation);
        if ($key === '') {
            // Clear when choose is selected.
            $this->assignment->clear_agreed_grade($grade);
        } else {
            $this->assignment->calculate_and_save_agreed_grade($grade, true);
        }
        $transaction->allow_commit();
        return true;
    }
}
