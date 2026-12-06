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
 * Coordinates grade agreement by applying rules or delegating to a calculation.
 *
 * Agreement methods cannot be used for calculation overrides for individual grades.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class agreement_method extends method {
    /** @var string[] Selected rules keyed by grade ID. */
    private array $rules = [];

    /** @var bool Whether this method is currently applying resolution actions. */
    private bool $applyingactions = false;

    #[\Override]
    public function determine_calculation_method(\stdClass $grade): ?calculation_method {
        // Rules with custom names must override this function.
        $rule = $this->get_selected_rule($grade);
        return is_subclass_of($rule, calculation_method::class)
            ? $this->get_calculation_method($rule::get_basename())
            : null;
    }

    #[\Override]
    public function reset_state(int $gradeid): void {
        parent::reset_state($gradeid);
        unset($this->rules[$gradeid]);
    }

    /**
     * Returns the selected rule. This can be a calculation method class or custom name.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string
     */
    public function get_selected_rule(\stdClass $grade): string {
        if (!array_key_exists($grade->id, $this->rules)) {
            $this->rules[$grade->id] = $this->select_agreement_rule($grade);
        }
        return $this->rules[$grade->id];
    }

    /**
     * Applies a set to rules to determine how a grade should be calculated.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string The selected rule. This can be a calculation method class or custom name.
     */
    protected function select_agreement_rule(\stdClass $grade): string {
        return '';
    }

    /**
     * Applies custom acttions for the selected rule, such as enabling optional markers.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return bool Whether resolution requirements have changed.
     */
    protected function apply_actions(\stdClass $grade): bool {
        return false;
    }

    /**
     * Set whether resolution actions are currently being applied.
     *
     * @param bool $applying Whether actions are being applied.
     */
    final public function set_applying_resolution_actions(bool $applying): void {
        $this->applyingactions = $applying;
    }

    /**
     * Whether resolution actions are currently being applied.
     *
     * @return bool
     */
    final public function is_applying_resolution_actions(): bool {
        return $this->applyingactions;
    }

    /**
     * Called before a resolved grade is saved.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param float|null $value Resolved grade.
     */
    protected function before_resolution_saved(\stdClass $grade, ?float $value): void {
    }

    /**
     * Called after a resolved grade is saved.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @param float|null $value Resolved grade.
     */
    protected function after_resolution_saved(\stdClass $grade, ?float $value): void {
    }
}
