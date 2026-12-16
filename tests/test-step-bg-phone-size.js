/**
 * QA round 6 G4-1: the phone picture of a step background is never a file under 600 px wide.
 * core.phoneSize(sizes) picks from a wp.media attachment's sizes: medium_large (768 px) when it is there and at least
 * 600 px wide, else large when it is at most 1200 px wide, else '' (no phone copy: the computer's picture is used).
 *
 * Run: node tests/test-step-bg-phone-size.js
 */
'use strict';
const path = require('path');
const core = require(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'step-bg-efb.js'));
let pass = 0, fail = 0;
const eq = (label, a, b) => { if (a === b) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + ' expected ' + JSON.stringify(b) + ' got ' + JSON.stringify(a)); } };
const U = 'http://127.0.0.1/wp-content/uploads/2026/12/';
const s = (n, w, h) => ({ url: U + 'p-' + n + '.jpg', width: w, height: h });
const withML = { thumbnail: s('t', 150, 150), medium: s('m', 300, 188), medium_large: s('ml', 768, 480), large: s('l', 1024, 640), full: s('f', 2400, 1500) };
const noML = { thumbnail: withML.thumbnail, medium: withML.medium, large: withML.large, full: withML.full };

eq('phoneSize is exported', typeof core.phoneSize, 'function');
if (typeof core.phoneSize === 'function') {
  eq('medium_large in the JSON: the 768 px file', core.phoneSize(withML), U + 'p-ml.jpg');
  eq('no medium_large: the 1024 px large file, not the 300 px medium', core.phoneSize(noML), U + 'p-l.jpg');
  eq('a small medium_large (500 px) is skipped for large', core.phoneSize(Object.assign({}, withML, { medium_large: s('ml', 500, 300) })), U + 'p-l.jpg');
  eq('large wider than 1200 px and no medium_large: no phone copy', core.phoneSize({ medium: withML.medium, large: s('l', 1600, 1000), full: withML.full }), '');
  eq('only medium (300 px) and full: no phone copy (never under 600 px)', core.phoneSize({ medium: withML.medium, full: s('f', 640, 400) }), '');
  eq('no sizes at all (an SVG, an old attachment)', core.phoneSize(undefined), '');
  eq('width as a string still counts', core.phoneSize({ medium_large: { url: U + 'x.jpg', width: '768' } }), U + 'x.jpg');
}
console.log('\nRESULTS: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail ? 1 : 0);
