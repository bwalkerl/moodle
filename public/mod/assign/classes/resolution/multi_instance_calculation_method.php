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
 * A calculation method with multiple instances identified by arguments.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class multi_instance_calculation_method extends calculation_method {
    /** @var array arguments identifying this instance. */
    private readonly array $arguments;

    /**
     * Initialise a calculation instance.
     *
     * @param \assign $assignment Assignment being resolved.
     * @param array $arguments Arguments identifying the calculation instance.
     */
    public function __construct(\assign $assignment, array $arguments = []) {
        parent::__construct($assignment);
        $this->arguments = $arguments;
    }


    /**
     * {@inheritdoc}
     */
    public static function supports_assignment_selection(): bool {
        return !empty(static::get_base_arguments());
    }

    /**
     * Base arguments identifying the calculation's default instance.
     *
     * @return array
     */
    public static function get_base_arguments(): array {
        return [];
    }

    /**
     * Arguments stored for this calculation instance.
     *
     * @return array
     */
    public function get_arguments(): array {
        return $this->arguments ?: static::get_base_arguments();
    }

    /**
     * Available instances for an assignment grade.
     *
     * @param \assign $assignment Assignment being resolved.
     * @param \stdClass $grade Grade record for this attempt.
     * @return multi_instance_calculation_method[]
     */
    abstract public static function get_available_instances(\assign $assignment, \stdClass $grade): array;

    /**
     * Build a selector key from stored calculation arguments.
     *
     * @param array $arguments Stored calculation arguments.
     * @return string A unique key for this instance.
     */
    abstract public static function get_instance_key(array $arguments): string;

    /**
     * Name displayed in per-grade calculation selectors.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return string
     */
    abstract public function get_instance_name(\stdClass $grade): string;
}
