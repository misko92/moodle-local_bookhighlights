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
 * Class highlights report: heatmap of what students highlighted + passages + notes.
 *
 * @module     local_bookhighlights/report
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getStrings} from 'core/str';
import {buildIndex, locate, wrap, unwrap} from 'local_bookhighlights/anchor';

const STRINGS = ['summary', 'allstudents', 'mostpassages', 'nstudents', 'nohighlightsclass',
    'clickpassage', 'notfoundclass', 'nonote', 'onestudent'];

let root;
let side;
let str = {};
let spans = [];   // Located highlights.
let orphans = 0;
let marks = [];

const el = (tag, cls, text) => {
    const e = document.createElement(tag);
    if (cls) {
        e.className = cls;
    }
    if (text !== undefined) {
        e.textContent = text;
    }
    return e;
};

const plural = (n) => (n === 1 ? str.onestudent : str.nstudents.replace('{$a}', n));

const clip = (s, n) => (s.length > n ? s.slice(0, n) + '…' : s);

/**
 * Notes/quotes of a set of spans, grouped by student, into a container.
 *
 * @param {HTMLElement} box
 * @param {Array} list spans
 */
const listStudents = (box, list) => {
    const byuser = new Map();
    list.forEach((s) => {
        if (!byuser.has(s.userid)) {
            byuser.set(s.userid, []);
        }
        byuser.get(s.userid).push(s);
    });
    [...byuser.values()].sort((a, b) => a[0].fullname.localeCompare(b[0].fullname)).forEach((ss) => {
        const row = el('div', 'fbh-who');
        row.appendChild(el('div', 'fbh-whoname', ss[0].fullname));
        ss.forEach((s) => {
            const q = el('div', 'fbh-whoquote fbh-c-' + s.colour, '“' + clip(s.quote, 160) + '”');
            row.appendChild(q);
            if (s.note) {
                row.appendChild(el('div', 'fbh-cardnote', s.note));
            }
        });
        box.appendChild(row);
    });
};

const showDetail = (list, title) => {
    const box = side.querySelector('.fbh-detail');
    box.innerHTML = '';
    box.appendChild(el('h4', '', title));
    listStudents(box, list);
    box.hidden = false;
    box.scrollIntoView({behavior: 'smooth', block: 'nearest'});
};

const draw = (userid) => {
    unwrap(marks);
    marks = [];
    const use = userid ? spans.filter((s) => s.userid === userid) : spans;
    // Elementary segments between all span boundaries.
    const cuts = [...new Set(use.flatMap((s) => [s.start, s.end]))].sort((a, b) => a - b);
    const segs = [];
    for (let i = 0; i + 1 < cuts.length; i++) {
        const a = cuts[i];
        const b = cuts[i + 1];
        const cover = use.filter((s) => s.start < b && s.end > a);
        if (cover.length) {
            segs.push({a, b, cover, n: new Set(cover.map((s) => s.userid)).size});
        }
    }
    const max = Math.max(1, ...segs.map((s) => s.n));
    segs.forEach((seg) => {
        const made = wrap(root, seg.a, seg.b, () => {
            const m = el('mark', userid ? 'fbh-hl fbh-' + seg.cover[0].colour : 'fbh-heat');
            if (!userid) {
                m.style.setProperty('--heat', (0.2 + 0.8 * seg.n / max).toFixed(2));
            }
            m.title = plural(seg.n);
            m.addEventListener('click', () => showDetail(seg.cover, plural(seg.n)));
            return m;
        });
        marks.push(...made);
    });

    // Passages = overlapping spans merged.
    const sorted = [...use].sort((a, b) => a.start - b.start);
    const passages = [];
    sorted.forEach((s) => {
        const last = passages[passages.length - 1];
        if (last && s.start < last.end) {
            last.end = Math.max(last.end, s.end);
            last.list.push(s);
        } else {
            passages.push({start: s.start, end: s.end, list: [s]});
        }
    });
    const text = buildIndex(root).text;
    const box = side.querySelector('.fbh-passages');
    box.innerHTML = '';
    if (!passages.length) {
        box.appendChild(el('p', 'fbh-empty', str.nohighlightsclass));
    }
    passages.forEach((p) => {
        p.n = new Set(p.list.map((s) => s.userid)).size;
    });
    passages.sort((a, b) => b.n - a.n || a.start - b.start).forEach((p) => {
        const card = el('div', 'fbh-card fbh-passage');
        card.tabIndex = 0;
        card.setAttribute('role', 'button');
        const notes = p.list.filter((s) => s.note).length;
        card.appendChild(el('div', 'fbh-passagecount', plural(p.n) + (notes ? ' · 📝 ' + notes : '')));
        card.appendChild(el('div', 'fbh-quote', clip(text.slice(p.start, p.end), 200)));
        const go = () => {
            const first = marks.find((m) => buildIndexPos(m) >= p.start);
            if (first) {
                first.scrollIntoView({behavior: 'smooth', block: 'center'});
            }
            showDetail(p.list, plural(p.n));
        };
        card.addEventListener('click', go);
        card.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                go();
            }
        });
        box.appendChild(card);
    });
};

/**
 * Normalised start index of a mark (for scrolling to a passage).
 *
 * @param {HTMLElement} m
 * @returns {number}
 */
const buildIndexPos = (m) => {
    const idx = buildIndex(root);
    const t = m.firstChild;
    const i = idx.nodes.indexOf(t);
    return i < 0 ? -1 : idx.norm[i][0];
};

/**
 * Start the report.
 *
 * @param {number} cmid
 * @param {number} groupid
 */
export const init = async(cmid, groupid) => {
    root = document.querySelector('.fbh-report .fhb-body');
    side = document.querySelector('.fbh-report-side');
    if (!root || !side) {
        return;
    }
    const values = await getStrings(STRINGS.map((key) => ({key, component: 'local_bookhighlights'})));
    STRINGS.forEach((k, i) => {
        str[k] = values[i];
    });
    let data;
    try {
        data = await Ajax.call([{methodname: 'local_bookhighlights_get_class_highlights',
            args: {cmid, groupid}}])[0];
    } catch (e) {
        Notification.exception(e);
        return;
    }
    const text = buildIndex(root).text;
    data.highlights.forEach((h) => {
        const loc = locate(text, h);
        if (loc) {
            spans.push({...h, start: loc.start, end: loc.end});
        } else {
            orphans++;
        }
    });

    const students = new Map(data.highlights.map((h) => [h.userid, h.fullname]));
    const notes = data.highlights.filter((h) => h.note).length;
    side.querySelector('.fbh-summary').textContent = str.summary
        .replace('{$a->students}', plural(students.size))
        .replace('{$a->highlights}', data.highlights.length)
        .replace('{$a->notes}', notes);
    if (orphans) {
        side.querySelector('.fbh-summary').appendChild(el('div', 'fbh-muted', str.notfoundclass.replace('{$a}', orphans)));
    }

    const select = side.querySelector('.fbh-student');
    select.appendChild(new Option(str.allstudents, '0'));
    [...students.entries()].sort((a, b) => a[1].localeCompare(b[1])).forEach(([id, name]) => {
        select.appendChild(new Option(name, String(id)));
    });
    select.addEventListener('change', () => {
        side.querySelector('.fbh-detail').hidden = true;
        draw(parseInt(select.value, 10));
    });
    side.querySelector('.fbh-mosthead').textContent = str.mostpassages;
    side.querySelector('.fbh-clickhint').textContent = str.clickpassage;
    draw(0);
};
