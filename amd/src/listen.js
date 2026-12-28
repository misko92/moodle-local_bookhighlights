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
 * Read the book section aloud with the device's own voice (Web Speech API).
 *
 * Starts at the first paragraph on screen, marks the paragraph being read and keeps it in view.
 * Speech goes one sentence at a time: long utterances stop early in some browsers, and pausing is done
 * by cancelling and starting the sentence again, because speechSynthesis.pause() is unreliable.
 *
 * @module     local_bookhighlights/listen
 * @copyright  2026 Moodle
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// What gets read: text blocks in reading order. Tables, video boxes and the animation itself are skipped.
const BLOCKS = 'h3, h4, p, li, figcaption, .fhb-kt';
const SKIP = '.fbh-ui, .fhb-video, .fhb-tablewrap, .fhb-anim-live, .fhb-anim-tip';
const RATES = [1, 1.25, 0.75];
// Player icons (fixed markup, drawn the same on every device).
const svg = (d) => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' +
    '<path fill="currentColor" d="' + d + '"/></svg>';
const ICONS = {
    prev: svg('M6 5h2v14H6zM20 5v14L9 12z'),
    next: svg('M16 5h2v14h-2zM4 5v14l11-7z'),
    play: svg('M7 4v16l13-8z'),
    pause: svg('M6 4h4v16H6zM14 4h4v16h-4z'),
    stop: svg('M6 6h12v12H6z'),
};

let root;
let str;
let blocks = [];
let at = 0; // Block being read.
let part = 0; // Sentence within it.
let parts = [];
let playing = false;
let rate = 0;
let player;
let listenBtn;
let run = 0; // Bumped on every (re)start, so callbacks from cancelled speech are ignored.

const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) {
        n.className = cls;
    }
    if (text !== undefined) {
        n.textContent = text;
    }
    return n;
};

/**
 * The text of a block as it should be spoken.
 *
 * @param {HTMLElement} b
 * @returns {string}
 */
const textOf = (b) => {
    const c = b.cloneNode(true);
    c.querySelectorAll(SKIP).forEach((n) => n.remove());
    if (b.classList.contains('fhb-kt')) {
        const dt = c.querySelector('dt');
        if (dt) {
            dt.append('. ');
        }
    }
    return c.textContent.replace(/\s+/g, ' ').trim();
};

/**
 * Split text into sentences, keeping each under about 200 characters.
 *
 * @param {string} text
 * @returns {string[]}
 */
