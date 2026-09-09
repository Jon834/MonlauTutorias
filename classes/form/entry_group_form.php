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
 * Fase 16 — whole-class ("grupal") tutoring session form. Same fields as the
 * quick individual form (fecha, modalidad, motivo, comentario compartido, nota
 * interna) plus an attendance list: one checkbox per student of the chosen
 * class, all ticked by default so the tutor only unticks the absentees.
 *
 * The class (cohort) itself is picked on the page before this form is shown
 * (entries/create_group.php), and travels as a hidden field.
 *
 * @package    local_monlaututoria
 * @copyright  2026 Monlau Tutoria Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class entry_group_form extends \moodleform {

    /** @var string[] the advcheckbox element names, one per student */
    private $attendeekeys = [];

    protected function definition() {
        $mform = $this->_form;
        $customdata = $this->_customdata;

        $mform->addElement('hidden', 'academicyearid');
        $mform->setType('academicyearid', PARAM_INT);

        $mform->addElement('hidden', 'cohortid');
        $mform->setType('cohortid', PARAM_INT);

        $mform->addElement('date_selector', 'entrydate', get_string('entry_field_entrydate', 'local_monlaututoria'));
        $mform->setDefault('entrydate', time());

        $mform->addElement(
            'select',
            'modalityid',
            get_string('entry_field_modality', 'local_monlaututoria'),
            [0 => get_string('choosedots')] + $customdata['modalities']
        );
        $mform->setType('modalityid', PARAM_INT);

        $mform->addElement(
            'select',
            'reasonid',
            get_string('entry_field_reason', 'local_monlaututoria'),
            [0 => get_string('choosedots')] + $customdata['reasons']
        );
        $mform->setType('reasonid', PARAM_INT);
        $mform->addRule('reasonid', get_string('required'), 'required', null, 'client');

        $mform->addElement('textarea', 'contentvisible', get_string('entry_field_contentvisible', 'local_monlaututoria'));
        $mform->setType('contentvisible', PARAM_TEXT);
        $mform->addRule('contentvisible', get_string('required'), 'required', null, 'client');

        $mform->addElement('textarea', 'noteinternal', get_string('entry_field_noteinternal', 'local_monlaututoria'));
        $mform->setType('noteinternal', PARAM_TEXT);
        $mform->addHelpButton('noteinternal', 'entry_field_noteinternal', 'local_monlaututoria');

        $mform->addElement('header', 'attendeeshdr', get_string('entry_group_attendees', 'local_monlaututoria'));
        $mform->setExpanded('attendeeshdr', true);
        $mform->addElement('static', 'attendeeshint', '', get_string('entry_group_attendees_hint', 'local_monlaututoria'));

        $this->attendeekeys = [];
        foreach ($customdata['students'] as $studentid => $studentname) {
            $key = 'attendee_' . (int) $studentid;
            $mform->addElement('advcheckbox', $key, '', s($studentname));
            $mform->setDefault($key, 1);
            $this->attendeekeys[] = $key;
        }

        $this->add_action_buttons(true, get_string('entry_group_register', 'local_monlaututoria'));
    }

    /**
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $anyattendee = false;
        foreach ($this->attendeekeys as $key) {
            if (!empty($data[$key])) {
                $anyattendee = true;
                break;
            }
        }
        if (!$anyattendee && !empty($this->attendeekeys)) {
            $errors[$this->attendeekeys[0]] = get_string('error_group_no_students', 'local_monlaututoria');
        }

        return $errors;
    }
}
