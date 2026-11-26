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

    /** @var calculation_method[] Calculation method instances keyed by calculation class. */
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
     * Get the calculation method effective for resolving this grade after applying calculation overrides.
     * This is resolution-time logic and should not be used to inspect generic resolution state.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return calculation_method|null
     */
    public function get_effective_calculation_method(\stdClass $grade): ?calculation_method {
        if ($this->has_manual_resolution($grade->id)) {
            return $this->get_current_calculation_method($grade->id);
        }
        return $this->determine_calculation_method($grade);
    }

    /**
     * Whether enough marks are available to resolve the grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool
     */
    public function can_resolve_grade(\stdClass $grade): bool {
        // Selected calculation methods take precedence by default.
        if ($this->has_manual_resolution($grade->id)) {
            $calculation = $this->get_effective_calculation_method($grade);
            if (isset($calculation) && get_class($calculation) !== get_class($this)) {
                return $calculation->can_resolve_grade($grade);
            }
        }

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
     * @param \stdClass $grade Grade record for this attempt.
     * @return int[]
     */
    final public function get_considered_markers(\stdClass $grade): array {
        return $this->get_markers_with_flag($grade, 'considered');
    }

    /**
     * Get marker IDs that contributed to the grade resolution.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return int[]
     */
    final public function get_contributing_markers(\stdClass $grade): array {
        return $this->get_markers_with_flag($grade, 'contributing');
    }

    /**
     * Get marker IDs with a persisted boolean flag.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param string $flag Persisted flag name.
     * @return int[]
     */
    private function get_markers_with_flag(\stdClass $grade, string $flag): array {
        global $DB;

        $records = $DB->get_records('assign_mark', ['gradeid' => $grade->id, $flag => 1], 'id', 'marker');
        return array_map('intval', array_column($records, 'marker'));
    }

    /**
     * Replace marker resolution flags for a grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param int[] $considered Marker user IDs considered in the resolution.
     * @param int[] $contributing Marker user IDs contributing to the result.
     */
    final public function set_marker_flags(\stdClass $grade, array $considered, array $contributing): void {
        global $DB;

        $params = ['gradeid' => $grade->id];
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
     * Get a shared calculation method object based on the class.
     *
     * @param string $class Calculation method class.
     * @return calculation_method|null
     */
    final protected function get_calculation_method(string $class): ?calculation_method {
        if (!$this->is_assignment_resolution_method()) {
            return $this->assignment->get_resolution_method()->get_calculation_method($class);
        }
        if (!is_subclass_of($class, calculation_method::class)) {
            return null;
        }
        if (!array_key_exists($class, $this->calculationmethods)) {
            $this->calculationmethods[$class] = new $class($this->assignment);
        }
        return $this->calculationmethods[$class];
    }

    /**
     * Determine the calculation method that should be used for this grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return calculation_method|null
     */
    abstract public function determine_calculation_method(\stdClass $grade): ?calculation_method;

    /**
     * Resolves and saves the agreed grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param bool $clearstale Whether to clear an existing grade when resolution is unavailable.
     * @return bool Whether the agreed grade was updated.
     */
    final public function resolve_grade(\stdClass $grade, bool $clearstale): bool {
        global $DB;

        // Resolution methods should have full control over readiness so that they can show partial calculations.
        $ready = $this->can_resolve_grade($grade);
        if (
            $ready && $this instanceof agreement_method &&
            !$this->has_manual_resolution($grade->id) && $this->apply_actions($grade)
        ) {
            // The action has changed the resolution conditions, need to check resolution again.
            $ready = $this->can_resolve_grade($grade);
        }

        if (!$ready) {
            // Clear stale agreed grade calculations. This handles clearing grades when an optional marker is enabled.
            if ($clearstale && $this->has_grade_value($grade)) {
                return $this->clear_grade($grade, false);
            }
            return false;
        }

        // Resolve current advanced grading instances.
        $this->assignment->resolve_advanced_grading_instances($grade);

        // Update using the effective calculation method.
        $method = $this->get_effective_calculation_method($grade);
        if (!isset($method) || !$method->is_automatic()) {
            return false;
        }

        $markrecords = $this->get_completed_mark_records($grade);
        $considered = array_keys($markrecords);
        $calculation = $method->calculate_grade($grade, $markrecords);
        $transaction = $DB->start_delegated_transaction();
        try {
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
                $this->set_marker_flags($grade, $considered, $calculation->contributing);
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
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
            return false;
        }
    }

    /**
     * Clears the agreed grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param bool $removerecord Whether to fully remove the resolution record and go back to the assign default.
     * @return bool Whether the agreed grade was updated.
     */
    final public function clear_grade(\stdClass $grade, bool $removerecord): bool {
        global $DB;

        $grade->grade = ASSIGN_GRADE_NOT_SET;
        $grade->grader = -1;
        $transaction = $DB->start_delegated_transaction();
        $updated = $this->assignment->update_grade($grade);
        if ($updated) {
            $this->clear_resolution_record($grade->id, $removerecord);
            $this->set_marker_flags($grade, [], []);
        }
        $transaction->allow_commit();
        return $updated;
    }
}
