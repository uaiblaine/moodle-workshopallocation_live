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
 * The panel that tells a participant what to do after submitting.
 *
 * @module     workshopallocation_live/panel
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {getStrings} from 'core/str';
import Templates from 'core/templates';

const SELECTORS = {
    PANEL: '[data-region="workshopallocation_live-panel"]',
    CONTENT: '[data-region="content"]',
    MAIN: '[role="main"]',
};

/** How many times the page asks before it says that the search takes long. */
const ATTEMPTS = 5;

/** Milliseconds between two questions. The server already waits for its turn before it answers. */
const PAUSE = 2000;

const wait = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));

/**
 * Asks the server for something to assess until it has an answer.
 *
 * @param {Number} cmid Course module id of the workshop.
 * @returns {Promise<Object|null>} The context of the panel, null when the workshop stayed busy or the request failed.
 */
const search = async(cmid) => {
    for (let attempt = 1; attempt <= ATTEMPTS; attempt++) {
        try {
            const [request] = fetchMany([{methodname: 'workshopallocation_live_find_work', args: {cmid}}]);
            const answer = await request;
            if (!answer.searching) {
                return answer;
            }
        } catch {
            // The task on the server goes on with the search, and that is what the participant is told.
            return null;
        }
        await wait(PAUSE);
    }
    return null;
};

/**
 * Returns the texts for a search that did not end.
 *
 * @returns {Promise<Object>} The context of the panel.
 */
const slow = async() => {
    const [label, title, description] = await getStrings([
        {key: 'labelwait', component: 'workshopallocation_live'},
        {key: 'titleslow', component: 'workshopallocation_live'},
        {key: 'textslow', component: 'workshopallocation_live'},
    ]);
    return {state: 'slow', searching: false, label, title, description, button: ''};
};

/**
 * Shows the panel at the top of the page and ends the search it announces.
 */
export const init = async() => {
    const panel = document.querySelector(SELECTORS.PANEL);
    const main = document.querySelector(SELECTORS.MAIN);
    if (!panel || !main) {
        return;
    }
    main.prepend(panel);
    if (panel.dataset.state !== 'searching') {
        return;
    }

    const context = await search(Number(panel.dataset.cmid)) ?? await slow();
    if (context.state === 'nothing') {
        panel.remove();
        return;
    }
    const {html, js} = await Templates.renderForPromise('workshopallocation_live/panel_content', context);
    Templates.replaceNodeContents(panel.querySelector(SELECTORS.CONTENT), html, js);
    panel.dataset.state = context.state;
};
