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

/**
 * ShellLab submission plugin for Moodle Assignments.
 *
 * @package    assignsubmission_shelllab
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Library class for the ShellLab submission plugin.
 *
 * @package    assignsubmission_shelllab
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_submission_shelllab extends assign_submission_plugin {
    /** @var string Name of the form field holding the serialized submission payload. */
    const FIELD = 'assignsubmission_shelllab_data';

    /** @var int Maximum serialized submission size in bytes. */
    const MAX_BYTES = 262144;

    /**
     * Get the name of the submission plugin.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', 'assignsubmission_shelllab');
    }

    /**
     * Fetch the submission record from assignsubmission_shelllab.
     *
     * @param int $submissionid
     * @return stdClass|false
     */
    private function get_record(int $submissionid) {
        global $DB;
        return $DB->get_record('assignsubmission_shelllab', ['submission' => $submissionid]);
    }

    /**
     * Validate and count items in the submitted payload.
     *
     * @param string $raw
     * @return array [string $cleanpayload, int $count]
     */
    protected function parse_payload(string $raw): array {
        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > self::MAX_BYTES) {
            return ['', 0];
        }
        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded) || ($decoded['schema'] ?? '') !== 'shelllab-snapshot-v1') {
            return ['', 0];
        }
        $hist = is_array($decoded['history'] ?? null) ? count($decoded['history']) : 0;
        $edits = is_array($decoded['edits'] ?? null) ? count($decoded['edits']) : 0;
        return ($hist > 0 || $edits > 0) ? [$trimmed, max(1, $hist)] : ['', 0];
    }

    /**
     * Settings for this submission plugin in the assignment form.
     *
     * @param MoodleQuickForm $mform
     * @return void
     */
    public function get_settings(MoodleQuickForm $mform) {
        $modes = [
            'linux' => 'Linux',
            'git' => 'Git',
        ];
        $mform->addElement('select', 'assignsubmission_shelllab_mode', get_string('mode', 'assignsubmission_shelllab'), $modes);
        $mform->addHelpButton('assignsubmission_shelllab_mode', 'mode', 'assignsubmission_shelllab');
        $mform->setDefault('assignsubmission_shelllab_mode', (string) ($this->get_config('mode') ?: 'linux'));
        $mform->hideIf('assignsubmission_shelllab_mode', 'assignsubmission_shelllab_enabled', 'notchecked');

        $mform->addElement(
            'text',
            'assignsubmission_shelllab_preset',
            get_string('preset', 'assignsubmission_shelllab'),
            ['size' => 30]
        );
        $mform->setType('assignsubmission_shelllab_preset', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('assignsubmission_shelllab_preset', 'preset', 'assignsubmission_shelllab');
        $mform->setDefault('assignsubmission_shelllab_preset', (string) $this->get_config('preset'));
        $mform->hideIf('assignsubmission_shelllab_preset', 'assignsubmission_shelllab_enabled', 'notchecked');

        $mform->addElement(
            'textarea',
            'assignsubmission_shelllab_scenario',
            get_string('scenario', 'assignsubmission_shelllab'),
            ['rows' => 4, 'cols' => 60]
        );
        $mform->setType('assignsubmission_shelllab_scenario', PARAM_RAW);
        $mform->addHelpButton('assignsubmission_shelllab_scenario', 'scenario', 'assignsubmission_shelllab');
        $mform->setDefault('assignsubmission_shelllab_scenario', (string) $this->get_config('scenario'));
        $mform->hideIf('assignsubmission_shelllab_scenario', 'assignsubmission_shelllab_enabled', 'notchecked');
    }

    /**
     * Save the settings for the ShellLab submission plugin.
     *
     * @param stdClass $data
     * @return bool
     */
    public function save_settings(stdClass $data) {
        $this->set_config('mode', (string) ($data->assignsubmission_shelllab_mode ?? 'linux'));
        $this->set_config('preset', trim((string) ($data->assignsubmission_shelllab_preset ?? '')));
        $this->set_config('scenario', trim((string) ($data->assignsubmission_shelllab_scenario ?? '')));
        return true;
    }

    /**
     * Add form elements for the student submission editor.
     *
     * @param mixed $submission
     * @param MoodleQuickForm $mform
     * @param stdClass $data
     * @return bool
     */
    public function get_form_elements($submission, MoodleQuickForm $mform, stdClass $data) {
        global $PAGE;
        $stored = '';
        if ($submission) {
            $rec = $this->get_record((int) $submission->id);
            if ($rec && !empty($rec->payload)) {
                $stored = (string) $rec->payload;
            }
        }
        $mform->addElement('hidden', self::FIELD, $stored);
        $mform->setType(self::FIELD, PARAM_RAW);
        $hostid = 'assignsubmission_shelllab_editor_' . ($submission ? (int) $submission->id : 0);
        $mform->addElement(
            'static',
            'assignsubmission_shelllab_host',
            get_string('submissionlabel', 'assignsubmission_shelllab'),
            html_writer::div('', 'assignsubmission_shelllab_container', ['id' => $hostid])
        );
        $args = [
            $hostid,
            self::FIELD,
            (string) ($this->get_config('mode') ?: 'linux'),
            (string) $this->get_config('preset'),
            (string) $this->get_config('scenario'),
        ];
        $PAGE->requires->js_call_amd('assignsubmission_shelllab/editor', 'initEditor', $args);
        return true;
    }

    /**
     * Save the student's submission.
     *
     * @param stdClass $submission
     * @param stdClass $data
     * @return bool
     */
    public function save(stdClass $submission, stdClass $data) {
        global $DB;
        $raw = (string) ($data->{self::FIELD} ?? '');
        [$payload, $count] = $this->parse_payload($raw);
        $existing = $this->get_record((int) $submission->id);
        if ($existing) {
            $existing->payload = $payload;
            $existing->summarycount = $count;
            return $DB->update_record('assignsubmission_shelllab', $existing);
        }
        $rec = (object) [
            'assignment' => (int) $this->assignment->get_instance()->id,
            'submission' => (int) $submission->id,
            'payload' => $payload,
            'summarycount' => $count,
        ];
        return $DB->insert_record('assignsubmission_shelllab', $rec) > 0;
    }

    /**
     * Short summary in the grading table (links to the full interactive view).
     *
     * @param stdClass $submission
     * @param bool $showviewlink
     * @return string
     */
    public function view_summary(stdClass $submission, &$showviewlink) {
        $rec = $this->get_record((int) $submission->id);
        if (!$rec || empty($rec->payload) || (int) $rec->summarycount === 0) {
            return '';
        }
        $showviewlink = true;
        return get_string('summarycount', 'assignsubmission_shelllab', (int) $rec->summarycount);
    }

    /**
     * Full interactive view for the teacher (in Grader) and the student.
     *
     * @param stdClass $submission
     * @return string
     */
    public function view(stdClass $submission) {
        global $PAGE;
        $rec = $this->get_record((int) $submission->id);
        if (!$rec || empty($rec->payload)) {
            return '';
        }
        $hostid = 'assignsubmission_shelllab_view_' . (int) $submission->id;
        $args = [
            $hostid,
            (string) $rec->payload,
            (string) ($this->get_config('mode') ?: 'linux'),
            (string) $this->get_config('preset'),
            (string) $this->get_config('scenario'),
        ];
        $PAGE->requires->js_call_amd('assignsubmission_shelllab/editor', 'initViewer', $args);
        return html_writer::div('', 'assignsubmission_shelllab_container', ['id' => $hostid]);
    }

    /**
     * Whether the submission is empty.
     *
     * @param stdClass $submission
     * @return bool
     */
    public function is_empty(stdClass $submission) {
        $rec = $this->get_record((int) $submission->id);
        return !$rec || empty($rec->payload) || (int) $rec->summarycount === 0;
    }

    /**
     * Copy submission data to a new attempt.
     *
     * @param stdClass $sourcesubmission
     * @param stdClass $destsubmission
     * @return bool
     */
    public function copy_submission(stdClass $sourcesubmission, stdClass $destsubmission) {
        global $DB;
        $rec = $this->get_record((int) $sourcesubmission->id);
        if ($rec) {
            unset($rec->id);
            $rec->submission = (int) $destsubmission->id;
            $DB->insert_record('assignsubmission_shelllab', $rec);
        }
        return true;
    }

    /**
     * Remove a single submission record.
     *
     * @param stdClass $submission
     * @return bool
     */
    public function remove(stdClass $submission) {
        global $DB;
        $DB->delete_records('assignsubmission_shelllab', ['submission' => (int) $submission->id]);
        return true;
    }

    /**
     * Delete all records when the assignment instance is deleted.
     *
     * @return bool
     */
    public function delete_instance() {
        global $DB;
        $DB->delete_records('assignsubmission_shelllab', ['assignment' => (int) $this->assignment->get_instance()->id]);
        return true;
    }
}
