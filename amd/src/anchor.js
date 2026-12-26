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
 * Text anchoring for highlights.
 *
 * A highlight is stored by its words (quote) plus a little text on each side (prefix/suffix)
 * and a position hint, all measured on the page text with every run of whitespace collapsed
 * to one space. That way a highlight finds its place again after the page is regenerated,
 * as long as the highlighted sentence itself was not rewritten.
 *
 * @module     local_bookhighlights/anchor
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const CONTEXT = 32;

/**
 * Build the normalised text of a root element.
 *
 * @param {HTMLElement} root
 * @returns {{text: string, nodes: Text[], starts: number[], norm: Array<number[]>}}
 *   norm[i][k] = normalised index of raw character k of nodes[i] (length + 1 entries).
 */
export const buildIndex = (root) => {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode: (n) => (n.parentElement && n.parentElement.closest('.fbh-ui, .fhb-video, style, script'))
            ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT,
    });
    let text = '';
    const nodes = [];
    const norm = [];
    let lastspace = true;
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
        const s = n.nodeValue;
        const map = new Array(s.length + 1);
        for (let k = 0; k < s.length; k++) {
            map[k] = text.length;
            const ws = /\s/.test(s[k]);
            if (ws) {
                if (!lastspace) {
                    text += ' ';
                    lastspace = true;
                }
            } else {
                text += s[k];
                lastspace = false;
            }
        }
        map[s.length] = text.length;
        nodes.push(n);
        norm.push(map);
    }
    return {text, nodes, norm};
};

/**
 * Normalised index of a DOM boundary point (container + offset).
 *
 * @param {Object} idx from buildIndex
 * @param {Node} container
 * @param {number} offset
 * @returns {number|null}
 */
const pointToIndex = (idx, container, offset) => {
    if (container.nodeType === Node.TEXT_NODE) {
        const i = idx.nodes.indexOf(container);
        return i < 0 ? null : idx.norm[i][Math.min(offset, idx.norm[i].length - 1)];
    }
    // Element boundary: the first indexed text node at or after that point.
    const point = document.createRange();
    point.setStart(container, offset);
    for (let i = 0; i < idx.nodes.length; i++) {
        if (point.comparePoint(idx.nodes[i], 0) >= 0) {
            return idx.norm[i][0];
        }
    }
    return idx.text.length;
};

/**
 * Turn a DOM Range inside root into a stored selector.
 *
 * @param {HTMLElement} root
 * @param {Range} range
 * @returns {{quote: string, prefix: string, suffix: string, pos: number}|null}
 */
export const describeRange = (root, range) => {
    const idx = buildIndex(root);
    let s = pointToIndex(idx, range.startContainer, range.startOffset);
    let e = pointToIndex(idx, range.endContainer, range.endOffset);
    if (s === null || e === null || e <= s) {
        return null;
    }
    // Trim spaces at the ends.
    while (s < e && idx.text[s] === ' ') {
        s++;
    }
    while (e > s && idx.text[e - 1] === ' ') {
        e--;
    }
    if (e <= s) {
        return null;
    }
    return {
        quote: idx.text.slice(s, e),
        prefix: idx.text.slice(Math.max(0, s - CONTEXT), s),
        suffix: idx.text.slice(e, e + CONTEXT),
        pos: s,
    };
};

/**
 * Length of the common run at the end of a and start-aligned end of b (for prefixes).
 *
 * @param {string} a
 * @param {string} b
 * @returns {number}
 */
const tailMatch = (a, b) => {
    let n = 0;
    while (n < a.length && n < b.length && a[a.length - 1 - n] === b[b.length - 1 - n]) {
        n++;
    }
    return n;
};

/**
 * Length of the common run at the start of a and b (for suffixes).
 *
 * @param {string} a
 * @param {string} b
 * @returns {number}
 */
const headMatch = (a, b) => {
    let n = 0;
    while (n < a.length && n < b.length && a[n] === b[n]) {
        n++;
    }
    return n;
};

/**
 * Find where a stored highlight sits in the normalised text.
 *
 * @param {string} text normalised page text
 * @param {Object} h highlight (quote, prefix, suffix, pos)
 * @returns {{start: number, end: number}|null}
 */
export const locate = (text, h) => {
    if (!h.quote) {
        return null;
    }
    let best = null;
    let bestscore = -1;
    for (let at = text.indexOf(h.quote); at >= 0; at = text.indexOf(h.quote, at + 1)) {
        const score = tailMatch(text.slice(Math.max(0, at - h.prefix.length), at), h.prefix) +
            headMatch(text.slice(at + h.quote.length, at + h.quote.length + h.suffix.length), h.suffix) -
            Math.abs(at - h.pos) / 100000;
        if (score > bestscore) {
            bestscore = score;
            best = at;
        }
    }
    return best === null ? null : {start: best, end: best + h.quote.length};
};

/**
 * Wrap normalised range [start, end) in elements made by makeEl (one per text node piece).
 *
 * @param {HTMLElement} root
 * @param {number} start
 * @param {number} end
 * @param {Function} makeEl returns a fresh wrapper element
 * @returns {HTMLElement[]} the wrappers, in document order
 */
export const wrap = (root, start, end, makeEl) => {
    const idx = buildIndex(root);
    const out = [];
    idx.nodes.forEach((node, i) => {
        const map = idx.norm[i];
        const ns = map[0];
        const ne = map[map.length - 1];
        if (ne <= start || ns >= end || !node.nodeValue.trim()) {
            return;
        }
        // Raw offsets inside this node.
        let a = 0;
        while (a < node.nodeValue.length && map[a] < start) {
            a++;
        }
        let b = node.nodeValue.length;
        while (b > a && map[b - 1] >= end) {
            b--;
        }
        if (b <= a) {
            return;
        }
        let target = node;
        if (a > 0) {
            target = target.splitText(a);
        }
        if (b - a < target.nodeValue.length) {
            target.splitText(b - a);
        }
        const el = makeEl();
        target.parentNode.insertBefore(el, target);
        el.appendChild(target);
        out.push(el);
    });
    return out;
};

/**
 * Remove wrappers, putting their text back.
 *
 * @param {HTMLElement[]} els
 */
export const unwrap = (els) => {
    els.forEach((el) => {
        const parent = el.parentNode;
        if (!parent) {
            return;
        }
        while (el.firstChild) {
            parent.insertBefore(el.firstChild, el);
        }
        parent.removeChild(el);
        parent.normalize();
    });
};
