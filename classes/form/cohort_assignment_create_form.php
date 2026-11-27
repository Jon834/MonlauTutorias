<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_monlaututoria\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Picks the cohort, academic year, tutor(s) and sync mode for a cohort-based
 * bulk assignment preview (assignments/cohort_create.php). Only field-level
 * validation here — cohort_assignment_preview_service is the sole authority
 * for the business rules (invalid/suspended users, locked academic year,
 * same tutor/cotutor).
 *
 * customdata['modeoptions'] is resolved by the page from the current user's
 * capabilities, not fixed here: "add_and_close_missing" needs
 * manageassignments and "replace_primary" needs reassignstudents/
 * manageassignments — same page-resolves-capability, service-trusts-the-flag
 * pattern already used for canoverridelock throughout this plugin. A user
 * without either extra capability only ever sees "add_only".
 *
 * @package    local_monlaututoria
 * @copyright  2026 Monlau Tutoria Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cohort_assignment_create_form extends \moodleform {

    protected function definition() {
        $mform = $this->_form;
        $customdata = $this->_customdata;

        $userselectoroptions = [
            'ajax'     => 'core_user/form_user_selector',
            'multiple' => false,
            'valuehtmlcallback' => function ($value) {
                $user = \core_user::get_user((int) $value);

                return $user ? fullname($user) : '';
            },
        ];

        // Searchable single-select: on a real deployment the visible-cohort
        // list is long (one per class group), so a plain <select> is hard to
        // scan — the autocomplete element filters as the user types, with no
        // AJAX needed for a static options array.
        $mform->addElement(
            'autocomplete',
            'cohortid',
            get_string('cohort_assignment_field_cohort', 'local_monlaututoria'),
            $customdata['cohorts'],
            ['multiple' => false, 'placeholder' => get_string('search')]
        );
        $mform->setType('cohortid', PARAM_INT);
        $mform->addRule('cohortid', get_string('required'), 'required', null, 'client');

        $mform->addElement(
            'select', 'academicyearid', get_string('assignment_col_academicyear', 'local_monlaututoria'), $customdata['academicyears']
        );
        $mform->setType('academicyearid', PARAM_INT);
        $mform->addRule('academicyearid', get_string('required'), 'required', null, 'client');

        $mform->addElement(
            'autocomplete', 'primarytutorid', get_string('cohort_assignment_field_primarytutor', 'local_monlaututoria'), [], $userselectoroptions
        );
        $mform->setType('primarytutorid', PARAM_INT);
        // Not "required" on its own: leaving it empty and picking a co-tutor
        // adds only the co-tutor, without touching the students' primary
        // tutor (see validation()).
        $mform->addHelpButton('primarytutorid', 'cohort_assignment_field_primarytutor', 'local_monlaututoria');

        // Fase 14 — in simple mode there are two kinds of co-tutor: a regular
        // "Cotutor" (second_tutor) and the "Orientador SOP" (co_tutor). A
        // "cotutortype" select picks one (or none). When the "Orientadores SOP"
        // cohort is configured, the SOP tutor comes from a dropdown of its
        // members (soptutorid) instead of the free search, same as
        // assignment_form. The page maps both back to cotutorid/cotutortype;
        // the service treats a missing cotutorid as "none".
        if (!\local_monlaututoria\feature::simple_mode()) {
            $mform->addElement(
                'autocomplete', 'cotutorid', get_string('cohort_assignment_field_cotutor', 'local_monlaututoria'), [], $userselectoroptions
            );
            $mform->setType('cotutorid', PARAM_INT);
        } else {
            $mform->addElement(
                'select',
                'cotutortype',
                get_string('cohort_assignment_field_cotutortype', 'local_monlaututoria'),
                [
                    '' => get_string('cohort_assignment_cotutortype_none', 'local_monlaututoria'),
                    \local_monlaututoria\domain\assignment_type::SECOND_TUTOR =>
                        get_string('assignmenttype_second_tutor', 'local_monlaututoria'),
                    \local_monlaututoria\domain\assignment_type::CO_TUTOR =>
                        get_string('assignmenttype_sop', 'local_monlaututoria'),
                ]
            );
            $mform->setType('cotutortype', PARAM_ALPHAEXT);

            $mform->addElement(
                'autocomplete', 'cotutorid', get_string('cohort_assignment_field_cotutorperson', 'local_monlaututoria'), [],
                $userselectoroptions
            );
            $mform->setType('cotutorid', PARAM_INT);
            $mform->hideIf('cotutorid', 'cotutortype', 'eq', '');

            $soporientators = $customdata['soporientators'] ?? [];
            if (!empty($soporientators)) {
                $mform->addElement(
                    'select',
                    'soptutorid',
                    get_string('assignment_field_soptutor', 'local_monlaututoria'),
                    ['' => get_string('choosedots')] + $soporientators
                );
                $mform->setType('soptutorid', PARAM_INT);
                $mform->hideIf('soptutorid', 'cotutortype', 'neq', \local_monlaututoria\domain\assignment_type::CO_TUTOR);
                $mform->hideIf('cotutorid', 'cotutortype', 'eq', \local_monlaututoria\domain\assignment_type::CO_TUTOR);
            }
        }

        $mform->addElement(
            'select', 'mode', get_string('cohort_assignment_field_mode', 'local_monlaututoria'), $customdata['modeoptions']
        );
        $mform->addHelpButton('mode', 'cohort_assignment_field_mode', 'local_monlaututoria');

        $mform->addElement(
            'date_selector', 'timestart', get_string('assignment_col_timestart', 'local_monlaututoria'), ['optional' => true]
        );
        $mform->addElement(
            'date_selector', 'timeend', get_string('assignment_col_timeend', 'local_monlaututoria'), ['optional' => true]
        );

        $mform->addElement(
            'advcheckbox', 'includesuspended', get_string('cohort_assignment_field_includesuspended', 'local_monlaututoria')
        );
        $mform->addElement(
            'advcheckbox', 'allowsuspendedtutor', get_string('cohort_assignment_field_allowsuspendedtutor', 'local_monlaututoria')
        );

        $this->add_action_buttons(true, get_string('cohort_assignment_preview_button', 'local_monlaututoria'));
    }

    /**
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        // Simple mode: the co-tutor field that applies depends on "cotutortype".
        $cotutorfield = 'cotutorid';
        if ($this->_form->elementExists('cotutortype')) {
            $cotutortype = $data['cotutortype'] ?? '';
            if ($cotutortype === \local_monlaututoria\domain\assignment_type::CO_TUTOR
                    && $this->_form->elementExists('soptutorid')) {
                $cotutorfield = 'soptutorid';
            }
            if ($cotutortype !== '' && empty($data[$cotutorfield])) {
                $errors[$cotutorfield] = get_string('required');
            }
            if ($cotutortype === '') {
                $cotutorfield = null;
            }
        }

        if ($cotutorfield !== null && !empty($data[$cotutorfield]) && !empty($data['primarytutorid'])
                && $data[$cotutorfield] == $data['primarytutorid']) {
            $errors[$cotutorfield] = get_string('error_cohort_same_tutor_cotutor', 'local_monlaututoria');
        }

        // Without a primary tutor the operation only adds the co-tutor: one of
        // the two is needed, and only the modes that never touch the primary
        // tutor apply.
        if (empty($data['primarytutorid'])) {
            $hascotutor = $cotutorfield !== null && !empty($data[$cotutorfield]);
            if (!$hascotutor && !isset($errors[(string) $cotutorfield])) {
                $errors['primarytutorid'] = get_string('error_cohort_primary_or_cotutor_required', 'local_monlaututoria');
            } else if ($hascotutor && !in_array($data['mode'] ?? '', [
                \local_monlaututoria\domain\cohort_sync_mode::PREVIEW_ONLY,
                \local_monlaututoria\domain\cohort_sync_mode::ADD_ONLY,
            ], true)) {
                $errors['mode'] = get_string('error_cohort_mode_requires_primary', 'local_monlaututoria');
            }
        }

        if (!empty($data['timestart']) && !empty($data['timeend']) && $data['timeend'] < $data['timestart']) {
            $errors['timeend'] = get_string('error_assignment_dates_invalid', 'local_monlaututoria');
        }

        return $errors;
    }
}
