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
    /**
     * {@inheritdoc}
     */
    final public function get_calculation_method(\stdClass $grade): calculation_method {
        return $this;
    }

    /**
     * Calculates an agreed grade and identifies its contributing markers.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param array $markrecords Completed mark records keyed by marker ID.
     * @return calculation_result Complete calculation result.
     */
    final public function calculate_grade(\stdClass $grade, array $markrecords): calculation_result {
        $result = $this->calculate($grade, $markrecords);
        if (!isset($result) || !isset($result->value)) {
            return new calculation_result(null, []);
        }

        $value = $result->value;
        if ($this->supports_rounding()) {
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
     * @return calculation_result|null Unrounded calculation result.
     */
    abstract protected function calculate(\stdClass $grade, array $markrecords): ?calculation_result;

    /**
     * Whether assignment rounding is supported by this calculation.
     *
     * @return bool
     */
    public static function supports_rounding(): bool {
        return false;
    }

    /**
     * {@inheritdoc}
     */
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
        return static::is_visible() && has_capability('mod/assign:manageresolutionmethod', $context);
    }
}
