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

defined('MOODLE_INTERNAL') || die();

/**
 * Result of calculating an agreed grade.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final readonly class calculation_result {
    /**
     * Create a calculation result.
     *
     * @param float|null $value Calculated grade value.
     * @param int[]|null $contributing Marker IDs of markers whose marks were used in the final calculation. Marks that were
     *                                 available but not used, i.e. lower values using maximum, should not be included.
     *                                 When contributing is not set all markers will be considered contributing.
     */
    public function __construct(
        /** @var float|null Calculated grade value. */
        public ?float $value,
        /** @var int[]|null Marker IDs of contributing markers. */
        public ?array $contributing = null,
    ) {
    }
}
