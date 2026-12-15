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
 * ShellLab assignment submission editor and replayable read-only viewer.
 *
 * @module     assignsubmission_shelllab/editor
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {mount} from 'filter_shelllab/viewer';
import {serialiseSnapshot} from 'filter_shelllab/snapshot';

/**
 * Safely parse a JSON string.
 *
 * @param {string} raw
 * @returns {Object|null}
 */
const safeParse = (raw) => {
    if (!raw) {
        return null;
    }
    try {
        const obj = JSON.parse(raw);
        return obj && typeof obj === 'object' ? obj : null;
    } catch (e) {
        return null;
    }
};

/**
 * Build shelllab-v1 config from teacher settings.
 *
 * @param {string} mode
 * @param {string} preset
 * @param {string} scenarioJson
 * @returns {Object}
 */
const buildConfig = (mode, preset, scenarioJson) => {
    const custom = safeParse(scenarioJson);
    if (custom && custom.schema === 'shelllab-v1') {
        return custom;
    }
    const cfg = {schema: 'shelllab-v1', mode: mode || 'linux'};
    if (preset) {
        cfg.preset = preset;
    }
    return cfg;
};

/**
 * Extract replay history and nano edits from a saved snapshot.
 *
 * @param {Object|null} saved
 * @returns {Object}
 */
const extractReplay = (saved) => ({
    replay: saved && Array.isArray(saved.history) ? saved.history.filter((l) => typeof l === 'string') : [],
    edits: saved && Array.isArray(saved.edits) ? saved.edits.filter((e) => e && typeof e === 'object') : [],
});

/**
 * Mount the interactive ShellLab terminal inside the submission form.
 *
 * @param {string} hostId
 * @param {string} fieldName
 * @param {string} mode
 * @param {string} preset
 * @param {string} scenarioJson
 */
export const initEditor = async(hostId, fieldName, mode = 'linux', preset = '', scenarioJson = '') => {
    const host = document.getElementById(hostId);
    const input = document.querySelector(`input[name="${fieldName}"]`);
    if (!host || !input) {
        return;
    }
    const cfg = buildConfig(mode, preset, scenarioJson);
    const {replay, edits} = extractReplay(safeParse(input.value));
    await mount(host, cfg, {
        readOnly: false,
        replay,
        edits,
        onChange: (snapshot) => {
            const json = serialiseSnapshot(snapshot);
            input.value = json === null
                ? JSON.stringify({schema: 'shelllab-snapshot-v1', toolarge: true})
                : json;
        },
    });
};

/**
 * Mount the read-only replayed ShellLab viewer for grading and review.
 *
 * @param {string} hostId
 * @param {string} payload
 * @param {string} mode
 * @param {string} preset
 * @param {string} scenarioJson
 */
export const initViewer = async(hostId, payload, mode = 'linux', preset = '', scenarioJson = '') => {
    const host = document.getElementById(hostId);
    const saved = safeParse(payload);
    if (!host || !saved) {
        return;
    }
    const cfg = buildConfig(mode, preset, scenarioJson);
    const {replay, edits} = extractReplay(saved);
    await mount(host, cfg, {
        readOnly: true,
        replay,
        edits,
    });
};
