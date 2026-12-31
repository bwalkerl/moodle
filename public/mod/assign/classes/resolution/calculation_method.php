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
 * A deterministic calculation of an agreed grade from the allocated marks.
 *
 * Calculations must not change allocations, workflow state, or stored grades.
 * calculate_grade() is side-effect-free. The final resolve_grade() workflow
 * handles persistence, metadata and stale-grade clearing.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class calculation_method extends method {
    #[\Override]
    final public function determine_calculation_method(\stdClass $grade): calculation_method {
        return $this;
    }

    /**
     * Whether this calculation can produce a grade from the marks currently available.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param array|null $markrecords Completed mark records keyed by marker ID.
     * @return bool
     */
    public function can_calculate_grade(\stdClass $grade, ?array $markrecords = null): bool {
        $markrecords = $markrecords ?? $this->get_completed_mark_records($grade);
        return !empty($markrecords);
    }

    /**
     * Calculate a grade preview for a select key.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param array $markrecords Completed mark records keyed by marker ID.
     * @param string|null $key Select key, or null for the default instance.
     * @return calculation_result|null
     */
    public function calculate_grade_preview(\stdClass $grade, array $markrecords, ?string $key = null): ?calculation_result {
        if (isset($key) && $key !== static::get_basename()) {
            return null;
        }
        return $this->calculate_grade($grade, $markrecords);
    }

    /**
     * Calculates an agreed grade and identifies its contributing markers.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param array $markrecords Completed mark records keyed by marker ID.
     * @return calculation_result|null Complete calculation result, or null when requirements are not met.
     */
    final public function calculate_grade(\stdClass $grade, array $markrecords): ?calculation_result {
        if (!$this->can_calculate_grade($grade, $markrecords)) {
            return null;
        }
        $result = $this->calculate($grade, $markrecords);
        $value = $result->value;
        if (static::supports_rounding()) {
            $roundingmethod = (int) ($this->assignment->get_instance()->multimarkrounding ?? '');
            $value = rounding::tryFrom($roundingmethod)?->apply($value) ?? $value;
        }
        return new calculation_result($value, $result->contributing ?? array_keys($markrecords));
    }

    /**
     * Calculates an agreed grade using mark records.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param array $markrecords Completed mark records keyed by marker ID.
     * @return calculation_result Unrounded calculation result.
     */
    abstract protected function calculate(\stdClass $grade, array $markrecords): calculation_result;

    /**
     * Whether assignment rounding is supported by this calculation.
     *
     * @return bool
     */
    public static function supports_rounding(): bool {
        return false;
    }

    #[\Override]
    final public static function display_rounding_options(): bool {
        return static::supports_rounding() || parent::display_rounding_options();
    }

    /**
     * Whether this method supports being selected as a manual resolution option for individual grades.
     *
     * @param \context $context Assignment context.
     * @return bool
     */
    public static function supports_manual_selection(\context $context): bool {
        return has_capability('mod/assign:manageresolutionmethod', $context);
    }
}
