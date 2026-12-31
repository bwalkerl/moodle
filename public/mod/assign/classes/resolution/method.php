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

/**
 * Shared identity and configuration metadata for assignment resolution methods.
 *
 * This uses similar methods to assign_plugin, but has been kept separate due to different requirements.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class method {
    use modifiable;

    /** @var calculation_method[] Calculation method instances keyed by plugin basename. */
    private array $calculationmethods = [];

    /** @var array[] Completed mark records keyed by grade ID. */
    private array $markrecords = [];

    /**
     * Initialise the resolution context.
     *
     * @param \assign $assignment Assignment being resolved.
     */
    public function __construct(
        /** @var \assign Assignment using this method. */
        protected readonly \assign $assignment,
    ) {
    }

    /**
     * Get the stable method identifier.
     *
     * @return string
     */
    public static function get_basename(): string {
        return substr(static::get_component(), strlen('assignresolution_'));
    }

    /**
     * Get the owning plugin component.
     *
     * @return string
     */
    public static function get_component(): string {
        return \core\component::get_component_from_classname(static::class) ?? self::get_subtype() . '_test';
    }

    /**
     * Get the assignment plugin subtype.
     *
     * @return string
     */
    public static function get_subtype(): string {
        return 'assignresolution';
    }

    /**
     * Get the method display name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('pluginname', static::get_component());
    }

    /**
     * Get the description displayed in assignment settings.
     *
     * @return string
     */
    public static function get_description(): string {
        return get_string('pluginname_help', static::get_component());
    }

    /**
     * Whether the resolution plugin is visible site-wide.
     *
     * @return bool
     */
    final public static function is_visible(): bool {
        return !get_config(static::get_component(), 'disabled');
    }

    /**
     * Whether the method automatically derives a grade.
     *
     * @return bool
     */
    public function is_automatic(): bool {
        return true;
    }

    /**
     * Whether this is the assignment's primary resolution method.
     */
    final protected function is_assignment_resolution_method(): bool {
        return $this->assignment->get_resolution_method() === $this;
    }

    /**
     * Whether this method supports selection in assignment settings.
     *
     * @return bool
     */
    public static function supports_assignment_selection(): bool {
        return true;
    }

    /**
     * Whether to display rounding options in assignment settings.
     *
     * @return bool
     */
    public static function display_rounding_options(): bool {
        return true;
    }

    /**
     * Whether all requirements for resolving this grade have been met.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    public function can_resolve_grade(\stdClass $grade): bool {
        // Manually selected resolutions should use their own calculation requirements.
        if ($this->has_manual_resolution($grade->id)) {
            $method = $this->get_current_calculation_method($grade->id);
            if (isset($method)) {
                return $method->can_calculate_grade($grade);
            }
        }
        return $this->has_required_marks($grade);
    }

    /**
     * Whether the marker requirements for resolving this grade have been met.
     * Calculation methods use the requirements of the assignment's primary resolution method.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    public function has_required_marks(\stdClass $grade): bool {
        if (!$this->is_assignment_resolution_method()) {
            return $this->assignment->get_resolution_method()->has_required_marks($grade);
        }
        return $this->all_markers_marked($grade);
    }

    /**
     * Whether all currently expected markers have completed marking.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    public function all_markers_marked(\stdClass $grade): bool {
        return count($this->get_completed_mark_records($grade)) >= $this->assignment->expected_marker_count($grade->userid);
    }

    /**
     * Resets the state of stored records for this grade.
     * Should be called when marks or marker allocations change.
     *
     * @param int $gradeid Grade ID for this attempt.
     */
    public function reset_state(int $gradeid): void {
        if (!$this->is_assignment_resolution_method()) {
            $this->assignment->get_resolution_method()->reset_state($gradeid);
            return;
        }
        unset($this->markrecords[$gradeid]);
        unset($this->resolutionrecords[$gradeid]);
        unset($this->resolutionrecordsloaded[$gradeid]);
    }

    /**
     * Get all completed mark records from currently allocated markers for this attempt.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return array
     */
    public function get_completed_mark_records(\stdClass $grade): array {
        if (!$this->is_assignment_resolution_method()) {
            return $this->assignment->get_resolution_method()->get_completed_mark_records($grade);
        }
        if (!array_key_exists($grade->id, $this->markrecords)) {
            $marks = $this->assignment->get_mark_records($grade->id, $grade->userid);
            $this->markrecords[$grade->id] = array_filter($marks, fn($mark) => $this->assignment->mark_is_marked($mark));
        }
        return $this->markrecords[$grade->id];
    }

    /**
     * Get marker IDs considered during grade resolution.
     *
     * @param int $gradeid Grade record ID.
     * @return int[]
     */
    final public function get_considered_markers(int $gradeid): array {
        return $this->get_markers_with_flag($gradeid, 'considered');
    }

    /**
     * Get marker IDs that contributed to the grade resolution.
     *
     * @param int $gradeid Grade record ID.
     * @return int[]
     */
    final public function get_contributing_markers(int $gradeid): array {
        return $this->get_markers_with_flag($gradeid, 'contributing');
    }

    /**
     * Get marker IDs with a persisted boolean flag.
     *
     * @param int $gradeid Grade record ID.
     * @param string $flag Persisted flag name.
     * @return int[]
     */
    private function get_markers_with_flag(int $gradeid, string $flag): array {
        global $DB;

        $records = $DB->get_records('assign_mark', ['gradeid' => $gradeid, $flag => 1], 'id', 'marker');
        return array_map('intval', array_column($records, 'marker'));
    }

    /**
     * Replace marker resolution flags for a grade.
     *
     * @param int $gradeid Grade record ID.
     * @param int[] $considered Marker user IDs considered in the resolution.
     * @param int[] $contributing Marker user IDs contributing to the result.
     */
    final public function set_marker_flags(int $gradeid, array $considered, array $contributing): void {
        global $DB;

        $params = ['gradeid' => $gradeid];
        if ($considered) {
            [$consideredsql, $consideredparams] = $DB->get_in_or_equal(
                $considered,
                SQL_PARAMS_NAMED,
                'considered',
            );
            $consideredcondition = "marker {$consideredsql}";
            $params += $consideredparams;
        } else {
            $consideredcondition = '0 = 1';
        }
        if ($contributing) {
            [$contributingsql, $contributingparams] = $DB->get_in_or_equal(
                $contributing,
                SQL_PARAMS_NAMED,
                'contributing',
            );
            $contributingcondition = "marker {$contributingsql}";
            $params += $contributingparams;
        } else {
            $contributingcondition = '0 = 1';
        }

        $DB->execute(
            "UPDATE {assign_mark}
                SET considered = CASE WHEN {$consideredcondition} THEN 1 ELSE 0 END,
                    contributing = CASE WHEN {$contributingcondition} THEN 1 ELSE 0 END
              WHERE gradeid = :gradeid",
            $params,
        );
    }

    /**
     * Get a shared calculation method object by plugin basename.
     *
     * @param string $basename Calculation method basename.
     * @return calculation_method|null
     */
    final protected function get_calculation_method(string $basename): ?calculation_method {
        if (!$this->is_assignment_resolution_method()) {
            return $this->assignment->get_resolution_method()->get_calculation_method($basename);
        }
        if (!$this->calculationmethods) {
            // Discover and initialise all calculation methods at once to avoid repeated lookups.
            $this->calculationmethods = array_map(
                fn(string $class): calculation_method => new $class($this->assignment),
                \mod_assign\plugininfo\assignresolution::get_calculation_method_classes(),
            );
        }
        return $this->calculationmethods[$basename] ?? null;
    }

    /**
     * Determine the calculation method that should be used for this grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return calculation_method|null
     */
    abstract public function determine_calculation_method(\stdClass $grade): ?calculation_method;

    /**
     * Resolve a grade preview for a selectable resolution without saving it.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param string $key Submitted select key.
     * @return float|null Calculated grade, or null when a calculation is not available.
     */
    final public function resolve_grade_preview(\stdClass $grade, string $key): ?float {
        if (!array_key_exists($key, $this->get_select_options($grade))) {
            return null;
        }

        if ($key === '') {
            $record = $this->get_resolution_record($grade->id);
            return isset($record) || $grade->grade < 0 ? null : (float) $grade->grade;
        }

        if ($key === $this->get_manual_select_key() || str_starts_with($key, 'unavailable:')) {
            return $grade->grade >= 0 ? (float) $grade->grade : null;
        }

        // Get the calculation method.
        $isdefault = $key === $this->get_default_select_key();
        if ($isdefault) {
            $method = $this->determine_calculation_method($grade);
        } else {
            [$calculation] = explode(multi_instance_calculation_method::SEPARATOR, $key, 2);
            $method = $this->get_calculation_method($calculation);
        }

        if (!isset($method) || ($isdefault && !$this->has_required_marks($grade))) {
            return null;
        }

        // Calculate the grade.
        $marks = $this->get_completed_mark_records($grade);
        return $method->calculate_grade_preview($grade, $marks, $isdefault ? null : $key)?->value;
    }

    /**
     * Resolves and saves the agreed grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param bool $clearstale Whether to clear an existing grade when resolution is unavailable.
     * @param bool $optionalmarkerenabled Whether an optional marker was newly enabled.
     * @return bool Whether the agreed grade was updated.
     */
    final public function resolve_grade(
        \stdClass $grade,
        bool $clearstale = true,
        bool $optionalmarkerenabled = false,
    ): bool {
        global $DB;

        // Check preconditions.
        if (!$this->assignment->is_using_multiple_marking()) {
            return false;
        }

        // Prevent actions from applying recursive grade resolution.
        if ($this instanceof agreement_method && $this->is_applying_resolution_actions()) {
            return false;
        }

        // Marker allocation is not stored per attempt, so only the latest attempt can be resolved.
        $latest = $this->assignment->get_user_grade($grade->userid, false);
        if (!isset($latest) || $grade->attemptnumber != $latest->attemptnumber) {
            return false;
        }

        // Record the resolution attempt to prevent stale form submissions.
        $DB->set_field('assign_grades', 'timemodified', \core\di::get(\core\clock::class)->time(), ['id' => $grade->id]);

        $ready = $this->can_resolve_grade($grade);

        // Apply agreement method actions.
        if ($ready && $this instanceof agreement_method && !$this->has_manual_resolution($grade->id)) {
            $this->set_applying_resolution_actions(true);
            try {
                if ($this->apply_actions($grade)) {
                    // The actions changed the resolution conditions, so check can resolve again.
                    $ready = $this->can_resolve_grade($grade);
                }
            } finally {
                $this->set_applying_resolution_actions(false);
            }
        }

        // Clear grades when the previous resolution method is no longer ready.
        // When enabling optional markers, always clear unless the mark requirement is still met.
        if (
            (!$ready && $clearstale && $this->get_resolution_record($grade->id) && !$this->has_manual_grade($grade)) ||
            ($optionalmarkerenabled && !$this->has_required_marks($grade))
        ) {
            return $this->clear_grade($grade);
        }

        if (!$ready) {
            return false;
        }

        // Resolve current advanced grading instances.
        $this->assignment->resolve_advanced_grading_instances($grade);

        // Update using the actual calculation method.
        $method = $this->has_manual_resolution($grade->id)
            ? $this->get_current_calculation_method($grade->id)
            : $this->determine_calculation_method($grade);
        if (!isset($method) || !$method->is_automatic()) {
            return false;
        }

        $markrecords = $this->get_completed_mark_records($grade);
        $considered = array_keys($markrecords);
        $calculation = $method->calculate_grade($grade, $markrecords);
        if (!isset($calculation)) {
            // Something that meets resolution requirements should always meet calculation requirements.
            // The data may have changed between checks or there is a coding error in a plugin, do nothing.
            return false;
        }
        $transaction = $DB->start_delegated_transaction();
        if ($this instanceof agreement_method) {
            $this->before_resolution_saved($grade, $calculation->value);
        }
        $grade->grade = $calculation->value;
        $grade->grader = -1;
        $updated = $this->assignment->update_grade($grade);
        if ($updated) {
            if (!$this->has_manual_resolution($grade->id)) {
                $this->update_resolution_record($grade->id, $this::get_basename(), $method::get_basename());
            }
            $this->set_marker_flags($grade->id, $considered, $calculation->contributing);
            if ($this instanceof agreement_method) {
                $this->after_resolution_saved($grade, $calculation->value);
            }
            \mod_assign\event\agreed_grade_calculated::create_from_grade(
                $this->assignment,
                $grade,
                $method::get_basename(),
                $considered
            )->trigger();
        }
        $transaction->allow_commit();
        return $updated;
    }

    /**
     * Clears the agreed grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param bool $fullclear Whether to set resolutions back to the assign default.
     * @return bool Whether the agreed grade was updated.
     */
    final public function clear_grade(\stdClass $grade, bool $fullclear = false): bool {
        global $DB;

        $grade->grade = ASSIGN_GRADE_NOT_SET;
        $grade->grader = -1;

        $transaction = $DB->start_delegated_transaction();
        $updated = $this->assignment->update_grade($grade);
        if ($updated) {
            $this->clear_resolution_record($grade->id, $fullclear);
            $this->set_marker_flags($grade->id, [], []);
        }
        $transaction->allow_commit();

        return $updated;
    }
}