const sentences = (text) => {
    const out = [];
    (text.match(/[^.!?]+(?:[.!?]+["”’)]*|$)\s*/g) || [text]).forEach((s) => {
        s = s.trim();
        while (s.length > 220) {
            let cut = s.lastIndexOf(', ', 200);
            if (cut < 80) {
                cut = s.lastIndexOf(' ', 200);
            }
            out.push(s.slice(0, cut + 1));
            s = s.slice(cut + 1).trim();
        }
        if (s) {
            out.push(s);
        }
    });
    return out;
};

const voice = () => {
    const lang = (document.documentElement.lang || 'en').toLowerCase().slice(0, 2);
    const all = window.speechSynthesis.getVoices().filter((v) => v.lang.toLowerCase().startsWith(lang));
    // Prefer the better-sounding voices where the device has them.
    return all.find((v) => /premium|enhanced|natural|neural/i.test(v.name)) ||
        all.find((v) => /samantha|google us english|aria|jenny/i.test(v.name)) ||
        all.find((v) => v.default) || all[0] || null;
};

const mark = () => {
    root.querySelectorAll('.fbh-reading').forEach((n) => n.classList.remove('fbh-reading'));
    const b = blocks[at];
    if (b && playing) {
        b.classList.add('fbh-reading');
        const r = b.getBoundingClientRect();
        if (r.top < 70 || r.bottom > window.innerHeight - 90) {
            b.scrollIntoView({behavior: 'smooth', block: 'center'});
        }
    }
};

let awakeSent = false;

/**
 * Ask the Home Screen app to keep the screen on while reading aloud (message_webpush listens; harmless otherwise).
 */
const keepAwake = () => {
    if (playing !== awakeSent) {
        awakeSent = playing;
        document.dispatchEvent(new CustomEvent('message_webpush:awake', {detail: {on: playing, reason: 'listen'}}));
    }
};

const refresh = () => {
    keepAwake();
    if (!player) {
        return;
    }
    player.hidden = !player.dataset.used;
    listenBtn.setAttribute('aria-pressed', playing ? 'true' : 'false');
    const pp = player.querySelector('.fbh-lpp');
    pp.innerHTML = playing ? ICONS.pause : ICONS.play;
    pp.setAttribute('aria-label', playing ? str.listenpause : str.listenresume);
    pp.title = pp.getAttribute('aria-label');
    player.querySelector('.fbh-lrate').textContent = RATES[rate] + '×';
};

const stop = () => {
    playing = false;
    run++;
    window.speechSynthesis.cancel();
    at = 0;
    part = 0;
    parts = [];
    delete player.dataset.used;
    mark();
    refresh();
};

const speak = () => {
    const me = ++run;
    window.speechSynthesis.cancel();
    if (!playing) {
        return;
    }
    while (at < blocks.length && !parts.length) {
        parts = sentences(textOf(blocks[at]));
        if (!parts.length) {
            at++;
        }
    }
    if (at >= blocks.length) {
        stop();
        return;
    }
    mark();
    const u = new SpeechSynthesisUtterance(parts[part]);
    const v = voice();
    if (v) {
        u.voice = v;
        u.lang = v.lang;
    }
    u.rate = RATES[rate];
    u.onend = () => {
        if (me !== run || !playing) {
            return;
        }
        if (++part >= parts.length) {
            at++;
            part = 0;
            parts = [];
        }
        speak();
    };
    u.onerror = (e) => {
        // Cancelling (pause, skip) reports an error too; anything else stops reading.
        if (me === run && e.error !== 'interrupted' && e.error !== 'canceled') {
            stop();
        }
    };
    window.speechSynthesis.speak(u);
};

const goTo = (i) => {
    at = Math.max(0, Math.min(blocks.length - 1, i));
    part = 0;
    parts = [];
    speak();
    refresh();
};

/**
 * The first block whose top is on screen (below the page header), or 0.
 *
 * @returns {number}
 */
const firstOnScreen = () => {
    const i = blocks.findIndex((b) => {
        const r = b.getBoundingClientRect();
        return r.bottom > 70 && r.height > 0;
    });
    return i < 0 ? 0 : i;
};

const start = () => {
    blocks = [...root.querySelectorAll(BLOCKS)].filter((b) => !b.closest(SKIP) &&
        !(b.matches('p, li') && b.parentElement.closest('li, figcaption, .fhb-kt')));
    if (!blocks.length) {
        return;
    }
    playing = true;
    player.dataset.used = '1';
    goTo(firstOnScreen());
};

const button = (cls, label, icon, onclick) => {
    const b = el('button', 'fbh-lbtn ' + cls);
    if (icon) {
        b.innerHTML = icon;
    }
    b.type = 'button';
    b.setAttribute('aria-label', label);
    b.title = label;
    b.addEventListener('click', onclick);
    return b;
};

const buildPlayer = () => {
    player = el('div', 'fbh-ui fbh-player');
    player.setAttribute('role', 'region');
    player.setAttribute('aria-label', str.listenplayer);
    player.hidden = true;
    player.append(
        button('fbh-lprev', str.listenprev, ICONS.prev, () => goTo(at - (part > 0 ? 0 : 1))),
        button('fbh-lpp', str.listenpause, ICONS.pause, () => {
            playing = !playing;
            if (playing) {
                // Start the sentence again: resuming mid-sentence is unreliable.
                speak();
            } else {
                run++;
                window.speechSynthesis.cancel();
            }
            mark();
            refresh();
        }),
        button('fbh-lnext', str.listennext, ICONS.next, () => goTo(at + 1)),
        button('fbh-lrate', str.listenspeed, '', () => {
            rate = (rate + 1) % RATES.length;
            if (playing) {
                speak();
            }
            refresh();
        }),
        button('fbh-lstop', str.listenstop, ICONS.stop, stop)
    );
    document.body.appendChild(player);
};

/**
 * Make the Listen button, or null where the browser cannot speak.
 *
 * @param {HTMLElement} bookroot the .fhb-body element
 * @param {Object} strings loaded language strings (listen, listenpause, ...)
 * @returns {HTMLElement|null}
 */
export const makeButton = (bookroot, strings) => {
    if (!('speechSynthesis' in window) || typeof window.SpeechSynthesisUtterance !== 'function') {
        return null;
    }
    root = bookroot;
    str = strings;
    buildPlayer();
    // Voices load late in some browsers; asking once starts the loading.
    window.speechSynthesis.getVoices();
    window.addEventListener('pagehide', () => window.speechSynthesis.cancel());
    const b = el('button', 'btn btn-sm btn-outline-secondary fbh-listenbtn', '🔊 ' + str.listen);
    b.type = 'button';
    b.setAttribute('aria-pressed', 'false');
    listenBtn = b;
    b.addEventListener('click', () => {
        if (playing) {
            stop();
        } else {
            start();
        }
    });
    return b;
};
