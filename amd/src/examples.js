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
 * Worked examples: fold each example's solution and answer away behind a "Show solution" button,
 * so students can try the question first. Print, the PDF and pages without JavaScript show everything.
 * A solution that holds one of the student's highlights opens by itself.
 *
 * @module     local_bookhighlights/examples
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

export const init = async() => {
    const parts = document.querySelectorAll('.fhb .fhb-example .fhb-solution');
    if (!parts.length) {
        return;
    }
    const [show, hide] = await getStrings([
        {key: 'showsolution', component: 'local_bookhighlights'},
        {key: 'hidesolution', component: 'local_bookhighlights'},
    ]);
    parts.forEach((part, i) => {
        part.id = part.id || 'fhb-solution-' + (i + 1);
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'fhb-solbtn';
        btn.setAttribute('aria-controls', part.id);
        const set = (open) => {
            part.classList.toggle('fhb-folded', !open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.textContent = open ? hide : show;
        };
        btn.addEventListener('click', () => set(part.classList.contains('fhb-folded')));
        part.before(btn);
        set(!!part.querySelector('.fbh-hl'));
        // Highlights are drawn after this runs: open the solution when one lands inside it.
        new MutationObserver(() => {
            if (part.classList.contains('fhb-folded') && part.querySelector('.fbh-hl')) {
                set(true);
            }
        }).observe(part, {childList: true, subtree: true});
    });
};
